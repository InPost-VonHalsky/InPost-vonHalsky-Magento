<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory as CategoryAttributeCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory as CategoryLinkCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

/**
 * Validates whether a Magento product can have a draft InPost offer created.
 *
 * Returns a structured result distinguishing:
 * - BLOCKED: product cannot be listed (e.g. no category mapping)
 * - WARNING: product can be listed as draft but has issues (missing images, unmapped attributes)
 * - READY:   product passes all checks
 */
class ProductPreValidationService
{
    public const STATUS_READY   = 'ready';
    public const STATUS_WARNING = 'warning';
    public const STATUS_BLOCKED = 'blocked';

    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CategoryLinkCollectionFactory $categoryLinkCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly CategoryAttributeCollectionFactory $categoryAttributeCollectionFactory,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {}

    /**
     * Validate product readiness for creating an InPost offer.
     *
     * @param int $productId
     * @return array{
     *   status: string,
     *   warnings: string[],
     *   blocking_reason: string|null,
     *   has_images: bool,
     *   inpost_category_ids: string[]
     * }
     */
    public function validate(int $productId): array
    {
        $result = [
            'status' => self::STATUS_READY,
            'warnings' => [],
            'blocking_reason' => null,
            'has_images' => false,
            'inpost_category_ids' => [],
        ];

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            $result['status'] = self::STATUS_BLOCKED;
            $result['blocking_reason'] = (string) __('Product not found.');
            return $result;
        }

        // 1. Category mapping check (BLOCKING)
        $inpostCategoryIds = $this->getMappedInpostCategoryIds($product);
        if ($inpostCategoryIds === []) {
            $result['status'] = self::STATUS_BLOCKED;
            $result['blocking_reason'] = (string) __('Product has no mapped InPost category. Configure category mappings first.');
            return $result;
        }
        $result['inpost_category_ids'] = $inpostCategoryIds;

        // 2. Images check (WARNING)
        $hasImages = $this->productHasImages($product);
        $result['has_images'] = $hasImages;
        if (!$hasImages) {
            $result['warnings'][] = (string) __('Product has no images. Images are required to publish on VonHalsky.');
        }

        // 3a. Product identification check (WARNING) — EAN or Brand+MPN required before sending
        $idWarning = $this->checkProductIdentification($product);
        if ($idWarning !== null) {
            $result['warnings'][] = $idWarning;
        }

        // 4. Required attributes mapping check (WARNING)
        $missingAttributes = $this->getMissingRequiredAttributes($inpostCategoryIds);
        if ($missingAttributes !== []) {
            $result['warnings'][] = (string) __(
                'Some required InPost attributes have no configured Magento mapping: %1.',
                implode(', ', $missingAttributes)
            );
        }

        if ($result['warnings'] !== []) {
            $result['status'] = self::STATUS_WARNING;
        }

        return $result;
    }

    /**
     * Returns InPost category UUIDs mapped from the product's Magento categories.
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return string[]
     */
    private function getMappedInpostCategoryIds(\Magento\Catalog\Api\Data\ProductInterface $product): array
    {
        $inpostCategoryIds = [];

        foreach ((array) $product->getCategoryIds() as $magentoCategoryId) {
            $linkCollection = $this->categoryLinkCollectionFactory->create();
            $linkCollection->addFieldToFilter('magento_category_id', $magentoCategoryId);

            if ($linkCollection->getSize() === 0) {
                continue;
            }

            $mappingId = $linkCollection->getFirstItem()->getMappingId();
            $mappingCollection = $this->categoryMappingCollectionFactory->create();
            $mappingCollection->addFieldToFilter('entity_id', $mappingId);

            if ($mappingCollection->getSize() === 0) {
                continue;
            }

            $inpostCategoryId = $mappingCollection->getFirstItem()->getInpostCategoryId();
            if ($inpostCategoryId) {
                $inpostCategoryIds[] = (string) $inpostCategoryId;
            }
        }

        return array_values(array_unique($inpostCategoryIds));
    }

    /**
     * Check if the product has at least one image (main or gallery).
     */
    private function productHasImages(\Magento\Catalog\Api\Data\ProductInterface $product): bool
    {
        $galleryEntries = $product->getMediaGalleryEntries();
        if ($galleryEntries && count($galleryEntries) > 0) {
            return true;
        }

        $image = $product->getData('image');
        return $image !== null && $image !== '' && $image !== 'no_selection';
    }

    /**
     * Returns a warning message when the product has neither a valid EAN nor
     * both Brand and Manufacturer Product Number in the configured attribute mappings.
     * Returns null when at least one identification path is available.
     */
    private function checkProductIdentification(
        \Magento\Catalog\Api\Data\ProductInterface $product
    ): ?string {
        $eanAttr = $this->config->getAttributeMappingEan();
        if ($eanAttr !== '') {
            $val = $eanAttr === 'sku'
                ? $product->getSku()
                : (string) ($product->getData($eanAttr) ?? '');
            if ($val !== '' && is_numeric($val) && ctype_digit($val)) {
                return null;
            }
        }

        $brandAttr = $this->config->getAttributeMappingBrand();
        $mpnAttr   = $this->config->getAttributeMappingManufacturerProductNumber();
        if ($brandAttr !== '' && $mpnAttr !== '') {
            $brand = (string) ($product->getData($brandAttr) ?? '');
            $mpn   = (string) ($product->getData($mpnAttr) ?? '');
            if ($brand !== '' && $mpn !== '') {
                return null;
            }
        }

        return (string) __(
            'Product has no EAN or Brand + Manufacturer Product Number — fill in after draft creation, before sending.'
        );
    }

    /**
     * Check required InPost attributes for given category IDs.
     * Returns names of required attributes defined for the mapped categories.
     *
     * This is advisory: we warn that the category has required attributes the user
     * will need to fill in after draft creation.
     *
     * @param string[] $inpostCategoryIds
     * @return string[]
     */
    private function getMissingRequiredAttributes(array $inpostCategoryIds): array
    {
        if ($inpostCategoryIds === []) {
            return [];
        }

        try {
            $catAttrCollection = $this->categoryAttributeCollectionFactory->create();
            $catAttrCollection->addFieldToFilter('category_id', ['in' => $inpostCategoryIds]);
            $catAttrCollection->joinAttributeData();
            $catAttrCollection->getSelect()->where('attr.required = ?', 1);

            $requiredNames = [];
            foreach ($catAttrCollection as $item) {
                $requiredNames[] = $item->getData('name') ?? (string) $item->getData('inpost_attribute_id');
            }

            return array_values(array_unique($requiredNames));
        } catch (\Exception $e) {
            $this->logger->debug('[ProductPreValidationService] Could not check required attributes', [
                'category_ids' => $inpostCategoryIds,
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }
}
