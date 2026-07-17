<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\System\Config;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\App\CacheInterface;
use Psr\Log\LoggerInterface;
use Inpost\VonHalsky\Model\Config\Source\Organizations;
use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;

class RefreshOrganizations extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::config';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        private readonly Organizations $organizationsSource,
        private readonly OrganizationService $organizationService
    ) {
        parent::__construct($context);
    }

    /**
     * Refresh organizations list
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        
        try {
            // Clear any existing cache for organizations and related caches
            $this->organizationService->clearCache(null, true);
            
            // Try to fetch fresh organizations list
            $organizations = $this->organizationsSource->toOptionArray();
            
            $organizationCount = 0;
            $hasConnectMessage = false;
            
            foreach ($organizations as $org) {
                if ($org['label'] === 'Connect to InPost first' ||
                    $org['label'] === __('Connect to InPost first')) {
                    $hasConnectMessage = true;
                    break;
                }
                if (!empty($org['value'])) {
                    $organizationCount++;
                }
            }
            
            if ($hasConnectMessage) {
                $result->setData([
                    'success' => false,
                    'message' => __('Please connect to InPost first to load organizations.')
                ]);
            } elseif ($organizationCount === 0) {
                $result->setData([
                    'success' => false,
                    'message' => __('No organizations found. Please check your InPost connection.')
                ]);
            } else {
                $result->setData([
                    'success' => true,
                    'message' => __('Successfully refreshed %1 organization(s).', $organizationCount),
                    'organizations' => $this->formatOrganizations($organizations)
                ]);

                $this->logger->info('InPost organizations list refreshed successfully', [
                    'count' => $organizationCount
                ]);
            }
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to refresh InPost organizations', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            $result->setData([
                'success' => false,
                'message' => __('Failed to refresh organizations: %1', $e->getMessage())
            ]);
        }
        
        return $result;
    }

    /**
     * Format organizations for dropdown
     *
     * @param array $organizations
     * @return array
     */
    private function formatOrganizations(array $organizations): array
    {
        $formatted = [];

        foreach ($organizations as $org) {
            // Skip empty values and "Connect to InPost first" message
            if (empty($org['value']) ||
                $org['label'] === 'Connect to InPost first' ||
                $org['label'] === __('Connect to InPost first')) {
                continue;
            }

            $formatted[] = [
                'id' => $org['value'],
                'name' => $org['label']
            ];
        }

        return $formatted;
    }
}
