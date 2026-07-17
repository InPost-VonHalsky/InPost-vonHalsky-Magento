<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Source model for email types configuration
 */
class EmailTypes implements OptionSourceInterface
{
    /**
     * Get options for email types multiselect
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            [
                'value' => 'order_confirmation',
                'label' => __('Order Confirmation Email')
            ],
            [
                'value' => 'order_status_update',
                'label' => __('Order Status Update Email')
            ],
            [
                'value' => 'invoice',
                'label' => __('Invoice Email')
            ],
            [
                'value' => 'shipment',
                'label' => __('Shipment Email')
            ],
            [
                'value' => 'creditmemo',
                'label' => __('Credit Memo Email')
            ]
        ];
    }
}
