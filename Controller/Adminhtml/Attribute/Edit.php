<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Attribute;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Inpost\VonHalsky\Model\CategoryAttributeFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute as CategoryAttributeResource;
use Inpost\VonHalsky\Model\AttributeFactory;
use Inpost\VonHalsky\Model\ResourceModel\Attribute as AttributeResource;

class Edit extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::attributes';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly CategoryAttributeFactory $categoryAttributeFactory,
        private readonly CategoryAttributeResource $categoryAttributeResource,
        private readonly AttributeFactory $attributeFactory,
        private readonly AttributeResource $attributeResource
    ) {
        parent::__construct($context);
    }

    /**
     * Edit category attribute mapping - allows mapping InPost attributes to Magento attributes
     */
    public function execute(): ResultInterface
    {
        $id = (int)$this->getRequest()->getParam('id');
        $categoryId = $this->getRequest()->getParam('category_id');

        if ($id === 0) {
            $this->messageManager->addErrorMessage(__('Category attribute mapping ID is required.'));
            return $this->redirectToListing($categoryId);
        }

        // Verify the category attribute mapping exists
        $categoryAttribute = $this->categoryAttributeFactory->create();
        $this->categoryAttributeResource->load($categoryAttribute, $id);

        if (!$categoryAttribute->getId()) {
            $this->messageManager->addErrorMessage(__('This category attribute mapping no longer exists.'));
            return $this->redirectToListing($categoryId);
        }

        // Load the related InPost attribute to check its type
        $attributeId = $categoryAttribute->getInpostAttributeId();
        if ($attributeId) {
            $attribute = $this->attributeFactory->create();
            $this->attributeResource->load($attribute, $attributeId);

            // Add informational notice for DICTIONARY type attributes
            if ($attribute->getId() && $attribute->getType() === 'DICTIONARY') {
                $this->messageManager->addNoticeMessage(
                    __('This is a dictionary attribute. Use Value Transformations to map Magento values to InPost options.')
                );
            }
        }

        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Inpost_VonHalsky::attributes');
        $resultPage->getConfig()->getTitle()->prepend(__('Edit Attribute Mapping #%1', $id));

        return $resultPage;
    }

    private function redirectToListing(?string $categoryId): ResultInterface
    {
        $resultRedirect = $this->resultRedirectFactory->create();

        if ($categoryId) {
            return $resultRedirect->setPath('inpost_vonhalsky/categorymapping/edit', ['id' => $categoryId]);
        }

        return $resultRedirect->setPath('inpost_vonhalsky/attribute/index');
    }
}