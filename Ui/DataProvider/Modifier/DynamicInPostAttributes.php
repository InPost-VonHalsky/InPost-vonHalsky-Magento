<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider\Modifier;

use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary\CollectionFactory as AttributeDictionaryCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Service\Offer\OfferAttributeService;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Ui\DataProvider\Modifier\ModifierInterface;
use Psr\Log\LoggerInterface;

/**
 * Modifier to dynamically add InPost category-specific attributes to offer form
 *
 * Replaces the JavaScript-based dynamic component creation with server-side field generation.
 * Attributes are loaded based on the offer's saved InPost category (category_mapping_id).
 *
 * For new offers: No attributes shown (no category selected yet)
 * For existing offers: Attributes shown based on saved category
 */
class DynamicInPostAttributes implements ModifierInterface
{
    /**
     * Cached InPost category UUID for current offer
     */
    private ?string $inpostCategoryId = null;

    /**
     * Cached category mapping ID for current offer
     */
    private ?int $mappingId = null;

    /**
     * Cached offer product ID for current offer
     */
    private ?int $offerProductId = null;

    /**
     * Cached Magento product ID for current offer
     */
    private ?int $productId = null;

    public function __construct(private readonly RequestInterface $request, private readonly ProductDataService $productDataService, private readonly OfferAttributeService $offerAttributeService, private readonly OfferProductCollectionFactory $offerProductCollectionFactory, private readonly OfferFactory $offerFactory, private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory, private readonly ResolverInterface $localeResolver, private readonly LoggerInterface $logger, private readonly ProductRepositoryInterface $productRepository, private readonly AttributeDictionaryCollectionFactory $attributeDictionaryCollectionFactory, private readonly \Magento\Framework\UrlInterface $urlBuilder)
    {
    }

    /**
     * No data modification needed - saved attribute values already loaded by DataProvider
     *
     * @param array $data
     * @return array
     */
    public function modifyData(array $data): array
    {
        // Data already loaded by OfferDataProvider (lines 524-540)
        // inpost_attributes_by_category contains saved attribute values
        return $data;
    }

    /**
     * Add InPost attribute fields dynamically based on selected category
     *
     * @param array $meta
     * @return array
     */
    public function modifyMeta(array $meta): array
    {
        $offerId = $this->getOfferId();

        // New offer - don't show attributes (no category selected yet)
        if (!$offerId) {
            return $meta;
        }

        // Load mapping_id, offer_product_id, and product_id for this offer
        $this->loadOfferContext($offerId);

        // No category selected - don't show attributes
        if (!$this->mappingId) {
            return $meta;
        }

        // Get locale for attribute labels
        $locale = $this->getLocale();

        try {
            // Load attribute metadata for this category
            $attributes = $this->productDataService->getAttributesForCategory(
                $this->mappingId,
                $locale
            );

            if ($attributes === []) {
                return $meta;
            }

            // Load saved attribute values
            $savedValues = [];
            if ($this->offerProductId && $this->inpostCategoryId) {
                $savedValues = $this->offerAttributeService->getOfferAttributeValues(
                    $this->offerProductId,
                    $this->inpostCategoryId // Use UUID instead of mapping ID
                );
            }

            // Compute prefilled values from product for attributes without saved values
            if ($this->productId) {
                try {
                    $product = $this->productRepository->getById($this->productId);

                    foreach ($attributes as &$attribute) {
                        $attributeId = $attribute['attribute_id'];
                        $magentoCode = $attribute['magento_attribute_code'] ?? null;

                        // Only compute prefill if no saved value exists and we have a mapped attribute
                        if (!isset($savedValues[$attributeId]) && $magentoCode) {
                            $transformedValue = $this->productDataService->transformMagentoValueForInpost(
                                $product,
                                $magentoCode,
                                $attribute['type'],
                                (int) $attribute['inpost_attribute_entity_id'], // Use integer FK, not UUID
                                $attribute['expected_value'] ?? 'NULL_OR_ONE',
                                $locale
                            );

                            if ($transformedValue !== null) {
                                $attribute['prefilled_value'] = $transformedValue;
                            }
                        }
                    }
                    unset($attribute); // Break reference
                } catch (\Exception $e) {
                    $this->logger->warning('[DynamicInPostAttributes] Could not load product for prefill', [
                        'product_id' => $this->productId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Build attribute fields
            $attributeFields = $this->buildAttributeFields($attributes, $savedValues);

            // Inject InPost Attributes fieldset at top-level with sortOrder 15
            // This places it after Product Information (10) and before Policies & Shipping (20)
            $meta['inpost_attributes'] = [
                'arguments' => [
                    'data' => [
                        'config' => [
                            'componentType' => 'fieldset',
                            'label' => __('InPost Attributes'),
                            'collapsible' => true,
                            'opened' => true,
                            'sortOrder' => 15,
                        ]
                    ]
                ],
                'children' => $attributeFields
            ];

        } catch (\Exception $e) {
            $this->logger->error('[DynamicInPostAttributes] Error loading attributes', [
                'offer_id' => $offerId,
                'mapping_id' => $this->mappingId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }

        return $meta;
    }

    /**
     * Build UI component field definitions for all attributes
     *
     * @param array $attributes Attribute metadata from API (may include prefilled_value)
     * @param array $savedValues Saved attribute values keyed by attribute_id
     * @return array
     */
    private function buildAttributeFields(array $attributes, array $savedValues): array
    {
        $fields = [];

        foreach ($attributes as $attr) {
            $attributeId = $attr['attribute_id'];
            $fieldName = 'attr_' . $attributeId; // Prefix to avoid conflicts

            // Priority: saved value → prefilled value → null
            $value = $savedValues[$attributeId] ?? $attr['prefilled_value'] ?? null;

            // Determine field type based on option availability (not just type)
            // Check if attribute has options (regardless of type - handles TEXT_VALUE with dictionary options)
            $hasOptions = ($attr['option_count'] ?? 0) > 0;

            if ($hasOptions) {
                // Use native Magento ui-select with search for all attributes with options
                $fields[$fieldName] = $this->buildFilterableSelectField($attr, $value);
            } else {
                // Fallback to text input if no dictionary options available
                $fields[$fieldName] = $this->buildTextField($attr, $value);
            }
        }

        return $fields;
    }

    /**
     * Build text input field configuration
     *
     * @param array $attr
     * @return array
     */
    private function buildTextField(array $attr, mixed $value): array
    {
        $validation = $attr['required'] ? ['required-entry' => true] : [];

        if ($attr['type'] === 'NUMERIC') {
            $validation['validate-integer'] = true;
            $validation['validate-zero-or-greater'] = true;
        } elseif ($attr['type'] === 'NUMERIC_FLOAT') {
            $validation['validate-number'] = true;
            $validation['validate-zero-or-greater'] = true;
        }

        return [
            'arguments' => [
                'data' => [
                    'config' => [
                        'componentType' => 'field',
                        'formElement' => 'input',
                        'dataScope' => 'inpost_attributes.' . $attr['attribute_id'],
                        'label' => $attr['name'],
                        'required' => $attr['required'] ?? false,
                        'notice' => $attr['description'] ?? null,
                        'dataType' => in_array($attr['type'], ['NUMERIC', 'NUMERIC_FLOAT']) ? 'number' : 'text',
                        'validation' => $validation,
                        'value' => $value,
                        'sortOrder' => 10,
                    ]
                ]
            ]
        ];
    }

    /**
     * Build simple select field with pre-loaded options (no AJAX)
     *
     * @param array $attr
     * @param mixed $value
     * @return array
     */
    private function buildSimpleSelectField(array $attr, mixed $value): array
    {
        // No need to prepare - ProductDataService already provides 'inpost_attribute_entity_id'
        // Just verify it exists
        if (!isset($attr['inpost_attribute_entity_id'])) {
            $this->logger->error('[DynamicInPostAttributes] Missing inpost_attribute_entity_id in buildSimpleSelectField', [
                'attribute_id' => $attr['attribute_id'] ?? 'unknown',
                'available_keys' => array_keys($attr)
            ]);
        }

        // Load options from database
        $options = $this->loadSmallDictionaryOptions($attr);

        return [
            'arguments' => [
                'data' => [
                    'config' => [
                        'componentType' => 'field',
                        'formElement' => 'select',
                        'dataScope' => 'inpost_attributes.' . $attr['attribute_id'],
                        'label' => $attr['name'],
                        'required' => $attr['required'] ?? false,
                        'notice' => $attr['description'] ?? null,
                        'dataType' => 'text',
                        'validation' => $attr['required'] ? ['required-entry' => true] : [],
                        'value' => $value,
                        'options' => $options, // Pre-loaded options
                        'sortOrder' => 10,
                    ]
                ]
            ]
        ];
    }

    /**
     * Build filterable select field using native Magento ui-select component
     * Uses native Magento_Ui/js/form/element/ui-select with search functionality
     *
     * @param array $attr
     * @param mixed $value
     * @return array
     */
    private function buildFilterableSelectField(array $attr, mixed $value): array
    {
        // Load ALL options server-side (no AJAX)
        $options = $this->loadSmallDictionaryOptions($attr);

        return [
            'arguments' => [
                'data' => [
                    'config' => [
                        'componentType' => 'field',
                        'formElement' => 'select',
                        'component' => 'Magento_Ui/js/form/element/ui-select',
                        'elementTmpl' => 'ui/grid/filters/elements/ui-select',
                        'dataScope' => 'inpost_attributes.' . $attr['attribute_id'],
                        'label' => $attr['name'],
                        'required' => $attr['required'] ?? false,
                        'notice' => $attr['description'] ?? null,
                        'options' => $options,
                        'multiple' => false,
                    'value' => $value,
                    'filterOptions' => true,
                    'filterPlaceholder' => __('Search...'),
                    'validation' => $attr['required'] ? ['required-entry' => true] : [],
                        'sortOrder' => 30,
                    ]
                ]
            ]
        ];
    }

    /**
     * Load options for small dictionary attributes
     *
     * @param array $attr
     * @return array
     */
    private function loadSmallDictionaryOptions(array $attr): array
    {
        // Small dictionaries should have options pre-loaded in metadata
        if (!empty($attr['options'])) {
            $options = [];

            // Always add empty option (even for required fields - better UX)
            $options[] = [
                'value' => '',
                'label' => __('-- Select --')
            ];

            foreach ($attr['options'] as $option) {
                $options[] = [
                    'value' => $option['option_id'] ?? $option['value'],
                    'label' => $option['value'] ?? $option['label']
                ];
            }

            return $options;
        }

        // Fallback: load from AttributeDictionary collection
        try {
            $locale = $this->getLocale();
            // Use entity_id (int) for dictionary lookup, not UUID
            $attributeEntityId = isset($attr['inpost_attribute_entity_id']) 
                ? (int) $attr['inpost_attribute_entity_id'] 
                : null;
            
            if (!$attributeEntityId) {
                $this->logger->warning('[DynamicInPostAttributes] Missing entity_id for dictionary attribute', [
                    'attribute_id' => $attr['attribute_id']
                ]);
                return [];
            }
            
            // Load dictionary options (no lang filter needed - attribute_entity_id already language-specific)
            $collection = $this->attributeDictionaryCollectionFactory->create();
            $collection->addFieldToFilter('attribute_entity_id', $attributeEntityId)
                      ->addFieldToFilter('active', 1);
            
            $options = [];
            
            // Always add empty option (even for required fields - better UX)
            $options[] = [
                'value' => '',
                'label' => __('-- Select --')
            ];
            
            foreach ($collection as $dictOption) {
                $options[] = [
                    'value' => $dictOption->getInpostDictionaryOptionId(),
                    'label' => $dictOption->getValue()
                ];
            }
            
            if ($options === [] || (count($options) === 1 && !($attr['required'] ?? false))) {
                $this->logger->warning('[DynamicInPostAttributes] No dictionary options found', [
                    'attribute_entity_id' => $attributeEntityId,
                    'locale' => $locale
                ]);
            }
            
            return $options;
            
        } catch (\Exception $e) {
            $this->logger->error('[DynamicInPostAttributes] Error loading dictionary options', [
                'attribute_id' => $attr['attribute_id'],
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Load offer context (mapping_id, offer_product_id, and product_id)
     *
     * @param int $offerId
     * @return void
     */
    private function loadOfferContext(int $offerId): void
    {
        try {
            // Load the offer to get inpost_category_id (UUID)
            $offer = $this->offerFactory->create()->load($offerId);
            $this->inpostCategoryId = $offer->getId() ? $offer->getInpostCategoryId() : null;

            // Load offer product
            $offerProductCollection = $this->offerProductCollectionFactory->create();
            $offerProductCollection->addFieldToFilter('offer_id', $offerId);
            $offerProduct = $offerProductCollection->getFirstItem();

            if ($offerProduct && $offerProduct->getId()) {
                $this->offerProductId = (int) $offerProduct->getId();
                $rawCategoryId = $offerProduct->getCategoryMappingId();
                
                // Legacy compatibility: if category_mapping_id is set in offer_product, use it
                if ($rawCategoryId) {
                    $this->mappingId = (int) $rawCategoryId;
                }
                
                // Cache product ID for prefill computation
                $this->productId = $offerProduct->getProductId()
                    ? (int) $offerProduct->getProductId()
                    : null;
            } else {
                $this->logger->warning('[DynamicInPostAttributes] No OfferProduct found', [
                    'offer_id' => $offerId
                ]);
            }

            // If mappingId is still null but we have inpostCategoryId, resolve it
            if (!$this->mappingId && $this->inpostCategoryId) {
                $this->mappingId = $this->resolveMappingIdFromUuid($this->inpostCategoryId);
            }

        } catch (\Exception $e) {
            $this->logger->error('[DynamicInPostAttributes] Error loading offer context', [
                'offer_id' => $offerId,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Resolve category mapping ID from InPost category UUID
     * Tries current locale first, then falls back to any language
     *
     * @param string $inpostCategoryId
     * @return int|null
     */
    private function resolveMappingIdFromUuid(string $inpostCategoryId): ?int
    {
        try {
            $locale = $this->getLocale();
            
            // First attempt: filter by locale
            $collection = $this->categoryMappingCollectionFactory->create();
            $collection->addFieldToFilter('inpost_category_id', $inpostCategoryId)
                      ->addFieldToFilter('language', $locale);
            
            $mapping = $collection->getFirstItem();
            
            // Fallback: if no mapping found for locale, try without language filter
            if (!$mapping->getId()) {
                
                $collection = $this->categoryMappingCollectionFactory->create();
                $collection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
                $mapping = $collection->getFirstItem();
            }
            
            if ($mapping->getId()) {
                $mappingId = (int) $mapping->getId();
                
                return $mappingId;
            }
            
            $this->logger->warning('[DynamicInPostAttributes] No mapping found for category UUID', [
                'inpost_category_id' => $inpostCategoryId
            ]);
            
            return null;
            
        } catch (\Exception $e) {
            $this->logger->error('[DynamicInPostAttributes] Error resolving mapping ID', [
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get offer ID from request
     *
     * @return int|null
     */
    private function getOfferId(): ?int
    {
        $id = $this->request->getParam('id');
        return $id ? (int) $id : null;
    }

    /**
     * Get locale code (e.g., 'pl', 'en')
     *
     * @return string
     */
    private function getLocale(): string
    {
        $fullLocale = $this->localeResolver->getLocale();
        return substr($fullLocale, 0, 2); // Convert pl_PL to pl
    }

}