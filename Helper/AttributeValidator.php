<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Helper;

use Magento\Eav\Api\AttributeRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Psr\Log\LoggerInterface;

class AttributeValidator
{
    private ?array $attributeCache = null;
    private ?string $bestEanAttribute = null;

    public function __construct(
        private readonly AttributeRepositoryInterface $attributeRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Check if product attribute exists
     *
     * @param string $attributeCode
     * @return bool
     */
    public function attributeExists(string $attributeCode): bool
    {
        if ($this->attributeCache === null) {
            $this->loadAttributeCache();
        }

        return isset($this->attributeCache[$attributeCode]);
    }

    /**
     * Get best EAN attribute with fallback logic
     * Checks for ean, ean13, gtin, barcode in order, fallback to sku
     *
     * @return string
     */
    public function getBestEanAttribute(): string
    {
        if ($this->bestEanAttribute === null) {
            $this->determineBestEanAttribute();
        }

        return $this->bestEanAttribute;
    }

    /**
     * Load all catalog product attributes into cache
     *
     * @return void
     */
    private function loadAttributeCache(): void
    {
        try {
            $this->searchCriteriaBuilder->setPageSize(1000); // Get all attributes
            $attributes = $this->attributeRepository->getList('catalog_product', $this->searchCriteriaBuilder->create());
            $this->attributeCache = [];

            foreach ($attributes->getItems() as $attribute) {
                $this->attributeCache[$attribute->getAttributeCode()] = true;
            }

            $this->logger->info('Loaded product attributes cache', [
                'count' => count($this->attributeCache)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error loading attribute cache', [
                'error' => $e->getMessage()
            ]);
            $this->attributeCache = [];
        }
    }

    /**
     * Determine the best EAN attribute based on availability
     *
     * @return void
     */
    private function determineBestEanAttribute(): void
    {
        // Priority order for EAN attributes
        $eanAttributes = ['ean', 'ean13', 'gtin', 'barcode'];

        foreach ($eanAttributes as $attributeCode) {
            if ($this->attributeExists($attributeCode)) {
                $this->bestEanAttribute = $attributeCode;
                $this->logger->info('Found EAN attribute', [
                    'attribute_code' => $attributeCode
                ]);
                return;
            }
        }

        // No automatic SKU fallback - return empty string
        // Admin must manually configure EAN attribute mapping if needed
        $this->bestEanAttribute = '';
        $this->logger->info('No EAN attribute found - manual configuration required');
    }

    /**
     * Get attribute frontend label
     *
     * @param string $attributeCode
     * @return string
     */
    public function getAttributeLabel(string $attributeCode): string
    {
        try {
            $attribute = $this->attributeRepository->get('catalog_product', $attributeCode);
            return $attribute->getFrontendLabel() ?: $attributeCode;
        } catch (\Exception $e) {
            $this->logger->warning('Could not load attribute label', [
                'attribute_code' => $attributeCode,
                'error' => $e->getMessage()
            ]);
            return $attributeCode;
        }
    }
}
