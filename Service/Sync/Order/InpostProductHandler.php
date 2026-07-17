<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync\Order;

use Magento\Framework\Exception\LocalizedException;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Psr\Log\LoggerInterface;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\OfferFactory;

/**
 * Service responsible for handling InPost products and pricing
 */
class InpostProductHandler
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly LoggerInterface $logger,
        private readonly InpostOrderDataExtractor $dataExtractor,
        private readonly OfferResource $offerResource,
        private readonly OfferFactory $offerFactory
    ) {
    }

    /**
     * Extract item data from InPost item (array or object)
     *
     * @return array|null
     */
    public function extractItemData(mixed $item): ?array
    {
        if (is_object($item)) {
            return $this->extractItemDataFromObject($item);
        }

        if (is_array($item)) {
            return $this->extractItemDataFromArray($item);
        }

        return null;
    }

    /**
     * Extract price from item data (checks both item.pricing and offer.pricing)
     *
     * @return float
     */
    public function extractItemPrice(mixed $item): float
    {
        if (is_object($item)) {
            return $this->extractItemPriceFromObject($item);
        }

        if (is_array($item)) {
            return $this->extractItemPriceFromArray($item);
        }

        return 0.0;
    }

    /**
     * Find existing product by offer ID or external ID
     *
     * @param array $itemData
     * @return array ['product' => ProductInterface, 'inpost_offer_id' => string|null]
     * @throws LocalizedException
     */
    public function findOrCreateProductForItem(array $itemData): array
    {
        $inpostOfferId = null;

        // First, try to find product by InPost offer_id in inpost_offer table
        if (!empty($itemData['offer_id'])) {
            $inpostOfferId = $itemData['offer_id'];

            try {
                $offer = $this->offerFactory->create();
                $this->offerResource->load($offer, $inpostOfferId, 'inpost_offer_id');

                if ($offer->getId() && $offer->getProductId()) {
                    $productId = $offer->getProductId();

                    try {
                        $product = $this->productRepository->getById($productId);

                        $this->logger->info('Found product by InPost offer_id', [
                            'inpost_offer_id' => $inpostOfferId,
                            'product_id' => $productId,
                            'sku' => $product->getSku()
                        ]);

                        return [
                            'product' => $product,
                            'inpost_offer_id' => $inpostOfferId
                        ];
                    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                        $this->logger->warning('Product ID from inpost_offer not found', [
                            'inpost_offer_id' => $inpostOfferId,
                            'product_id' => $productId
                        ]);
                    }
                }
            } catch (\Exception $e) {
                $this->logger->warning('Error loading InPost offer', [
                    'inpost_offer_id' => $inpostOfferId,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Next, try the Magento SKU carried on the offer's product (offer.product.sku).
        // This is the actual catalog SKU, so it is the most reliable match when the
        // inpost_offer mapping is missing.
        if (!empty($itemData['sku'])) {
            try {
                $product = $this->productRepository->get($itemData['sku']);

                $this->logger->info('Found product by SKU', [
                    'sku' => $itemData['sku'],
                    'inpost_offer_id' => $inpostOfferId
                ]);

                return [
                    'product' => $product,
                    'inpost_offer_id' => $inpostOfferId
                ];
            } catch (\Magento\Framework\Exception\NoSuchEntityException) {
                // Product not found, try the next strategy
            }
        }

        // Fallback: Try to find product by external ID
        if (!empty($itemData['external_id'])) {
            try {
                $product = $this->productRepository->get($itemData['external_id']);

                $this->logger->info('Found product by external_id', [
                    'external_id' => $itemData['external_id'],
                    'sku' => $product->getSku(),
                    'inpost_offer_id' => $inpostOfferId
                ]);

                return [
                    'product' => $product,
                    'inpost_offer_id' => $inpostOfferId
                ];
            } catch (\Magento\Framework\Exception\NoSuchEntityException) {
                // Product not found, will use fallback
            }
        }

        $this->logger->warning('No matching product found for InPost item, using fallback product', [
            'offer_id' => $itemData['offer_id'] ?? null,
            'sku' => $itemData['sku'] ?? null,
            'external_id' => $itemData['external_id'] ?? null
        ]);

        // Last resort: Use virtual product
        return [
            'product' => $this->getInpostVirtualProduct(),
            'inpost_offer_id' => $inpostOfferId
        ];
    }

    /**
     * Get InPost virtual product or fallback product
     *
     * @return \Magento\Catalog\Api\Data\ProductInterface
     * @throws LocalizedException
     */
    public function getInpostVirtualProduct(): \Magento\Catalog\Api\Data\ProductInterface
    {
        try {
            return $this->productRepository->get('inpost-virtual-item');
        } catch (\Magento\Framework\Exception\NoSuchEntityException) {
            return $this->getFallbackProduct();
        }
    }

    /**
     * Extract item data from object
     *
     * @param object $item
     * @return array|null
     */
    private function extractItemDataFromObject(object $item): ?array
    {
        $offer = method_exists($item, 'getOffer') ? $item->getOffer() : ($item->offer ?? null);
        if (!$offer) {
            return null;
        }

        // OrderOfferInfo -> getOfferId(), getExternalId(), getPrice() (Money), getProduct() (OrderProduct).
        $product = (is_object($offer) && method_exists($offer, 'getProduct')) ? $offer->getProduct() : null;
        $name = (is_object($product) && method_exists($product, 'getName')) ? $product->getName() : null;
        $sku = (is_object($product) && method_exists($product, 'getSku')) ? $product->getSku() : null;

        return [
            'id' => $item->id ?? uniqid(),
            'name' => $name ?: 'InPost Product',
            'sku' => $sku,
            'external_id' => (is_object($offer) && method_exists($offer, 'getExternalId')) ? $offer->getExternalId() : null,
            'offer_id' => (is_object($offer) && method_exists($offer, 'getOfferId')) ? $offer->getOfferId() : null,
            'quantity' => (int)($item->quantity ?? 1),
            'price' => $this->extractItemPrice($item),
        ];
    }

    /**
     * Extract item data from array
     *
     * @param array $item
     * @return array|null
     */
    private function extractItemDataFromArray(array $item): ?array
    {
        $offer = $item['offer'] ?? null;
        if (!$offer || !is_array($offer)) {
            return null;
        }

        // Real API shape (OrderLineItem -> OrderOfferInfo):
        // offer.offerId, offer.externalId, offer.price{amount,currency}, offer.product{name,sku}
        $product = $offer['product'] ?? [];

        return [
            'id' => $item['id'] ?? uniqid(),
            'name' => $product['name'] ?? $offer['productName'] ?? 'InPost Product',
            'sku' => $product['sku'] ?? null,
            'external_id' => $offer['externalId'] ?? null,
            'offer_id' => $offer['offerId'] ?? null,
            'quantity' => (int)($item['quantity'] ?? 1),
            'price' => $this->extractItemPrice($item),
        ];
    }

    /**
     * Extract price from object item
     *
     * @param object $item
     * @return float
     */
    private function extractItemPriceFromObject(object $item): float
    {
        // Real API shape: offer.price is a Money object {amount, currency}.
        $offer = method_exists($item, 'getOffer') ? $item->getOffer() : ($item->offer ?? null);
        if (is_object($offer) && method_exists($offer, 'getPrice')) {
            $price = $offer->getPrice();
            if (is_object($price) && method_exists($price, 'getAmount')) {
                return (float)$price->getAmount();
            }
        }

        // Legacy fallbacks.
        if (isset($item->pricing)) {
            $price = $this->dataExtractor->extractPricingAmount($item->pricing);
            if ($price > 0) {
                return $price;
            }
        }

        // Then check offer.pricing
        if (isset($item->offer)) {
            return $this->extractOfferPrice($item->offer);
        }

        return 0.0;
    }

    /**
     * Extract price from array item
     *
     * @param array $item
     * @return float
     */
    private function extractItemPriceFromArray(array $item): float
    {
        // Real API shape: offer.price is a Money object {amount, currency}.
        if (isset($item['offer']['price']['amount'])) {
            return (float)$item['offer']['price']['amount'];
        }

        // Legacy fallbacks: item['pricing'] then offer pricing.
        if (isset($item['pricing'])) {
            $price = $this->dataExtractor->extractPricingAmount($item['pricing']);
            if ($price > 0) {
                return $price;
            }
        }

        if (isset($item['offer'])) {
            return $this->extractOfferPrice($item['offer']);
        }

        return 0.0;
    }

    /**
     * Extract price from offer data
     *
     * @return float
     */
    private function extractOfferPrice(mixed $offer): float
    {
        if (is_object($offer)) {
            // Try pricing in offer
            if (isset($offer->pricing)) {
                return $this->dataExtractor->extractPricingAmount($offer->pricing);
            }
        } elseif (is_array($offer)) {
            // Try pricing in offer
            if (isset($offer['pricing'])) {
                return $this->dataExtractor->extractPricingAmount($offer['pricing']);
            }
        }

        return 0.0;
    }

    /**
     * Get fallback product when InPost virtual product doesn't exist
     *
     * @return \Magento\Catalog\Api\Data\ProductInterface
     * @throws LocalizedException
     */
    private function getFallbackProduct(): \Magento\Catalog\Api\Data\ProductInterface
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('type_id', 'simple')
            ->addFilter('status', 1) // enabled
            ->setPageSize(1)
            ->create();

        $products = $this->productRepository->getList($searchCriteria);

        if ($products->getTotalCount() > 0) {
            return current($products->getItems());
        }

        throw new LocalizedException(__('No products available to create InPost order. Please run: bin/magento inpost:create-product'));
    }
}
