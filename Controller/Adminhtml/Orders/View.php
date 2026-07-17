<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Orders;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Inpost\VonHalsky\Model\InpostOrderFactory;
use Inpost\VonHalsky\Model\ResourceModel\InpostOrder as InpostOrderResource;
use Magento\Framework\Registry;
use Psr\Log\LoggerInterface;

class View extends Action
{
    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param RedirectFactory $redirectFactory
     * @param InpostOrderFactory $inpostOrderFactory
     * @param InpostOrderResource $inpostOrderResource
     * @param Registry $registry
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly RedirectFactory $redirectFactory,
        private readonly InpostOrderFactory $inpostOrderFactory,
        private readonly InpostOrderResource $inpostOrderResource,
        private readonly Registry $registry,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - Display InPost order view page
     *
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        $inpostOrderId = $this->getRequest()->getParam('inpost_order_id');

        if (!$inpostOrderId) {
            $this->messageManager->addErrorMessage(__('InPost Order ID is required.'));
            $resultRedirect = $this->redirectFactory->create();
            return $resultRedirect->setPath('inpost_vonhalsky/orders/index');
        }

        try {
            // Load InPost order
            $inpostOrder = $this->inpostOrderFactory->create();
            $this->inpostOrderResource->load($inpostOrder, $inpostOrderId, 'inpost_order_id');

            if (!$inpostOrder->getId()) {
                $this->messageManager->addErrorMessage(__('InPost order not found.'));
                $resultRedirect = $this->redirectFactory->create();
                return $resultRedirect->setPath('inpost_vonhalsky/orders/index');
            }

            // Register order for use in blocks
            $this->registry->register('current_inpost_order', $inpostOrder);

            // Create page
            $resultPage = $this->resultPageFactory->create();
            $resultPage->setActiveMenu('Inpost_VonHalsky::orders');
            $resultPage->getConfig()->getTitle()->prepend(__('InPost Order View'));
            $resultPage->getConfig()->getTitle()->prepend(__('Order #%1', $inpostOrderId));

            return $resultPage;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Error loading InPost order %s: %s',
                $inpostOrderId,
                $e->getMessage()
            ));

            $this->messageManager->addErrorMessage(
                __('Error loading order: %1', $e->getMessage())
            );

            $resultRedirect = $this->redirectFactory->create();
            return $resultRedirect->setPath('inpost_vonhalsky/orders/index');
        }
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
