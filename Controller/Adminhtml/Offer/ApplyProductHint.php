<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\OfferProduct;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct as OfferProductResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Service\Offer\OfferAttributeService;
use Inpost\VonHalsky\Service\Offer\ProductHintService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

/**
 * Apply a chosen InPost catalog hint to an existing (draft) offer.
 *
 * Productization, Etap 2: persists the selected candidate's product fields and
 * category attributes directly onto the offer (server-side, reusing the existing
 * save services), so a form reload renders them — including dictionary ui-selects.
 * The offer stays a DRAFT (require_api_sync is untouched); nothing is sent to InPost.
 */
class ApplyProductHint extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::save';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductHintService $productHintService,
        private readonly OfferAttributeService $offerAttributeService,
        private readonly OfferFactory $offerFactory,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly OfferProductResource $offerProductResource,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $offerId = (int) $this->getRequest()->getParam('offer_id');
            $hintProductId = (string) $this->getRequest()->getParam('hint_product_id', '');

            if ($offerId === 0 || $hintProductId === '') {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('Offer ID and selected catalog product are required.'),
                ]);
            }

            $offer = $this->offerFactory->create()->load($offerId);
            if (!$offer->getId()) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('This offer no longer exists.'),
                ]);
            }

            $offerProduct = $this->loadOfferProduct($offerId);
            if ($offerProduct === null) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('No product is assigned to this offer yet.'),
                ]);
            }

            // Prefer the values from the (possibly unsaved) edit form — the merchant
            // may have just typed the EAN that drives this lookup.
            $requestEan = trim((string) $this->getRequest()->getParam('ean', ''));
            $requestName = trim((string) $this->getRequest()->getParam('name', ''));
            $ean = $requestEan !== '' ? $requestEan : ($offerProduct->getEan() ? (string) $offerProduct->getEan() : null);
            $name = $requestName !== '' ? $requestName : ($offerProduct->getName() ? (string) $offerProduct->getName() : null);
            $product = $this->productHintService->findHintProduct($ean, $name, $hintProductId);

            if ($product === null) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('The selected catalog match is no longer available. Please search again.'),
                ]);
            }

            $locale = $this->config->getDefaultLanguage() ?: 'pl';

            // 1) Product fields (deliberate overwrite from the chosen candidate).
            $this->applyProductFields($offerProduct, $this->productHintService->mapProductHint($product));

            // Persist the EAN the merchant just typed (numeric only) so it survives the reload.
            if ($requestEan !== '' && is_numeric($requestEan) && ctype_digit($requestEan)) {
                $offerProduct->setEan($requestEan);
            }

            $this->offerProductResource->save($offerProduct);

            // 2) Category attributes — only those belonging to the offer's locked category.
            $categoryId = $offer->getInpostCategoryId() ? (string) $offer->getInpostCategoryId() : '';
            $appliedAttributes = 0;
            if ($categoryId !== '') {
                $hintAttributes = $this->productHintService->extractAttributes($product);
                $attributeValues = $this->offerAttributeService->mapHintAttributesToValues(
                    $categoryId,
                    $hintAttributes,
                    $locale,
                    $this->config->isHintAttributeNameFallbackEnabled($offer->getStoreId())
                );
                if ($attributeValues !== []) {
                    $this->offerAttributeService->saveOfferAttributes(
                        (int) $offerProduct->getId(),
                        $categoryId,
                        $attributeValues,
                        $locale
                    );
                    $appliedAttributes = count($attributeValues);
                }
            }

            $this->logger->info('[ApplyProductHint] Hint applied to offer', [
                'offer_id' => $offerId,
                'hint_product_id' => $hintProductId,
                'applied_attributes' => $appliedAttributes,
            ]);

            return $result->setData([
                'success' => true,
                'message' => (string) __('Catalog data applied. Review and save the offer.'),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('[ApplyProductHint] Error applying hint', [
                'offer_id' => $offerId ?? null,
                'hint_product_id' => $hintProductId ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $result->setData([
                'success' => false,
                'message' => (string) __('An error occurred while applying the catalog data.'),
            ]);
        }
    }

    /**
     * Load the OfferProduct row for an offer (or null when none exists yet).
     */
    private function loadOfferProduct(int $offerId): ?OfferProduct
    {
        $collection = $this->offerProductCollectionFactory->create();
        $collection->addFieldToFilter('offer_id', $offerId);
        $offerProduct = $collection->getFirstItem();

        return $offerProduct->getId() ? $offerProduct : null;
    }

    /**
     * Overwrite product fields on the OfferProduct from a mapped hint.
     *
     * Only writes fields the hint actually provides; never clears existing data.
     *
     * @param array $fields Output of ProductHintService::mapProductHint()
     */
    private function applyProductFields(OfferProduct $offerProduct, array $fields): void
    {
        if (!empty($fields['name'])) {
            $offerProduct->setName((string) $fields['name']);
        }
        if (!empty($fields['description'])) {
            $offerProduct->setDescription((string) $fields['description']);
        }
        if (!empty($fields['brand'])) {
            $offerProduct->setBrand((string) $fields['brand']);
        }
        if (!empty($fields['model'])) {
            $offerProduct->setModel((string) $fields['model']);
        }
        if (!empty($fields['super_model'])) {
            $offerProduct->setSuperModel((string) $fields['super_model']);
        }
        if (!empty($fields['manufacturer_product_number'])) {
            $offerProduct->setManufacturerProductNumber((string) $fields['manufacturer_product_number']);
        }

        $dimension = $fields['dimension'] ?? [];
        if (($dimension['width'] ?? null) !== null) {
            $offerProduct->setDimensionWidth((int) $dimension['width']);
        }
        if (($dimension['height'] ?? null) !== null) {
            $offerProduct->setDimensionHeight((int) $dimension['height']);
        }
        if (($dimension['length'] ?? null) !== null) {
            $offerProduct->setDimensionLength((int) $dimension['length']);
        }
        if (($dimension['weight'] ?? null) !== null) {
            $offerProduct->setDimensionWeight((int) $dimension['weight']);
        }
    }
}
