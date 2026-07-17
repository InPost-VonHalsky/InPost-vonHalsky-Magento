<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column\InpostStatus;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Options for InPost Order Status filter
 */
class Options implements OptionSourceInterface
{
    /**
     * Get options for InPost order status filter
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'CREATED', 'label' => __('Created')],
            ['value' => 'ACCEPTED', 'label' => __('Accepted')],
            ['value' => 'REFUSED', 'label' => __('Refused')],
            ['value' => 'REJECTED', 'label' => __('Rejected')],
            ['value' => 'CANCELLED', 'label' => __('Cancelled')],
            ['value' => 'PAID', 'label' => __('Paid')],
            ['value' => 'PARTIALLY_REFUNDED', 'label' => __('Partially Refunded')],
            ['value' => 'REFUNDED', 'label' => __('Refunded')],
            ['value' => 'SHIPPED', 'label' => __('Shipped')],
            ['value' => 'RETURN_CREATED', 'label' => __('Return Created')],
            ['value' => 'UPDATED', 'label' => __('Updated')],
            ['value' => 'UNKNOWN', 'label' => __('Unknown')]
        ];
    }
}
