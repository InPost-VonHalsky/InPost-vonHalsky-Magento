<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Inpost\VonHalsky\Api\OfferGpsrRepositoryInterface;
use Inpost\VonHalsky\Model\CategoryMappingFactory;
use Inpost\VonHalsky\Model\Config\Source\OfferStatus;
use Inpost\VonHalsky\Model\Offer;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\OfferProductFactory;
use Inpost\VonHalsky\Model\OfferManufacturerFactory;
use Inpost\VonHalsky\Model\OfferStockFactory;
use Inpost\VonHalsky\Model\OfferPriceFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct as OfferProductResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer as OfferManufacturerResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer\CollectionFactory as OfferManufacturerCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock as OfferStockResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock\CollectionFactory as OfferStockCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice as OfferPriceResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice\CollectionFactory as OfferPriceCollectionFactory;
use Inpost\VonHalsky\Service\Offer\OfferAttributeService;
use Inpost\VonHalsky\Service\Offer\OfferValidationService;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Inpost\VonHalsky\Service\Offer\ProductHintService;
use Inpost\VonHalsky\Service\Offer\SendOfferService;
use Inpost\VonHalsky\Helper\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Backend\App\Action;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class Save extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::save';

    public function __construct(
        Action\Context $context,
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly OfferProductFactory $offerProductFactory,
        private readonly OfferManufacturerFactory $offerManufacturerFactory,
        private readonly OfferProductResource $offerProductResource,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly OfferManufacturerResource $offerManufacturerResource,
        private readonly OfferManufacturerCollectionFactory $offerManufacturerCollectionFactory,
        private readonly OfferStockFactory $offerStockFactory,
        private readonly OfferStockResource $offerStockResource,
        private readonly OfferStockCollectionFactory $offerStockCollectionFactory,
        private readonly OfferPriceFactory $offerPriceFactory,
        private readonly OfferPriceResource $offerPriceResource,
        private readonly OfferPriceCollectionFactory $offerPriceCollectionFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockStateInterface $stockState,
        private readonly OfferAttributeService $offerAttributeService,
        private readonly OfferValidationService $offerValidationService,
        private readonly ProductDataService $productDataService,
        private readonly ProductHintService $productHintService,
        private readonly SendOfferService $sendOfferService,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly OfferGpsrRepositoryInterface $gpsrRepository,
        private readonly ResourceConnection $resourceConnection,
        private readonly CategoryMappingFactory $categoryMappingFactory,
        private readonly DataPersistorInterface $dataPersistor
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $postData = $this->getRequest()->getPostValue();
        $data = $postData['general'] ?? [];

        if (!$data) {
            return $this->_redirect('*/*/');
        }

        // Extract is_draft flag (default to 1 if not set)
        $isDraft = isset($data['is_draft']) ? (bool)(int)$data['is_draft'] : true;

        $this->logger->info('[Offer Save] Draft mode detected', [
            'is_draft' => $isDraft,
            'entity_id' => $data['entity_id'] ?? 'NEW'
        ]);

        // Extract additional data fields (trim to treat whitespace-only as empty)
        $returnPolicy = isset($data['return_policy']) ? trim((string) $data['return_policy']) : null;
        $complaintPolicy = isset($data['complaint_policy']) ? trim((string) $data['complaint_policy']) : null;
        $shippingTime = $data['shipping_time'] ?? null;

        // Category is now at offer level (not product level)
        $inpostCategoryId = $data['inpost_category_id'] ?? null;

        // Hint product UUID selected by merchant during category mapping (new offer flow)
        $hintProductId = trim((string) ($data['hint_product_id'] ?? '')) ?: null;

        // Extract GPSR data from nested structure (data.gpsr.*)
        $gpsrData = $data['gpsr'] ?? [];

        $this->logger->info('[GPSR DEBUG] Extracted GPSR data from nested structure', [
            'has_gpsr_data' => !empty($gpsrData),
            'gpsr_keys' => array_keys($gpsrData),
            'inpost_category_id' => $inpostCategoryId
        ]);

        // Extract manufacturer fields
        $manufacturerData = [
            'name' => $data['manufacturer_name'] ?? null,
            'address_street' => $data['manufacturer_address_street'] ?? null,
            'address_building_number' => $data['manufacturer_address_building_number'] ?? null,
            'address_city' => $data['manufacturer_address_city'] ?? null,
            'address_postal_code' => $data['manufacturer_address_postal_code'] ?? null,
            'address_country_code' => $data['manufacturer_address_country_code'] ?? null,
            'phone' => $data['manufacturer_phone'] ?? null,
            'email' => $data['manufacturer_email'] ?? null,
            'website' => $data['manufacturer_website'] ?? null,
        ];

        // Run comprehensive validation using centralized service
        $isEditMode = !empty($data['entity_id']);
        $validationErrors = $this->offerValidationService->validateOfferForSave($data, $isEditMode);

        if ($validationErrors !== []) {
            foreach ($validationErrors as $error) {
                $this->messageManager->addErrorMessage(__($error));
            }
            $this->dataPersistor->set('inpost_offer', $this->getRequest()->getPostValue());
            $this->offerValidationService->logValidationResults($validationErrors, 'offer_save');
            
            $invalidId = (int)($data['entity_id'] ?? 0);
            if ($invalidId !== 0) {
                return $this->_redirect('*/*/edit', ['id' => $invalidId]);
            }
            return $this->_redirect('*/*/new');
        }

        // Extract attributes - handle both correct location and legacy product_data location
        // The form should post as general[inpost_attributes][attribute_id] = value
        // But currently posts as general[product_data][inpost_attributes][0][...] (nested array)
        $inpostAttributes = $data['inpost_attributes'] ?? $data['product_data']['inpost_attributes'] ?? [];

        $this->logger->info('Extracting InPost attributes from form data', [
            'has_direct_attributes' => isset($data['inpost_attributes']),
            'has_product_data_attributes' => isset($data['product_data']['inpost_attributes']),
            'extracted_attribute_count' => count($inpostAttributes),
            'inpost_category_id' => $inpostCategoryId,
            'will_save_attributes' => !empty($inpostCategoryId) && !empty($inpostAttributes)
        ]);

        // Extract editable product information fields from form
        $productInfo = [
            'name' => $data['product_name'] ?? null,
            'brand' => $data['product_brand'] ?? null,
            'model' => $data['product_model'] ?? null,
            'ean' => $data['product_ean'] ?? null,
            'description' => $data['product_description'] ?? null,
            // Dimension fields
            'width' => isset($data['product_dimension_width']) && $data['product_dimension_width'] !== '' ? (int)$data['product_dimension_width'] : null,
            'height' => isset($data['product_dimension_height']) && $data['product_dimension_height'] !== '' ? (int)$data['product_dimension_height'] : null,
            'length' => isset($data['product_dimension_length']) && $data['product_dimension_length'] !== '' ? (int)$data['product_dimension_length'] : null,
            'weight' => isset($data['product_dimension_weight']) && $data['product_dimension_weight'] !== '' ? (int)$data['product_dimension_weight'] : null,
            'super_model' => $data['product_dimension_super_model'] ?? null,
            'manufacturer_product_number' => $data['product_dimension_manufacturer_product_number'] ?? null,
        ];

        try {
            $connection = $this->resourceConnection->getConnection();
            $id = (int)($data['entity_id'] ?? 0);

            if ($id === 0) {
                // Creating new offer - require product_id
                if (empty($data['product_id'])) {
                    $this->messageManager->addErrorMessage(__('Please select a product to create an offer.'));
                    return $this->_redirect('*/*/new');
                }

                // Require store_organization
                if (empty($data['store_organization'])) {
                    $this->messageManager->addErrorMessage(__('Please select a store and organization for this offer.'));
                    return $this->_redirect('*/*/new');
                }

                // Parse store_organization field (format: "store_id|organization_id")
                [$storeId, $organizationId] = $this->parseStoreOrganizationValue($data['store_organization']);

                if (!$storeId || !$organizationId) {
                    $this->messageManager->addErrorMessage(__('Invalid store or organization selection.'));
                    return $this->_redirect('*/*/new');
                }

                // Validate InPost category is selected
                if (empty($inpostCategoryId) || trim((string) $inpostCategoryId) === '') {
                    $this->messageManager->addErrorMessage(__('Please select an InPost category for this offer.'));
                    return $this->_redirect('*/*/new');
                }

                // Begin transaction for atomic save
                $connection->beginTransaction();

                try {
                    // Create new offer
                    $model = $this->offerFactory->create();
                    $model->setData('product_id', $data['product_id']);
                    $model->setData('store_id', $storeId);
                    $model->setData('organization_id', $organizationId);
                    $model->setData('status', OfferStatus::STATUS_DRAFT);
                    $model->setData('is_draft', $isDraft ? 1 : 0);

                    // Set InPost category on offer (not product)
                    // Transform entity_id to UUID if numeric value received
                    if ($inpostCategoryId !== null && $inpostCategoryId !== '') {
                        // Check if value is numeric (entity_id) instead of UUID
                        if (is_numeric($inpostCategoryId)) {
                            // Load category mapping to get UUID from entity_id
                            $categoryMapping = $this->categoryMappingFactory->create()->load((int)$inpostCategoryId);

                            if ($categoryMapping->getId()) {
                                $inpostCategoryId = $categoryMapping->getInpostCategoryId();
                                $this->logger->warning('Converted entity_id to UUID for new offer', [
                                    'entity_id' => $categoryMapping->getId(),
                                    'uuid' => $inpostCategoryId
                                ]);
                            } else {
                                $this->messageManager->addErrorMessage(__('Invalid category selection.'));
                                $connection->rollBack();
                                return $this->_redirect('*/*/new');
                            }
                        }

                        $model->setInpostCategoryId($inpostCategoryId);
                    }

                    // Set policies and shipping time with defaults from config
                    $model->setData(
                        'post_sale_return_policy',
                        ($returnPolicy !== null && $returnPolicy !== '') ? $returnPolicy : $this->config->getDefaultReturnPolicy()
                    );
                    $model->setData(
                        'post_sale_complaint_policy',
                        ($complaintPolicy !== null && $complaintPolicy !== '') ? $complaintPolicy : $this->config->getDefaultComplaintPolicy()
                    );
                    $model->setData('shipping_time', $shippingTime !== null && $shippingTime !== '' ? (int)$shippingTime : $this->config->getDefaultShippingTime());

                    // Save offer first
                    $this->offerResource->save($model);

                    // Update computed validation status after create
                    $model->setData('inpost_validation_status', $model->computeValidationStatus());
                    $this->offerResource->save($model);

                    // Save GPSR data separately via repository
                    // ALWAYS create/update GPSR record (even if no data provided)
                    // This ensures defaults are set correctly (does_not_require_info = 0 by default)
                    $gpsr = $this->gpsrRepository->getByOfferId((int)$model->getId());
                    $gpsr->setBatchNumber($gpsrData['batch_number'] ?? null);
                    $gpsr->setCeMarking((bool)($gpsrData['ce_marking'] ?? 0));
                    $gpsr->setSafetyInformation($gpsrData['safety_information'] ?? null);
                    $gpsr->setDoesNotRequireInfo((bool)($gpsrData['does_not_require_info'] ?? 0));
                    $this->gpsrRepository->save($gpsr);

                    $this->logger->info('[GPSR] Saved GPSR data for new offer', [
                        'offer_id' => $model->getId(),
                        'gpsr_id' => $gpsr->getId()
                    ]);

                    $connection->commit();

                    // Success message will be shown later based on draft mode
                } catch (\Exception $e) {
                    $connection->rollBack();
                    $this->logger->error('Error creating new offer', [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                    throw $e;
                }
            } else {
                // Updating existing offer
                $model = $this->offerFactory->create()->load($id);

                if (!$model->getId()) {
                    $this->messageManager->addErrorMessage(__('This offer no longer exists.'));
                    return $this->_redirect('*/*/');
                }

                // Validate required fields in edit mode (comprehensive validation)
                $validationErrors = [];

                // Validate Product ID
                if (empty($data['product_id'])) {
                    $validationErrors[] = __('Product ID is required.');
                }

                // Store/organization is immutable in edit mode and locked (disabled) in the UI,
                // so a disabled control may legitimately be absent from the POST. Do not require
                // it here — the loaded $model already carries store_id/organization_id from the DB,
                // and the parsing below only overrides them when a valid value is actually posted.

                // Validate Product Name
                $productName = isset($data['product_name']) ? trim((string) $data['product_name']) : '';
                if ($productName === '') {
                    $validationErrors[] = __('Product Name is required.');
                }

                // Validate manufacturer fields based on GPSR requirements
                // GPSR exempt products (e.g., antiques, second-hand items) don't require manufacturer data
                // Default: GPSR IS required (if not explicitly set to exempt)
                $requiresGpsr = !isset($gpsrData['does_not_require_info']) || 
                                empty($gpsrData['does_not_require_info']) ||
                                $gpsrData['does_not_require_info'] === '0';
                if ($requiresGpsr) {
                    // GPSR required: validate name, email, and country code
                    $manufacturerName = isset($manufacturerData['name']) ? trim((string) $manufacturerData['name']) : '';
                    if ($manufacturerName === '') {
                        $validationErrors[] = __('Manufacturer Name is required for GPSR compliance.');
                    }

                    $manufacturerEmail = isset($manufacturerData['email']) ? trim((string) $manufacturerData['email']) : '';
                    if ($manufacturerEmail === '') {
                        $validationErrors[] = __('Manufacturer Email is required for GPSR compliance.');
                    }

                    $manufacturerCountryCode = isset($manufacturerData['address_country_code']) ? trim((string) $manufacturerData['address_country_code']) : '';
                    if ($manufacturerCountryCode === '') {
                        $validationErrors[] = __('Manufacturer Country Code is required for GPSR compliance.');
                    }
                } else {
                    // GPSR exempt: fields optional, but warn if data is incomplete
                    $hasName = !empty(trim($manufacturerData['name'] ?? ''));
                    $hasEmail = !empty(trim($manufacturerData['email'] ?? ''));
                    $hasCountryCode = !empty(trim($manufacturerData['address_country_code'] ?? ''));

                    $hasAnyField = $hasName || $hasEmail || $hasCountryCode;
                    $hasAllFields = $hasName && $hasEmail && $hasCountryCode;

                    if ($hasAnyField && !$hasAllFields) {
                        $this->messageManager->addWarningMessage(
                            __('For GPSR-exempt products, manufacturer data is optional, but if provided should be complete (name, email, country code).')
                        );
                    }
                }

                // Validate InPost Category
                $inpostCategoryIdFromData = isset($data['inpost_category_id']) ? trim((string) $data['inpost_category_id']) : '';
                if ($inpostCategoryIdFromData === '') {
                    $validationErrors[] = __('InPost Category is required.');
                }

                // If validation fails, show all errors and redirect back
                if (!empty($validationErrors)) {
                    foreach ($validationErrors as $error) {
                        $this->messageManager->addErrorMessage($error);
                    }
                    return $this->_redirect('*/*/edit', ['id' => $id]);
                }

                // Validate draft constraint: Cannot mark as draft if already synced to InPost API
                if ($isDraft && $model->getInpostOfferId()) {
                    $this->messageManager->addErrorMessage(
                        __('Cannot mark offer as draft - offer already synced to InPost API.')
                    );
                    return $this->_redirect('*/*/edit', ['id' => $id]);
                }

                // Begin transaction for atomic update
                $connection->beginTransaction();

                try {
                    // Update offer logic - refresh/sync with VonHalsky
                    // Set updated timestamp
                    $model->setData('updated_at', date('Y-m-d H:i:s'));

                    // Update product_id if provided
                    if (isset($data['product_id'])) {
                        $model->setData('product_id', $data['product_id']);
                    }

                    // InPost category is immutable after offer creation
                    // Category selection is disabled in UI and any POST data is intentionally ignored here
                    // to prevent tampering. Category cannot be changed once set.

                    // Update store_organization if provided
                    // Note: In normal flow, these should be read-only in edit mode
                    // but we handle parsing just in case
                    if (isset($data['store_organization']) && str_contains((string) $data['store_organization'], '|')) {
                        [$storeId, $organizationId] = $this->parseStoreOrganizationValue($data['store_organization']);
                        if ($storeId && $organizationId) {
                            $model->setData('store_id', $storeId);
                            $model->setData('organization_id', $organizationId);
                        }
                    }

                    // Update policies and shipping time
                    // Treat empty strings (after trim) as NULL to ensure default values are used
                    if ($returnPolicy !== null && $returnPolicy !== '') {
                        $model->setData('post_sale_return_policy', $returnPolicy);
                    } elseif ($returnPolicy === '') {
                        $model->setData('post_sale_return_policy', null);
                    }
                    if ($complaintPolicy !== null && $complaintPolicy !== '') {
                        $model->setData('post_sale_complaint_policy', $complaintPolicy);
                    } elseif ($complaintPolicy === '') {
                        $model->setData('post_sale_complaint_policy', null);
                    }
                    if ($shippingTime !== null && $shippingTime !== '') {
                        $model->setData('shipping_time', (int)$shippingTime);
                    } elseif ($shippingTime === '') {
                        $model->setData('shipping_time', null);
                    }

                    if (empty($data['status'])) {
                        $model->setData('status', OfferStatus::STATUS_DRAFT);
                    }
                    $model->setData('is_draft', $isDraft ? 1 : 0);

                    // Save offer first
                    $this->offerResource->save($model);

                    // Update computed validation status after update
                    $model->setData('inpost_validation_status', $model->computeValidationStatus());
                    $this->offerResource->save($model);

                    // Update GPSR data separately via repository
                    // ALWAYS create/update GPSR record (even if no data provided)
                    // This ensures defaults are set correctly (does_not_require_info = 0 by default)
                    $gpsr = $this->gpsrRepository->getByOfferId((int)$model->getId());
                    $gpsr->setBatchNumber($gpsrData['batch_number'] ?? null);
                    $gpsr->setCeMarking((bool)($gpsrData['ce_marking'] ?? 0));
                    $gpsr->setSafetyInformation($gpsrData['safety_information'] ?? null);
                    $gpsr->setDoesNotRequireInfo((bool)($gpsrData['does_not_require_info'] ?? 0));
                    $this->gpsrRepository->save($gpsr);

                    $this->logger->info('[GPSR] Updated GPSR data for existing offer', [
                        'offer_id' => $model->getId(),
                        'gpsr_id' => $gpsr->getId()
                    ]);

                    $connection->commit();

                    // Success message will be shown later based on draft mode
                } catch (\Exception $e) {
                    $connection->rollBack();
                    $this->logger->error('Error updating existing offer', [
                        'offer_id' => $id,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                    throw $e;
                }
            }

            // Only flag for API sync if NOT in draft mode
            if (!$isDraft) {
                $model->setRequireApiSync(true);
                $this->logger->info('[Offer Save] Flagging offer for API sync', [
                    'offer_id' => $model->getId()
                ]);
            } else {
                $model->setRequireApiSync(false);
                $this->logger->info('[Offer Save] Draft mode - NOT flagging for API sync', [
                    'offer_id' => $model->getId()
                ]);
            }
            $model->save();

            // Create or update the OfferProduct entry
            if ($model->getId()) {
                // Transform attributes from nested array to simple key-value
                $transformedAttributes = $this->transformInpostAttributes($inpostAttributes);
                
                $this->logger->info('Transformed InPost attributes', [
                    'original_count' => count($inpostAttributes),
                    'transformed_count' => count($transformedAttributes),
                    'transformed_keys' => array_keys($transformedAttributes)
                ]);

                $this->createOrUpdateOfferProduct($model, $transformedAttributes, $productInfo, $hintProductId);

                // Initialize stock and price from Magento product
                $this->createOrUpdateOfferStock($model);
                $this->createOrUpdateOfferPrice($model);

                // Save manufacturer data
                $this->saveManufacturerData($model, $manufacturerData);

                // Send to InPost if NOT draft mode
                if (!$isDraft) {
                    $this->logger->info('[Offer Save] Not in draft mode - proceeding with send', [
                        'offer_id' => $model->getId()
                    ]);

                    $validationErrors = $this->validateOfferForInpostSend($model);
                    if ($validationErrors !== []) {
                        foreach ($validationErrors as $error) {
                            $this->messageManager->addErrorMessage($error);
                        }
                        // Redirect back to edit form to display validation errors
                        return $this->_redirect('*/*/edit', ['id' => $model->getId()]);
                    } else {
                        try {
                            $result = $this->sendOfferService->sendOffer($model);
                            if ($result['success']) {
                                $this->messageManager->addSuccessMessage(__($result['message']));
                            } else {
                                $this->messageManager->addErrorMessage(__($result['message']));
                            }
                        } catch (\Exception $e) {
                            $this->logger->error('Error sending offer to InPost', [
                                'offer_id' => $model->getId(),
                                'error' => $e->getMessage(),
                                'trace' => $e->getTraceAsString()
                            ]);
                            $this->messageManager->addErrorMessage(__('An unexpected error occurred while sending the offer to InPost. Please try again.'));
                        }
                    }
                } else {
                    $this->messageManager->addSuccessMessage(__('The offer has been saved as a draft. Uncheck "Mark as Draft" and save again to send to InPost.'));
                }

                // Check if should return to edit page (both buttons set back=continue)
                if ($this->getRequest()->getParam('back') === 'continue') {
                    return $this->_redirect('*/*/edit', ['id' => $model->getId()]);
                }

                return $this->_redirect('*/*/');
            }

            // Default redirect to index page
            return $this->_redirect('*/*/');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('Something went wrong while updating the offer: %1', $e->getMessage()));
            return $this->_redirect('*/*/edit', ['id' => $this->getRequest()->getParam('id')]);
        }
    }

    /**
     * Parse store-organization combined value
     *
     * Expects format: "store_id|organization_id"
     * Returns: [store_id, organization_id]
     *
     * @param string $value
     * @return array
     */
    private function parseStoreOrganizationValue(string $value): array
    {
        if (!str_contains($value, '|')) {
            return [null, null];
        }

        $parts = explode('|', $value, 2);

        if (count($parts) !== 2) {
            return [null, null];
        }

        $storeId = (int) trim($parts[0]);
        $organizationId = trim($parts[1]);

        if ($storeId <= 0 || ($organizationId === '' || $organizationId === '0')) {
            return [null, null];
        }

        return [$storeId, $organizationId];
    }

    /**
     * Transform InPost attributes array structure
     * 
     * Handles conversion from nested array format (from product_data)
     * to simple key-value format expected by saveOfferAttributes()
     * 
     * Input format: [0 => ['inpost_attribute_id' => X, 'value' => Y], ...]
     * Output format: [attribute_id => value, ...]
     *
     * @param array $attributes
     * @return array
     */
    private function transformInpostAttributes(array $attributes): array
    {
        if ($attributes === []) {
            return [];
        }
        
        // Check if already in correct format [attribute_id => value]
        // Correct format has numeric keys as attribute IDs, not sequential indexes
        $firstKey = array_key_first($attributes);
        $firstValue = $attributes[$firstKey];
        
        // If first value is not an array, assume already in correct format
        if (!is_array($firstValue)) {
            return $attributes;
        }
        
        // Transform from nested array to key-value
        $transformed = [];
        foreach ($attributes as $item) {
            if (!is_array($item)) {
                continue;
            }
            
            // Extract attribute ID
            $attrId = $item['inpost_attribute_id'] ?? $item['attribute_id'] ?? null;
            if (!$attrId) {
                continue;
            }
            
            // Only accept valid InPost UUID format (36 chars with hyphens)
            // Skip legacy numeric Magento attribute IDs
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string)$attrId)) {
                $this->logger->debug('Skipping non-UUID attribute ID during save', [
                    'attribute_id' => $attrId,
                    'type' => gettype($attrId)
                ]);
                continue;
            }
            
            // Extract value - try multiple possible keys
            $value = $item['value'] ?? $item['mapped_value'] ?? $item['product_value'] ?? '';
            
            // Only add non-empty values
            if ($value !== '' && $value !== null) {
                $transformed[$attrId] = $value;
            }
        }
        
        return $transformed;
    }

    /**
     * Resolve the (numeric) EAN used to look up a productization hint.
     *
     * Mirrors the EAN persistence rules: prefer the value posted from the form,
     * otherwise fall back to the configured Magento attribute mapping. InPost
     * requires a numeric EAN, so non-numeric values are ignored.
     *
     * @param array $productInfo Editable product fields extracted from the form
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param int $storeId
     * @return string|null Numeric EAN or null when unavailable/invalid
     */
    private function resolveHintEan(
        array $productInfo,
        \Magento\Catalog\Api\Data\ProductInterface $product,
        int $storeId
    ): ?string {
        $formEan = $productInfo['ean'] ?? null;
        if (!empty($formEan) && is_numeric($formEan) && ctype_digit((string) $formEan)) {
            return (string) $formEan;
        }

        $eanAttr = $this->config->getAttributeMappingEan($storeId);
        if ($eanAttr === '' || $eanAttr === '0') {
            return null;
        }

        $eanValue = $eanAttr === 'sku'
            ? $product->getSku()
            : ($product->getCustomAttribute($eanAttr)?->getValue() ?? null);

        if ($eanValue && is_numeric($eanValue) && ctype_digit((string) $eanValue)) {
            return (string) $eanValue;
        }

        return null;
    }

    /**
     * Create or update OfferProduct entry for the offer
     *
     * Category is now inherited from parent offer, not stored on product.
     *
     * @param \Inpost\VonHalsky\Model\Offer $offer
     * @param array $inpostAttributes
     * @param array $productInfo
     * @return void
     */
    private function createOrUpdateOfferProduct(\Inpost\VonHalsky\Model\Offer $offer, array $inpostAttributes, array $productInfo, ?string $hintProductId = null): void
    {
        try {
            $productId = $offer->getProductId();
            if (!$productId) {
                $this->logger->warning('Offer has no product_id, cannot create OfferProduct', [
                    'offer_id' => $offer->getId()
                ]);
                return;
            }

            // Check if OfferProduct entry already exists
            $offerProductCollection = $this->offerProductCollectionFactory->create();
            $offerProductCollection->addFieldToFilter('offer_id', $offer->getId());
            $offerProduct = $offerProductCollection->getFirstItem();

            // Create new if doesn't exist
            $isNewOfferProduct = !$offerProduct || !$offerProduct->getId();
            if ($isNewOfferProduct) {
                $offerProduct = $this->offerProductFactory->create();
                $offerProduct->setOfferId((int) $offer->getId());
            }

            // Load product data from Magento
            $product = $this->productRepository->getById($productId);

            // Productization (GOKINT-787): fetch InPost catalog hint by EAN, but
            // ONLY when creating the OfferProduct. On edit the merchant's form
            // values take precedence and the hint must never overwrite them.
            // Priority for every field: merchant form value > hint > attribute mapping.
            $hint = null;
            $productizationEnabled = $this->config->isProductizationEnabled((int) $offer->getStoreId());
            $this->logger->info('[HintAttributes] Productization check', [
                'is_new_offer_product' => $isNewOfferProduct,
                'productization_enabled' => $productizationEnabled,
                'hint_product_id_from_form' => $hintProductId,
                'store_id' => $offer->getStoreId(),
            ]);
            if ($isNewOfferProduct && $productizationEnabled) {
                $hintEan = $this->resolveHintEan($productInfo, $product, (int) $offer->getStoreId());
                $this->logger->info('[HintAttributes] Resolved EAN for hint lookup', [
                    'hint_ean' => $hintEan,
                ]);
                if ($hintEan !== null) {
                    $hint = $this->productHintService->getHintByEan($hintEan);
                    $this->logger->info('[HintAttributes] getHintByEan result', [
                        'hint_found' => $hint !== null,
                        'hint_keys' => $hint !== null ? array_keys($hint) : [],
                    ]);
                }
            }

            // Set product data
            $offerProduct->setProductId((int) $productId);
            // Name priority: merchant form value > hint > Magento product name.
            // Use !empty() (not ??) so an empty form field falls through to the hint —
            // the new product-chooser flow leaves product_name blank, which ?? would
            // otherwise treat as a valid value and store an empty name.
            if (!empty($productInfo['name'])) {
                $offerProduct->setName((string) $productInfo['name']);
            } elseif (!empty($hint['name'])) {
                $offerProduct->setName((string) $hint['name']);
            } else {
                $offerProduct->setName((string) ($product->getName() ?? ''));
            }
            $offerProduct->setSku($product->getSku() ?? '');

            // Set description - merchant form value > hint > catalog attribute mapping
            if (!empty($productInfo['description'])) {
                $offerProduct->setDescription($productInfo['description']);
            } elseif (!empty($hint['description'])) {
                $offerProduct->setDescription((string) $hint['description']);
            } else {
                $descriptionAttr = $this->config->getAttributeMappingDescription($offer->getStoreId());
                if ($descriptionAttr !== '' && $descriptionAttr !== '0') {
                    $description = $product->getCustomAttribute($descriptionAttr);
                    if ($description && $description->getValue()) {
                        $offerProduct->setDescription(strip_tags((string) $description->getValue()));
                    }
                }
            }

            // Set brand - merchant form value > hint > catalog attribute mapping
            if (!empty($productInfo['brand'])) {
                $offerProduct->setBrand($productInfo['brand']);
            } elseif (!empty($hint['brand'])) {
                $offerProduct->setBrand((string) $hint['brand']);
            } else {
                $brandAttr = $this->config->getAttributeMappingBrand($offer->getStoreId());
                if ($brandAttr !== '' && $brandAttr !== '0') {
                    $brand = $product->getCustomAttribute($brandAttr);
                    if ($brand && $brand->getValue()) {
                        $offerProduct->setBrand((string) $brand->getValue());
                    }
                }
            }

            // Set model - merchant form value > hint > catalog attribute mapping
            if (!empty($productInfo['model'])) {
                $offerProduct->setModel($productInfo['model']);
            } elseif (!empty($hint['model'])) {
                $offerProduct->setModel((string) $hint['model']);
            } else {
                $modelAttr = $this->config->getAttributeMappingModel($offer->getStoreId());
                if ($modelAttr !== '' && $modelAttr !== '0') {
                    $model = $product->getCustomAttribute($modelAttr);
                    if ($model && $model->getValue()) {
                        $offerProduct->setModel((string) $model->getValue());
                    }
                }
            }

            // Set EAN - use form data if provided, otherwise fall back to catalog with attribute mapping
            // EAN must be numeric only (validate-digits requirement)
            if (!empty($productInfo['ean'])) {
                // Validate numeric before saving
                if (is_numeric($productInfo['ean']) && ctype_digit((string)$productInfo['ean'])) {
                    $offerProduct->setEan($productInfo['ean']);
                }
            } else {
                // Fallback to catalog with attribute mapping
                $eanAttr = $this->config->getAttributeMappingEan($offer->getStoreId());
                if ($eanAttr !== '' && $eanAttr !== '0') {
                    if ($eanAttr === 'sku') {
                        // Special case: SKU is core attribute
                        $eanValue = $product->getSku();
                    } else {
                        $eanAttribute = $product->getCustomAttribute($eanAttr);
                        $eanValue = $eanAttribute && $eanAttribute->getValue() ? $eanAttribute->getValue() : null;
                    }
                    // Only save if numeric
                    if ($eanValue && is_numeric($eanValue) && ctype_digit((string)$eanValue)) {
                        $offerProduct->setEan((string)$eanValue);
                    }
                }
            }

            // Set dimension fields - merchant form value > hint > catalog attribute mapping
            // Width
            if (isset($productInfo['width'])) {
                $offerProduct->setDimensionWidth((int) $productInfo['width']);
            } elseif (($hint['dimension']['width'] ?? null) !== null) {
                $offerProduct->setDimensionWidth((int) $hint['dimension']['width']);
            } else {
                $widthAttr = $this->config->getAttributeMappingWidth($offer->getStoreId());
                if ($widthAttr !== '' && $widthAttr !== '0') {
                    $width = $product->getCustomAttribute($widthAttr);
                    if ($width && $width->getValue()) {
                        $offerProduct->setDimensionWidth((int) $width->getValue());
                    }
                }
            }

            // Height
            if (isset($productInfo['height'])) {
                $offerProduct->setDimensionHeight((int) $productInfo['height']);
            } elseif (($hint['dimension']['height'] ?? null) !== null) {
                $offerProduct->setDimensionHeight((int) $hint['dimension']['height']);
            } else {
                $heightAttr = $this->config->getAttributeMappingHeight($offer->getStoreId());
                if ($heightAttr !== '' && $heightAttr !== '0') {
                    $height = $product->getCustomAttribute($heightAttr);
                    if ($height && $height->getValue()) {
                        $offerProduct->setDimensionHeight((int) $height->getValue());
                    }
                }
            }

            // Length
            if (isset($productInfo['length'])) {
                $offerProduct->setDimensionLength((int) $productInfo['length']);
            } elseif (($hint['dimension']['length'] ?? null) !== null) {
                $offerProduct->setDimensionLength((int) $hint['dimension']['length']);
            } else {
                $lengthAttr = $this->config->getAttributeMappingLength($offer->getStoreId());
                if ($lengthAttr !== '' && $lengthAttr !== '0') {
                    $length = $product->getCustomAttribute($lengthAttr);
                    if ($length && $length->getValue()) {
                        $offerProduct->setDimensionLength((int) $length->getValue());
                    }
                }
            }

            // Weight
            if (isset($productInfo['weight'])) {
                $offerProduct->setDimensionWeight((int) $productInfo['weight']);
            } elseif (($hint['dimension']['weight'] ?? null) !== null) {
                $offerProduct->setDimensionWeight((int) $hint['dimension']['weight']);
            } else {
                $weightAttr = $this->config->getAttributeMappingWeight($offer->getStoreId());
                if ($weightAttr !== '' && $weightAttr !== '0') {
                    $weight = $product->getCustomAttribute($weightAttr);
                    if ($weight && $weight->getValue()) {
                        $offerProduct->setDimensionWeight((int) $weight->getValue());
                    }
                }
            }

            // Super Model - merchant form value > hint > catalog attribute mapping
            if (isset($productInfo['super_model']) && $productInfo['super_model'] !== null) {
                $offerProduct->setSuperModel($productInfo['super_model']);
            } elseif (!empty($hint['super_model'])) {
                $offerProduct->setSuperModel((string) $hint['super_model']);
            } else {
                $superModelAttr = $this->config->getAttributeMappingSuperModel($offer->getStoreId());
                if ($superModelAttr !== '' && $superModelAttr !== '0') {
                    $superModel = $product->getCustomAttribute($superModelAttr);
                    if ($superModel && $superModel->getValue()) {
                        $offerProduct->setSuperModel((string) $superModel->getValue());
                    }
                }
            }

            // Manufacturer Product Number - merchant form value > hint > catalog attribute mapping
            if (isset($productInfo['manufacturer_product_number']) && $productInfo['manufacturer_product_number'] !== null) {
                $offerProduct->setManufacturerProductNumber($productInfo['manufacturer_product_number']);
            } elseif (!empty($hint['manufacturer_product_number'])) {
                $offerProduct->setManufacturerProductNumber((string) $hint['manufacturer_product_number']);
            } else {
                $mpnAttr = $this->config->getAttributeMappingManufacturerProductNumber($offer->getStoreId());
                if ($mpnAttr !== '' && $mpnAttr !== '0') {
                    $mpn = $product->getCustomAttribute($mpnAttr);
                    if ($mpn && $mpn->getValue()) {
                        $offerProduct->setManufacturerProductNumber((string) $mpn->getValue());
                    }
                }
            }

            // Save the OfferProduct (category is now inherited from offer)
            $this->offerProductResource->save($offerProduct);

            $this->logger->info('OfferProduct saved', [
                'offer_product_id' => $offerProduct->getId(),
                'offer_id' => $offer->getId()
            ]);

            // Handle InPost attributes (category comes from offer now)
            $offerProductId = (int) $offerProduct->getId();
            $inpostCategoryId = $offer->getInpostCategoryId();

            // Save attributes (only if category is selected on offer and attributes provided)
            if ($inpostCategoryId !== null && $inpostCategoryId !== '' && $inpostCategoryId !== '0' && $inpostAttributes !== []) {
                $storeId = $offer->getStoreId();
                $locale = 'pl';

                $this->offerAttributeService->saveOfferAttributes(
                    $offerProductId,
                    $inpostCategoryId,
                    $inpostAttributes,
                    $locale
                );

                $this->logger->info('InPost attributes saved with category from offer', [
                    'offer_product_id' => $offerProductId,
                    'attribute_count' => count($inpostAttributes),
                    'inpost_category_id' => $inpostCategoryId
                ]);
            } elseif ($isNewOfferProduct && $inpostCategoryId !== null && $inpostCategoryId !== '' && $inpostCategoryId !== '0') {
                // New offer: category was mapped from a hint during the product chooser step.
                // Form attributes are empty on first save, so we fill them from the matching hint.
                // We resolve the candidate by EAN/name and match the offer's locked InPost category
                // (no dependency on a form-passed hint id, which is fragile to submit reliably).
                $this->logger->info('[HintAttributes] Attempting to apply hint attributes on new offer', [
                    'offer_id' => $offer->getId(),
                    'hint_product_id' => $hintProductId,
                    'inpost_category_id' => $inpostCategoryId,
                ]);

                try {
                    $ean = $offerProduct->getEan() ?: null;
                    $name = $offerProduct->getName() ?: null;
                    $hintProductObj = $hintProductId !== null
                        ? $this->productHintService->findHintProduct($ean, $name, $hintProductId)
                        : null;
                    // Fall back to matching by the offer's mapped InPost category.
                    if ($hintProductObj === null) {
                        $hintProductObj = $this->productHintService->findHintProductByCategory(
                            $ean,
                            $name,
                            (string) $inpostCategoryId
                        );
                    }

                    if ($hintProductObj !== null) {
                        $hintAttributes = $this->productHintService->extractAttributes($hintProductObj);
                        $locale = $this->config->getDefaultLanguage() ?: 'pl';
                        $attributeValues = $this->offerAttributeService->mapHintAttributesToValues(
                            $inpostCategoryId,
                            $hintAttributes,
                            $locale,
                            $this->config->isHintAttributeNameFallbackEnabled($offer->getStoreId())
                        );

                        $this->logger->info('[HintAttributes] Hint found, applying attributes', [
                            'hint_product_id' => $hintProductId,
                            'raw_attribute_count' => count($hintAttributes),
                            'mapped_attribute_count' => count($attributeValues),
                            'mapped_attributes' => $attributeValues,
                        ]);

                        if (!empty($attributeValues)) {
                            $this->offerAttributeService->saveOfferAttributes(
                                $offerProductId,
                                $inpostCategoryId,
                                $attributeValues,
                                $locale
                            );
                        }
                    } else {
                        $this->logger->warning('[HintAttributes] No hint candidate matched for new offer', [
                            'hint_product_id' => $hintProductId,
                            'ean' => $ean,
                            'name' => $name,
                            'inpost_category_id' => $inpostCategoryId,
                        ]);
                    }
                } catch (\Exception $e) {
                    // Non-critical: log and continue — attributes can be filled manually
                    $this->logger->error('[HintAttributes] Failed to apply hint attributes', [
                        'hint_product_id' => $hintProductId,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                $this->logger->info('[HintAttributes] Skipping hint attributes', [
                    'is_new_offer_product' => $isNewOfferProduct,
                    'hint_product_id' => $hintProductId,
                    'inpost_attributes_empty' => empty($inpostAttributes),
                    'inpost_category_id' => $inpostCategoryId,
                ]);
            }

            $this->logger->info('OfferProduct entry created/updated', [
                'offer_id' => $offer->getId(),
                'product_id' => $productId,
                'offer_product_id' => $offerProduct->getId()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error creating/updating OfferProduct', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Don't throw - we don't want to fail the offer save if this fails
        }
    }

    /**
     * Save manufacturer data for the offer
     *
     * @param \Inpost\VonHalsky\Model\Offer $offer
     * @param array $manufacturerData
     * @return void
     */
    private function saveManufacturerData(\Inpost\VonHalsky\Model\Offer $offer, array $manufacturerData): void
    {
        try {
            $offerId = (int) $offer->getId();

            // Check if manufacturer record already exists for this offer
            $manufacturerCollection = $this->offerManufacturerCollectionFactory->create();
            $manufacturerCollection->addFieldToFilter('offer_id', $offerId);
            $manufacturer = $manufacturerCollection->getFirstItem();

            // Create new manufacturer record if doesn't exist
            if (!$manufacturer || !$manufacturer->getId()) {
                $manufacturer = $this->offerManufacturerFactory->create();
                $manufacturer->setOfferId($offerId);
                $this->logger->info('Creating new manufacturer record for offer', [
                    'offer_id' => $offerId
                ]);
            } else {
                $this->logger->info('Updating existing manufacturer record', [
                    'offer_id' => $offerId,
                    'manufacturer_id' => $manufacturer->getId()
                ]);
            }

            // Set all manufacturer fields - always update to allow clearing values
            $manufacturer->setName($manufacturerData['name'] ?? '');
            $manufacturer->setAddressStreet($manufacturerData['address_street'] ?? '');
            $manufacturer->setAddressBuildingNumber($manufacturerData['address_building_number'] ?? '');
            $manufacturer->setAddressCity($manufacturerData['address_city'] ?? '');
            $manufacturer->setAddressPostalCode($manufacturerData['address_postal_code'] ?? '');
            $manufacturer->setAddressCountryCode($manufacturerData['address_country_code'] ?? '');
            $manufacturer->setPhone($manufacturerData['phone'] ?? '');
            $manufacturer->setEmail($manufacturerData['email'] ?? '');
            $manufacturer->setWebsite($manufacturerData['website'] ?? '');

            // Save manufacturer data
            $this->offerManufacturerResource->save($manufacturer);

            $this->logger->info('Manufacturer data saved successfully', [
                'offer_id' => $offerId,
                'manufacturer_id' => $manufacturer->getId(),
                'manufacturer_name' => $manufacturer->getName()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error saving manufacturer data', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Don't throw - we don't want to fail the offer save if manufacturer save fails
        }
    }

    /**
     * Validate offer prerequisites for sending to InPost
     * Updated for category-based attribute validation
     *
     * @param \Inpost\VonHalsky\Model\Offer $offer
     * @return array Array of error messages or empty array if valid
     */
    private function validateOfferForInpostSend(\Inpost\VonHalsky\Model\Offer $offer): array
    {
        $errors = [];

        // 1. Check if offer has a product assigned
        $offerProductCollection = $this->offerProductCollectionFactory->create();
        $offerProductCollection->addFieldToFilter('offer_id', $offer->getId());
        $offerProduct = $offerProductCollection->getFirstItem();

        if (!$offerProduct || !$offerProduct->getId()) {
            $errors[] = __('Offer must have an assigned Magento product.');
            return $errors; // No point checking further
        }

        // 2-4. Use centralized validation service
        $validationErrors = $this->offerAttributeService->validateOfferForSend($offer, $offerProduct);
        
        // Wrap validation errors in __() for translation
        foreach ($validationErrors as $error) {
            $errors[] = __($error);
        }

        return $errors;
    }

    /**
     * Create or update offer stock from Magento product inventory
     */
    private function createOrUpdateOfferStock(Offer $offer): void
    {
        $productId = $offer->getProductId();
        if (!$productId) {
            return;
        }

        try {
            $stockCollection = $this->offerStockCollectionFactory->create();
            $stockCollection->addFieldToFilter('offer_id', $offer->getId());
            $offerStock = $stockCollection->getFirstItem();

            if (!$offerStock->getId()) {
                $offerStock = $this->offerStockFactory->create();
                $offerStock->setOfferId((int)$offer->getId());
            }

            $qty = (int)$this->stockState->getStockQty($productId);
            $offerStock->setQuantity($qty);
            $offerStock->setUnit('UNIT');
            $this->offerStockResource->save($offerStock);

            $this->logger->info('Offer stock initialized from Magento', [
                'offer_id' => $offer->getId(),
                'product_id' => $productId,
                'quantity' => $qty
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Error initializing offer stock', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Create or update offer price from Magento product price
     */
    private function createOrUpdateOfferPrice(Offer $offer): void
    {
        $productId = $offer->getProductId();
        if (!$productId) {
            return;
        }

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return;
        }

        try {
            $priceCollection = $this->offerPriceCollectionFactory->create();
            $priceCollection->addFieldToFilter('offer_id', $offer->getId());
            $offerPrice = $priceCollection->getFirstItem();

            if (!$offerPrice->getId()) {
                $offerPrice = $this->offerPriceFactory->create();
                $offerPrice->setOfferId((int)$offer->getId());
            }

            $price = (float)$product->getPrice();
            if ($price > 0) {
                $offerPrice->setGrossPriceAmount($price);
                $offerPrice->setGrossPriceCurrency('PLN');
                $this->offerPriceResource->save($offerPrice);

                $this->logger->info('Offer price initialized from Magento', [
                    'offer_id' => $offer->getId(),
                    'product_id' => $productId,
                    'price' => $price
                ]);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error initializing offer price', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

}