<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;

/**
 * CategoryMapping Index Controller
 */
class Index extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::category_mapping';

    public function __construct(
        Context $context,
        private readonly CategoryMappingCollectionFactory $collectionFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Index action
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $resultRedirect = $this->resultRedirectFactory->create();

        // Load the first Category Mapping ID (by entity_id ASC)
        $collection = $this->collectionFactory->create();
        $collection->setOrder('entity_id', 'ASC');
        $collection->setPageSize(1);
        $firstItem = $collection->getFirstItem();

        $params = [];
        $firstId = (int) $firstItem->getId();
        if ($firstId !== 0) {
            $params['id'] = $firstId;
        }

        return $resultRedirect->setPath('*/*/edit', $params);
    }
}
