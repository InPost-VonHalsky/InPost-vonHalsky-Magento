<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Orders;

use Inpost\VonHalsky\Service\Api\ApiConnectionValidator;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\View\Result\Page;

class Index extends Action
{
    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param ApiConnectionValidator $apiConnectionValidator
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly ApiConnectionValidator $apiConnectionValidator
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action
     *
     * @return Page
     */
    public function execute(): Page
    {
        // Check API connection and display warning if not available
        if (!$this->apiConnectionValidator->canConnectToApi()) {
            $this->messageManager->addWarningMessage(
                __($this->apiConnectionValidator->getWarningMessage())
            );
        }

        /** @var Page $resultPage */
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Inpost_VonHalsky::orders');
        $resultPage->getConfig()->getTitle()->prepend(__('VonHalsky Orders'));

        return $resultPage;
    }

    /**
     * Check if admin user has access to this action
     *
     * @return bool
     */
    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed('Inpost_VonHalsky::orders');
    }
}
