<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Backend\Model\UrlInterface;
use Magento\Eav\Api\AttributeRepositoryInterface;
use Magento\Eav\Model\Entity\AttributeFactory;
use Magento\Store\Model\StoreManagerInterface;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory as CategoryLinkCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory as CategoryAttributeCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary\CollectionFactory as DictionaryCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\Attribute\CollectionFactory as AttributeCollectionFactory;
use Psr\Log\LoggerInterface;

class ProductDataService
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockStateInterface $stockState,
        private readonly UrlInterface $backendUrl,
        private readonly AttributeRepositoryInterface $attributeRepository,
        private readonly AttributeFactory $attributeFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly CategoryLinkCollectionFactory $categoryLinkCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly CategoryAttributeCollectionFactory $categoryAttributeCollectionFactory,
        private readonly DictionaryCollectionFactory $dictionaryCollectionFactory,
        private readonly AttributeCollectionFactory $attributeCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Get comprehensive product data for InPost offer
     *
     * @param int $productId
     * @return array|null Returns null if product not found
     */
    public function getProductData(int $productId): ?array
    {
        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            $this->logger->warning('Product not found', ['product_id' => $productId]);
            return null;
        }

        $images = $this->getProductImages($product);

        return [
            'id' => $product->getId(),
            'name' => $product->getName() ?: '',
            'sku' => $product->getSku() ?: '',
            'edit_url' => $this->backendUrl->getUrl('catalog/product/edit', ['id' => $product->getId()]),

            // Product details
            'description' => $product->getDescription() ?: '',
            'short_description' => $product->getShortDescription() ?: '',
            'brand' => $this->getAttributeValue($product, 'brand'),
            'model' => $this->getAttributeValue($product, 'model'),
            'ean' => $this->getAttributeValue($product, 'ean'),

            // Stock data
            'stock' => [
                'quantity' => (int) $this->stockState->getStockQty($product->getId()),
                'unit' => 'PIECE',
                'is_in_stock' => $this->stockState->getStockQty($product->getId()) > 0
            ],

            // Price data
            'price' => [
                'amount' => (float) $product->getPrice(),
                'currency' => 'PLN',
                'formatted' => number_format((float) $product->getPrice(), 2, '.', '') . ' PLN'
            ],

            // Product images
            'images' => $images,

            // InPost categories
            'inpost_categories' => $this->getInpostCategories($product),

            // InPost attributes (mapped from Magento attributes)
            'inpost_attributes' => $this->getInpostAttributes($product)
        ];
    }

    /**
     * Get attribute value from product
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param string $attributeCode
     * @return string
     */
    private function getAttributeValue($product, string $attributeCode): string
    {
        $attribute = $product->getCustomAttribute($attributeCode);
        if ($attribute && $attribute->getValue()) {
            return (string) $attribute->getValue();
        }
        return '';
    }

    /**
     * Get attribute frontend value (label for select/multiselect)
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param string $attributeCode
     * @return string
     */
    private function getAttributeFrontendValue($product, string $attributeCode): string
    {
        try {
            $attribute = $this->attributeRepository->get('catalog_product', $attributeCode);
            $frontendInput = $attribute->getFrontendInput();

            // For select and multiselect, get the option label(s)
            if (in_array($frontendInput, ['select', 'multiselect'])) {
                $value = $product->getData($attributeCode);

                if ($value === null || $value === '') {
                    return '';
                }

                $options = $attribute->getOptions();
                $labels = [];
                $values = is_array($value) ? $value : explode(',', (string)$value);

                foreach ($values as $val) {
                    foreach ($options as $option) {
                        if ($option->getValue() == $val) {
                            $labels[] = $option->getLabel();
                            break;
                        }
                    }
                }

                return implode(', ', $labels);
            }

            // For other types, return the raw value
            $customAttr = $product->getCustomAttribute($attributeCode);
            return $customAttr ? (string)$customAttr->getValue() : '';

        } catch (\Exception $e) {
            $this->logger->warning('Could not get attribute frontend value', [
                'attribute_code' => $attributeCode,
                'error' => $e->getMessage()
            ]);

            // Fallback to raw value
            $customAttr = $product->getCustomAttribute($attributeCode);
            return $customAttr ? (string)$customAttr->getValue() : '';
        }
    }

    /**
     * Get Magento attribute frontend label
     *
     * @param string $attributeCode
     * @return string
     */
    private function getMagentoAttributeLabel(string $attributeCode): string
    {
        try {
            $attribute = $this->attributeRepository->get('catalog_product', $attributeCode);
            return $attribute->getFrontendLabel() ?: $attributeCode;
        } catch (\Exception $e) {
            $this->logger->warning('Could not load attribute label, using attribute code', [
                'attribute_code' => $attributeCode,
                'error' => $e->getMessage()
            ]);
            return $attributeCode;
        }
    }

    /**
     * Get InPost categories for product
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return array
     */
    private function getInpostCategories($product): array
    {
        $categories = [];
        $categoryIds = $product->getCategoryIds();

        if (empty($categoryIds)) {
             return $categories;
        }

        // Find category links for these Magento categories
        $linkCollection = $this->categoryLinkCollectionFactory->create();
        $linkCollection->addFieldToFilter('magento_category_id', ['in' => $categoryIds]);

        $mappingIds = [];
        foreach ($linkCollection as $link) {
            $mappingIds[] = $link->getMappingId();
        }

        if ($mappingIds === []) {
            return $categories;
        }

        // Get category mappings
        $mappingCollection = $this->categoryMappingCollectionFactory->create();
        $mappingCollection->addFieldToFilter('entity_id', ['in' => $mappingIds]);

        foreach ($mappingCollection as $mapping) {
            $categories[] = [
                'id' => $mapping->getInpostCategoryId(),
                'name' => $mapping->getName() ?: 'Unknown Category',
                'path' => $mapping->getPath() ?: ''
            ];
        }

        return $categories;
    }

    /**
     * Get InPost attributes for product (all attributes assigned to product's categories)
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return array
     */
    private function getInpostAttributes($product): array
    {
        $attributes = [];
        $categoryIds = $product->getCategoryIds();

        if (empty($categoryIds)) {
            return $attributes;
        }

        // Find category links for these Magento categories
        $linkCollection = $this->categoryLinkCollectionFactory->create();
        $linkCollection->addFieldToFilter('magento_category_id', ['in' => $categoryIds]);

        $mappingIds = [];
        foreach ($linkCollection as $link) {
            $mappingIds[] = $link->getMappingId();
        }

        if ($mappingIds === []) {
            return $attributes;
        }

        try {
            // Get ALL category-attribute mappings for these categories (including unmapped ones)
            $attributeCollection = $this->categoryAttributeCollectionFactory->create();
            $attributeCollection->addFieldToFilter('category_mapping_id', ['in' => $mappingIds]);
            $attributeCollection->joinAttributeData(); // Join with inpost_attribute table to get attribute details

            foreach ($attributeCollection as $catAttr) {
            $magentoAttributeCode = $catAttr->getMagentoAttributeCode();
            $isMapped = !empty($magentoAttributeCode);
            $attributeValue = $isMapped ? $product->getCustomAttribute($magentoAttributeCode) : null;

            // Get the product value (could be null for unmapped or no-value attributes)
            $productValue = '';
            $originalValue = '';
            $mappedValue = '';

            if ($attributeValue && $attributeValue->getValue() !== null) {
                $productValue = $attributeValue->getValue();

                // Get frontend label for select/multiselect attributes
                $originalValue = $this->getAttributeFrontendValue($product, $magentoAttributeCode);
                $values = is_array($productValue) ? $productValue : [$productValue];

                // Map Magento attribute values to InPost values if mapping exists
                if ($isMapped) {
                    $mappedValues = $this->mapAttributeValues(
                        $catAttr->getInpostAttributeId(),
                        $values,
                        $magentoAttributeCode
                    );
                    $mappedValue = implode(', ', $mappedValues);
                }
            }

            // Get Magento attribute label
            $magentoAttributeLabel = $isMapped ? $this->getMagentoAttributeLabel($magentoAttributeCode) : 'NOT MAPPED';

            // Create display string in the format: "INPOST_ATTRIBUTE_NAME (MAGENTO ATTRIBUTE LABEL): PRODUCT_VALUE (MAPPED_VALUE)"
            $inpostAttributeName = $catAttr->getData('name') ?: 'Unknown Attribute';
            $displayValue = $originalValue === '' || $originalValue === '0' ? '[No value]' : $originalValue;

            if ($isMapped && ($mappedValue !== '' && $mappedValue !== '0') && $mappedValue !== $originalValue) {
                // Format: "Kolor (Color): Black (49)"
                $displayString = sprintf(
                    '%s (%s): %s (%s)',
                    $inpostAttributeName,
                    $magentoAttributeLabel,
                    $displayValue,
                    $mappedValue
                );
            } elseif (!$isMapped) {
                // Format: "Wzór dominujący (NOT MAPPED)" - no value shown for unmapped attributes
                $displayString = sprintf(
                    '%s (%s)',
                    $inpostAttributeName,
                    $magentoAttributeLabel
                );
            } else {
                // Format: "Kolor (Color): Black" or "Kolor (Color): [No value]"
                $displayString = sprintf(
                    '%s (%s): %s',
                    $inpostAttributeName,
                    $magentoAttributeLabel,
                    $displayValue
                );
            }

            $attributes[] = [
                'inpost_attribute_id' => $catAttr->getInpostAttributeId(),
                'inpost_attribute_name' => $inpostAttributeName,
                'magento_attribute_code' => $magentoAttributeCode,
                'magento_attribute_label' => $magentoAttributeLabel,
                'is_mapped' => $isMapped,
                'product_value' => $originalValue,
                'mapped_value' => $mappedValue,
                'display_string' => $displayString,
                'type' => $catAttr->getData('type') ?: 'TEXT',
                'required' => (bool) $catAttr->getData('required')
            ];
            }
        } catch (\Exception $e) {
            $this->logger->error('Error loading InPost attributes', [
                'product_id' => $product->getId(),
                'category_ids' => $categoryIds,
                'mapping_ids' => $mappingIds,
                'error' => $e->getMessage()
            ]);
            return $attributes; // Return empty array on error
        }

        return $attributes;
    }

    /**
     * Map Magento attribute values to InPost values
     * Note: AttributeValueMapping is no longer used, returning original values
     *
     * @param int $inpostAttributeId
     * @param array $magentoValues
     * @param string $magentoAttributeCode
     * @return array
     */
    private function mapAttributeValues(int $inpostAttributeId, array $magentoValues, string $magentoAttributeCode): array
    {
        // AttributeValueMapping is no longer used, return original values
        return $magentoValues;
    }

    /**
     * Get all product images with URLs
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return array
     */
    private function getProductImages($product): array
    {
        try {
            $store = $this->storeManager->getStore();
            $mediaUrl = $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA);

            $images = [];
            $mainImage = null;

            // Get media gallery entries
            $mediaGalleryEntries = $product->getMediaGalleryEntries();

            if ($mediaGalleryEntries && count($mediaGalleryEntries) > 0) {
                foreach ($mediaGalleryEntries as $entry) {
                    if ($entry->isDisabled()) {
                        continue; // Skip disabled images
                    }

                    $file = $entry->getFile();
                    if ($file) {
                        $imageUrl = $mediaUrl . 'catalog/product' . $file;

                        $imageData = [
                            'url' => $imageUrl,
                            'file' => $file,
                            'position' => $entry->getPosition() ?? 0,
                            'label' => $entry->getLabel() ?: '',
                            'types' => $entry->getTypes() ?: []
                        ];

                        $images[] = $imageData;

                        // Check if this is the main/base image
                        if (in_array('image', $entry->getTypes() ?: []) || $entry->getPosition() === 1) {
                            $mainImage = $imageUrl;
                        }
                    }
                }
            }

            // If no media gallery entries, try to get the main image directly
            if (empty($images)) {
                $imageFile = $product->getImage();
                if ($imageFile && $imageFile !== 'no_selection') {
                    $imageUrl = $mediaUrl . 'catalog/product' . $imageFile;
                    $images[] = [
                        'url' => $imageUrl,
                        'file' => $imageFile,
                        'position' => 1,
                        'label' => 'Main Image',
                        'types' => ['image']
                    ];
                    $mainImage = $imageUrl;
                }
            }

            // If we still don't have a main image, use the first one
            if (!$mainImage && !empty($images)) {
                $mainImage = $images[0]['url'];
            }

            // Sort images by position
            usort($images, fn($a, $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));

            return [
                'main' => $mainImage,  // Main image URL for UI display
                'all' => $images       // All product images for API upload
            ];

        } catch (\Exception $e) {
            $this->logger->warning('Error retrieving product images', [
                'product_id' => $product->getId(),
                'error' => $e->getMessage()
            ]);

            return [
                'main' => null,
                'all' => []
            ];
        }
    }

    /**
     * Get InPost categories for product by product ID (public method for controllers)
     *
     * @param int $productId
     * @return array Array of categories with id, name, path, attribute_count
     */
    public function getInpostCategoriesForProduct(int $productId): array
    {
        try {
            $product = $this->productRepository->getById($productId);
            $categoryIds = $product->getCategoryIds();

            if (empty($categoryIds)) {
                return [];
            }

            // Find category links for these Magento categories
            $linkCollection = $this->categoryLinkCollectionFactory->create();
            $linkCollection->addFieldToFilter('magento_category_id', ['in' => $categoryIds]);

            $mappingIds = [];
            foreach ($linkCollection as $link) {
                $mappingIds[] = $link->getMappingId();
            }

            if ($mappingIds === []) {
                return [];
            }

            // Get category mappings
            $mappingCollection = $this->categoryMappingCollectionFactory->create();
            $mappingCollection->addFieldToFilter('entity_id', ['in' => $mappingIds]);

            $categories = [];
            foreach ($mappingCollection as $mapping) {
                // Count attributes for this category
                $attributeCount = $this->categoryAttributeCollectionFactory->create()
                    ->addFieldToFilter('category_mapping_id', $mapping->getId())
                    ->getSize();

                $categories[] = [
                    'category_id' => $mapping->getInpostCategoryId(),
                    'mapping_id' => $mapping->getId(),
                    'name' => $mapping->getName() ?: 'Unknown Category',
                    'path' => $mapping->getPath() ?: '',
                    'attribute_count' => $attributeCount
                ];
            }

            return $categories;

        } catch (\Exception $e) {
            $this->logger->error('Error loading InPost categories for product', [
                'product_id' => $productId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get attributes for a specific InPost category
     *
     * @param int $mappingId InPost category mapping ID
     * @param string $locale Language code (e.g., 'pl', 'en')
     * @return array Array of attributes with metadata
     */
    public function getAttributesForCategory(int $mappingId, string $locale = 'pl'): array
    {
        // Debug logging - Phase 1
        try {
            $attributeCollection = $this->categoryAttributeCollectionFactory->create();
            $attributeCollection->addFieldToFilter('category_mapping_id', $mappingId);
            $attributeCollection->joinAttributeData($locale); // Join with inpost_attribute table

            // Debug: Log collection count and SQL
            $collectionSize = $attributeCollection->getSize();

            // If no attributes found for requested locale and locale is not 'pl', try 'pl' as fallback
            if ($collectionSize === 0 && $locale !== 'pl') {
                
                $attributeCollection = $this->categoryAttributeCollectionFactory->create();
                $attributeCollection->addFieldToFilter('category_mapping_id', $mappingId);
                $attributeCollection->joinAttributeData('pl');
                
                $collectionSize = $attributeCollection->getSize();
            }

            $attributes = [];
            $attributeCount = 0;
            foreach ($attributeCollection as $catAttr) {
                $attributeCount++;
                // Use InPost UUID as the attribute_id (for UI keys and saved data)
                $attributeUuid = (string)$catAttr->getData('attribute_inpost_id');
                $attributeEntityId = (int)$catAttr->getData('attribute_entity_id');
                $attributeType = $catAttr->getData('type') ?: 'TEXT';
                $magentoAttributeCode = $catAttr->getMagentoAttributeCode();

                // Check if attribute has dictionary options (regardless of type)
                // This handles both DICTIONARY and TEXT_VALUE attributes with options
                $optionCount = $this->getDictionaryOptionCount($attributeEntityId, $locale);

                // Use filterable select if has options
                $isLargeDictionary = $optionCount > 0;

                // Debug logging for attributes with options
                if ($optionCount > 0) {
                }

                $attribute = [
                    'attribute_id' => $attributeUuid, // UUID for UI dataScope and storage keys
                    'inpost_attribute_entity_id' => $attributeEntityId, // Internal ID for lookups
                    'name' => $catAttr->getData('name') ?: 'Unknown Attribute',
                    'type' => $attributeType,
                    'required' => (bool) $catAttr->getData('required'),
                    'expected_value' => $catAttr->getData('expected_value'),
                    'description' => $catAttr->getData('description'),
                    'magento_attribute_code' => $magentoAttributeCode,
                    'is_large_dictionary' => $isLargeDictionary,
                    'option_count' => $optionCount
                ];
                
                // Debug logging - Phase 1
                if ($attributeType === 'DICTIONARY') {
                }
                
                $attributes[] = $attribute;
            }

            return $attributes;

        } catch (\Exception $e) {
            $this->logger->error('Error loading attributes for category', [
                'mapping_id' => $mappingId,
                'locale' => $locale,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Check if a dictionary attribute has many options (>100)
     *
     * @param int $attributeId
     * @param string $locale
     * @return bool
     */
    public function isDictionaryAttributeLarge(int $attributeId, string $locale = 'pl'): bool
    {
        return $this->getDictionaryOptionCount($attributeId, $locale) > 100;
    }

    /**
     * Get count of dictionary options for an attribute
     *
     * @param int $attributeId
     * @param string $locale
     * @return int
     */
    private function getDictionaryOptionCount(int $attributeId, string $locale): int
    {
        try {
            $collection = $this->dictionaryCollectionFactory->create();
            $collection->addFieldToFilter('attribute_entity_id', $attributeId);
            // No lang filter needed - attribute_entity_id already identifies language variant
            // (API returns all dictionary options with lang='pl' regardless of attribute language)
            $collection->addFieldToFilter('active', 1); // Only count active options
            return $collection->getSize();
        } catch (\Exception $e) {
            $this->logger->warning('Error counting dictionary options', [
                'attribute_id' => $attributeId,
                'locale' => $locale,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }


    /**
     * Transform Magento attribute value to InPost format based on attribute type
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param string $magentoAttributeCode
     * @param string $inpostAttributeType
     * @param int $inpostAttributeId Internal FK to inpost_attribute.entity_id (NOT UUID)
     * @param string $expectedValue
     * @param string $locale
     * @return mixed
     */
    public function transformMagentoValueForInpost(
        $product,
        string $magentoAttributeCode,
        string $inpostAttributeType,
        int $inpostAttributeId,
        string $expectedValue,
        string $locale
    ): mixed {
        // Get display value (handles select/multiselect labels automatically)
        $displayValue = $this->getAttributeFrontendValue($product, $magentoAttributeCode);

        if ($displayValue === '' || $displayValue === '0') {
            return null;
        }

        // Transform based on InPost attribute type
        switch ($inpostAttributeType) {
            case 'NUMERIC':
                // Validate numeric and return string representation
                return is_numeric($displayValue) ? (string)$displayValue : null;

            case 'TEXT_VALUE':
                // Return plain text display value
                return $displayValue;

            case 'DICTIONARY':
                // Split multiselect values and find dictionary matches
                $values = array_map('trim', explode(',', $displayValue));
                return $this->findDictionaryMatches(
                    $inpostAttributeId,
                    $values,
                    $expectedValue,
                    $locale
                );

            default:
                return $displayValue;
        }
    }

    /**
     * Find dictionary option matches for given values (case-insensitive)
     *
     * @param int $inpostAttributeId
     * @param array $values
     * @param string $expectedValue
     * @param string $locale
     * @return mixed Single option_id (string), array of option_ids, or null
     */
    private function findDictionaryMatches(
        int $inpostAttributeId,
        array $values,
        string $expectedValue,
        string $locale
    ): mixed {
        $matchedIds = [];

        foreach ($values as $value) {
            try {
                $collection = $this->dictionaryCollectionFactory->create();
                $collection->addFieldToFilter('attribute_entity_id', $inpostAttributeId);
                // No lang filter needed - attribute_entity_id already identifies language variant
                $collection->addFieldToFilter('active', 1); // Only match active options

                // Case-insensitive matching using SQL LOWER()
                $collection->getSelect()->where('LOWER(value) = ?', strtolower((string) $value));

                $option = $collection->getFirstItem();

                if ($option->getId()) {
                    $matchedId = (string)$option->getInpostDictionaryOptionId();
                    $matchedIds[] = $matchedId;

                    // For NULL_OR_ONE, return immediately with first match
                    if ($expectedValue === 'NULL_OR_ONE') {
                        return $matchedId;
                    }
                }
            } catch (\Exception $e) {
                $this->logger->warning('Could not match dictionary value', [
                    'inpost_attribute_id' => $inpostAttributeId,
                    'value' => $value,
                    'locale' => $locale,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // For NULL_OR_MULTIPLE or other cases, return array or null
        return $matchedIds === [] ? null : $matchedIds;
    }
}