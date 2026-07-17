<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Model\Config\Source\OfferStatus;
use Inpost\VonHalsky\Model\Offer;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Service\Api\OffersService;
use Inpost\VonHalsky\Service\Offer\OfferUpdateService;
use Inpost\VonHalsky\Service\Offer\SendOfferService;
use Inpost\VonHalsky\Helper\Config;
use InpostApi\Model\CommandStatus;
use Psr\Log\LoggerInterface;

/**
 * Polls the status of asynchronous create-offer commands.
 *
 * Offer creation in VonHalsky is async: POST /offers returns a commandId and the
 * offer is only confirmed once the command resolves. This cron picks up offers left
 * in command_status = PENDING by SendOfferService and:
 *  - SUCCESS  -> mark resolved and refresh the real offer state from the API
 *  - PENDING  -> leave for the next run
 *  - FAILURE  -> the offer was not created; clear the failed association and either
 *                automatically re-submit a fresh create (within the retry limit) or,
 *                once exhausted, flag the offer for manual intervention.
 */
class SyncPendingCommands
{
    public function __construct(
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly OffersService $offersService,
        private readonly SendOfferService $sendOfferService,
        private readonly OfferUpdateService $offerUpdateService,
        private readonly OfferResource $offerResource,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Execute cron job: poll pending create-offer commands.
     */
    public function execute(): void
    {
        if (!$this->config->isSyncPendingCommandsEnabled()) {
            $this->logger->info('[InPost-Cron] Sync Pending Commands is disabled, skipping execution');
            return;
        }

        $this->logger->info('[InPost-Cron] Starting cron job: SyncPendingCommands');

        try {
            $offerCollection = $this->offerCollectionFactory->create();
            $offerCollection->addFieldToFilter('command_status', CommandStatus::PENDING)
                ->addFieldToFilter('inpost_command_id', ['notnull' => true])
                ->addFieldToFilter('is_draft', 0);

            $limit = $this->config->getSyncPendingCommandsLimit();
            if ($limit > 0) {
                $offerCollection->setPageSize($limit)->setCurPage(1);
            }

            $totalOffers = $offerCollection->getSize();
            if ($totalOffers === 0) {
                $this->logger->info('[InPost-Cron] No offers with pending commands found');
                return;
            }

            $this->logger->info('[InPost-Cron] Found offers with pending commands', [
                'total_offers' => $totalOffers,
                'processing_limit' => $limit
            ]);

            $counters = ['success' => 0, 'pending' => 0, 'retried' => 0, 'exhausted' => 0, 'errors' => 0];

            foreach ($offerCollection as $offer) {
                try {
                    $this->processOffer($offer, $counters);
                } catch (\Exception $e) {
                    $counters['errors']++;
                    $this->logger->error('[InPost-Cron] Exception while polling command', [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId(),
                        'command_id' => $offer->getInpostCommandId(),
                        'exception' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }

            $this->logger->info('[InPost-Cron] Completed cron job: SyncPendingCommands', $counters);

        } catch (\Exception $e) {
            $this->logger->error('[InPost-Cron] Fatal error in SyncPendingCommands cron job', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Poll and handle a single pending-command offer.
     *
     * @param Offer $offer
     * @param array<string,int> $counters
     */
    private function processOffer(Offer $offer, array &$counters): void
    {
        $commandId = (string) $offer->getInpostCommandId();

        $response = $this->offersService->getOfferCommandStatus($commandId);

        if (!($response['success'] ?? false)) {
            // Transient API error - leave PENDING, do not touch the retry counter
            $counters['errors']++;
            $this->logger->warning('[InPost-Cron] Failed to fetch command status, will retry next run', [
                'offer_id' => $offer->getId(),
                'command_id' => $commandId,
                'error' => $response['error'] ?? 'Unknown error'
            ]);
            return;
        }

        $commandDetails = $response['data'] ?? null; // InpostApi\Model\CommandDetails
        $status = ($commandDetails && method_exists($commandDetails, 'getStatus'))
            ? (string) $commandDetails->getStatus()
            : null;

        switch ($status) {
            case CommandStatus::SUCCESS:
                $this->handleSuccess($offer);
                $counters['success']++;
                break;

            case CommandStatus::FAILURE:
                $this->handleFailure($offer, $counters);
                break;

            case CommandStatus::PENDING:
                $counters['pending']++;
                $this->logger->info('[InPost-Cron] Command still pending', [
                    'offer_id' => $offer->getId(),
                    'command_id' => $commandId
                ]);
                break;

            default:
                $counters['errors']++;
                $this->logger->warning('[InPost-Cron] Unexpected command status', [
                    'offer_id' => $offer->getId(),
                    'command_id' => $commandId,
                    'status' => $status
                ]);
        }
    }

    /**
     * Command succeeded: mark resolved and pull the real offer state from the API.
     */
    private function handleSuccess(Offer $offer): void
    {
        $inpostOfferId = (string) $offer->getInpostOfferId();

        $offer->setCommandStatus(CommandStatus::SUCCESS);
        $offer->setCommandRetryCount(0);
        $this->offerResource->save($offer);

        $this->logger->info('[InPost-Cron] Create command succeeded, refreshing offer from API', [
            'offer_id' => $offer->getId(),
            'inpost_offer_id' => $inpostOfferId,
            'command_id' => $offer->getInpostCommandId()
        ]);

        // Pull the authoritative status (PUBLISHED / VALIDATION_FAILED / ...) and metadata.
        $this->offerUpdateService->refreshOfferFromApi($inpostOfferId);
    }

    /**
     * Command failed: the offer was not created. Clear the failed association and either
     * re-submit a fresh create (within the limit) or flag for manual intervention.
     *
     * @param Offer $offer
     * @param array<string,int> $counters
     */
    private function handleFailure(Offer $offer, array &$counters): void
    {
        $failedOfferId = $offer->getInpostOfferId();
        $failedCommandId = $offer->getInpostCommandId();
        $retry = $offer->getCommandRetryCount() + 1;
        $maxRetries = $this->config->getCreateCommandMaxRetries();

        // Discard the failed InPost association so the next send goes through the create path.
        $offer->setInpostOfferId(null);
        $offer->setInpostCommandId(null);
        $offer->setCommandStatus(CommandStatus::FAILURE);
        $offer->setCommandRetryCount($retry);

        if ($retry > $maxRetries) {
            // Give up automatic retries; surface a dedicated error state for manual handling.
            $offer->setData('status', OfferStatus::STATUS_ERROR_NOT_CREATED);
            $this->offerResource->save($offer);

            $counters['exhausted']++;
            $this->logger->error('[InPost-Cron] Create command failed and retry limit exhausted', [
                'offer_id' => $offer->getId(),
                'failed_inpost_offer_id' => $failedOfferId,
                'failed_command_id' => $failedCommandId,
                'retry_count' => $retry,
                'max_retries' => $maxRetries
            ]);
            return;
        }

        $this->offerResource->save($offer);

        $this->logger->warning('[InPost-Cron] Create command failed, re-submitting offer', [
            'offer_id' => $offer->getId(),
            'failed_inpost_offer_id' => $failedOfferId,
            'failed_command_id' => $failedCommandId,
            'retry_count' => $retry,
            'max_retries' => $maxRetries
        ]);

        // Fresh create: empty inpost_offer_id forces the create branch, which sets a new
        // command_id and command_status = PENDING. command_retry_count is preserved.
        $result = $this->sendOfferService->sendOffer($offer);

        if ($result['success'] ?? false) {
            $counters['retried']++;
        } else {
            $counters['errors']++;
            $this->logger->error('[InPost-Cron] Re-submit after command failure did not succeed', [
                'offer_id' => $offer->getId(),
                'error' => $result['error'] ?? ($result['message'] ?? 'Unknown error')
            ]);
        }
    }
}
