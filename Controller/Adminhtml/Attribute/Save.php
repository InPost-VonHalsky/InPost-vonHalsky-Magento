<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Attribute;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Inpost\VonHalsky\Model\CategoryAttributeFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute as CategoryAttributeResource;

class Save extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::attributes';

    public function __construct(
        Context $context,
        private readonly CategoryAttributeFactory $categoryAttributeFactory,
        private readonly CategoryAttributeResource $categoryAttributeResource
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $data = $this->getRequest()->getPostValue();
        $resultRedirect = $this->resultRedirectFactory->create();
        $categoryId = $data['category_mapping_id'] ?? null;

        try {
            $id = (int)($data['entity_id'] ?? 0);

            // ID is required - we cannot create new attribute mappings as they come from API
            if ($id === 0) {
                $this->messageManager->addErrorMessage(__('Attribute mapping ID is required. New attributes are managed via InPost API.'));
                return $this->redirectToListing($categoryId);
            }

            $model = $this->categoryAttributeFactory->create();
            $this->categoryAttributeResource->load($model, $id);

            if (!$model->getId()) {
                $this->messageManager->addErrorMessage(__('This attribute mapping no longer exists.'));
                return $this->redirectToListing($categoryId);
            }

            // Only update the magento_attribute_code field as other fields are from API
            if (isset($data['magento_attribute_code'])) {
                $model->setMagentoAttributeCode($data['magento_attribute_code']);
            }

            $this->categoryAttributeResource->save($model);
            $this->messageManager->addSuccessMessage(__('Attribute mapping saved.'));

            // Redirect back to category form if category_id is present
            if ($categoryId) {
                return $resultRedirect->setPath('inpost_vonhalsky/categorymapping/edit', ['id' => $categoryId]);
            }

            return $resultRedirect->setPath('*/*/edit', ['id' => $model->getId()]);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            if (isset($id) && $id) {
                $params = ['id' => $id];
                if ($categoryId) {
                    $params['category_id'] = $categoryId;
                }
                return $resultRedirect->setPath('*/*/edit', $params);
            }

            return $this->redirectToListing($categoryId);
        }
    }

    private function redirectToListing(?string $categoryId): Redirect
    {
        $resultRedirect = $this->resultRedirectFactory->create();

        if ($categoryId) {
            return $resultRedirect->setPath('inpost_vonhalsky/categorymapping/edit', ['id' => $categoryId]);
        }

        return $resultRedirect->setPath('inpost_vonhalsky/attribute/index');
    }
}
