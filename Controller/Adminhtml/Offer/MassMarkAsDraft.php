<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Psr\Log\LoggerInterface;

class MassMarkAsDraft extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offers';

    public function __construct(
        Action\Context $context,
        private readonly Filter $filter,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly OfferResource $offerResource,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $collection = $this->filter->getCollection($this->offerCollectionFactory->create());

        $markedCount = 0;
        $errorCount = 0;

        foreach ($collection->getItems() as $offer) {
            try {
                // Validate: Cannot mark as draft if already synced to InPost API
                if ($offer->getInpostOfferId()) {
                    $this->messageManager->addErrorMessage(
                        __('Offer #%1: Cannot mark as draft - offer already synced to InPost API.', $offer->getId())
                    );
                    $errorCount++;
                    continue;
                }

                $offer->setIsDraft(true);
                $offer->setRequireApiSync(false); // Clear sync flag for draft offers
                $this->offerResource->save($offer);
                $markedCount++;
            } catch (\Exception $e) {
                $this->logger->error('Mass mark as draft error', [
                    'offer_id' => $offer->getId(),
                    'exception_class' => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code' => $e->getCode(),
                    'exception_file' => $e->getFile(),
                    'exception_line' => $e->getLine(),
                    'stack_trace' => $e->getTraceAsString(),
                ]);

                $this->messageManager->addErrorMessage(
                    __('Offer #%1: Failed to mark as draft. Please try again.', $offer->getId())
                );
                $errorCount++;
            }
        }

        if ($markedCount !== 0) {
            $this->messageManager->addSuccessMessage(
                __('A total of %1 offer(s) have been marked as draft.', $markedCount)
            );
        }
        if ($errorCount !== 0) {
            $this->messageManager->addErrorMessage(
                __('A total of %1 offer(s) failed to mark as draft. See messages above.', $errorCount)
            );
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }
}
