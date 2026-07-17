<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\CategoryLink;

use Inpost\VonHalsky\Model\CategoryLink;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink as CategoryLinkResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * CategoryLink Collection
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'link_id';

    /**
     * Define resource model
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(CategoryLink::class, CategoryLinkResource::class);
    }

    /**
     * Filter by mapping ID
     *
     * @param int $mappingId
     * @return $this
     */
    public function addMappingIdFilter(int $mappingId): self
    {
        return $this->addFieldToFilter('mapping_id', $mappingId);
    }

    /**
     * Filter by Magento category ID
     *
     * @param int $categoryId
     * @return $this
     */
    public function addMagentoCategoryIdFilter(int $categoryId): self
    {
        return $this->addFieldToFilter('magento_category_id', $categoryId);
    }

    /**
     * Filter by store ID
     *
     * @param int $storeId
     * @return $this
     */
    public function addStoreIdFilter(int $storeId): self
    {
        return $this->addFieldToFilter('store_id', $storeId);
    }

    /**
     * Get category IDs for a specific mapping
     *
     * Returns string IDs for compatibility with Magento's category UI components
     *
     * @param int $mappingId
     * @return array Array of category IDs as strings
     */
    public function getCategoryIdsByMapping(int $mappingId): array
    {
        $this->clear();
        $this->addMappingIdFilter($mappingId);
        $this->addFieldToSelect('magento_category_id');

        $categoryIds = [];
        foreach ($this->getItems() as $item) {
            // Convert to string for UI component compatibility (Magento category IDs are strings)
            $categoryIds[] = (string) $item->getMagentoCategoryId();
        }

        return $categoryIds;
    }

    /**
     * Batch get all linked categories for multiple mapping IDs
     *
     * @param array $mappingIds
     * @return array Map of mapping_id => [category_ids]
     */
    public function getAllLinkedCategoriesByMappings(array $mappingIds): array
    {
        if ($mappingIds === []) {
            return [];
        }

        $this->clear();
        $this->addFieldToFilter('mapping_id', ['in' => $mappingIds]);
        $this->addFieldToSelect(['mapping_id', 'magento_category_id']);

        $linkedCategoriesMap = [];
        foreach ($this->getItems() as $item) {
            $mappingId = $item->getMappingId();
            $categoryId = $item->getMagentoCategoryId();

            if (!isset($linkedCategoriesMap[$mappingId])) {
                $linkedCategoriesMap[$mappingId] = [];
            }
            $linkedCategoriesMap[$mappingId][] = $categoryId;
        }

        return $linkedCategoriesMap;
    }

    /**
     * Join with category entity table to get category names
     *
     * @return $this
     */
    public function joinCategoryNames(): self
    {
        $this->getSelect()
            ->join(
                ['ce' => $this->getTable('catalog_category_entity')],
                'main_table.magento_category_id = ce.entity_id',
                []
            )
            ->join(
                ['cev' => $this->getTable('catalog_category_entity_varchar')],
                'ce.entity_id = cev.entity_id AND cev.attribute_id = (SELECT attribute_id FROM eav_attribute WHERE attribute_code = "name" AND entity_type_id = (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = "catalog_category"))',
                ['category_name' => 'cev.value']
            );

        return $this;
    }
}
