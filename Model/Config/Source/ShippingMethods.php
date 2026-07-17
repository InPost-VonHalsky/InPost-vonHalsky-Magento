<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Shipping\Model\Config\Source\Allmethods;

/**
 * Source model listing every shipping method of every enabled carrier
 * (grouped by carrier). Used to map a marketplace delivery type to a concrete
 * Magento shipping method — this includes Smartmage InPost carriers
 * (inpostlocker_*, inpostcourier_*) when that module is installed, and native
 * carriers (flatrate, …) otherwise.
 */
class ShippingMethods implements OptionSourceInterface
{
    public function __construct(
        private readonly Allmethods $allMethods
    ) {
    }

    /**
     * Get grouped shipping-method options
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        // Allmethods::toOptionArray(true) prepends an empty "-- Please Select --"
        // option so the field can fall back to the configured default.
        return $this->allMethods->toOptionArray(true);
    }
}
