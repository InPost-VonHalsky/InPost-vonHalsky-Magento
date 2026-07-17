<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column\EventType;

use Magento\Framework\Data\OptionSourceInterface;
use Inpost\VonHalsky\Model\OrderEvent;

/**
 * Options provider for InPost order event types
 */
class Options implements OptionSourceInterface
{
    /**
     * Get options
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        $options = [];
        
        $eventTypes = OrderEvent::getAvailableEventTypes();
        
        foreach ($eventTypes as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => $label
            ];
        }
        
        return $options;
    }
}
