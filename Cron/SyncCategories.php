<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Service\Sync\CategorySyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncCategories
{
    public function __construct(
        private readonly CategorySyncService $categorySyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        if (!$this->config->isSyncCategoriesEnabled()) {
            $this->logger->info('[InPost-Cron] Sync Categories is disabled, skipping execution');
            return;
        }

        $this->logger->info('[InPost-Cron] Starting InPost categories sync cron job');

        try {
            $language = $this->config->getDefaultLanguage();
            $this->syncCategoriesForLanguage($language);

            $this->logger->info('[InPost-Cron] InPost categories sync cron job completed successfully');
        } catch (\Exception $e) {
            $this->logger->error('[InPost-Cron] InPost categories sync cron job failed: ' . $e->getMessage());
            throw $e;
        }
    }

    private function syncCategoriesForLanguage(string $language): void
    {
        try {
            $this->logger->info(sprintf('[InPost-Cron] Processing categories for language %s', $language));
            
            $result = $this->categorySyncService->syncCategoriesForLanguage($language);

            if ($result['errors'] > 0) {
                $this->logger->warning(sprintf('[InPost-Cron] Category sync for language %s completed with errors. Saved: %d, Errors: %d', $language, $result['saved'], $result['errors']));
            } else {
                $this->logger->info(sprintf('[InPost-Cron] Category sync for language %s completed successfully. Saved: %d', $language, $result['saved']));
            }
        } catch (\Exception $e) {
            $this->logger->error(sprintf('[InPost-Cron] Failed to sync categories for language %s: %s', $language, $e->getMessage()));
            throw $e;
        }
    }
}
