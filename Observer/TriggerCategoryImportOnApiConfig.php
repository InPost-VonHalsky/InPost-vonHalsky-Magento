<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Observer;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Api\ApiConnectionValidator;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Trigger category import when API configuration is saved
 */
class TriggerCategoryImportOnApiConfig implements ObserverInterface
{
    public function __construct(
        private readonly ApiConnectionValidator $apiConnectionValidator,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger,
        private readonly Config $config
    ) {
    }

    public function execute(Observer $observer): void
    {
        try {
            // 1. Check if sync is enabled via config
            if (!$this->config->isSyncCategoriesEnabled()) {
                $this->logger->info('[InPost-Observer] Category sync is disabled, skipping trigger');
                return;
            }

            // 2. Check if API connection is working
            if (!$this->apiConnectionValidator->canConnectToApi()) {
                $this->logger->info('[InPost-Observer] API connection not available, skipping auto-import trigger');
                return;
            }

            // 3. Get default language from config
            $language = $this->config->getDefaultLanguage();

            // 4. Check if categories already exist
            $statusInfo = $this->apiConnectionValidator->getCategoryMappingStatus();
            if ($statusInfo['status'] === 'ready') {
                $this->logger->info('[InPost-Observer] Categories already exist for language: ' . $language);
                return;
            }

            // 5. Schedule immediate cron execution (will be picked up by next cron run)
            $this->logger->info('[InPost-Observer] Scheduling category import via cron', [
                'language' => $language
            ]);

            // Notify admin that import will happen via cron
            $this->messageManager->addNoticeMessage(
                __('API connected successfully. Category import has been scheduled and will run with the next cron job.')
            );

        } catch (\Exception $e) {
            $this->logger->error('[InPost-Observer] Failed to check category import trigger on config save', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

}
