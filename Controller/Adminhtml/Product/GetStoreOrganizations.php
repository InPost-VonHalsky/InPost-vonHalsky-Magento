<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;
use Psr\Log\LoggerInterface;

class GetStoreOrganizations extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    /**
     * Cache for organization IDs per store (avoids repeated config lookups)
     */
    private array $orgCache = [];

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrganizationService $organizationService,
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - get available store-organization combinations for a product
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('product_id');

            if ($productId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product ID is required'
                ]);
            }

            // Load product
            $product = $this->productRepository->getById($productId);

            if (!$product->getId()) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product not found'
                ]);
            }

            $options = [];
            $stores = $this->storeManager->getStores(); // Get only store views, not admin store

            foreach ($stores as $store) {
                $storeId = (int) $store->getId();

                // Check if product is enabled in this store
                $product->setStoreId($storeId);
                $status = (int) $product->getStatus();

                // Status 1 = enabled
                if ($status !== 1) {
                    continue;
                }

                // Get organization_id configured for this store (with caching)
                $organizationId = $this->getCachedOrganizationId($storeId);

                // Skip stores without organization configured or explicitly disabled
                if (!$organizationId || $organizationId === 'disabled') {
                    $this->logger->info('Store has no organization configured or is disabled', [
                        'store_id' => $storeId,
                        'store_name' => $store->getName(),
                        'status' => $organizationId === 'disabled' ? 'disabled' : 'not configured'
                    ]);
                    continue;
                }

                // Format: "store_id|organization_id"
                $value = sprintf('%d|%s', $storeId, $organizationId);

                // Fetch organization name from database/cache (with error handling)
                $orgName = null;
                try {
                    $orgData = $this->organizationService->getOrganization($organizationId);
                    $orgName = $orgData['name'] ?? null;
                } catch (\Exception $e) {
                    $this->logger->debug('Could not fetch organization name', [
                        'organization_id' => $organizationId,
                        'error' => $e->getMessage()
                    ]);
                }

                // Format label based on whether we have org name
                if ($orgName) {
                    $label = sprintf('%s (%s: %s)', $store->getName(), $orgName, $organizationId);
                } else {
                    $label = sprintf('%s (%s)', $store->getName(), $organizationId);
                }

                $options[] = [
                    'value' => $value,
                    'label' => $label,
                    'store_id' => $storeId,
                    'organization_id' => $organizationId,
                    'organization_name' => $orgName,
                    'store_name' => $store->getName()
                ];
            }

            // If no valid store-organization combinations found
            if ($options === []) {
                // Build diagnostic information for each store
                $diagnostics = [];
                foreach ($stores as $store) {
                    $storeId = (int) $store->getId();

                    // Check product status in this store
                    $product->setStoreId($storeId);
                    $status = (int) $product->getStatus();
                    $isEnabled = $status === 1;

                    // Check organization configuration
                    $orgId = $this->getCachedOrganizationId($storeId);
                    $hasOrg = $orgId !== null && $orgId !== '' && $orgId !== '0' && $orgId !== 'disabled';

                    // Get organization name if configured (with error handling)
                    $orgDisplay = 'NOT configured';
                    if ($orgId === 'disabled') {
                        $orgDisplay = 'DISABLED (VonHalsky disabled for this store view)';
                    } elseif ($hasOrg) {
                        try {
                            $orgData = $this->organizationService->getOrganization($orgId);
                            $orgName = $orgData['name'] ?? null;
                            $orgDisplay = $orgName ? sprintf('configured (%s: %s)', $orgName, $orgId) : sprintf('configured (%s)', $orgId);
                        } catch (\Exception) {
                            $orgDisplay = sprintf('configured (%s)', $orgId);
                        }
                    }

                    $diagnostics[] = sprintf(
                        '%s: Product %s, Organization %s',
                        $store->getName(),
                        $isEnabled ? 'enabled' : 'disabled',
                        $orgDisplay
                    );
                }

                $message = 'No valid store-organization combinations found. ';
                $message .= 'The product must be enabled in a store AND that store must have an organization configured.';

                if ($diagnostics !== []) {
                    $message .= "\n\nStore Status:\n" . implode("\n", $diagnostics);
                }

                return $result->setData([
                    'success' => false,
                    'message' => $message,
                    'diagnostics' => $diagnostics,
                    'options' => []
                ]);
            }

            return $result->setData([
                'success' => true,
                'options' => $options
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching store-organization combinations', [
                'product_id' => $productId ?? null,
                'exception' => $e->getMessage()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching store-organization combinations'
            ]);
        }
    }

    /**
     * Get organization ID for a store with caching
     *
     * @param int $storeId
     * @return string|null
     */
    private function getCachedOrganizationId(int $storeId): ?string
    {
        if (!isset($this->orgCache[$storeId])) {
            $this->orgCache[$storeId] = $this->configHelper->getOrganizationId($storeId);
        }
        return $this->orgCache[$storeId];
    }
}
