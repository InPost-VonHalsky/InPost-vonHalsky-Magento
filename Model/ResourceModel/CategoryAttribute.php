<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class CategoryAttribute extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_category_attribute', 'entity_id');
    }

    /**
     * Load category-attribute mapping by category and attribute IDs
     */
    public function loadByCategoryAndAttribute(\Inpost\VonHalsky\Model\CategoryAttribute $model, int $categoryMappingId, int $attributeId): \Inpost\VonHalsky\Model\CategoryAttribute
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('category_mapping_id = ?', $categoryMappingId)
            ->where('inpost_attribute_id = ?', $attributeId);

        $data = $connection->fetchRow($select);
        if ($data) {
            $model->setData($data);
        }

        return $model;
    }

    /**
     * Check if category-attribute mapping exists
     */
    public function mappingExists(int $categoryMappingId, int $attributeId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['COUNT(*)'])
            ->where('category_mapping_id = ?', $categoryMappingId)
            ->where('inpost_attribute_id = ?', $attributeId);

        return (int)$connection->fetchOne($select) > 0;
    }

    /**
     * Get attribute IDs for a category by entity ID
     */
    public function getAttributeIdsForCategory(int $categoryMappingId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['inpost_attribute_id'])
            ->where('category_mapping_id = ?', $categoryMappingId);

        return $connection->fetchCol($select);
    }

    /**
     * Get attribute IDs for a category by InPost UUID
     */
    public function getAttributeIdsForInpostCategory(string $inpostCategoryId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['inpost_attribute_id'])
            ->where('inpost_category_id = ?', $inpostCategoryId);

        return $connection->fetchCol($select);
    }

    /**
     * Get category mapping IDs for an attribute
     */
    public function getCategoryIdsForAttribute(int $attributeId): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['category_mapping_id'])
            ->where('inpost_attribute_id = ?', $attributeId);

        return $connection->fetchCol($select);
    }
}
