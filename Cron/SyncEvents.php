<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Service\Sync\EventSyncService;
use Inpost\VonHalsky\Service\Offer\OfferUpdateService;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncEvents
{
    public function __construct(
        private readonly EventSyncService $eventSyncService,
        private readonly OfferUpdateService $offerUpdateService,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->config->isSyncEventsEnabled()) {
            $this->logger->info('[InPost-Cron] Sync Events is disabled, skipping execution');
            return;
        }

        $this->logger->info('[InPost-Cron] Starting InPost events sync cron job');

        try {
            $language = $this->config->getDefaultLanguage();
            $this->logger->info(sprintf("[InPost-Cron] Starting events sync for language: %s", $language));

            $result = $this->eventSyncService->syncEventsForLanguage(
                $language,
                'both',
                null,
                null,
                false
            );

            $this->logger->info(sprintf(
                '[InPost-Cron] Events sync for language %s completed. Offer events: %d, Order events: %d, Errors: %d',
                $language,
                $result['offer_events'],
                $result['order_events'],
                $result['errors']
            ));

            // TODO: Fallback mechanism: Refresh all offers individually to ensure fresh statuses and validation errors
            // when Events API fails or returns empty results. InPost Events API may have retention policy that causes
            // historical events to be unavailable, so we need to fetch current state directly for each offer.
            $this->logger->info('[InPost-Cron] Starting individual offer refresh as fallback');

            try {
                $offerCollection = $this->offerCollectionFactory->create();
                $offerCollection->addFieldToFilter('inpost_offer_id', ['notnull' => true]);
                $offerCollection->addFieldToFilter('inpost_offer_id', ['neq' => '']);
                $offerCollection->addFieldToFilter('is_draft', ['eq' => 0]);

                $totalOffers = $offerCollection->getSize();
                $this->logger->info(sprintf('[InPost-Cron] Found %d offers to refresh', $totalOffers));

                $refreshed = 0;
                $errors = 0;

                foreach ($offerCollection as $offer) {
                    try {
                        $inpostOfferId = $offer->getInpostOfferId();
                        $this->logger->info(sprintf('[InPost-Cron] Refreshing offer: %s', $inpostOfferId));

                        $updatedOffer = $this->offerUpdateService->refreshOfferFromApi($inpostOfferId, $language);

                        if ($updatedOffer) {
                            $refreshed++;
                            $this->logger->info(sprintf(
                                '[InPost-Cron] Offer %s refreshed successfully. Status: %s',
                                $inpostOfferId,
                                $updatedOffer->getStatus()
                            ));
                        } else {
                            $errors++;
                            $this->logger->warning(sprintf(
                                '[InPost-Cron] Offer %s not found in API response',
                                $inpostOfferId
                            ));
                        }
                    } catch (\Exception $e) {
                        $errors++;
                        $this->logger->error(sprintf(
                            '[InPost-Cron] Failed to refresh offer %s: %s',
                            $offer->getInpostOfferId(),
                            $e->getMessage()
                        ));
                    }
                }

                $this->logger->info(sprintf(
                    '[InPost-Cron] Individual offer refresh completed. Refreshed: %d, Errors: %d, Total: %d',
                    $refreshed,
                    $errors,
                    $totalOffers
                ));
            } catch (\Exception $e) {
                $this->logger->error(sprintf(
                    '[InPost-Cron] Individual offer refresh failed: %s',
                    $e->getMessage()
                ));
                // Don't throw - this is a fallback mechanism, main event sync already completed
            }

            $this->logger->info('[InPost-Cron] InPost events sync cron job completed successfully');
        } catch (\Exception $e) {
            $this->logger->error('[InPost-Cron] InPost events sync cron job failed: ' . $e->getMessage());
            throw $e;
        }
    }
}
