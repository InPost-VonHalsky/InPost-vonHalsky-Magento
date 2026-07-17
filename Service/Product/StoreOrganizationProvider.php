<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Product;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Provides available store/organization pairs for one or more products.
 *
 * A pair is valid when the product is enabled in a store AND that store has
 * an InPost organization UUID configured (not null, not 'disabled').
 */
class StoreOrganizationProvider
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly OrganizationService $organizationService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Returns valid store/org pairs for a single product.
     *
     * @param int $productId
     * @return array<int, array{value: string, label: string, store_id: int, organization_id: string, organization_name: string|null, store_name: string}>
     */
    public function getForProduct(int $productId): array
    {
        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return [];
        }

        $options = [];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();

            $product->setStoreId($storeId);
            if ((int) $product->getStatus() !== 1) {
                continue;
            }

            $organizationId = $this->config->getOrganizationId($storeId);
            if (!$organizationId || $organizationId === 'disabled') {
                continue;
            }

            $orgName = $this->fetchOrganizationName($organizationId);
            $options[] = $this->buildOption($storeId, $store->getName(), $organizationId, $orgName);
        }

        return $options;
    }

    /**
     * Returns the intersection of valid store/org pairs across multiple products.
     * Only pairs present for ALL given products are returned.
     *
     * @param int[] $productIds
     * @return array<int, array{value: string, label: string, store_id: int, organization_id: string, organization_name: string|null, store_name: string}>
     */
    public function getCommonForProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $sets = [];
        foreach ($productIds as $productId) {
            $pairs = $this->getForProduct((int) $productId);
            // Index by 'value' key for intersection
            $sets[] = array_column($pairs, null, 'value');
        }

        $common = $sets[0];
        for ($i = 1, $count = count($sets); $i < $count; $i++) {
            $common = array_intersect_key($common, $sets[$i]);
        }

        return array_values($common);
    }

    private function fetchOrganizationName(string $organizationId): ?string
    {
        try {
            $orgData = $this->organizationService->getOrganization($organizationId);
            return $orgData['name'] ?? null;
        } catch (\Exception $e) {
            $this->logger->debug('[StoreOrganizationProvider] Could not fetch org name', [
                'organization_id' => $organizationId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function buildOption(int $storeId, string $storeName, string $organizationId, ?string $orgName): array
    {
        $value = sprintf('%d|%s', $storeId, $organizationId);
        $label = $orgName
            ? sprintf('%s (%s: %s)', $storeName, $orgName, $organizationId)
            : sprintf('%s (%s)', $storeName, $organizationId);

        return [
            'value' => $value,
            'label' => $label,
            'store_id' => $storeId,
            'organization_id' => $organizationId,
            'organization_name' => $orgName,
            'store_name' => $storeName,
        ];
    }
}
