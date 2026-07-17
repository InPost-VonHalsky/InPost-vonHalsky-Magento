<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResultInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\DataProvider\Modifier\PoolInterface as ModifierPoolInterface;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Inpost\VonHalsky\Service\Offer\OfferAttributeService;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer\CollectionFactory as OfferManufacturerCollectionFactory;
use Inpost\VonHalsky\Api\OfferGpsrRepositoryInterface;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class OfferDataProvider extends DataProvider
{
    private array $loadedData = [];

    /** @var string|null Store SKU filter value to apply in getSearchResult() */
    private ?string $skuFilterValue = null;

    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        ReportingInterface $reporting,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        RequestInterface $request,
        FilterBuilder $filterBuilder,
        private readonly ProductDataService $productDataService,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly OfferManufacturerCollectionFactory $offerManufacturerCollectionFactory,
        private readonly OfferGpsrRepositoryInterface $gpsrRepository,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly StoreManagerInterface $storeManager,
        private readonly OfferAttributeService $offerAttributeService,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly ?ModifierPoolInterface $pool = null,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $reporting,
            $searchCriteriaBuilder,
            $request,
            $filterBuilder,
            $meta,
            $data
        );
    }

    /**
     * Get form data with pre-loaded product details
     *
     * @return array
     */
    public function getData(): array
    {
        // Only use custom data loading for form context (when editing a specific record)
        // For listing context, let parent handle it
        $requestId = $this->request->getParam($this->getRequestFieldName());
        if (!$requestId) {
            // No ID in request = listing context, use default behavior
            return parent::getData();
        }

        if ($this->loadedData !== []) {
            return $this->loadedData;
        }

        $items = $this->getSearchResult()->getItems();

        foreach ($items as $offer) {
            $offerData = $offer->getData();
            $offerId = (int) $offer->getId();

            // Pre-load product data if product_id exists
            if (!empty($offerData['product_id'])) {
                $productData = $this->productDataService->getProductData((int) $offerData['product_id']);
                if ($productData) {
                    $offerData['product_data'] = $productData;
                }
            }

            // Create combined store_organization field for the select component
            if (!empty($offerData['store_id']) && !empty($offerData['organization_id'])) {
                try {
                    $store = $this->storeManager->getStore((int) $offerData['store_id']);
                    $storeName = $store->getName();
                    $organizationId = $offerData['organization_id'];

                    // Create a new field with combined value for the select component
                    // Don't modify organization_id itself as it's a DB field
                    $offerData['store_organization'] = sprintf('%d|%s', $offerData['store_id'], $organizationId);

                    // Store display information for potential use
                    $offerData['store_name'] = $storeName;
                    $offerData['organization_display'] = sprintf('%s (%s)', $storeName, $organizationId);
                } catch (\Exception $e) {
                    $this->logger->error('Error loading store information for offer', [
                        'offer_id' => $offerId,
                        'store_id' => $offerData['store_id'],
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Load OfferProduct data (basic product info, policies, category)
            $this->loadOfferProductData($offerId, $offerData);

            $this->loadedData[$offerId] = ['general' => $offerData];
        }

        // Check for persisted form data (after validation failure)
        $persistedData = $this->dataPersistor->get('inpost_offer');
        if (!empty($persistedData)) {
            $id = $persistedData['general']['entity_id'] ?? $requestId;
            if (isset($this->loadedData[$id])) {
                // Merge persisted data over loaded data to restore user input
                $this->loadedData[$id] = array_replace_recursive($this->loadedData[$id], $persistedData);
            } else {
                $this->loadedData[$id] = $persistedData;
            }
            $this->dataPersistor->clear('inpost_offer');
        }

        return $this->loadedData;
    }

    /**
     * Get metadata with dynamically loaded category options
     *
     * @return array
     */
    public function getMeta(): array
    {
        $meta = parent::getMeta();

        // Apply modifiers first
        if ($this->pool instanceof \Magento\Ui\DataProvider\Modifier\PoolInterface) {
            $modifiers = $this->pool->getModifiersInstances();
            foreach ($modifiers as $modifier) {
                $beforeKeys = array_keys($meta);
                $meta = $modifier->modifyMeta($meta);
                $afterKeys = array_keys($meta);
            }
        } else {
            $this->logger->warning('[OfferDataProvider::getMeta] No modifier pool injected!');
        }

        // Only inject options when editing an existing offer
        $requestId = $this->request->getParam($this->getRequestFieldName());
        if (!$requestId) {
            return $meta;
        }

        // Get the offer to extract product_id
        $items = $this->getSearchResult()->getItems();
        foreach ($items as $offer) {
            $productId = (int) $offer->getProductId();

            if ($productId !== 0) {
                try {
                    // Load InPost categories for the product
                    $categories = $this->productDataService->getInpostCategoriesForProduct($productId);

                    if ($categories !== []) {
                        // Format categories for dropdown
                        $categoryOptions = [];
                        foreach ($categories as $category) {
                            $categoryOptions[] = [
                                'value' => (string) $category['mapping_id'],
                                'label' => $category['name'] . ' (' . $category['attribute_count'] . ' attributes)'
                            ];
                        }

                        // Inject options into the category_mapping_id field metadata
                        // Only inject if the metadata path exists to avoid breaking component structure
                        if (isset($meta['category_selection']['children']['category_mapping_id']['arguments']['data']['config'])) {
                            $meta['category_selection']['children']['category_mapping_id']['arguments']['data']['config']['options'] = $categoryOptions;
                        } else {
                            $this->logger->warning('OfferDataProvider: Metadata path does not exist for category_mapping_id', [
                                'offer_id' => $requestId,
                                'product_id' => $productId,
                                'available_fieldsets' => array_keys($meta)
                            ]);
                        }
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Error injecting category options into metadata', [
                        'offer_id' => $requestId,
                        'product_id' => $productId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            break; // Only process first item since we're in edit mode
        }

        // Inject store/organization option for edit mode (similar to category handling above)
        foreach ($items as $offer) {
            $storeId = $offer->getStoreId();
            $organizationId = $offer->getOrganizationId();

            if ($storeId && $organizationId) {
                try {
                    $currentValue = sprintf('%d|%s', $storeId, $organizationId);
                    $store = $this->storeManager->getStore((int)$storeId);
                    $currentLabel = sprintf('%s | Organization: %s', $store->getName(), $organizationId);

                    // Inject option into store_organization field metadata
                    $meta['general']['children']['store_organization']['arguments']['data']['config']['options'] = [
                        ['value' => $currentValue, 'label' => $currentLabel]
                    ];
                } catch (\Exception $e) {
                    $this->logger->error('Error injecting store/organization option into metadata', [
                        'offer_id' => $requestId,
                        'store_id' => $storeId,
                        'organization_id' => $organizationId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            break; // Only process first item since we're in edit mode
        }

        // Note: Product Information and GPSR sections visibility controlled by XML
        // via imports.visible directive (checks entity_id to show only in EDIT mode)

        return $meta;
    }

    /**
     * Get search result with custom product data joins
     *
     * @return SearchResultInterface
     */
    public function getSearchResult()
    {
        $searchResult = parent::getSearchResult();

        // Reset columns to avoid entity_id ambiguity from joined tables
        $searchResult->getSelect()->reset(\Magento\Framework\DB\Select::COLUMNS);

        // Explicitly select all columns from main_table
        $searchResult->getSelect()->columns('main_table.*');

        // Apply the same joins as in Collection::_initSelect
        $searchResult->getSelect()->joinLeft(
            ['cpe' => $searchResult->getTable('catalog_product_entity')],
            'main_table.product_id = cpe.entity_id',
            ['sku']
        )->joinLeft(
            ['cpev' => $searchResult->getTable('catalog_product_entity_varchar')],
            'cpe.entity_id = cpev.entity_id
             AND cpev.attribute_id = (
                SELECT attribute_id
                FROM ' . $searchResult->getTable('eav_attribute') . '
                WHERE attribute_code = "name"
                  AND entity_type_id = (
                    SELECT entity_type_id
                    FROM ' . $searchResult->getTable('eav_entity_type') .'
                    WHERE entity_type_code = "catalog_product"
                )
            )
             AND cpev.store_id = 0',
            ['product_name' => 'value']
        )->group('main_table.entity_id');

        // Apply SKU filter if it was stored by addFilter()
        if ($this->skuFilterValue !== null) {
            $searchResult->getSelect()->where('cpe.sku LIKE ?', $this->skuFilterValue);
        }

        return $searchResult;
    }

    /**
     * Add filter to search criteria with proper table prefixing for entity_id and product_name
     *
     * @param Filter $filter
     * @return void
     */
    public function addFilter(Filter $filter): void
    {
        // Handle entity_id ambiguity by prefixing with main_table
        if ($filter->getField() === 'entity_id') {
            $filter->setField('main_table.entity_id');
        }

        // Handle sku filter - store value to apply later in getSearchResult()
        if ($filter->getField() === 'sku') {
            $value = $filter->getValue();

            // Store the SKU filter value to apply in getSearchResult() after JOINs
            $this->skuFilterValue = $value;

            // Don't call parent::addFilter for SKU - we'll apply it in getSearchResult()
            return;
        }

        // Handle validation_status DB column filter
        if ($filter->getField() === 'validation_status') {
            $filter->setField('main_table.inpost_validation_status');
        }

        parent::addFilter($filter);
    }

    /**
     * Load OfferProduct data including product info, policies, and category
     *
     * @param int $offerId
     * @param array &$offerData
     * @return void
     */
    private function loadOfferProductData(int $offerId, array &$offerData): void
    {
        try {
            // Load OfferProduct entry
            $offerProductCollection = $this->offerProductCollectionFactory->create();
            $offerProductCollection->addFieldToFilter('offer_id', $offerId);
            $offerProduct = $offerProductCollection->getFirstItem();

            $hasOfferProduct = $offerProduct && $offerProduct->getId();
            if (!$hasOfferProduct) {
            }

            $productId = $offerData['product_id'] ?? null;

            // Load basic product information (read-only fields)
            if ($productId) {
                try {
                    $product = $this->productRepository->getById($productId);

                    // Determine store ID before using attribute mappings
                    $storeId = isset($offerData['store_id']) ? (int)$offerData['store_id'] : null;

                    // Product name - use OfferProduct value if saved, otherwise fallback to catalog with attribute mapping
                    $savedName = $hasOfferProduct ? $offerProduct->getName() : null;
                    if ($savedName) {
                        $offerData['product_name'] = $savedName;
                    } else {
                        $nameAttribute = $this->config->getAttributeMappingName($storeId);
                        if ($nameAttribute !== null && $nameAttribute !== '' && $nameAttribute !== '0') {
                            $name = $product->getCustomAttribute($nameAttribute);
                            $offerData['product_name'] = $name && $name->getValue() ? $name->getValue() : ($product->getName() ?? '');
                        } else {
                            $offerData['product_name'] = '';
                        }
                    }

                    // Brand - use OfferProduct value if saved, otherwise fallback to catalog with attribute mapping
                    $savedBrand = $hasOfferProduct ? $offerProduct->getBrand() : null;
                    if ($savedBrand) {
                        $offerData['product_brand'] = $savedBrand;
                    } else {
                        $brandAttr = $this->config->getAttributeMappingBrand($storeId);
                        if ($brandAttr !== null && $brandAttr !== '' && $brandAttr !== '0') {
                            $brand = $product->getCustomAttribute($brandAttr);
                            $offerData['product_brand'] = $brand && $brand->getValue() ? $brand->getValue() : '';
                        } else {
                            $offerData['product_brand'] = '';
                        }
                    }

                    // Model - use OfferProduct value if saved, otherwise fallback to catalog with attribute mapping
                    $savedModel = $hasOfferProduct ? $offerProduct->getModel() : null;
                    if ($savedModel) {
                        $offerData['product_model'] = $savedModel;
                    } else {
                        $modelAttr = $this->config->getAttributeMappingModel($storeId);
                        if ($modelAttr !== null && $modelAttr !== '' && $modelAttr !== '0') {
                            $model = $product->getCustomAttribute($modelAttr);
                            $offerData['product_model'] = $model && $model->getValue() ? $model->getValue() : '';
                        } else {
                            $offerData['product_model'] = '';
                        }
                    }

                    // SKU
                    $offerData['product_sku'] = $product->getSku() ?? '';

                    // EAN - use OfferProduct value if saved, otherwise fallback to catalog with attribute mapping
                    $savedEan = $hasOfferProduct ? $offerProduct->getEan() : null;
                    if ($savedEan) {
                        $offerData['product_ean'] = $savedEan;
                    } else {
                        $eanAttr = $this->config->getAttributeMappingEan($storeId);
                        $eanValue = '';
                        if ($eanAttr !== '' && $eanAttr !== '0') {
                            if ($eanAttr === 'sku') {
                                // Special case: SKU is core attribute with direct getter
                                $eanValue = $product->getSku() ?? '';
                            } else {
                                $ean = $product->getCustomAttribute($eanAttr);
                                $eanValue = $ean && $ean->getValue() ? $ean->getValue() : '';
                            }
                        }
                        // Only use value if it's numeric (validate-digits requirement in form)
                        $offerData['product_ean'] = (is_numeric($eanValue) && ctype_digit((string)$eanValue)) ? $eanValue : '';
                    }

                    // Description - use OfferProduct value if saved, otherwise fallback to catalog with attribute mapping
                    $savedDescription = $hasOfferProduct ? $offerProduct->getDescription() : null;
                    if ($savedDescription) {
                        $offerData['product_description'] = $savedDescription;
                    } else {
                        $descriptionAttr = $this->config->getAttributeMappingDescription($storeId);
                        if ($descriptionAttr !== null && $descriptionAttr !== '' && $descriptionAttr !== '0') {
                            $description = $product->getCustomAttribute($descriptionAttr);
                            $offerData['product_description'] = $description && $description->getValue() ? strip_tags((string) $description->getValue()) : '';
                        } else {
                            $offerData['product_description'] = '';
                        }
                    }

                    // Load dimension fields with fallback to catalog attributes

                    // Width
                    $savedWidth = $hasOfferProduct ? $offerProduct->getDimensionWidth() : null;
                    if ($savedWidth !== null && $savedWidth !== '') {
                        $offerData['product_dimension_width'] = (int)$savedWidth;
                    } else {
                        $widthAttr = $this->config->getAttributeMappingWidth($storeId);
                        if ($widthAttr !== '' && $widthAttr !== '0') {
                            $width = $product->getCustomAttribute($widthAttr);
                            $offerData['product_dimension_width'] = $width && $width->getValue() ? (int)$width->getValue() : null;
                        }
                    }

                    // Height
                    $savedHeight = $hasOfferProduct ? $offerProduct->getDimensionHeight() : null;
                    if ($savedHeight !== null && $savedHeight !== '') {
                        $offerData['product_dimension_height'] = (int)$savedHeight;
                    } else {
                        $heightAttr = $this->config->getAttributeMappingHeight($storeId);
                        if ($heightAttr !== '' && $heightAttr !== '0') {
                            $height = $product->getCustomAttribute($heightAttr);
                            $offerData['product_dimension_height'] = $height && $height->getValue() ? (int)$height->getValue() : null;
                        }
                    }

                    // Length
                    $savedLength = $hasOfferProduct ? $offerProduct->getDimensionLength() : null;
                    if ($savedLength !== null && $savedLength !== '') {
                        $offerData['product_dimension_length'] = (int)$savedLength;
                    } else {
                        $lengthAttr = $this->config->getAttributeMappingLength($storeId);
                        if ($lengthAttr !== '' && $lengthAttr !== '0') {
                            $length = $product->getCustomAttribute($lengthAttr);
                            $offerData['product_dimension_length'] = $length && $length->getValue() ? (int)$length->getValue() : null;
                        }
                    }

                    // Weight
                    $savedWeight = $hasOfferProduct ? $offerProduct->getDimensionWeight() : null;
                    if ($savedWeight !== null && $savedWeight !== '') {
                        $offerData['product_dimension_weight'] = (int)$savedWeight;
                    } else {
                        $weightAttr = $this->config->getAttributeMappingWeight($storeId);
                        if ($weightAttr !== '' && $weightAttr !== '0') {
                            $weight = $product->getCustomAttribute($weightAttr);
                            $offerData['product_dimension_weight'] = $weight && $weight->getValue() ? (int)$weight->getValue() : null;
                        }
                    }

                    // Super Model
                    $savedSuperModel = $hasOfferProduct ? $offerProduct->getSuperModel() : null;
                    if ($savedSuperModel) {
                        $offerData['product_dimension_super_model'] = $savedSuperModel;
                    } else {
                        $superModelAttr = $this->config->getAttributeMappingSuperModel($storeId);
                        if ($superModelAttr !== '' && $superModelAttr !== '0') {
                            $superModel = $product->getCustomAttribute($superModelAttr);
                            $offerData['product_dimension_super_model'] = $superModel && $superModel->getValue() ? $superModel->getValue() : '';
                        }
                    }

                    // Manufacturer Product Number
                    $savedMPN = $hasOfferProduct ? $offerProduct->getManufacturerProductNumber() : null;
                    if ($savedMPN) {
                        $offerData['product_dimension_manufacturer_product_number'] = $savedMPN;
                    } else {
                        $mpnAttr = $this->config->getAttributeMappingManufacturerProductNumber($storeId);
                        if ($mpnAttr !== '' && $mpnAttr !== '0') {
                            $mpn = $product->getCustomAttribute($mpnAttr);
                            $offerData['product_dimension_manufacturer_product_number'] = $mpn && $mpn->getValue() ? $mpn->getValue() : '';
                        }
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Error loading product data for offer', [
                        'offer_id' => $offerId,
                        'product_id' => $productId,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Load policies and shipping time with defaults - map DB fields to form fields
            // Resolve store ID for config fallback with multiple strategies
            $storeIdForConfig = null;
            
            // Strategy 1: Use store_id from offer if set
            if (isset($offerData['store_id']) && (int)$offerData['store_id'] > 0) {
                $storeIdForConfig = (int)$offerData['store_id'];
            }
            
            // Strategy 2: Parse from store_organization field (format: "store_id|organization_id")
            if ($storeIdForConfig === null && isset($offerData['store_organization'])) {
                $parts = explode('|', (string)$offerData['store_organization'], 2);
                if (count($parts) === 2 && (int)$parts[0] > 0) {
                    $storeIdForConfig = (int)$parts[0];
                }
            }
            
            // Strategy 3: Fall back to default store view
            if ($storeIdForConfig === null) {
                try {
                    $defaultStore = $this->storeManager->getDefaultStoreView();
                    if ($defaultStore && $defaultStore->getId()) {
                        $storeIdForConfig = (int)$defaultStore->getId();
                    }
                } catch (\Exception) {
                    // Ignore - will use null (Default Config scope)
                }
            }

            // Return policy: use DB value if not null/empty (after trim), otherwise fall back to config default
            $returnPolicyDb = $offerData['post_sale_return_policy'] ?? null;
            $returnPolicyDb = is_string($returnPolicyDb) ? trim($returnPolicyDb) : $returnPolicyDb;
            
            if ($returnPolicyDb !== null && $returnPolicyDb !== '') {
                $offerData['return_policy'] = $returnPolicyDb;
            } else {
                // Try store-scoped config first, then fall back to Default Config if empty
                $policyValue = $this->config->getDefaultReturnPolicy($storeIdForConfig);
                if ($policyValue === null || $policyValue === '') {
                    $policyValue = $this->config->getDefaultReturnPolicy(null);
                }
                $offerData['return_policy'] = $policyValue;
            }

            // Complaint policy: use DB value if not null/empty (after trim), otherwise fall back to config default
            $complaintPolicyDb = $offerData['post_sale_complaint_policy'] ?? null;
            $complaintPolicyDb = is_string($complaintPolicyDb) ? trim($complaintPolicyDb) : $complaintPolicyDb;
            
            if ($complaintPolicyDb !== null && $complaintPolicyDb !== '') {
                $offerData['complaint_policy'] = $complaintPolicyDb;
            } else {
                // Try store-scoped config first, then fall back to Default Config if empty
                $policyValue = $this->config->getDefaultComplaintPolicy($storeIdForConfig);
                if ($policyValue === null || $policyValue === '') {
                    $policyValue = $this->config->getDefaultComplaintPolicy(null);
                }
                $offerData['complaint_policy'] = $policyValue;
            }

            // Shipping time: use DB value if not null, otherwise fall back to config default
            $offerData['shipping_time'] ??= $this->config->getDefaultShippingTime();

            // Load GPSR fields from separate GPSR table via repository
            // Apply config defaults when DB values are empty
            $storeIdForConfig = $this->resolveStoreIdForConfig($offerData);

            // Load GPSR entity (creates new with defaults if not found)
            $gpsr = $this->gpsrRepository->getByOfferId((int)$offerId);

        
            // Build nested GPSR structure for form (matches form XML paths: gpsr.batch_number, etc.)
            $offerData['gpsr'] = [
                'batch_number' => $gpsr->getBatchNumber() === null || $gpsr->getBatchNumber() === '' || $gpsr->getBatchNumber() === '0'
                    ? $this->config->getDefaultGpsrBatchNumber($storeIdForConfig) ?? ''
                    : ($gpsr->getBatchNumber()),

                'ce_marking' => ($gpsr->getCeMarking() !== null)
                    ? (int)$gpsr->getCeMarking()
                    : (int)$this->config->getDefaultGpsrCeMarking($storeIdForConfig),

                'safety_information' => $gpsr->getSafetyInformation() === null || $gpsr->getSafetyInformation() === '' || $gpsr->getSafetyInformation() === '0'
                    ? $this->config->getDefaultGpsrSafetyInformation($storeIdForConfig) ?? ''
                    : ($gpsr->getSafetyInformation()),

                'does_not_require_info' => ($gpsr->getDoesNotRequireInfo() !== null)
                    ? (int)$gpsr->getDoesNotRequireInfo()
                    : (int)$this->config->getDefaultGpsrDoesNotRequireInfo($storeIdForConfig)
            ];

            // Load InPost category UUID directly from offer (not from product)
            $offerData['inpost_category_id'] ??= null;
            
            // Load saved category from OfferProduct
            $savedCategoryId = $hasOfferProduct ? $offerProduct->getCategoryMappingId() : null;

            if ($savedCategoryId) {
                // Category already selected
                $offerData['category_mapping_id'] = $savedCategoryId;

                // Load category label for edit mode display
                if ($productId) {
                    $categories = $this->productDataService->getInpostCategoriesForProduct((int)$productId);
                    foreach ($categories as $category) {
                        if ($category['mapping_id'] == $savedCategoryId) {
                            $offerData['inpost_category_label'] = $category['name'];
                            break;
                        }
                    }
                }
            } elseif ($productId) {
                // Auto-select category for backward compatibility
                $categories = $this->productDataService->getInpostCategoriesForProduct((int)$productId);

                if ($categories !== []) {
                    // Auto-select first category
                    $firstCategory = $categories[0];
                    $offerData['category_mapping_id'] = (string)$firstCategory['mapping_id'];

                    if (count($categories) > 1) {
                    }
                }
            }

            // Load saved InPost attributes grouped by category
            if ($hasOfferProduct) {
                $attributesByCategory = $this->offerAttributeService->getOfferAttributeValuesByCategory(
                    (int) $offerProduct->getId()
                );
                
                if ($attributesByCategory !== []) {
                    $offerData['inpost_attributes_by_category'] = $attributesByCategory;
                }
            }
            // Load manufacturer data
            $this->loadManufacturerData($offerId, $offerData);

        } catch (\Exception $e) {
            $this->logger->error('Error loading OfferProduct data', [
                'offer_id' => $offerId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * Load manufacturer data for the offer
     *
     * @param int $offerId
     * @param array &$offerData
     * @return void
     */
    private function loadManufacturerData(int $offerId, array &$offerData): void
    {
        try {
            // Load manufacturer record for this offer
            $manufacturerCollection = $this->offerManufacturerCollectionFactory->create();
            $manufacturerCollection->addFieldToFilter('offer_id', $offerId);
            $manufacturer = $manufacturerCollection->getFirstItem();

            // Determine store ID for config fallback
            $storeIdForConfig = $this->resolveStoreIdForConfig($offerData);

            // Apply manufacturer data with config defaults for empty values
            // Manufacturer name: use DB if not empty, otherwise config default
            $dbName = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getName() : null;
            $dbName = is_string($dbName) ? trim($dbName) : $dbName;
            $offerData['manufacturer_name'] = ($dbName !== null && $dbName !== '') 
                ? $dbName 
                : ($this->config->getDefaultManufacturerName($storeIdForConfig) ?? '');

            // Street: use DB if not empty, otherwise config default
            $dbStreet = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getAddressStreet() : null;
            $dbStreet = is_string($dbStreet) ? trim($dbStreet) : $dbStreet;
            $offerData['manufacturer_address_street'] = ($dbStreet !== null && $dbStreet !== '') 
                ? $dbStreet 
                : ($this->config->getDefaultManufacturerAddressStreet($storeIdForConfig) ?? '');

            // Building number: use DB if not empty, otherwise config default
            $dbBuilding = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getAddressBuildingNumber() : null;
            $dbBuilding = is_string($dbBuilding) ? trim($dbBuilding) : $dbBuilding;
            $offerData['manufacturer_address_building_number'] = ($dbBuilding !== null && $dbBuilding !== '') 
                ? $dbBuilding 
                : ($this->config->getDefaultManufacturerAddressBuildingNumber($storeIdForConfig) ?? '');

            // City: use DB if not empty, otherwise config default
            $dbCity = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getAddressCity() : null;
            $dbCity = is_string($dbCity) ? trim($dbCity) : $dbCity;
            $offerData['manufacturer_address_city'] = ($dbCity !== null && $dbCity !== '') 
                ? $dbCity 
                : ($this->config->getDefaultManufacturerAddressCity($storeIdForConfig) ?? '');

            // Postal code: use DB if not empty, otherwise config default
            $dbPostal = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getAddressPostalCode() : null;
            $dbPostal = is_string($dbPostal) ? trim($dbPostal) : $dbPostal;
            $offerData['manufacturer_address_postal_code'] = ($dbPostal !== null && $dbPostal !== '') 
                ? $dbPostal 
                : ($this->config->getDefaultManufacturerAddressPostalCode($storeIdForConfig) ?? '');

            // Country code: use DB if not empty, otherwise config default
            $dbCountry = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getAddressCountryCode() : null;
            $dbCountry = is_string($dbCountry) ? trim($dbCountry) : $dbCountry;
            $offerData['manufacturer_address_country_code'] = ($dbCountry !== null && $dbCountry !== '') 
                ? $dbCountry 
                : ($this->config->getDefaultManufacturerAddressCountryCode($storeIdForConfig) ?? '');

            // Phone: use DB if not empty, otherwise config default
            $dbPhone = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getPhone() : null;
            $dbPhone = is_string($dbPhone) ? trim($dbPhone) : $dbPhone;
            $offerData['manufacturer_phone'] = ($dbPhone !== null && $dbPhone !== '') 
                ? $dbPhone 
                : ($this->config->getDefaultManufacturerPhone($storeIdForConfig) ?? '');

            // Email: use DB if not empty, otherwise config default
            $dbEmail = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getEmail() : null;
            $dbEmail = is_string($dbEmail) ? trim($dbEmail) : $dbEmail;
            $offerData['manufacturer_email'] = ($dbEmail !== null && $dbEmail !== '') 
                ? $dbEmail 
                : ($this->config->getDefaultManufacturerEmail($storeIdForConfig) ?? '');

            // Website: use DB if not empty, otherwise config default
            $dbWebsite = ($manufacturer && $manufacturer->getId()) ? $manufacturer->getWebsite() : null;
            $dbWebsite = is_string($dbWebsite) ? trim($dbWebsite) : $dbWebsite;
            $offerData['manufacturer_website'] = ($dbWebsite !== null && $dbWebsite !== '') 
                ? $dbWebsite 
                : ($this->config->getDefaultManufacturerWebsite($storeIdForConfig) ?? '');

            if ($manufacturer && $manufacturer->getId()) {
            } else {
            }
        } catch (\Exception $e) {
            $this->logger->error('Error loading manufacturer data', [
                'offer_id' => $offerId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * Resolve store ID for configuration fallback with multiple strategies
     *
     * @param array $offerData
     * @return int|null
     */
    private function resolveStoreIdForConfig(array $offerData): ?int
    {
        // Strategy 1: Use store_id from offer if set
        if (isset($offerData['store_id']) && (int)$offerData['store_id'] > 0) {
            return (int)$offerData['store_id'];
        }

        // Strategy 2: Parse from store_organization field (format: "store_id|organization_id")
        if (isset($offerData['store_organization'])) {
            $parts = explode('|', (string)$offerData['store_organization'], 2);
            if (count($parts) === 2 && (int)$parts[0] > 0) {
                return (int)$parts[0];
            }
        }

        // Strategy 3: Fall back to default store view
        try {
            $defaultStore = $this->storeManager->getDefaultStoreView();
            if ($defaultStore && $defaultStore->getId()) {
                return (int)$defaultStore->getId();
            }
        } catch (\Exception) {
            // Ignore - will return null (Default Config scope)
        }

        return null;
    }
}