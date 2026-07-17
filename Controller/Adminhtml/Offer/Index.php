<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Inpost\VonHalsky\Service\Api\ApiConnectionValidator;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offers';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly ApiConnectionValidator $apiConnectionValidator
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        // Check API connection and display warning if not available
        if (!$this->apiConnectionValidator->canConnectToApi()) {
            $this->messageManager->addWarningMessage(
                __($this->apiConnectionValidator->getWarningMessage())
            );
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Inpost_VonHalsky::offers');
        $resultPage->getConfig()->getTitle()->prepend(__('Inpost Offers'));
        return $resultPage;
    }
}
