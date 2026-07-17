<?php

declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Offer\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

class SaveAndSendButton implements ButtonProviderInterface
{
    /**
     * Get button data for "Save and Send to InPost" button
     *
     * Uses Magento's buttonAdapter pattern to explicitly pass parameters:
     * - Validates form before submission
     * - Adds send=1 parameter to trigger API submission
     * - Adds back=continue parameter to redirect back to edit page
     * - Controller sends offer to InPost and returns to edit page
     *
     * @return array
     */
    public function getButtonData(): array
    {
        return [
            'label' => __('Save and Send to InPost'),
            'class' => 'save primary',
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
                                        'send' => '1',           // Trigger InPost API submission
                                        'back' => 'continue'     // Redirect back to edit page
                                    ]
                                ]
                            ]
                        ]
                    ]
                ],
            ],
            'sort_order' => 90,
        ];
    }
}
