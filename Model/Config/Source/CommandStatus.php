<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use InpostApi\Model\CommandStatus as ApiCommandStatus;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Grid source for the async create-offer command status column/filter.
 *
 * Values mirror the InPost SDK CommandStatus enum (PENDING/SUCCESS/FAILURE).
 */
class CommandStatus implements OptionSourceInterface
{
    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => ApiCommandStatus::PENDING, 'label' => __('Pending')],
            ['value' => ApiCommandStatus::SUCCESS, 'label' => __('Success')],
            ['value' => ApiCommandStatus::FAILURE, 'label' => __('Failure')]
        ];
    }
}
