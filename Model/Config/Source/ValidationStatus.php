<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ValidationStatus implements OptionSourceInterface
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PASSED = 'passed';
    public const STATUS_ERRORS = 'errors';

    /**
     * Get options
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::STATUS_PENDING, 'label' => __('Validation Pending')],
            ['value' => self::STATUS_PASSED, 'label' => __('Validation Passed')],
            ['value' => self::STATUS_ERRORS, 'label' => __('Validation Errors')]
        ];
    }

    /**
     * Get options in key-value format
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            self::STATUS_PENDING => __('Validation Pending'),
            self::STATUS_PASSED => __('Validation Passed'),
            self::STATUS_ERRORS => __('Validation Errors')
        ];
    }
}
