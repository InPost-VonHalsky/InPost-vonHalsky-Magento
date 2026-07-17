<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Service\Api\OffersService;
use Psr\Log\LoggerInterface;

class CloseOffer extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::close';

    public function __construct(
        Context $context,
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly OffersService $offersService,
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

            // Validate status
            if ($offer->getStatus() !== 'PUBLISHED') {
                $this->messageManager->addErrorMessage(
                    __('Only offers with PUBLISHED status can be closed. Current status: %1', $offer->getStatus())
                );
                return $resultRedirect->setPath('*/*/edit', ['id' => $offerId]);
            }

            // Validate InPost offer ID exists
            $inpostOfferId = $offer->getInpostOfferId();
            if (!$inpostOfferId) {
                $this->messageManager->addErrorMessage(
                    __('Offer must have an InPost Offer ID to be closed.')
                );
                return $resultRedirect->setPath('*/*/edit', ['id' => $offerId]);
            }

            // Call InPost API to close offer
            $organizationId = $offer->getOrganizationId();
            $result = $this->offersService->closeOffer($inpostOfferId, $organizationId);

            // API returns 202 Accepted with async command
            if (isset($result['success']) && $result['success']) {
                $commandId = $result['commandId'] ?? 'N/A';
                $this->messageManager->addSuccessMessage(
                    __('Close offer request submitted successfully. Command ID: %1. The offer will be closed asynchronously.', $commandId)
                );
            } else {
                $errorMessage = $result['message'] ?? __('Unknown error occurred while closing offer.');
                $this->messageManager->addErrorMessage($errorMessage);
            }
        } catch (\Exception $e) {
            $this->logger->error('Close offer error', [
                'offer_id' => $offerId,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->messageManager->addErrorMessage(
                __('An error occurred while closing the offer. Please try again.')
            );
        }

        return $resultRedirect->setPath('*/*/edit', ['id' => $offerId]);
    }
}
