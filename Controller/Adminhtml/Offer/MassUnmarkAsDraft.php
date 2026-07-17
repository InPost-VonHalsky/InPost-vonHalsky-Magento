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

class MassUnmarkAsDraft extends Action implements HttpPostActionInterface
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

        $unmarkedCount = 0;
        $errorCount = 0;

        foreach ($collection->getItems() as $offer) {
            try {
                $offer->setIsDraft(false);
                $offer->setRequireApiSync(true); // Flag published offers for API sync
                $this->offerResource->save($offer);
                $unmarkedCount++;
            } catch (\Exception $e) {
                $this->logger->error('Mass unmark as draft error', [
                    'offer_id' => $offer->getId(),
                    'exception_class' => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code' => $e->getCode(),
                    'exception_file' => $e->getFile(),
                    'exception_line' => $e->getLine(),
                    'stack_trace' => $e->getTraceAsString(),
                ]);

                $this->messageManager->addErrorMessage(
                    __('Offer #%1: Failed to unmark as draft. Please try again.', $offer->getId())
                );
                $errorCount++;
            }
        }

        if ($unmarkedCount !== 0) {
            $this->messageManager->addSuccessMessage(
                __('A total of %1 offer(s) have been unmarked as draft.', $unmarkedCount)
            );
        }
        if ($errorCount !== 0) {
            $this->messageManager->addErrorMessage(
                __('A total of %1 offer(s) failed to unmark as draft. See messages above.', $errorCount)
            );
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }
}
