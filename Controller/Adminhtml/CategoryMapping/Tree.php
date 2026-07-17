<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Json;

/**
 * CategoryMapping Tree Data Controller
 */
class Tree extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::category_mapping';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly CollectionFactory $collectionFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Tree action
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $collection = $this->collectionFactory->create();
            $collection->addFieldToSelect(['entity_id', 'name', 'parent_id', 'level', 'is_active', 'path'])
                       ->addFieldToFilter('is_active', 1)
                       ->setOrder('level', 'ASC')
                       ->setOrder('sort_order', 'ASC');

            $treeData = $this->buildTree($collection->getData());

            return $result->setData([
                'success' => true,
                'tree' => $treeData
            ]);
        } catch (\Exception $e) {
            return $result->setData([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * Build tree structure from flat array
     *
     * @param array $categories
     * @return array
     */
    private function buildTree(array $categories): array
    {
        $tree = [];
        $lookup = [];

        // First pass: create lookup array
        foreach ($categories as $category) {
            $lookup[$category['entity_id']] = $category;
            $lookup[$category['entity_id']]['children'] = [];
        }

        // Second pass: build tree structure
        foreach ($categories as $category) {
            $parentId = $category['parent_id'];

            if ($parentId && isset($lookup[$parentId])) {
                // Add as child to parent
                $lookup[$parentId]['children'][] = &$lookup[$category['entity_id']];
            } else {
                // Root level category
                $tree[] = &$lookup[$category['entity_id']];
            }
        }

        return $tree;
    }
}
