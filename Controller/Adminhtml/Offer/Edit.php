<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Inpost\VonHalsky\Service\Api\ApiConnectionValidator;
use Magento\Backend\App\Action;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\Registry;
use Inpost\VonHalsky\Model\OfferFactory;

class Edit extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offers';

    public function __construct(
        Action\Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly Registry $registry,
        private readonly OfferFactory $offerFactory,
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

        $id = (int)$this->getRequest()->getParam('id');
        $model = $this->offerFactory->create();

        if ($id !== 0) {
            $model->load($id);
            if (!$model->getId()) {
                $this->messageManager->addErrorMessage(__('This offer no longer exists.'));
                return $this->_redirect('*/*/');
            }
        }

        $this->registry->register('inpost_vonhalsky_offer', $model);

        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->prepend($id !== 0 ? __('Edit Offer %1', $id) : __('New Offer'));
        return $resultPage;
    }
}
