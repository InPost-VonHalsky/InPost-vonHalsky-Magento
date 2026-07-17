<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Psr\Log\LoggerInterface;

class RemoveOffer extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::delete';

    public function __construct(
        Context $context,
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $offerId = (int)$this->getRequest()->getParam('id');

        if ($offerId === 0) {
            $this->messageManager->addErrorMessage(__('Invalid offer ID.'));
            return $resultRedirect->setPath('*/*/');
        }

        try {
            $offer = $this->offerFactory->create();
            $this->offerResource->load($offer, $offerId);

            if (!$offer->getId()) {
                $this->messageManager->addErrorMessage(__('This offer no longer exists.'));
                return $resultRedirect->setPath('*/*/');
            }

            // Validate status - only DRAFT offers can be removed locally
            if ($offer->getStatus() !== 'DRAFT') {
                $this->messageManager->addErrorMessage(
                    __('Only offers with DRAFT status can be removed. Current status: %1', $offer->getStatus())
                );
                return $resultRedirect->setPath('*/*/edit', ['id' => $offerId]);
            }

            // Delete offer locally (CASCADE DELETE handles all related tables)
            $this->offerResource->delete($offer);

            $this->messageManager->addSuccessMessage(
                __('The offer has been removed successfully.')
            );
        } catch (\Exception $e) {
            $this->logger->error('Remove offer error', [
                'offer_id' => $offerId,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->messageManager->addErrorMessage(
                __('An error occurred while removing the offer. Please try again.')
            );
            return $resultRedirect->setPath('*/*/edit', ['id' => $offerId]);
        }

        return $resultRedirect->setPath('*/*/');
    }
}
