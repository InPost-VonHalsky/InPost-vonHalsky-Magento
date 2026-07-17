<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Api\Data\CategoryMappingInterfaceFactory;
use Inpost\VonHalsky\Service\CategoryLinkService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;

/**
 * CategoryMapping Save Controller
 */
class Save extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::category_mapping';

    public function __construct(
        Context $context,
        private readonly CategoryMappingRepositoryInterface $categoryMappingRepository,
        private readonly CategoryMappingInterfaceFactory $categoryMappingFactory,
        private readonly CategoryLinkService $categoryLinkService
    ) {
        parent::__construct($context);
    }

    /**
     * Save action
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $data = $this->getRequest()->getPostValue();

        if ($data) {
            $id = $this->getRequest()->getParam('entity_id');

            try {
                $categoryMapping = $id ? $this->categoryMappingRepository->get((int) $id) : $this->categoryMappingFactory->create();

                // Set the data
                if (isset($data['inpost_category_id'])) {
                    $categoryMapping->setInpostCategoryId($data['inpost_category_id']);
                }
                if (isset($data['name'])) {
                    $categoryMapping->setName($data['name']);
                }
                if (isset($data['description'])) {
                    $categoryMapping->setDescription($data['description']);
                }
                if (isset($data['parent_id'])) {
                    $categoryMapping->setParentId($data['parent_id'] ? (int) $data['parent_id'] : null);
                }
                if (isset($data['level'])) {
                    $categoryMapping->setLevel((int) $data['level']);
                }
                if (isset($data['is_leaf'])) {
                    $categoryMapping->setIsLeaf((bool) $data['is_leaf']);
                }
                if (isset($data['is_active'])) {
                    $categoryMapping->setIsActive((bool) $data['is_active']);
                }
                if (isset($data['sort_order'])) {
                    $categoryMapping->setSortOrder((int) $data['sort_order']);
                }
                if (isset($data['language'])) {
                    $categoryMapping->setLanguage($data['language']);
                }

                $savedMapping = $this->categoryMappingRepository->save($categoryMapping);

                // Handle Magento category links
                // Always process category links - if field not sent, default to empty array to remove all links
                $categoryIds = $data['magento_categories'] ?? [];
                if (!is_array($categoryIds)) {
                    $categoryIds = explode(',', (string) $categoryIds);
                }
                // Filter out empty values
                $categoryIds = array_filter($categoryIds, fn($id): bool => !empty($id));

                $this->categoryLinkService->saveCategoryLinks(
                    (int) $savedMapping->getEntityId(),
                    $categoryIds
                );

                $this->messageManager->addSuccessMessage(__('You saved the category mapping and its category links.'));

                if ($this->getRequest()->getParam('back')) {
                    return $resultRedirect->setPath('*/*/edit', ['id' => $categoryMapping->getEntityId()]);
                }

                return $resultRedirect->setPath('*/*/');
            } catch (LocalizedException $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            } catch (\Exception $e) {
                $this->messageManager->addExceptionMessage($e, __('Something went wrong while saving the category mapping.'));
            }

            return $resultRedirect->setPath('*/*/edit', ['id' => $id]);
        }

        return $resultRedirect->setPath('*/*/');
    }
}
