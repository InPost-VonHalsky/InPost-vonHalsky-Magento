<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Form\Categories;

use Magento\Catalog\Ui\Component\Product\Form\Categories\Options as BaseOptions;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\RequestInterface;

/**
 * Extended Category Options provider with expanded path support
 */
class Options extends BaseOptions implements OptionSourceInterface
{
    protected $request;
    protected $categoryCollectionFactory;

    public function __construct(
        CategoryCollectionFactory $categoryCollectionFactory,
        RequestInterface $request
    ) {
        $this->request = $request;
        parent::__construct($categoryCollectionFactory, $request);
    }

    /**
     * Get options array with expanded paths for selected categories
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        $options = parent::toOptionArray();

        // Get current mapping ID to determine which categories should be expanded
        $mappingId = $this->request->getParam('id');
        if (!$mappingId) {
            return $options;
        }

        // Get linked category IDs for this mapping
        $linkedCategoryIds = $this->getLinkedCategoryIds((int) $mappingId);

        if ($linkedCategoryIds === []) {
            return $options;
        }

        // Get all parent category IDs that should be expanded
        $expandedCategoryIds = $this->getExpandedCategoryIds($linkedCategoryIds);

        // Mark categories as expanded in the options
        return $this->markExpandedCategories($options, $expandedCategoryIds);
    }

    /**
     * Get linked category IDs for a mapping
     *
     * @param int $mappingId
     * @return array
     */
    private function getLinkedCategoryIds(int $mappingId): array
    {
        $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
        $categoryLinkService = $objectManager->get(\Inpost\VonHalsky\Service\CategoryLinkService::class);

        return $categoryLinkService->getCategoryIdsByMapping($mappingId);
    }

    /**
     * Get all category IDs that should be expanded (including parent path)
     *
     * @param array $categoryIds
     * @return array
     */
    private function getExpandedCategoryIds(array $categoryIds): array
    {
        $expandedIds = [];

        foreach ($categoryIds as $categoryId) {
            // Get parent path for this category
            $parentIds = $this->getParentCategoryIds((int) $categoryId);
            $expandedIds = array_merge($expandedIds, $parentIds);
            $expandedIds[] = $categoryId;
        }

        return array_unique($expandedIds);
    }

    /**
     * Get parent category IDs for a given category
     *
     * @param int $categoryId
     * @return array
     */
    private function getParentCategoryIds(int $categoryId): array
    {
        $collection = $this->categoryCollectionFactory->create();
        $category = $collection->addFieldToFilter('entity_id', $categoryId)->getFirstItem();

        if (!$category->getId()) {
            return [];
        }

        $path = $category->getPath();
        $pathIds = explode('/', (string) $path);

        // Remove root category (ID 1) and current category from path
        return array_filter($pathIds, fn($id): bool => $id != 1 && $id != $categoryId && !empty($id));
    }

    /**
     * Mark categories as expanded in options array
     *
     * @param array $options
     * @param array $expandedIds
     * @return array
     */
    private function markExpandedCategories(array $options, array $expandedIds): array
    {
        return array_map(function ($option) use ($expandedIds) {
            if (isset($option['value']) && in_array($option['value'], $expandedIds)) {
                $option['is_expanded'] = true;
            }

            // Recursively process child options if they exist
            if (isset($option['optgroup']) && is_array($option['optgroup'])) {
                $option['optgroup'] = $this->markExpandedCategories($option['optgroup'], $expandedIds);
            }

            return $option;
        }, $options);
    }
}
