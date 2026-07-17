<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\CategoryMapping;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Inpost\VonHalsky\Service\CategoryLinkService;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Ui\DataProvider\AbstractDataProvider;

/**
 * CategoryMapping form data provider
 */
class DataProvider extends AbstractDataProvider
{
    private readonly \Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory $collectionFactory;

    /**
     * @var array
     */
    private $loadedData;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param DataPersistorInterface $dataPersistor
     * @param CategoryMappingRepositoryInterface $categoryMappingRepository
     * @param CategoryLinkService $categoryLinkService
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly CategoryMappingRepositoryInterface $categoryMappingRepository,
        private readonly CategoryLinkService $categoryLinkService,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();
        $this->collectionFactory = $collectionFactory;
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    /**
     * Get data
     *
     * @return array
     */
    public function getData(): array
    {
        if ($this->loadedData !== null) {
            return $this->loadedData;
        }

        $items = $this->collection->getItems();
        foreach ($items as $categoryMapping) {
            $mappingData = $categoryMapping->getData();
            // Boolean helper for UI conditions
            $mappingData['is_leaf_bool'] = (bool)$categoryMapping->getIsLeaf();

            // Load linked Magento category IDs (returned as strings for UI compatibility)
            $categoryIds = $this->categoryLinkService->getCategoryIdsByMapping((int) $categoryMapping->getEntityId());
            $mappingData['magento_categories'] = $categoryIds;

            // Add expanded category paths for tree display
            $mappingData['expanded_category_paths'] = $this->getExpandedCategoryPaths($categoryIds);

            $this->loadedData[$categoryMapping->getEntityId()] = $mappingData;
        }

        $data = $this->dataPersistor->get('inpost_category_mapping');
        if (!empty($data)) {
            $id = $data['entity_id'] ?? null;
            if ($id) {
                // Ensure category links are loaded for persisted data too
                if (!isset($data['magento_categories'])) {
                    // getCategoryIdsByMapping returns strings for UI compatibility
                    $data['magento_categories'] = $this->categoryLinkService->getCategoryIdsByMapping((int) $id);
                }
                if (!isset($data['expanded_category_paths'])) {
                    $data['expanded_category_paths'] = $this->getExpandedCategoryPaths($data['magento_categories'] ?? []);
                }
                if (!isset($data['is_leaf_bool'])) {
                    $data['is_leaf_bool'] = (bool)($data['is_leaf'] ?? false);
                }
                $this->loadedData[$id] = $data;
            }
            $this->dataPersistor->clear('inpost_category_mapping');
        }

        return $this->loadedData ?? [];
    }

    /**
     * Get meta information
     *
     * @return array
     */
    public function getMeta(): array
    {
        $meta = parent::getMeta();

        // Add dynamic options for parent categories
        $meta['general']['children']['parent_id']['arguments']['data']['options'] = $this->getParentCategoryOptions();

        return $meta;
    }

    /**
     * Get parent category options for dropdown
     *
     * @return array
     */
    private function getParentCategoryOptions(): array
    {
        $options = [
            ['value' => '', 'label' => __('-- Please Select --')]
        ];

        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['entity_id', 'name', 'level'])
               ->addFieldToFilter('is_active', 1)
               ->setOrder('level', 'ASC')
               ->setOrder('sort_order', 'ASC');

        foreach ($collection as $item) {
            $prefix = str_repeat('-- ', $item->getLevel());
            $options[] = [
                'value' => $item->getEntityId(),
                'label' => $prefix . $item->getName()
            ];
        }

        return $options;
    }

    /**
     * Get expanded category paths for tree display
     *
     * @param array $categoryIds
     * @return array
     */
    private function getExpandedCategoryPaths(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $expandedPaths = [];

        foreach ($categoryIds as $categoryId) {
            $path = $this->getCategoryPath((int) $categoryId);
            if ($path !== []) {
                $expandedPaths = array_merge($expandedPaths, $path);
            }
        }

        return array_unique($expandedPaths);
    }

    /**
     * Get category path from root to category
     *
     * @param int $categoryId
     * @return array
     */
    private function getCategoryPath(int $categoryId): array
    {
        try {
            $collection = $this->categoryCollectionFactory->create();
            $category = $collection->addFieldToFilter('entity_id', $categoryId)->getFirstItem();

            if (!$category->getId()) {
                return [];
            }

            $path = $category->getPath();
            $pathIds = explode('/', (string) $path);

            // Remove root category (ID 1) and filter out empty values
            return array_filter($pathIds, fn($id): bool => !empty($id) && $id != 1);

        } catch (\Exception) {
            return [];
        }
    }
}
