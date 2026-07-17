<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Service\Api\OffersService;
use Psr\Log\LoggerInterface;

class MassCloseOffers extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::close';

    public function __construct(
        Action\Context $context,
        private readonly Filter $filter,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly OffersService $offersService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $collection = $this->filter->getCollection($this->offerCollectionFactory->create());

        $closedCount = 0;
        $errorCount = 0;

        foreach ($collection->getItems() as $offer) {
            try {
                $errors = $this->validateOffer($offer);
                if ($errors !== []) {
                    foreach ($errors as $msg) {
                        $this->messageManager->addErrorMessage(__('Offer #%1: %2', $offer->getId(), $msg));
                    }
                    $errorCount++;
                    continue;
                }

                $inpostOfferId = $offer->getInpostOfferId();
                $organizationId = $offer->getOrganizationId();
                $result = $this->offersService->closeOffer($inpostOfferId, $organizationId);

                if ($result['success'] ?? false) {
                    $commandId = $result['commandId'] ?? 'N/A';
                    $this->messageManager->addSuccessMessage(
                        __('Offer #%1: Close request submitted (Command ID: %2)', $offer->getId(), $commandId)
                    );
                    $closedCount++;
                } else {
                    $this->messageManager->addErrorMessage(
                        __('Offer #%1: %2', $offer->getId(), $result['message'] ?? __('Unknown error'))
                    );
                    $errorCount++;
                }
            } catch (\Exception $e) {
                // Log detailed error information for developers (server-side only)
                $this->logger->error('Mass close error', [
                    'offer_id' => $offer->getId(),
                    'exception_class' => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code' => $e->getCode(),
                    'exception_file' => $e->getFile(),
                    'exception_line' => $e->getLine(),
                    'stack_trace' => $e->getTraceAsString(),
                ]);

                // Show generic, user-friendly error message (no technical details)
                $this->messageManager->addErrorMessage(
                    __('Offer #%1: An unexpected error occurred. Please try again.', $offer->getId())
                );
                $errorCount++;
            }
        }

        if ($closedCount !== 0) {
            $this->messageManager->addSuccessMessage(
                __('A total of %1 offer(s) have been submitted for closing.', $closedCount)
            );
        }
        if ($errorCount !== 0) {
            $this->messageManager->addErrorMessage(
                __('A total of %1 offer(s) failed to close. See messages above.', $errorCount)
            );
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');}

    private function validateOffer(\Inpost\VonHalsky\Model\Offer $offer): array
    {
        $errors = [];

        // Validate status - must be PUBLISHED
        if ($offer->getStatus() !== 'PUBLISHED') {
            $errors[] = __('Only PUBLISHED offers can be closed. Current status: %1', $offer->getStatus());
            return $errors;
        }

        // Validate InPost Offer ID exists
        if (!$offer->getInpostOfferId()) {
            $errors[] = __('Offer must have an InPost Offer ID to be closed.');
            return $errors;
        }

        // Validate Organization ID exists
        if (!$offer->getOrganizationId()) {
            $errors[] = __('Offer must have an Organization ID to be closed.');
            return $errors;
        }

        return $errors;
    }
}
