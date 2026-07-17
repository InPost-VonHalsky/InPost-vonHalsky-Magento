<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync\Order;

use Inpost\VonHalsky\Model\Delivery\DeliveryType;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Maps a marketplace delivery type (APM / COURIER) to a concrete Magento
 * shipping method code, based on admin configuration. Also resolves the
 * InPost parcel-locker (paczkomat) identifier from the order delivery data.
 */
class DeliveryMethodMapper
{
    /**
     * Safe fallback used when no method is configured for a delivery type.
     * Native Magento flat rate is always available, so orders never fail to
     * convert even when the Smartmage module is absent.
     */
    public const DEFAULT_SHIPPING_METHOD = 'flatrate_flatrate';

    private const XML_PATH_METHOD_APM = 'inpost_vonhalsky/delivery_mapping/delivery_method_apm';
    private const XML_PATH_METHOD_COURIER = 'inpost_vonhalsky/delivery_mapping/delivery_method_courier';
    private const XML_PATH_METHOD_DEFAULT = 'inpost_vonhalsky/delivery_mapping/delivery_method_default';

    /**
     * Carrier codes provided by the Smartmage_Inpost module.
     */
    private const SMARTMAGE_CARRIER_CODES = ['inpostlocker', 'inpostcourier'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Resolve the Magento shipping method code for a marketplace delivery type.
     *
     * @param string $deliveryType One of DeliveryType::* values
     * @param int|null $storeId
     * @return string
     */
    public function getShippingMethodForDeliveryType(string $deliveryType, ?int $storeId = null): string
    {
        $path = match ($deliveryType) {
            DeliveryType::APM => self::XML_PATH_METHOD_APM,
            DeliveryType::COURIER => self::XML_PATH_METHOD_COURIER,
            default => self::XML_PATH_METHOD_DEFAULT,
        };

        $method = (string)$this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        if ($method === '') {
            // Fall back to the generic default, then to the hardcoded safe value.
            $method = (string)$this->scopeConfig->getValue(
                self::XML_PATH_METHOD_DEFAULT,
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }

        return $method !== '' ? $method : self::DEFAULT_SHIPPING_METHOD;
    }

    /**
     * Extract the InPost parcel-locker (paczkomat) identifier from delivery data.
     * Only APM deliveries carry a point; couriers return null.
     *
     * @param array $delivery Normalized delivery sub-array of the order data
     * @return string|null
     */
    public function extractLockerId(array $delivery): ?string
    {
        $deliveryType = $delivery['deliveryType'] ?? null;
        if ($deliveryType !== DeliveryType::APM) {
            return null;
        }

        // The API schema defines deliveryPoint as a string (the point code, e.g. "KRA010").
        $point = $delivery['deliveryPoint'] ?? null;
        if (is_string($point) && $point !== '') {
            return $point;
        }

        // Fallback to the point name when the code is unavailable.
        $name = $delivery['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * Whether the given shipping method belongs to a Smartmage InPost carrier.
     *
     * @param string $shippingMethod e.g. "inpostlocker_standard"
     * @return bool
     */
    public function isSmartmageMethod(string $shippingMethod): bool
    {
        $carrierCode = explode('_', $shippingMethod, 2)[0] ?? '';

        return in_array($carrierCode, self::SMARTMAGE_CARRIER_CODES, true);
    }
}
