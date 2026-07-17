<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Service\Offer\SendOfferService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncUpdatedOffers
{
    public function __construct(
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly SendOfferService $sendOfferService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    )
    {
    }

    /**
     * Execute cron job to sync offers with require_api_sync = 1
     */
    public function execute(): void
    {
        if (!$this->config->isSyncUpdatedOffersEnabled()) {
            $this->logger->info('[InPost-Cron] Sync Updated Offers is disabled, skipping execution');
            return;
        }

        $this->logger->info('[InPost-Cron] Starting cron job: SyncUpdatedOffers');

        try {
            // Get all offers with require_api_sync = 1 AND is_draft = 0
            $offerCollection = $this->offerCollectionFactory->create();
            $offerCollection->addFieldToFilter('require_api_sync', 1)
                ->addFieldToFilter('is_draft', 0); // Only sync non-draft offers

            $this->logger->info('[InPost-Cron] Query filters applied', [
                'require_api_sync' => 1,
                'is_draft' => 0
            ]);

            $totalOffers = $offerCollection->getSize();

            if ($totalOffers === 0) {
                $this->logger->info('[InPost-Cron] No offers requiring API sync found');
                return;
            }

            $this->logger->info('[InPost-Cron] Found offers to sync', [
                'total_offers' => $totalOffers
            ]);

            $successCount = 0;
            $errorCount = 0;
            $processedOffers = [];

            foreach ($offerCollection as $offer) {
                try {
                    $this->logger->info('[InPost-Cron] Processing offer', [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId() ?: 'NEW',
                        'product_id' => $offer->getProductId()
                    ]);

                    $result = $this->sendOfferService->sendOffer($offer);

                    if ($result['success']) {
                        $successCount++;
                        $processedOffers[] = [
                            'offer_id' => $offer->getId(),
                            'inpost_offer_id' => $result['inpost_offer_id'] ?? $offer->getInpostOfferId(),
                            'status' => 'success'
                        ];

                        $this->logger->info('[InPost-Cron] Successfully synced offer', [
                            'offer_id' => $offer->getId(),
                            'inpost_offer_id' => $result['inpost_offer_id'] ?? $offer->getInpostOfferId(),
                            'message' => $result['message']
                        ]);
                    } else {
                        $errorCount++;
                        $processedOffers[] = [
                            'offer_id' => $offer->getId(),
                            'inpost_offer_id' => $offer->getInpostOfferId(),
                            'status' => 'error',
                            'error' => $result['error'] ?? 'Unknown error'
                        ];

                        $this->logger->error('[InPost-Cron] Failed to sync offer', [
                            'offer_id' => $offer->getId(),
                            'inpost_offer_id' => $offer->getInpostOfferId(),
                            'error' => $result['error'] ?? 'Unknown error',
                            'message' => $result['message']
                        ]);
                    }

                } catch (\Exception $e) {
                    $errorCount++;
                    $processedOffers[] = [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId(),
                        'status' => 'exception',
                        'error' => $e->getMessage()
                    ];

                    $this->logger->error('[InPost-Cron] Exception while processing offer', [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId(),
                        'exception' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }

            $this->logger->info('[InPost-Cron] Completed cron job: SyncUpdatedOffers', [
                'total_processed' => count($processedOffers),
                'success_count' => $successCount,
                'error_count' => $errorCount,
                'processed_offers' => $processedOffers
            ]);

        } catch (\Exception $e) {
            $this->logger->error('[InPost-Cron] Fatal error in SyncUpdatedOffers cron job', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }
}
