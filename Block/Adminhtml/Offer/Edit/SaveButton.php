<?php

declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Offer\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class SaveButton implements ButtonProviderInterface
{
    /**
     * Get button data for "Save & Continue Edit" button
     *
     * Uses Magento's buttonAdapter pattern to explicitly pass redirect parameters:
     * - Validates form before submission
     * - Adds back=continue parameter to request
     * - Controller redirects back to edit page after save
     *
     * @return array
     */
    public function getButtonData(): array
    {
        return [
            'label' => __('Save & Continue Edit'),
            'class' => 'save',
            'data_attribute' => [
                'mage-init' => [
                    'buttonAdapter' => [
                        'actions' => [
                            [
                                'targetName' => 'inpost_offer_form.inpost_offer_form',
                                'actionName' => 'save',
                                'params' => [
                                    true,  // Validate form before save
                                    [
                                        'back' => 'continue'  // Redirect back to edit page
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
            ],
            'sort_order' => 80,
        ];
    }
}
