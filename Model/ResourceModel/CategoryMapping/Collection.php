<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\CategoryMapping;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\CategoryMapping as CategoryMappingModel;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping as CategoryMappingResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(CategoryMappingModel::class, CategoryMappingResource::class);
    }

    public function addLanguageFilter(string $language): self
    {
        $this->addFieldToFilter('language', $language);
        return $this;
    }

    public function addActiveFilter(): self
    {
        $this->addFieldToFilter('is_active', 1);
        return $this;
    }

    public function addParentFilter(?string $parentId): self
    {
        if ($parentId === null) {
            $this->addFieldToFilter('inpost_parent_id', ['null' => true]);
        } else {
            $this->addFieldToFilter('inpost_parent_id', $parentId);
        }
        return $this;
    }

    public function addLevelFilter(int $level): self
    {
        $this->addFieldToFilter('level', $level);
        return $this;
    }

    public function addLeafFilter(): self
    {
        $this->addFieldToFilter('is_leaf', 1);
        return $this;
    }

    public function addCategoryIdFilter(array $categoryIds): self
    {
        $this->addFieldToFilter('inpost_category_id', ['in' => $categoryIds]);
        return $this;
    }

    public function addSortOrder(): self
    {
        $this->setOrder('sort_order', 'ASC');
        return $this;
    }

    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this as $category) {
            $options[] = [
                'value' => $category->getCategoryId(),
                'label' => $category->getName()
            ];
        }
        return $options;
    }

    public function toHierarchicalArray(): array
    {
        $categories = [];
        foreach ($this as $category) {
            $categories[] = [
                'id' => $category->getCategoryId(),
                'parent_id' => $category->getParentId(),
                'name' => $category->getName(),
                'level' => $category->getLevel(),
                'is_leaf' => $category->getIsLeaf(),
                'sort_order' => $category->getSortOrder()
            ];
        }
        return $categories;
    }
}
