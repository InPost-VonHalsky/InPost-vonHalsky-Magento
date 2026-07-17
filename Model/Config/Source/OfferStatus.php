<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class OfferStatus implements OptionSourceInterface
{
    // Local statuses for offers not yet synchronized with API
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_SENT = 'SENT';
    public const STATUS_PENDING = 'PENDING';

    // Local error status: create command failed and the automatic retry limit was exhausted
    public const STATUS_ERROR_NOT_CREATED = 'ERROR_NOT_CREATED';

    // API statuses from InPost
    public const STATUS_CREATED = 'CREATED';
    public const STATUS_PUBLISHED = 'PUBLISHED';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_UPDATED = 'UPDATED';
    public const STATUS_REOPENED = 'REOPENED';
    public const STATUS_VALIDATION_FAILED = 'VALIDATION_FAILED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_CLOSED = 'CLOSED';
    public const STATUS_EXPIRED = 'EXPIRED';
    public const STATUS_SOLDOUT = 'SOLDOUT';

    /**
     * Get options for offer status
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::STATUS_DRAFT, 'label' => __('DRAFT')],
            ['value' => self::STATUS_SENT, 'label' => __('SENT')],
            ['value' => self::STATUS_PENDING, 'label' => __('PENDING')],
            ['value' => self::STATUS_ERROR_NOT_CREATED, 'label' => __('Error - Offer Not Created')],
            ['value' => self::STATUS_CREATED, 'label' => __('CREATED')],
            ['value' => self::STATUS_PUBLISHED, 'label' => __('PUBLISHED')],
            ['value' => self::STATUS_ACTIVE, 'label' => __('ACTIVE')],
            ['value' => self::STATUS_UPDATED, 'label' => __('UPDATED')],
            ['value' => self::STATUS_REOPENED, 'label' => __('REOPENED')],
            ['value' => self::STATUS_VALIDATION_FAILED, 'label' => __('VALIDATION FAILED')],
            ['value' => self::STATUS_REJECTED, 'label' => __('REJECTED')],
            ['value' => self::STATUS_CLOSED, 'label' => __('CLOSED')],
            ['value' => self::STATUS_EXPIRED, 'label' => __('EXPIRED')],
            ['value' => self::STATUS_SOLDOUT, 'label' => __('SOLD OUT')]
        ];
    }
}
