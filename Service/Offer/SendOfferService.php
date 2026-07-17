<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Model\Offer;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock\CollectionFactory as OfferStockCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice\CollectionFactory as OfferPriceCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer\CollectionFactory as OfferManufacturerCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferAttribute\CollectionFactory as OfferAttributeCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory as CategoryLinkCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory as CategoryAttributeCollectionFactory;
use Inpost\VonHalsky\Model\Config\Source\OfferStatus;
use Inpost\VonHalsky\Model\Config\Source\ValidationStatus as ValidationStatusSource;
use Inpost\VonHalsky\Service\Api\OffersService;
use Inpost\VonHalsky\Service\Offer\OfferErrorHandler;
use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Api\OfferGpsrRepositoryInterface;
use Inpost\VonHalsky\Logger\DebugLogger;
use InpostApi\Model\CommandStatus;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class SendOfferService
{
    public function __construct(
        private readonly OfferResource $offerResource,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly OfferStockCollectionFactory $offerStockCollectionFactory,
        private readonly OfferPriceCollectionFactory $offerPriceCollectionFactory,
        private readonly OfferManufacturerCollectionFactory $offerManufacturerCollectionFactory,
        private readonly OfferAttributeCollectionFactory $offerAttributeCollectionFactory,
        private readonly CategoryLinkCollectionFactory $categoryLinkCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly CategoryAttributeCollectionFactory $categoryAttributeCollectionFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly OffersService $offersService,
        private readonly ImageAttachmentService $imageAttachmentService,
        private readonly OfferAttributeService $offerAttributeService,
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger,
        private readonly OfferErrorHandler $offerErrorHandler,
        private readonly OfferGpsrRepositoryInterface $gpsrRepository,
        private readonly DebugLogger $debugLogger
    ) {
    }

    /**
     * Send offer to InPost API
     *
     * @param Offer $offer
     * @param bool $skipImages Skip image uploads (default: false)
     * @return array Result array with success status and message
     */
    public function sendOffer(Offer $offer, bool $skipImages = false): array
    {
        try {
            // Validate offer before sending
            $offerProductCollection = $this->offerProductCollectionFactory->create();
            $offerProductCollection->addFieldToFilter('offer_id', $offer->getId());
            $offerProduct = $offerProductCollection->getFirstItem();

            if (!$offerProduct || !$offerProduct->getId()) {
                return [
                    'success' => false,
                    'message' => 'Offer must have an assigned product data. Please save the offer first.'
                ];
            }

            // Run validation
            $validationErrors = $this->offerAttributeService->validateOfferForSend($offer, $offerProduct);
            if ($validationErrors !== []) {
                $errorMessage = 'Offer validation failed: ' . implode('; ', $validationErrors);
                $this->logger->warning('Offer validation failed before send', [
                    'offer_id' => $offer->getId(),
                    'errors' => $validationErrors
                ]);

                // Save validation errors to database for display in admin panel
                $validationData = [
                    'status' => 'error',
                    'errors' => $validationErrors,
                    'checked_at' => date('Y-m-d H:i:s')
                ];
                // Use direct SQL update to avoid overwriting InPost-managed fields (status from sync)
                $connection = $this->offerResource->getConnection();
                $connection->update(
                    $this->offerResource->getMainTable(),
                    [
                        'inpost_validation' => json_encode($validationData),
                        'inpost_validation_status' => ValidationStatusSource::STATUS_ERRORS,
                        'updated_at' => new \Zend_Db_Expr('NOW()')
                    ],
                    ['entity_id = ?' => $offer->getId()]
                );

                return [
                    'success' => false,
                    'message' => $errorMessage
                ];
            }

            // Check if this is a new offer (no inpost_offer_id) or existing offer
            $isNewOffer = $offer->getInpostOfferId() === null || $offer->getInpostOfferId() === '' || $offer->getInpostOfferId() === '0';

            // Build offer data for API
            $offerData = $this->buildOfferData($offer);

            // Log full offer data when extended logs enabled
            if ($this->configHelper->isExtendedLogsEnabled()) {
                $this->debugLogger->info('Full offer data being sent to InPost API', [
                    'offer_id' => $offer->getId(),
                    'inpost_offer_id' => $offer->getInpostOfferId(),
                    'is_new_offer' => $isNewOffer,
                    'offer_data' => json_encode($offerData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                ]);
            }

            if ($isNewOffer) {
                // Create new offer
                $result = $this->offersService->createOffer($offerData, $offer->getData('language') ?: 'pl');

                if (!($result['success'] ?? false)) {
                    throw new \Exception('InPost API error: ' . ($result['error'] ?? 'Unknown error'));
                }

                $createdModel = $result['data'] ?? null; // InpostApi\Model\OfferCreated
                $createdOfferId = ($createdModel && method_exists($createdModel, 'getOfferId')) ? $createdModel->getOfferId() : null;
                $createdCommandId = ($createdModel && method_exists($createdModel, 'getCommandId')) ? $createdModel->getCommandId() : null;

                if (!$createdOfferId) {
                    throw new \Exception('Failed to create offer in InPost API - no offerId in response');
                }

                if (!$createdCommandId) {
                    throw new \Exception('Failed to create offer in InPost API - no commandId in response');
                }

                // Offer creation is asynchronous: the API returns an offerId and a commandId,
                // but the offer is NOT confirmed created until the command resolves to SUCCESS.
                // Store the command and mark it PENDING; the SyncPendingCommands cron polls the
                // command status endpoint and finalizes (SUCCESS) or re-creates (FAILURE).
                // Note: command_retry_count is intentionally left untouched here so the poller's
                // retry accounting survives the re-create it triggers.
                $offer->setInpostOfferId($createdOfferId);
                $offer->setInpostCommandId($createdCommandId);
                $offer->setCommandStatus(CommandStatus::PENDING);
                $offer->setData('status', OfferStatus::STATUS_SENT);
                $this->offerResource->save($offer);

                $this->logger->info('Offer create command submitted to InPost API, awaiting confirmation', [
                    'offer_id' => $offer->getId(),
                    'inpost_offer_id' => $createdOfferId,
                    'command_id' => $createdCommandId,
                    'command_status' => CommandStatus::PENDING,
                    'status' => OfferStatus::STATUS_SENT
                ]);

                $message = 'Offer create request submitted to InPost API (ID: ' . $createdOfferId
                    . '). Creation is pending confirmation and will be finalized automatically.';
            } else {
                // Update existing offer using PATCH
                $this->logger->info('Updating existing offer in InPost API using PATCH', [
                    'offer_id' => $offer->getId(),
                    'inpost_offer_id' => $offer->getInpostOfferId(),
                    'status' => $offerData['product']['status'] ?? null,
                    'ean' => $offerData['product']['ean'] ?? null
                ]);

                try {
                    $result = $this->offersService->patchOffer(
                        $offer->getInpostOfferId(),
                        $offerData,
                        $offer->getData('language') ?: 'pl'
                    );

                    if (!($result['success'] ?? false)) {
                        throw new \Exception('InPost API error: ' . ($result['error'] ?? 'Unknown error'));
                    }

                    $this->logger->info('Offer updated successfully in InPost API', [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId()
                    ]);

                    $message = 'Offer has been updated successfully in InPost API (ID: ' . $offer->getInpostOfferId() . ').';
                } catch (\Exception $e) {
                    // Log the error but don't fail the entire process
                    $this->logger->error('Failed to update offer in InPost API', [
                        'offer_id' => $offer->getId(),
                        'inpost_offer_id' => $offer->getInpostOfferId(),
                        'error' => $e->getMessage()
                    ]);

                    throw new \Exception('Failed to update offer in InPost API: ' . $e->getMessage(), $e->getCode(), $e);
                }
            }

            // Reset require_api_sync flag and set last_api_sync_at after successful API call
            // Use direct SQL update to avoid overwriting InPost-managed fields (status, inpost_validation)
            $connection = $this->offerResource->getConnection();

            // Reload offer to get current status for validation_status computation
            $this->offerResource->load($offer, $offer->getId());

            // Clear validation errors in memory since API call succeeded
            // (must be done BEFORE computeValidationStatus() which reads from memory)
            $offer->setData('inpost_validation', null);

            $connection->update(
                $this->offerResource->getMainTable(),
                [
                    'require_api_sync' => 0,
                    'last_api_sync_at' => date('Y-m-d H:i:s'),
                    'inpost_validation' => null,
                    'inpost_validation_status' => $offer->computeValidationStatus(),
                    'updated_at' => new \Zend_Db_Expr('NOW()')
                ],
                ['entity_id = ?' => $offer->getId()]
            );

            // Images are included in the offer payload via buildOfferData(), no separate upload needed
            $this->logger->info('Images included in offer payload', [
                'offer_id' => $offer->getId(),
                'inpost_offer_id' => $offer->getInpostOfferId()
            ]);

            return [
                'success' => true,
                'message' => $message,
                'inpost_offer_id' => $offer->getInpostOfferId()
            ];

        } catch (\Exception $e) {
            // Use OfferErrorHandler to provide user-friendly message and detailed logging
            return $this->offerErrorHandler->handleException($e, [
                'offer_id' => $offer->getId(),
                'inpost_offer_id' => $offer->getInpostOfferId(),
                'operation' => 'send_offer',
            ]);
        }
    }

    /**
     * Build offer data for InPost API from database tables
     */
    private function buildOfferData(Offer $offer): array
    {
        $offerId = $offer->getId();

        // Get product data
        $productCollection = $this->offerProductCollectionFactory->create();
        $productCollection->addFieldToFilter('offer_id', $offerId);
        $product = $productCollection->getFirstItem();

        // Get stock data
        $stockCollection = $this->offerStockCollectionFactory->create();
        $stockCollection->addFieldToFilter('offer_id', $offerId);
        $stock = $stockCollection->getFirstItem();

        // Get price data
        $priceCollection = $this->offerPriceCollectionFactory->create();
        $priceCollection->addFieldToFilter('offer_id', $offerId);
        $price = $priceCollection->getFirstItem();

        // Get manufacturer data
        $manufacturerCollection = $this->offerManufacturerCollectionFactory->create();
        $manufacturerCollection->addFieldToFilter('offer_id', $offerId);
        $manufacturer = $manufacturerCollection->getFirstItem();

        // Get attributes data
        $attributesCollection = $this->offerAttributeCollectionFactory->create();
        $attributesCollection->addFieldToFilter('offer_product_id', $product->getId());

        // Get InPost category ID from product's category mapping
        $inpostCategoryId = $this->getInpostCategoryId($offer);

        // Get store ID for attribute mapping
        $storeId = $offer->getStoreId();

        // Get mapped attribute codes from configuration
        $nameAttribute = $this->configHelper->getAttributeMappingName($storeId);
        $brandAttribute = $this->configHelper->getAttributeMappingBrand($storeId);
        $descriptionAttribute = $this->configHelper->getAttributeMappingDescription($storeId);
        $modelAttribute = $this->configHelper->getAttributeMappingModel($storeId);
        $eanAttribute = $this->configHelper->getAttributeMappingEan($storeId);

        // Get Magento product for attribute reading
        $magentoProduct = null;
        if ($offer->getProductId()) {
            try {
                $magentoProduct = $this->productRepository->getById($offer->getProductId());
            } catch (\Exception $e) {
                $this->logger->warning('Could not load Magento product for offer', [
                    'offer_id' => $offer->getId(),
                    'product_id' => $offer->getProductId(),
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Build product info - prioritize DB values over attribute mappings
        // No hardcoded defaults - let API validation catch missing required fields
        $productInfo = [
            'categoryId' => $inpostCategoryId ?: 'c9075ccc-6599-51b8-9d45-429538606067',
        ];

        // name - prioritize DB value, no hardcoded default
        $name = $product->getName();
        if (!$name && $nameAttribute) {
            $name = $this->getProductAttributeValue($magentoProduct, $nameAttribute);
        }
        if ($name) {
            $productInfo['name'] = $name;
        }

        // description - prioritize DB value, no hardcoded default
        $description = $product->getDescription();
        if (!$description && $descriptionAttribute) {
            $description = $this->getProductAttributeValue($magentoProduct, $descriptionAttribute);
        }
        if ($description) {
            $productInfo['description'] = $description;
        }

        // brand - prioritize DB value, no hardcoded default
        $brand = $product->getBrand();
        if (!$brand && $brandAttribute) {
            $brand = $this->getProductAttributeValue($magentoProduct, $brandAttribute);
        }
        if ($brand) {
            $productInfo['brand'] = $brand;
        }

        // model - prioritize DB value (optional field)
        $model = $product->getModel();
        if (!$model && $modelAttribute) {
            $model = $this->getProductAttributeValue($magentoProduct, $modelAttribute);
        }
        if ($model) {
            $productInfo['model'] = $model;
        }

        // SKU: Always use database value first, Magento product as fallback (no configuration)
        if ($product->getSku()) {
            $productInfo['sku'] = $product->getSku();
        } elseif ($magentoProduct && $magentoProduct->getSku()) {
            $productInfo['sku'] = $magentoProduct->getSku();
        }

        // Prioritize database value over Magento attribute for EAN
        if ($product->getEan()) {
            $productInfo['ean'] = $product->getEan();
        } else {
            $eanValue = $this->getProductAttributeValue($magentoProduct, $eanAttribute);
            if ($eanValue) {
                $productInfo['ean'] = $eanValue;
            }
        }

        // Build dimension object - API requires ALL fields or none (incomplete dimension causes errors)
        $hasCompleteDimensions =
            $product->getDimensionWidth() !== null && $product->getDimensionWidth() > 0 &&
            $product->getDimensionHeight() !== null && $product->getDimensionHeight() > 0 &&
            $product->getDimensionLength() !== null && $product->getDimensionLength() > 0 &&
            $product->getDimensionWeight() !== null && $product->getDimensionWeight() > 0;

        if ($hasCompleteDimensions) {
            // All dimension fields present - send complete dimension object
            $productInfo['dimension'] = [
                'width' => (int)$product->getDimensionWidth(),
                'height' => (int)$product->getDimensionHeight(),
                'length' => (int)$product->getDimensionLength(),
                'weight' => (int)$product->getDimensionWeight()
            ];

            $this->logger->info('Added complete dimension data to offer', [
                'offer_id' => $offer->getId(),
                'dimension' => $productInfo['dimension']
            ]);
        } else {
            // Incomplete dimension data - skip dimension entirely (safe for PATCH, required fields for CREATE)
            $partialFields = [];
            if ($product->getDimensionWidth() > 0) $partialFields[] = 'width';
            if ($product->getDimensionHeight() > 0) $partialFields[] = 'height';
            if ($product->getDimensionLength() > 0) $partialFields[] = 'length';
            if ($product->getDimensionWeight() > 0) $partialFields[] = 'weight';

            if ($partialFields !== []) {
                $this->logger->warning('Incomplete dimension data detected, skipping dimension in API payload', [
                    'offer_id' => $offer->getId(),
                    'partial_fields' => $partialFields,
                    'message' => 'All four dimension fields (width, height, length, weight) are required. Provide all or leave all empty.'
                ]);
            }
        }

        // Build attributes array from both stored data and direct product mapping
        $attributes = [];

        // First, get attributes from stored offer_attribute table
        foreach ($attributesCollection as $attribute) {
            if ($attribute->getAttributeValues()) {
                $attributeValues = json_decode((string) $attribute->getAttributeValues(), true);
                if ($attributeValues) {
                    // Ensure values are strings as required by schema
                    $stringValues = array_map(static fn($v): string => (string)$v, (array)$attributeValues);
                    $attributes[$attribute->getInpostAttributeId()] = [
                        'id' => $attribute->getInpostAttributeId(),
                        'values' => $stringValues
                    ];
                }
            }
        }

        // Then, fill in attributes from Magento product mappings — but only for attributes
        // not already set manually by the user in offer_attribute table (user data takes priority)
        if ($magentoProduct && $inpostCategoryId) {
            $productAttributes = $this->buildAttributesFromProduct($magentoProduct, $inpostCategoryId);
            foreach ($productAttributes as $attr) {
                $attributes[$attr['id']] ??= $attr; // Add only if not already set by user (GOKINT-774)
            }
        }

        // Convert associative array back to indexed array and validate required attributes
        $attributes = array_values($attributes);

        // Filter out any attributes with non-UUID IDs (legacy numeric IDs from Magento)
        // Only send attributes with valid InPost UUID format
        $attributes = array_values(array_filter($attributes, function($attr) use ($offer): bool {
            $isValid = isset($attr['id']) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string)$attr['id']);

            if (!$isValid && isset($attr['id'])) {
                $this->logger->warning('Filtering out non-UUID attribute from offer payload', [
                    'offer_id' => $offer->getId(),
                    'attribute_id' => $attr['id'],
                    'attribute_values' => $attr['values'] ?? []
                ]);
            }

            return $isValid;
        }));

        if ($attributes !== []) {
            // Validate required attributes before adding to product info
            if ($inpostCategoryId) {
                $missingRequired = $this->validateRequiredAttributes($attributes, $inpostCategoryId);
                if ($missingRequired !== []) {
                    $this->logger->warning('Missing required attributes for offer', [
                        'offer_id' => $offer->getId(),
                        'inpost_category_id' => $inpostCategoryId,
                        'missing_attributes' => $missingRequired
                    ]);
                }
            }

            $productInfo['attributes'] = $attributes;

            // Log attribute data for debugging
            $this->logger->info('Building offer data with attributes', [
                'offer_id' => $offer->getId(),
                'product_id' => $magentoProduct ? $magentoProduct->getId() : null,
                'inpost_category_id' => $inpostCategoryId,
                'attributes_count' => count($attributes),
                'sample_attribute_id' => $attributes[0]['id'] ?? null
            ]);
        }

        // Build stock info
        // API expects: UNIT | PAIR | SET | OTHER
        $allowedUnits = ['UNIT', 'PAIR', 'SET', 'OTHER'];
        $stockUnit = strtoupper((string)($stock->getUnit() ?: 'UNIT'));

        // Validate and fallback to UNIT if invalid
        if (!in_array($stockUnit, $allowedUnits, true)) {
            $this->logger->warning('Invalid stock unit, using UNIT as fallback', [
                'offer_id' => $offer->getId(),
                'invalid_unit' => $stock->getUnit(),
                'fallback_unit' => 'UNIT'
            ]);
            $stockUnit = 'UNIT';
        }

        $stockInfo = [
            'quantity' => $stock->getQuantity(),
            'unit' => $stockUnit
        ];

        // Build price info
        $priceInfo = [
            'grossPrice' => [
                'amount' => $price->getGrossPriceAmount() !== null ? (float)$price->getGrossPriceAmount() : null,
                'currency' => $price->getGrossPriceCurrency() ?: 'PLN'
            ],
            'taxRateInfo' => '23%'
        ];

        // Validate required stock and price values
//        if ($stockInfo['quantity'] === null || $stockInfo['quantity'] < 0) {
//            throw new \InvalidArgumentException(
//                'Stock quantity is required. Please ensure the Magento product has stock configured.'
//            );
//        }

        if ($priceInfo['grossPrice']['amount'] === null || $priceInfo['grossPrice']['amount'] <= 0) {
            throw new \InvalidArgumentException(
                'Price is required. Please ensure the Magento product has a price configured.'
            );
        }

        // Build offer data structure
        $offerData = [
            'product' => $productInfo,
            'stock' => $stockInfo,
            'price' => $priceInfo
        ];

        // Add optional fields if available
        if ($offer->getData('external_id')) {
            $offerData['externalId'] = $offer->getData('external_id');
        }

        if ($offer->getShippingTime()) {
            // shippingTime must be an object: { daysToShip: int }
            $offerData['shippingTime'] = ['daysToShip' => (int)$offer->getShippingTime()];
        }

        if ($offer->getAffiliationProductUrl()) {
            $offerData['affiliationProductUrl'] = $offer->getAffiliationProductUrl();
        }

        // Add optional product fields (super_model, manufacturer_product_number)
        if ($product->getSuperModel()) {
            $productInfo['superModel'] = (string)$product->getSuperModel();
        }

        if ($product->getManufacturerProductNumber()) {
            $productInfo['manufacturerProductNumber'] = (string)$product->getManufacturerProductNumber();
        }

        // Update product in offerData after adding optional fields
        $offerData['product'] = $productInfo;

        // Add post-sale policies if available
        $postSale = [];
        if ($offer->getPostSaleReturnPolicy()) {
            $postSale['returnPolicy'] = ['description' => (string)$offer->getPostSaleReturnPolicy()];
        }
        if ($offer->getPostSaleComplaintPolicy()) {
            $postSale['complaintPolicy'] = ['description' => (string)$offer->getPostSaleComplaintPolicy()];
        }
        if ($postSale !== []) {
            $offerData['postSale'] = $postSale;
        }

        // Add GPSR (General Product Safety Regulation) info if available
        $gpsr = [];

        // Load GPSR data from separate entity (new structure) - must load first to check requirements
        $gpsrEntity = $this->gpsrRepository->getByOfferId((int)$offer->getId());
        $requiresGpsrInfo = !$gpsrEntity->getDoesNotRequireInfo();

        // Manufacturer information (required for EU GPSR compliance)
        // Note: $manufacturer is loaded from database at line 236
        if ($manufacturer && $manufacturer->getId()) {
            $hasName = !empty($manufacturer->getName());
            $hasEmail = !empty($manufacturer->getEmail());

            // Validate manufacturer completeness based on GPSR requirements
            if ($requiresGpsrInfo) {
                // GPSR compliance required: manufacturer MUST have both name and email
                if (!$hasName || !$hasEmail) {
                    throw new \InvalidArgumentException(
                        'Manufacturer name and email are required for GPSR compliance. ' .
                        'This product requires GPSR information, but manufacturer data is incomplete. ' .
                        'Please complete manufacturer information or mark the product as exempt ' .
                        '(does not require GPSR info) if introduced before December 13, 2024.'
                    );
                }
            } else {
                // GPSR exempt: manufacturer optional, but if ANY data provided, must be complete
                // Skip manufacturer if both name and email are empty (no data to send)
                if (!$hasName && !$hasEmail) {
                    $this->logger->info('No manufacturer data provided for GPSR-exempt product, skipping manufacturer', [
                        'offer_id' => $offer->getId(),
                        'manufacturer_id' => $manufacturer->getId()
                    ]);
                    $manufacturer = null;
                } elseif (($hasName || $hasEmail) && (!$hasName || !$hasEmail)) {
                    $this->logger->warning('Manufacturer data incomplete for GPSR-exempt product, skipping manufacturer', [
                        'offer_id' => $offer->getId(),
                        'manufacturer_id' => $manufacturer->getId(),
                        'has_name' => $hasName,
                        'has_email' => $hasEmail,
                        'requires_gpsr_info' => $requiresGpsrInfo
                    ]);
                    // Set to null to skip incomplete manufacturer for exempt products
                    $manufacturer = null;
                }
            }

            // Build manufacturer data if complete
            if ($manufacturer) {
                $manufacturerData = [
                    'name' => (string)$manufacturer->getName(),
                    'email' => (string)$manufacturer->getEmail()
                ];

                // Manufacturer address (optional)
                // Validate ALL required address fields are present
                $hasCompleteAddress =
                    $manufacturer->getAddressStreet() &&
                    $manufacturer->getAddressBuildingNumber() &&
                    $manufacturer->getAddressPostalCode() &&
                    $manufacturer->getAddressCity() &&
                    $manufacturer->getAddressCountryCode();

                if ($hasCompleteAddress) {
                    // Only add address if all required fields are present
                    $manufacturerData['address'] = [
                        'street' => (string)$manufacturer->getAddressStreet(),
                        'building' => (string)$manufacturer->getAddressBuildingNumber(),
                        'postCode' => (string)$manufacturer->getAddressPostalCode(),
                        'city' => (string)$manufacturer->getAddressCity(),
                        'countryCode' => strtoupper((string)$manufacturer->getAddressCountryCode())
                    ];
                } else {
                    // Log warning about incomplete address (optional field)
                    $this->logger->warning('Incomplete manufacturer address, omitting address from offer', [
                        'offer_id' => $offer->getId(),
                        'manufacturer_id' => $manufacturer->getId(),
                        'has_street' => (bool)$manufacturer->getAddressStreet(),
                        'has_building' => (bool)$manufacturer->getAddressBuildingNumber(),
                        'has_postal_code' => (bool)$manufacturer->getAddressPostalCode(),
                        'has_city' => (bool)$manufacturer->getAddressCity(),
                        'has_country_code' => (bool)$manufacturer->getAddressCountryCode()
                    ]);
                }

                // Optional contact information
                if ($manufacturer->getPhone()) {
                    $manufacturerData['phone'] = (string)$manufacturer->getPhone();
                }
                if ($manufacturer->getWebsite()) {
                    $manufacturerData['website'] = (string)$manufacturer->getWebsite();
                }

                // Add manufacturer to GPSR
                $gpsr['manufacturer'] = $manufacturerData;

                $this->logger->info('Added manufacturer data to GPSR', [
                    'offer_id' => $offer->getId(),
                    'manufacturer_name' => $manufacturer->getName(),
                    'manufacturer_email' => $manufacturer->getEmail(),
                    'requires_gpsr_info' => $requiresGpsrInfo
                ]);
            }
        } elseif ($requiresGpsrInfo) {
            // GPSR required but no manufacturer data at all
            throw new \InvalidArgumentException(
                'Manufacturer information is required for GPSR compliance. ' .
                'This product requires GPSR information, but no manufacturer data is available. ' .
                'Please add manufacturer information or mark the product as exempt ' .
                '(does not require GPSR info) if introduced before December 13, 2024.'
            );
        }

        // Batch number
        if ($gpsrEntity->getBatchNumber()) {
            $gpsr['batchNumber'] = (string)$gpsrEntity->getBatchNumber();
        }

        // CE marking
        if ($gpsrEntity->getCeMarking()) {
            $gpsr['ceMarking'] = (bool)$gpsrEntity->getCeMarking();
        }

        // Safety information
        if ($gpsrEntity->getSafetyInformation()) {
            $gpsr['safetyInformation'] = (string)$gpsrEntity->getSafetyInformation();
        }

        // Does not require GPSR info flag
        if ($gpsrEntity->getDoesNotRequireInfo()) {
            $gpsr['doesNotRequireGpsrInfo'] = (bool)$gpsrEntity->getDoesNotRequireInfo();
        }

        if ($gpsr !== []) {
            $offerData['gpsr'] = $gpsr;

            $this->logger->info('Added GPSR data to offer', [
                'offer_id' => $offer->getId(),
                'gpsr_fields' => array_keys($gpsr)
            ]);
        }

        // Add images to offer payload (new API format with priority = Magento position order)
        if ($magentoProduct) {
            $images = $this->buildImagesPayload($magentoProduct);
            if ($images !== []) {
                $offerData['images'] = $images;
            }
        }

        return $offerData;
    }

    /**
     * Build images array for InPost API payload
     *
     * Maps Magento media gallery entries to InPost image format,
     * preserving position order as priority (lower position = lower priority number = displayed first).
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return array
     */
    private function buildImagesPayload(\Magento\Catalog\Api\Data\ProductInterface $product): array
    {
        try {
            $store = $this->storeManager->getStore();
            $mediaUrl = $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA);

            $images = [];
            $mediaGalleryEntries = $product->getMediaGalleryEntries();

            if ($mediaGalleryEntries) {
                foreach ($mediaGalleryEntries as $entry) {
                    if ($entry->isDisabled()) {
                        continue;
                    }
                    $file = $entry->getFile();
                    if ($file) {
                        $images[] = [
                            'position' => $entry->getPosition() ?? 0,
                            'fileName' => basename($file),
                            'fileUrl'  => $mediaUrl . 'catalog/product' . $file,
                        ];
                    }
                }
            }

            usort($images, fn($a, $b) => $a['position'] <=> $b['position']);

            $result = [];
            foreach ($images as $i => $img) {
                $result[] = [
                    'fileName' => $img['fileName'],
                    'fileUrl'  => $img['fileUrl'],
                    'priority' => $i + 1,
                ];
            }

            return $result;
        } catch (\Exception $e) {
            $this->logger->warning('Error building images payload', [
                'product_id' => $product->getId(),
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get InPost category ID directly from offer
     *
     * Category is now stored at offer level (inpost_category_id column)
     * instead of requiring lookup through product → category_mapping FK
     */
    private function getInpostCategoryId(Offer $offer): ?string
    {
        try {
            $categoryId = $offer->getInpostCategoryId();

            if (!$categoryId) {
                $this->logger->warning('Offer missing InPost category ID', [
                    'offer_id' => $offer->getId(),
                    'product_id' => $offer->getProductId()
                ]);
            }

            return $categoryId;

        } catch (\Exception $e) {
            $this->logger->error('Error getting InPost category ID: ' . $e->getMessage(), [
                'offer_id' => $offer->getId(),
                'exception' => $e
            ]);

            return null;
        }
    }

    /**
     * Get product attribute value with fallback handling
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface|null $product
     * @param string $attributeCode
     * @return string|null
     */
    private function getProductAttributeValue($product, string $attributeCode): ?string
    {
        if (!$product || ($attributeCode === '' || $attributeCode === '0')) {
            return null;
        }

        try {
            $value = $product->getData($attributeCode);

            // Handle short_description fallback for description attribute
            if (empty($value) && $attributeCode === 'description') {
                $value = $product->getData('short_description');
            }

            return $value ? (string)$value : null;

        } catch (\Exception $e) {
            $this->logger->warning('Error getting product attribute value', [
                'attribute_code' => $attributeCode,
                'product_id' => $product->getId(),
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Build attributes array directly from Magento product using category attribute mappings
     *
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @param string $inpostCategoryId
     * @return array Array of AttributeValue objects: [['id' => 'uuid', 'values' => ['value1', 'value2']], ...]
     */
    private function buildAttributesFromProduct($product, string $inpostCategoryId): array
    {
        $attributes = [];

        try {
            // Get category-attribute mappings for this InPost category
            $categoryMappingCollection = $this->categoryMappingCollectionFactory->create();
            $categoryMappingCollection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
            $categoryMapping = $categoryMappingCollection->getFirstItem();

            if (!$categoryMapping->getId()) {
                $this->logger->debug('No category mapping found for InPost category', [
                    'inpost_category_id' => $inpostCategoryId,
                    'product_id' => $product->getId()
                ]);
                return $attributes;
            }

            // Get all category attributes for this mapping (only mapped ones)
            $categoryAttributeCollection = $this->categoryAttributeCollectionFactory->create();
            $categoryAttributeCollection->addFieldToFilter('category_mapping_id', $categoryMapping->getId());
            $categoryAttributeCollection->addFieldToFilter('magento_attribute_code', ['notnull' => true]);
            $categoryAttributeCollection->addFieldToFilter('magento_attribute_code', ['neq' => '']);
            $categoryAttributeCollection->joinAttributeData(); // Join to get InPost attribute UUID

            foreach ($categoryAttributeCollection as $catAttr) {
                $magentoAttributeCode = $catAttr->getMagentoAttributeCode();
                $inpostAttributeId = $catAttr->getData('attribute_inpost_id'); // Get UUID from joined inpost_attribute table

                if (!$magentoAttributeCode || !$inpostAttributeId) {
                    continue;
                }

                // Get attribute value from product
                $attributeValue = $product->getCustomAttribute($magentoAttributeCode);
                if (!$attributeValue || $attributeValue->getValue() === null || $attributeValue->getValue() === '') {
                    continue; // Skip attributes with no value
                }

                $productValue = $attributeValue->getValue();

                // For select/multiselect attributes getCustomAttribute()->getValue() returns the numeric
                // option_id (e.g. 2097) instead of the human-readable label. Use getAttributeText() to
                // get the actual label; fall back to raw value for non-select attribute types (GOKINT-774)
                $textValue = $product->getAttributeText($magentoAttributeCode);
                if ($textValue !== false && $textValue !== null && $textValue !== '') {
                    $productValue = $textValue;
                }

                $values = is_array($productValue) ? $productValue : [$productValue];

                // Map Magento attribute values to InPost values if mapping exists
                $mappedValues = $this->mapAttributeValues($inpostAttributeId, $values, $magentoAttributeCode);

                if ($mappedValues !== []) {
                    // Ensure all values are strings as required by API schema
                    $stringValues = array_map(static fn($v): string => (string)$v, $mappedValues);

                    $attributes[] = [
                        'id' => $inpostAttributeId,
                        'values' => $stringValues
                    ];
                }
            }

            $this->logger->debug('Built attributes from product', [
                'product_id' => $product->getId(),
                'inpost_category_id' => $inpostCategoryId,
                'attributes_found' => count($attributes)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error building attributes from product', [
                'product_id' => $product->getId(),
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage()
            ]);
        }

        return $attributes;
    }

    /**
     * Map Magento attribute values to InPost attribute values using value mappings
     *
     * @param string $inpostAttributeId
     * @param array $magentoValues
     * @param string $magentoAttributeCode
     * @return array Original values (AttributeValueMapping feature removed)
     */
    private function mapAttributeValues(string $inpostAttributeId, array $magentoValues, string $magentoAttributeCode): array
    {
        // AttributeValueMapping is no longer used, return original values
        return $magentoValues;
    }

    /**
     * Validate that all required category attributes have values in the attributes array
     *
     * @param array $attributes Array of AttributeValue objects
     * @param string $inpostCategoryId
     * @return array Array of missing required attribute names (empty if all present)
     */
    private function validateRequiredAttributes(array $attributes, string $inpostCategoryId): array
    {
        $missingAttributes = [];

        try {
            // Get category mapping
            $categoryMappingCollection = $this->categoryMappingCollectionFactory->create();
            $categoryMappingCollection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
            $categoryMapping = $categoryMappingCollection->getFirstItem();

            if (!$categoryMapping->getId()) {
                return $missingAttributes; // Can't validate if no mapping
            }

            // Get required category attributes
            $categoryAttributeCollection = $this->categoryAttributeCollectionFactory->create();
            $categoryAttributeCollection->addFieldToFilter('category_mapping_id', $categoryMapping->getId());
            $categoryAttributeCollection->addFieldToFilter('required', 1);
            $categoryAttributeCollection->joinAttributeData(); // Join to get attribute name and UUID

            // Build set of provided attribute IDs
            $providedAttributeIds = array_column($attributes, 'id');

            // Check each required attribute
            foreach ($categoryAttributeCollection as $catAttr) {
                $inpostAttributeId = $catAttr->getData('attribute_inpost_id'); // Get UUID from joined table
                $attributeName = $catAttr->getData('name') ?: 'Unknown Attribute';

                if (!in_array($inpostAttributeId, $providedAttributeIds)) {
                    $missingAttributes[] = [
                        'id' => $inpostAttributeId,
                        'name' => $attributeName,
                        'magento_attribute_code' => $catAttr->getMagentoAttributeCode() ?: 'NOT MAPPED'
                    ];
                }
            }

        } catch (\Exception $e) {
            $this->logger->error('Error validating required attributes', [
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage()
            ]);
        }

        return $missingAttributes;
    }
}
