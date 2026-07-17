<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Ui\DataProvider\AbstractDataProvider;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory;
use Magento\Framework\App\RequestInterface;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;

class AttributeMappingDataProvider extends AbstractDataProvider
{
    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        private readonly CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $this->collectionFactory->create();

        // Join with attribute table to get attribute details
        $this->collection->joinAttributeData();

        // Filter to show only attributes for leaf categories
        $this->collection->addLeafCategoriesFilter();

        // Filter attributes by category_id
        $categoryId = (int)$this->request->getParam('id');

        // Also check for category_mapping_id parameter (from form exports)
        if ($categoryId === 0) {
            $inpostCategoryId = $this->request->getParam('category_mapping_id');
            if ($inpostCategoryId) {
                // Find the entity_id of the category mapping with this category_mapping_id
                $categoryMappingCollection = $this->categoryMappingCollectionFactory->create();
                $categoryMappingCollection->addFieldToFilter('category_mapping_id', $inpostCategoryId);
                $categoryMapping = $categoryMappingCollection->getFirstItem();
                if ($categoryMapping->getId()) {
                    $categoryId = (int)$categoryMapping->getId();
                }
            }
        }

        if ($categoryId !== 0) {
            $this->collection->addCategoryMappingFilter($categoryId);
        } else {
            // Prevent loading all attributes across all categories
            // This is a safety measure to avoid duplicate ID errors
            $this->collection->addFieldToFilter('main_table.category_mapping_id', ['null' => true]);
        }

        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }
}
