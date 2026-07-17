<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column\Status;

use Magento\Framework\Data\OptionSourceInterface;

class Options implements OptionSourceInterface
{
    /**
     * Available order statuses in InPost
     */
    private const AVAILABLE_STATUSES = [
        'CREATED' => 'Created',
        'CONFIRMED' => 'Confirmed',
        'PROCESSING' => 'Processing',
        'SHIPPED' => 'Shipped',
        'DELIVERED' => 'Delivered',
        'CANCELLED' => 'Cancelled',
        'RETURNED' => 'Returned',
        'REFUNDED' => 'Refunded',
        'COMPLETED' => 'Completed'
    ];

    /**
     * Get options
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        $options = [];
        
        foreach (self::AVAILABLE_STATUSES as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => __($label)
            ];
        }
        
        return $options;
    }

    /**
     * Get options as array (for filters)
     *
     * @return array
     */
    public function getOptions(): array
    {
        $options = [];
        
        foreach (self::AVAILABLE_STATUSES as $value => $label) {
            $options[$value] = __($label);
        }
        
        return $options;
    }

    /**
     * Get status label by value
     *
     * @param string $status
     * @return string
     */
    public function getStatusLabel(string $status): string
    {
        return self::AVAILABLE_STATUSES[$status] ?? $status;
    }

    /**
     * Get available status values
     *
     * @return array
     */
    public function getAvailableStatuses(): array
    {
        return array_keys(self::AVAILABLE_STATUSES);
    }
}
