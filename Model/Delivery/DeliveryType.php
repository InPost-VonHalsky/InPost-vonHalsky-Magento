<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Delivery;

/**
 * Marketplace delivery method types as returned by the InPost API
 * (schema DeliveryMethodType: APM, COURIER, UNKNOWN).
 */
class DeliveryType
{
    /**
     * Automated Parcel Machine (paczkomat / parcel locker)
     */
    public const APM = 'APM';

    /**
     * Courier home delivery
     */
    public const COURIER = 'COURIER';

    /**
     * Unknown / unspecified delivery type
     */
    public const UNKNOWN = 'UNKNOWN';
}
