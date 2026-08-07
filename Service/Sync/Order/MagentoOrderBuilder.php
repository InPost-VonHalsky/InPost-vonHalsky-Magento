<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync\Order;

use Inpost\VonHalsky\Helper\Config;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\RateFactory;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Directory\Model\RegionFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service responsible for building Magento orders from InPost data
 */
class MagentoOrderBuilder
{
    public function __construct(
        private readonly CartManagementInterface $cartManagement,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly QuoteFactory $quoteFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly InpostProductHandler $productHandler,
        private readonly InpostOrderDataExtractor $dataExtractor,
        private readonly DeliveryMethodMapper $deliveryMethodMapper,
        private readonly RateFactory $rateFactory,
        private readonly RegionFactory $regionFactory,
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Create quote from InPost order data
     *
     * @param array $orderData
     * @param CustomerInterface $customer
     * @param string $language
     * @return CartInterface
     * @throws LocalizedException
     */
    public function createQuoteFromInpostOrder(array $orderData, CustomerInterface $customer, string $language): CartInterface
    {
        try {
            // Create cart for customer
            $cartId = $this->cartManagement->createEmptyCartForCustomer($customer->getId());
            $quote = $this->cartRepository->get($cartId);

            // Set store
            $store = $this->storeManager->getDefaultStoreView();
            $quote->setStore($store);
            $quote->setStoreId($store->getId());

            // Set customer data
            $quote->setCustomer($customer);
            $quote->setCustomerId($customer->getId());
            $quote->setCustomerEmail($customer->getEmail());
            $quote->setCustomerFirstname($customer->getFirstname());
            $quote->setCustomerLastname($customer->getLastname());

            // Add products to cart
            $this->addInpostProductsToCart($quote, $orderData);

            // Store InPost order ID in quote for later use
            if (isset($orderData['id'])) {
                $quote->setData('inpost_order_id', $orderData['id']);
            }

            // Set addresses (setShippingAddressFromInpostOrder also resolves the shipping
            // method / rate, so it owns the setCollectShippingRates flag — do not override here)
            $this->setBillingAddressFromInpostOrder($quote, $orderData);
            $this->setShippingAddressFromInpostOrder($quote, $orderData);

            $quote->collectTotals();

            // Set payment method
            $quote->setPaymentMethod('checkmo'); // Check/Money order as default
            $quote->getPayment()->importData(['method' => 'checkmo']);

            // Save quote with final configuration
            $this->cartRepository->save($quote);

            $this->logger->info(sprintf(
                'Created quote %d for InPost order %s with %d items',
                $quote->getId(),
                $orderData['id'],
                $quote->getItemsCount()
            ));

            return $quote;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to create quote for InPost order %s: %s',
                $orderData['id'] ?? 'unknown',
                $e->getMessage()
            ));
            throw new LocalizedException(__('Failed to create quote: %1', $e->getMessage()));
        }
    }

    /**
     * Add InPost products to cart from order items
     *
     * @param CartInterface $quote
     * @param array $orderData
     * @throws LocalizedException
     */
    private function addInpostProductsToCart(CartInterface $quote, array $orderData): void
    {
        $items = $orderData['items'] ?? [];

        if (empty($items)) {
            $this->logger->warning('No items found in InPost order, adding default product');
            $this->addFallbackProduct($quote, $orderData);
            return;
        }

        foreach ($items as $item) {
            try {
                $this->addSingleItemToCart($quote, $item);
            } catch (\Exception $e) {
                $this->logger->error("Failed to add item to cart: " . $e->getMessage());
                // Continue with other items instead of failing completely
            }
        }

        // If no products were added successfully, add fallback
        if (count($quote->getAllItems()) === 0) {
            $this->logger->warning('No products were added successfully, adding fallback product');
            $this->addFallbackProduct($quote, $orderData);
        }
    }

    /**
     * Add single item to cart from InPost order item
     *
     * @param CartInterface $quote
     * @param mixed $item
     * @throws LocalizedException
     */
    private function addSingleItemToCart(CartInterface $quote, mixed $item): void
    {
        // Extract item data safely (can be array or object)
        $itemData = $this->productHandler->extractItemData($item);

        if (!$itemData) {
            throw new LocalizedException(__('Invalid item data'));
        }

        // Try to find existing product by offer_id or external ID
        $productResult = $this->productHandler->findOrCreateProductForItem($itemData);
        $product = $productResult['product'];
        $inpostOfferId = $productResult['inpost_offer_id'];

        // Add product to quote with quantity. The product keeps its Magento catalog price,
        // which becomes the order item's "Original Price".
        $quoteItem = $quote->addProduct($product, $itemData['quantity']);

        // addProduct returns an error string instead of an Item when it fails.
        if (!$quoteItem instanceof \Magento\Quote\Model\Quote\Item) {
            throw new LocalizedException(__('Failed to add product to InPost order: %1', (string)$quoteItem));
        }

        // Overwrite ONLY the effective price with the amount received from InPost, so the line
        // Price / Subtotal / Row Total reflect the marketplace price while the Magento catalog
        // price stays as the item's Original Price. setCustomPrice drives the effective price;
        // isSuperMode stops Magento from recalculating it back to the catalog price. This also
        // keeps the grand total correct when the InPost price differs from the catalog price
        // (which can happen sporadically).
        if ($itemData['price'] > 0) {
            $quoteItem->setCustomPrice($itemData['price']);
            $quoteItem->setOriginalCustomPrice($itemData['price']);
            $quoteItem->getProduct()->setIsSuperMode(true);
        }

        // Store InPost offer_id in quote item for later use by observer
        if ($inpostOfferId) {
            $quoteItem->setData('inpost_offer_id', $inpostOfferId);
        }

        $this->logger->info(sprintf(
            'Added product %s (SKU: %s, quantity: %d, price: %s, InPost Offer ID: %s) to InPost order quote',
            $itemData['name'],
            $product->getSku(),
            $itemData['quantity'],
            $itemData['price'],
            $inpostOfferId ?? 'N/A'
        ));
    }

    /**
     * Add fallback product when no items can be processed
     *
     * @param CartInterface $quote
     * @param array $orderData
     * @throws LocalizedException
     */
    private function addFallbackProduct(CartInterface $quote, array $orderData): void
    {
        try {
            $product = $this->productHandler->getInpostVirtualProduct();

            // Set custom price from InPost order total
            $customPrice = $this->extractTotalPrice($orderData);
            if ($customPrice > 0) {
                $product->setPrice($customPrice);
            }

            $quote->addProduct($product, 1);
            $this->logger->info("Added fallback product {$product->getSku()} (price: {$customPrice}) to InPost order quote");

        } catch (\Exception $e) {
            $this->logger->error("Failed to add fallback product to InPost quote: " . $e->getMessage());
            throw new LocalizedException(__('Failed to create order: %1', $e->getMessage()));
        }
    }

    /**
     * Set billing address from InPost order data
     *
     * @param CartInterface $quote
     * @param array $orderData
     */
    private function setBillingAddressFromInpostOrder(CartInterface $quote, array $orderData): void
    {
        $addressData = $this->dataExtractor->extractAddressData($orderData, 'billing');

        $billingAddress = $quote->getBillingAddress();
        $billingAddress->setFirstname($addressData['firstName']);
        $billingAddress->setLastname($addressData['lastName']);
        $billingAddress->setEmail($addressData['email']);
        $billingAddress->setTelephone($addressData['phoneNumber']);

        // Build complete street address
        $streetLines = [$addressData['street']];
        if ($addressData['building']) {
            $streetLines[0] .= ' ' . $addressData['building'];
        }
        if ($addressData['flat']) {
            $streetLines[] = 'Flat: ' . $addressData['flat'];
        }

        $billingAddress->setStreet($streetLines);
        $billingAddress->setCity($addressData['city']);
        $billingAddress->setPostcode($addressData['postCode']);
        $billingAddress->setCountryId($this->dataExtractor->mapCountryCode($addressData['countryCode']));

        $this->applyRegion($billingAddress, $addressData, (int) $quote->getStoreId());
    }

    /**
     * Set shipping address from InPost order data
     *
     * @param CartInterface $quote
     * @param array $orderData
     */
    private function setShippingAddressFromInpostOrder(CartInterface $quote, array $orderData): void
    {
        $addressData = $this->dataExtractor->extractAddressData($orderData, 'shipping');

        $shippingAddress = $quote->getShippingAddress();
        $shippingAddress->setFirstname($addressData['firstName']);
        $shippingAddress->setLastname($addressData['lastName']);
        $shippingAddress->setEmail($addressData['email']);
        $shippingAddress->setTelephone($addressData['phoneNumber']);

        // Build complete street address
        $streetLines = [$addressData['street']];
        if ($addressData['building']) {
            $streetLines[0] .= ' ' . $addressData['building'];
        }
        if ($addressData['flat']) {
            $streetLines[] = 'Flat: ' . $addressData['flat'];
        }

        $shippingAddress->setStreet($streetLines);
        $shippingAddress->setCity($addressData['city']);
        $shippingAddress->setPostcode($addressData['postCode']);
        $shippingAddress->setCountryId($this->dataExtractor->mapCountryCode($addressData['countryCode']));

        $this->applyRegion($shippingAddress, $addressData, (int) $quote->getStoreId());

        // Resolve the Magento shipping method from the marketplace delivery type.
        $delivery = $orderData['delivery'] ?? [];
        $deliveryType = (string)($delivery['deliveryType'] ?? '');
        $shippingMethod = $this->deliveryMethodMapper->getShippingMethodForDeliveryType(
            $deliveryType,
            $quote->getStoreId() ? (int)$quote->getStoreId() : null
        );

        $shippingAddress->setShippingMethod($shippingMethod);

        // If InPost provided the delivery price, force it as a fixed shipping rate so the
        // Magento grand total matches the marketplace total. Otherwise fall back to Magento's
        // own rate collection (e.g. flat rate / free shipping).
        $inpostShippingAmount = isset($delivery['price']['amount']) ? (float)$delivery['price']['amount'] : null;
        if ($inpostShippingAmount !== null) {
            [$carrierCode, $methodCode] = array_pad(explode('_', $shippingMethod, 2), 2, '');
            $methodCode = $methodCode !== '' ? $methodCode : $carrierCode;

            $rate = $this->rateFactory->create();
            $rate->setCarrier($carrierCode)
                ->setCarrierTitle('InPost')
                ->setCode($shippingMethod)
                ->setMethod($methodCode)
                ->setMethodTitle((string)(($delivery['name'] ?? '') ?: $deliveryType))
                ->setPrice($inpostShippingAmount);

            $shippingAddress->setCollectShippingRates(false);
            $shippingAddress->removeAllShippingRates();
            $shippingAddress->addShippingRate($rate);
        } else {
            $shippingAddress->setCollectShippingRates(true);
        }

        // Persist the InPost parcel-locker id so the Smartmage module can create
        // the ShipX shipment. The column exists only when Smartmage is installed;
        // setData is harmless otherwise and is copied to the order via fieldset.
        $lockerId = $this->deliveryMethodMapper->extractLockerId($delivery);
        if ($lockerId !== null) {
            $quote->setData('inpost_locker_id', $lockerId);
        }

        $this->logger->info(sprintf(
            'Mapped InPost delivery type "%s" to shipping method "%s"%s',
            $deliveryType !== '' ? $deliveryType : 'UNKNOWN',
            $shippingMethod,
            $lockerId !== null ? ' (locker: ' . $lockerId . ')' : ''
        ));
    }

    /**
     * Extract total price from order data
     *
     * @param array $orderData
     * @return float
     */
    private function extractTotalPrice(array $orderData): float
    {
        if (isset($orderData['total'])) {
            $total = $orderData['total'];
            return is_array($total) ? ($total['amount'] ?? 0) : 0;
        }

        return 0.0;
    }

    /**
     * Resolve the address region to a real directory region whenever possible.
     *
     * Magento rejects an address when the country is listed in
     * general/region/state_required, has regions in directory_country_region and no
     * region_id is set - the order then fails with '"regionId" is required'. Storing the
     * region as free text (the previous behaviour) does not satisfy that rule, so every
     * order for such a country failed to convert.
     *
     * Resolution order:
     *  1. the region supplied by InPost, matched by code and then by name,
     *  2. the fallback region configured by the merchant,
     *  3. free text, preserving the previous behaviour for countries that allow it.
     *
     * @param Address $address
     * @param array $addressData
     * @param int $storeId store the order belongs to - the fallback region is store scoped
     */
    private function applyRegion(Address $address, array $addressData, int $storeId): void
    {
        $countryId = $this->dataExtractor->mapCountryCode($addressData['countryCode']);
        $supplied = trim((string) ($addressData['regionCode'] ?? ''));

        if ($supplied !== '' && $this->assignRegion($address, $countryId, $supplied)) {
            return;
        }

        $fallback = trim((string) $this->configHelper->getDefaultRegionCode($storeId));
        if ($fallback !== '' && $this->assignRegion($address, $countryId, $fallback)) {
            return;
        }

        // Nothing resolvable - keep the previous behaviour so countries that do not
        // require a region are unaffected.
        $address->setRegionId(null);
        $address->setRegion($supplied !== '' ? $supplied : ($addressData['countryCode'] === 'PL' ? 'Poland' : 'Unknown Region'));

        $this->logger->warning(
            'InPost order address has no resolvable region. If the country requires one, '
            . 'the order will not convert. Set a fallback region under '
            . 'Stores > Configuration > InPost > VonHalsky > Delivery Method Mapping, '
            . 'or remove the country from general/region/state_required.',
            ['country' => $countryId, 'supplied_region' => $supplied]
        );
    }

    /**
     * Look up a directory region by code and then by name, and apply it to the address.
     *
     * @param Address $address
     * @param string $countryId
     * @param string $value
     * @return bool whether a region was found and applied
     */
    private function assignRegion(Address $address, string $countryId, string $value): bool
    {
        $region = $this->regionFactory->create()->loadByCode($value, $countryId);

        if (!$region->getId()) {
            $region = $this->regionFactory->create()->loadByName($value, $countryId);
        }

        if (!$region->getId()) {
            return false;
        }

        $address->setRegionId((int) $region->getId());
        $address->setRegion($region->getName());

        return true;
    }
}
