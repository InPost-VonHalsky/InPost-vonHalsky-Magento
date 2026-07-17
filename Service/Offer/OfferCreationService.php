<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Api\OfferGpsrRepositoryInterface;
use Inpost\VonHalsky\Model\Config\Source\OfferStatus;
use Inpost\VonHalsky\Model\Offer;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\OfferManufacturerFactory;
use Inpost\VonHalsky\Model\OfferPriceFactory;
use Inpost\VonHalsky\Model\OfferProductFactory;
use Inpost\VonHalsky\Model\OfferStockFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory as CategoryLinkCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer as OfferManufacturerResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice as OfferPriceResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct as OfferProductResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock as OfferStockResource;
use Inpost\VonHalsky\Helper\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

class OfferCreationService
{
    public function __construct(
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly OfferProductFactory $offerProductFactory,
        private readonly OfferProductResource $offerProductResource,
        private readonly OfferManufacturerFactory $offerManufacturerFactory,
        private readonly OfferManufacturerResource $offerManufacturerResource,
        private readonly OfferStockFactory $offerStockFactory,
        private readonly OfferStockResource $offerStockResource,
        private readonly OfferPriceFactory $offerPriceFactory,
        private readonly OfferPriceResource $offerPriceResource,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockStateInterface $stockState,
        private readonly OfferGpsrRepositoryInterface $gpsrRepository,
        private readonly CategoryLinkCollectionFactory $categoryLinkCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly Config $config,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger,
        private readonly ProductHintService $productHintService,
        private readonly OfferAttributeService $offerAttributeService
    ) {}

    /**
     * Create a single DRAFT offer for a product in a given store/organization.
     *
     * Finds the first InPost category mapped from the product's Magento categories,
     * creates all related records (GPSR, OfferProduct, OfferStock, OfferPrice, OfferManufacturer)
     * with defaults from system configuration.
     *
     * @param int $productId Magento product entity_id
     * @param int $storeId   Store view ID
     * @param string $organizationId InPost organization UUID
     * @return Offer The newly created offer model
     * @throws \RuntimeException If no InPost category mapping found for the product
     * @throws \Exception On database or other unexpected errors
     */
    public function createDraftOffer(int $productId, int $storeId, string $organizationId): Offer
    {
        $inpostCategoryId = $this->resolveInpostCategoryId($productId);

        // Productization fallback (GOKINT-787): when the product has no manual
        // Magento->InPost category mapping, try resolving the category from the
        // /hints catalog match so productization is not blocked.
        if ($inpostCategoryId === null && $this->config->isProductizationEnabled($storeId)) {
            $inpostCategoryId = $this->resolveInpostCategoryIdFromHint($productId, $storeId);
        }

        if ($inpostCategoryId === null) {
            throw new \RuntimeException(
                (string) __('No InPost category mapping found for product ID %1.', $productId)
            );
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            $offer = $this->offerFactory->create();
            $offer->setData('product_id', $productId);
            $offer->setData('store_id', $storeId);
            $offer->setData('organization_id', $organizationId);
            $offer->setData('status', OfferStatus::STATUS_DRAFT);
            $offer->setData('is_draft', 1);
            $offer->setData('inpost_category_id', $inpostCategoryId);
            $offer->setData('post_sale_return_policy', $this->config->getDefaultReturnPolicy($storeId));
            $offer->setData('post_sale_complaint_policy', $this->config->getDefaultComplaintPolicy($storeId));
            $offer->setData('shipping_time', $this->config->getDefaultShippingTime($storeId));
            $offer->setData('require_api_sync', 0);

            $this->offerResource->save($offer);

            $offer->setData('inpost_validation_status', $offer->computeValidationStatus());
            $this->offerResource->save($offer);

            $this->saveGpsr((int) $offer->getId(), $storeId);
            $this->saveOfferProduct($offer);
            $this->saveOfferStock($offer);
            $this->saveOfferPrice($offer);
            $this->saveManufacturer($offer);

            $connection->commit();

            $this->logger->info('[OfferCreationService] Draft offer created', [
                'offer_id' => $offer->getId(),
                'product_id' => $productId,
                'store_id' => $storeId,
                'inpost_category_id' => $inpostCategoryId,
            ]);

            return $offer;
        } catch (\Exception $e) {
            $connection->rollBack();
            $this->logger->error('[OfferCreationService] Error creating draft offer', [
                'product_id' => $productId,
                'store_id' => $storeId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Find first InPost category UUID mapped to any of the product's Magento categories.
     */
    private function resolveInpostCategoryId(int $productId): ?string
    {
        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return null;
        }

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
                return (string) $inpostCategoryId;
            }
        }

        return null;
    }

    /**
     * Resolve an InPost category UUID from the /hints catalog match (by EAN).
     *
     * Only returns a category that actually exists in the synced
     * inpost_category_mapping table, so the offer references a known category.
     *
     * @return string|null InPost category UUID or null when unavailable
     */
    private function resolveInpostCategoryIdFromHint(int $productId, int $storeId): ?string
    {
        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return null;
        }

        $ean = $this->resolveProductEan($product, $storeId);
        if ($ean === null) {
            return null;
        }

        $hint = $this->productHintService->getHintByEan($ean);
        $hintCategoryId = $hint['category_id'] ?? null;
        if ($hintCategoryId === null || $hintCategoryId === '') {
            return null;
        }

        $mappingCollection = $this->categoryMappingCollectionFactory->create();
        $mappingCollection->addFieldToFilter('inpost_category_id', $hintCategoryId);
        if ($mappingCollection->getSize() === 0) {
            $this->logger->info('[OfferCreationService] Hint category not found in mapping, skipping', [
                'product_id' => $productId,
                'hint_category_id' => $hintCategoryId,
            ]);
            return null;
        }

        return (string) $hintCategoryId;
    }

    /**
     * Extract the (numeric) EAN from a Magento product using the configured mapping.
     *
     * InPost requires a numeric EAN; non-numeric values (e.g. alphanumeric SKUs)
     * are ignored.
     *
     * @return string|null Numeric EAN or null when unavailable/invalid
     */
    private function resolveProductEan(
        \Magento\Catalog\Api\Data\ProductInterface $product,
        int $storeId
    ): ?string {
        $eanAttr = $this->config->getAttributeMappingEan($storeId);
        if (!$eanAttr) {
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

    private function saveGpsr(int $offerId, int $storeId): void
    {
        $gpsr = $this->gpsrRepository->getByOfferId($offerId);
        $gpsr->setBatchNumber($this->config->getDefaultGpsrBatchNumber($storeId));
        $gpsr->setCeMarking($this->config->getDefaultGpsrCeMarking($storeId));
        $gpsr->setSafetyInformation($this->config->getDefaultGpsrSafetyInformation($storeId));
        $gpsr->setDoesNotRequireInfo($this->config->getDefaultGpsrDoesNotRequireInfo($storeId));
        $this->gpsrRepository->save($gpsr);
    }

    private function saveOfferProduct(Offer $offer): void
    {
        $productId = (int) $offer->getProductId();
        $storeId = (int) $offer->getStoreId();

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            $this->logger->warning('[OfferCreationService] Product not found for OfferProduct', [
                'product_id' => $productId,
            ]);
            return;
        }

        $offerProduct = $this->offerProductFactory->create();
        $offerProduct->setOfferId((int) $offer->getId());
        $offerProduct->setProductId($productId);
        $offerProduct->setSku($product->getSku() ?? '');

        // EAN (numeric only) drives the productization lookup.
        $ean = $this->resolveProductEan($product, $storeId);
        if ($ean !== null) {
            $offerProduct->setEan($ean);
        }

        // Productization (GOKINT-787): pull catalog data from /hints by EAN.
        // Hint values take priority over attribute mappings; a null hint means
        // no EAN / no match / API error / disabled and we keep the legacy mapping behavior.
        $hint = ($ean !== null && $this->config->isProductizationEnabled($storeId))
            ? $this->productHintService->getHintByEan($ean)
            : null;

        // Name: hint > Magento product name
        $offerProduct->setName($hint['name'] ?? ($product->getName() ?? ''));

        // Description: hint > attribute mapping
        if (!empty($hint['description'])) {
            $offerProduct->setDescription((string) $hint['description']);
        } else {
            $descAttr = $this->config->getAttributeMappingDescription($storeId);
            if ($descAttr) {
                $attr = $product->getCustomAttribute($descAttr);
                if ($attr && $attr->getValue()) {
                    $offerProduct->setDescription(strip_tags((string) $attr->getValue()));
                }
            }
        }

        // Brand: hint > attribute mapping
        if (!empty($hint['brand'])) {
            $offerProduct->setBrand((string) $hint['brand']);
        } else {
            $brandAttr = $this->config->getAttributeMappingBrand($storeId);
            if ($brandAttr) {
                $attr = $product->getCustomAttribute($brandAttr);
                if ($attr && $attr->getValue()) {
                    $offerProduct->setBrand((string) $attr->getValue());
                }
            }
        }

        // Model: hint > attribute mapping
        if (!empty($hint['model'])) {
            $offerProduct->setModel((string) $hint['model']);
        } else {
            $modelAttr = $this->config->getAttributeMappingModel($storeId);
            if ($modelAttr) {
                $attr = $product->getCustomAttribute($modelAttr);
                if ($attr && $attr->getValue()) {
                    $offerProduct->setModel((string) $attr->getValue());
                }
            }
        }

        // Dimensions: hint > attribute mappings
        $hintDimension = $hint['dimension'] ?? [];
        $this->setDimensionFromMapping($offerProduct, $product, 'Width', $this->config->getAttributeMappingWidth($storeId), $hintDimension['width'] ?? null);
        $this->setDimensionFromMapping($offerProduct, $product, 'Height', $this->config->getAttributeMappingHeight($storeId), $hintDimension['height'] ?? null);
        $this->setDimensionFromMapping($offerProduct, $product, 'Length', $this->config->getAttributeMappingLength($storeId), $hintDimension['length'] ?? null);
        $this->setDimensionFromMapping($offerProduct, $product, 'Weight', $this->config->getAttributeMappingWeight($storeId), $hintDimension['weight'] ?? null);

        // Super model: hint > attribute mapping
        if (!empty($hint['super_model'])) {
            $offerProduct->setSuperModel((string) $hint['super_model']);
        } else {
            $superModelAttr = $this->config->getAttributeMappingSuperModel($storeId);
            if ($superModelAttr) {
                $attr = $product->getCustomAttribute($superModelAttr);
                if ($attr && $attr->getValue()) {
                    $offerProduct->setSuperModel((string) $attr->getValue());
                }
            }
        }

        // MPN: hint > attribute mapping
        if (!empty($hint['manufacturer_product_number'])) {
            $offerProduct->setManufacturerProductNumber((string) $hint['manufacturer_product_number']);
        } else {
            $mpnAttr = $this->config->getAttributeMappingManufacturerProductNumber($storeId);
            if ($mpnAttr) {
                $attr = $product->getCustomAttribute($mpnAttr);
                if ($attr && $attr->getValue()) {
                    $offerProduct->setManufacturerProductNumber((string) $attr->getValue());
                }
            }
        }

        $this->offerProductResource->save($offerProduct);

        // Productization (GOKINT-787): copy the hint's category attribute values onto the
        // offer so they are prefilled on first form load — mirrors the offer-form Save flow.
        $this->applyHintAttributes($offer, $offerProduct, $product, $ean, $storeId);
    }

    /**
     * Copy category attribute values from the matching /hints candidate to the offer.
     *
     * The lightweight getHintByEan() result carries no attributes, so we re-resolve the
     * full ProductHint by EAN/name matched against the offer's InPost category, extract its
     * attributes and persist them (id-first, name-fallback) under the category's UUIDs.
     */
    private function applyHintAttributes(
        Offer $offer,
        \Inpost\VonHalsky\Model\OfferProduct $offerProduct,
        \Magento\Catalog\Api\Data\ProductInterface $product,
        ?string $ean,
        int $storeId
    ): void {
        $inpostCategoryId = (string) ($offer->getData('inpost_category_id') ?? '');
        if ($inpostCategoryId === '' || !$this->config->isProductizationEnabled($storeId)) {
            return;
        }

        try {
            $name = $offerProduct->getName() ?: ($product->getName() ?: null);
            $hintProduct = $this->productHintService->findHintProductByCategory($ean, $name, $inpostCategoryId);
            if ($hintProduct === null) {
                return;
            }

            $hintAttributes = $this->productHintService->extractAttributes($hintProduct);
            $locale = $this->config->getDefaultLanguage() ?: 'pl';
            $attributeValues = $this->offerAttributeService->mapHintAttributesToValues(
                $inpostCategoryId,
                $hintAttributes,
                $locale,
                $this->config->isHintAttributeNameFallbackEnabled($storeId)
            );

            if ($attributeValues !== []) {
                $this->offerAttributeService->saveOfferAttributes(
                    (int) $offerProduct->getId(),
                    $inpostCategoryId,
                    $attributeValues,
                    $locale
                );
            }

            $this->logger->info('[OfferCreationService] Applied hint attributes', [
                'offer_id' => $offer->getId(),
                'inpost_category_id' => $inpostCategoryId,
                'raw_attribute_count' => count($hintAttributes),
                'mapped_attribute_count' => count($attributeValues),
            ]);
        } catch (\Exception $e) {
            // Non-critical: attributes can still be filled manually on the form.
            $this->logger->error('[OfferCreationService] Failed to apply hint attributes', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function setDimensionFromMapping(
        \Inpost\VonHalsky\Model\OfferProduct $offerProduct,
        \Magento\Catalog\Api\Data\ProductInterface $product,
        string $dimension,
        string $attrCode,
        ?int $hintValue = null
    ): void {
        $setter = 'setDimension' . $dimension;

        // Hint value (from InPost catalog) takes priority over the attribute mapping.
        if ($hintValue !== null) {
            $offerProduct->$setter($hintValue);
            return;
        }

        if ($attrCode === '') {
            return;
        }
        $attr = $product->getCustomAttribute($attrCode);
        if ($attr && $attr->getValue()) {
            $offerProduct->$setter((int) $attr->getValue());
        }
    }

    private function saveOfferStock(Offer $offer): void
    {
        $productId = (int) $offer->getProductId();

        try {
            $offerStock = $this->offerStockFactory->create();
            $offerStock->setOfferId((int) $offer->getId());
            $offerStock->setQuantity((int) $this->stockState->getStockQty($productId));
            $offerStock->setUnit('UNIT');
            $this->offerStockResource->save($offerStock);
        } catch (\Exception $e) {
            $this->logger->error('[OfferCreationService] Error saving offer stock', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function saveOfferPrice(Offer $offer): void
    {
        $productId = (int) $offer->getProductId();

        try {
            $product = $this->productRepository->getById($productId);
        } catch (NoSuchEntityException) {
            return;
        }

        try {
            $price = (float) $product->getPrice();
            if ($price > 0) {
                $offerPrice = $this->offerPriceFactory->create();
                $offerPrice->setOfferId((int) $offer->getId());
                $offerPrice->setGrossPriceAmount($price);
                $offerPrice->setGrossPriceCurrency('PLN');
                $this->offerPriceResource->save($offerPrice);
            }
        } catch (\Exception $e) {
            $this->logger->error('[OfferCreationService] Error saving offer price', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function saveManufacturer(Offer $offer): void
    {
        $storeId = (int) $offer->getStoreId();

        try {
            $manufacturer = $this->offerManufacturerFactory->create();
            $manufacturer->setOfferId((int) $offer->getId());
            $manufacturer->setName($this->config->getDefaultManufacturerName($storeId) ?? '');
            $manufacturer->setAddressStreet($this->config->getDefaultManufacturerAddressStreet($storeId) ?? '');
            $manufacturer->setAddressBuildingNumber($this->config->getDefaultManufacturerAddressBuildingNumber($storeId) ?? '');
            $manufacturer->setAddressCity($this->config->getDefaultManufacturerAddressCity($storeId) ?? '');
            $manufacturer->setAddressPostalCode($this->config->getDefaultManufacturerAddressPostalCode($storeId) ?? '');
            $manufacturer->setAddressCountryCode($this->config->getDefaultManufacturerAddressCountryCode($storeId) ?? '');
            $manufacturer->setPhone($this->config->getDefaultManufacturerPhone($storeId) ?? '');
            $manufacturer->setEmail($this->config->getDefaultManufacturerEmail($storeId) ?? '');
            $manufacturer->setWebsite($this->config->getDefaultManufacturerWebsite($storeId) ?? '');
            $this->offerManufacturerResource->save($manufacturer);
        } catch (\Exception $e) {
            $this->logger->error('[OfferCreationService] Error saving manufacturer', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
