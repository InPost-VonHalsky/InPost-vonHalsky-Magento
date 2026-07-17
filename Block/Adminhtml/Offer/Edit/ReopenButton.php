<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Offer\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;

class ReopenButton implements ButtonProviderInterface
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

            // Only show button if offer status is CLOSED
            if ($offer->getId() && $offer->getStatus() === 'CLOSED') {
                $data = [
                    'label' => __('Reopen Offer'),
                    'class' => 'action-secondary',
                    'on_click' => sprintf(
                        "confirmSetLocation('%s', '%s')",
                        __('Are you sure you want to reopen this offer?'),
                        $this->getReopenUrl()
                    ),
                    'sort_order' => 80,
                ];
            }
        }

        return $data;
    }

    private function getReopenUrl(): string
    {
        $id = (int)$this->context->getRequest()->getParam('id');
        return $this->context->getUrlBuilder()->getUrl('inpost_vonhalsky/offer/reopenOffer', ['id' => $id]);
    }
}
