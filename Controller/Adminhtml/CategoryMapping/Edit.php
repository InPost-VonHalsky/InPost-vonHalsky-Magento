<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Service\Api\ApiConnectionValidator;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;

/**
 * CategoryMapping Edit Controller
 */
class Edit extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::category_mapping';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly CategoryMappingRepositoryInterface $categoryMappingRepository,
        private readonly ApiConnectionValidator $apiConnectionValidator
    ) {
        parent::__construct($context);
    }

    /**
     * Edit action
     *
     * @return Page|Redirect
     */
    public function execute()
    {
        // Get category mapping status (API connection, import status, etc.)
        $statusInfo = $this->apiConnectionValidator->getCategoryMappingStatus();

        // Display warning message if exists
        if (!empty($statusInfo['message'])) {
            $this->messageManager->addWarningMessage($statusInfo['message']);
        }

        $id = $this->getRequest()->getParam('id');

        if ($id) {
            try {
                $categoryMapping = $this->categoryMappingRepository->get((int) $id);

                /** @var Page $resultPage */
                $resultPage = $this->resultPageFactory->create();
                $resultPage->setActiveMenu('Inpost_VonHalsky::category_mapping');
                $resultPage->addBreadcrumb(__('InPost'), __('InPost'));
                $resultPage->addBreadcrumb(__('Category Mapping'), __('Category Mapping'));
                $resultPage->addBreadcrumb(__('Edit Category'), __('Edit Category'));
                $resultPage->getConfig()->getTitle()->prepend(__('Edit InPost Category: %1', $categoryMapping->getName()));

                return $resultPage;
            } catch (NoSuchEntityException) {
                $this->messageManager->addErrorMessage(__('This category no longer exists.'));

                /** @var Redirect $resultRedirect */
                $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
                return $resultRedirect->setPath('*/*/');
            }
        }

        /** @var Page $resultPage */
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Inpost_VonHalsky::category_mapping');
        $resultPage->addBreadcrumb(__('InPost'), __('InPost'));
        $resultPage->addBreadcrumb(__('Category Mapping'), __('Category Mapping'));
        $resultPage->addBreadcrumb(__('New Category'), __('New Category'));
        $resultPage->getConfig()->getTitle()->prepend(__('New InPost Category'));

        return $resultPage;
    }
}
