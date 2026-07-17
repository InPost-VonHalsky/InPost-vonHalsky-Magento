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

class MassReopenOffers extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::reopen';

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

        $reopenedCount = 0;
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
                $result = $this->offersService->reopenOffer($inpostOfferId, $organizationId);

                if ($result['success'] ?? false) {
                    $commandId = $result['commandId'] ?? 'N/A';
                    $this->messageManager->addSuccessMessage(
                        __('Offer #%1: Reopen request submitted (Command ID: %2)', $offer->getId(), $commandId)
                    );
                    $reopenedCount++;
                } else {
                    $this->messageManager->addErrorMessage(
                        __('Offer #%1: %2', $offer->getId(), $result['message'] ?? __('Unknown error'))
                    );
                    $errorCount++;
                }
            } catch (\Exception $e) {
                // Log detailed error information for developers (server-side only)
                $this->logger->error('Mass reopen error', [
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

        if ($reopenedCount !== 0) {
            $this->messageManager->addSuccessMessage(
                __('A total of %1 offer(s) have been submitted for reopening.', $reopenedCount)
            );
        }
        if ($errorCount !== 0) {
            $this->messageManager->addErrorMessage(
                __('A total of %1 offer(s) failed to reopen. See messages above.', $errorCount)
            );
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }

    private function validateOffer(\Inpost\VonHalsky\Model\Offer $offer): array
    {
        $errors = [];

        // Validate status - must be CLOSED
        if ($offer->getStatus() !== 'CLOSED') {
            $errors[] = __('Only CLOSED offers can be reopened. Current status: %1', $offer->getStatus());
            return $errors;
        }

        // Validate InPost Offer ID exists
        if (!$offer->getInpostOfferId()) {
            $errors[] = __('Offer must have an InPost Offer ID to be reopened.');
            return $errors;
        }

        // Validate Organization ID exists
        if (!$offer->getOrganizationId()) {
            $errors[] = __('Offer must have an Organization ID to be reopened.');
            return $errors;
        }

        return $errors;
    }
}
