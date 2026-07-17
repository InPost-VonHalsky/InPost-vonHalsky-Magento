<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Service\Sync\OrderSyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncOrders
{
    public function __construct(
        private readonly OrderSyncService $orderSyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->config->isSyncOrdersEnabled()) {
            $this->logger->info('[InPost-Cron] Sync Orders is disabled, skipping execution');
            return;
        }

        $limit = min(30, max(1, $this->config->getSyncOrdersLimit()));
        $this->logger->info(sprintf('[InPost-Cron] Starting InPost orders sync cron job with limit: %d', $limit));

        try {
            $language = $this->config->getDefaultLanguage();
            $this->logger->info(sprintf("[InPost-Cron] Starting orders sync for language: %s with limit: %d", $language, $limit));

            // Sync orders with pagination - get all orders in batches
            $result = $this->orderSyncService->syncAllOrdersForLanguage(
                $language,
                null, // Get all statuses
                $limit,   // Batch size from configuration
                false // Not dry run
            );

            $this->logger->info(sprintf(
                '[InPost-Cron] Orders sync for language %s completed. New: %d, Updated: %d, Errors: %d',
                $language,
                $result['saved'],
                $result['updated'] ?? 0,
                $result['errors']
            ));

            // Log any specific error details
            foreach ($result['error_details'] as $error) {
                $this->logger->error('[InPost-Cron] ' . $error);
            }

            $this->logger->info('[InPost-Cron] InPost orders sync cron job completed successfully');
        } catch (\Exception $e) {
            $this->logger->error('[InPost-Cron] InPost orders sync cron job failed: ' . $e->getMessage());
            throw $e;
        }
    }
}
