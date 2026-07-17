<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Offer\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;

class CloseButton implements ButtonProviderInterface
{
    public function __construct(
        private readonly Context $context,
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource
    ) {
    }

    public function getButtonData(): array
    {
        $data = [];
        $id = (int)$this->context->getRequest()->getParam('id');

        if ($id !== 0) {
            $offer = $this->offerFactory->create();
            $this->offerResource->load($offer, $id);

            // Only show button if offer status is PUBLISHED
            if ($offer->getId() && $offer->getStatus() === 'PUBLISHED') {
                $data = [
                    'label' => __('Close Offer'),
                    'class' => 'action-secondary',
                    'on_click' => sprintf(
                        "confirmSetLocation('%s', '%s')",
                        __('Are you sure you want to close this offer?'),
                        $this->getCloseUrl()
                    ),
                    'sort_order' => 80,
                ];
            }
        }

        return $data;
    }

    private function getCloseUrl(): string
    {
        $id = (int)$this->context->getRequest()->getParam('id');
        return $this->context->getUrlBuilder()->getUrl('inpost_vonhalsky/offer/closeOffer', ['id' => $id]);
    }
}
