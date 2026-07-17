<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(
            \Inpost\VonHalsky\Model\CategoryAttribute::class,
            \Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute::class
        );
    }

    /**
     * Override setOrder to qualify ambiguous column names
     *
     * @param string $field
     * @param string $direction
     * @return $this
     */
    public function setOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        // Qualify ambiguous column name with table alias
        if ($field === 'inpost_attribute_id') {
            // Check if attr table is joined to determine which column to use
            $from = $this->getSelect()->getPart(\Zend_Db_Select::FROM);
            $field = isset($from['attr']) ? 'main_table.inpost_attribute_id' : 'main_table.inpost_attribute_id';
        }

        return parent::setOrder($field, $direction);
    }

    /**
     * Override to ensure entity_id is always qualified with table name to avoid ambiguity.
     * Supports filtering by InPost category UUID directly via 'category_id' or 'inpost_category_id'.
     * Qualifies ambiguous columns (name, description) to prevent SQL errors.
     */
    public function addFieldToFilter($field, $condition = null)
    {
        if (in_array($field, ['category_id', 'inpost_category_id'], true)) {
            // Direct filter on inpost_category_id (UUID) column - no join needed!
            $field = 'main_table.inpost_category_id';
        } elseif ($field === 'entity_id') {
            $field = 'main_table.entity_id';
        } elseif ($field === 'name') {
            // Qualify to attr.name (attribute name, not category name)
            $field = 'attr.name';
        } elseif ($field === 'description') {
            // Qualify to attr.description (attribute description, not category description)
            $field = 'attr.description';
        }
        return parent::addFieldToFilter($field, $condition);
    }

    /**
     * Add filter by category mapping entity ID (database ID)
     */
    public function addCategoryMappingFilter(int $categoryMappingId): self
    {
        $this->addFieldToFilter('category_mapping_id', $categoryMappingId);
        return $this;
    }

    /**
     * Add filter by InPost category UUID (business ID)
     */
    public function addInpostCategoryFilter(string $inpostCategoryId): self
    {
        $this->addFieldToFilter('inpost_category_id', $inpostCategoryId);
        return $this;
    }

    /**
     * Add filter by attribute ID
     */
    public function addAttributeFilter(int $attributeId): self
    {
        $this->addFieldToFilter('inpost_attribute_id', $attributeId);
        return $this;
    }

    /**
     * Join with attribute table to get attribute details
     *
     * @param string $locale Language code to filter attributes (default: 'pl')
     * @return self
     */
    public function joinAttributeData(string $locale = 'pl'): self
    {
        $this->getSelect()->join(
            ['attr' => $this->getTable('inpost_attribute')],
            'main_table.inpost_attribute_id = attr.entity_id AND attr.lang = ' . $this->getConnection()->quote($locale) . ' AND attr.is_active = 1',
            [
                'attribute_entity_id' => 'attr.entity_id', // Add entity_id for dictionary lookups
                'name' => 'attr.name',
                'type' => 'attr.type',
                'lang' => 'attr.lang',
                'expected_value' => 'attr.expected_value',
                'description' => 'attr.description',
                'required' => 'attr.required',
                'attribute_inpost_id' => 'attr.inpost_attribute_id' // Renamed to avoid ambiguity
            ]
        );
        return $this;
    }

    /**
     * Join with category mapping table to get category details
     */
    public function joinCategoryData(): self
    {
        $this->getSelect()->join(
            ['cat' => $this->getTable('inpost_category_mapping')],
            'main_table.category_mapping_id = cat.entity_id',
            [
                'category_name' => 'cat.name',
                'category_inpost_id' => 'cat.inpost_category_id',
                'category_language' => 'cat.language'
            ]
        );
        return $this;
    }

    /**
     * Add filter to show only attributes with Magento mappings
     */
    public function addMappedAttributesFilter(): self
    {
        $this->addFieldToFilter('magento_attribute_code', ['notnull' => true]);
        $this->addFieldToFilter('magento_attribute_code', ['neq' => '']);
        return $this;
    }

    /**
     * Add filter to show only attributes without Magento mappings
     */
    public function addUnmappedAttributesFilter(): self
    {
        $this->addFieldToFilter(
            ['magento_attribute_code', 'magento_attribute_code'],
            [['null' => true], ['eq' => '']]
        );
        return $this;
    }

    /**
     * Add filter to show only attributes for leaf categories
     */
    public function addLeafCategoriesFilter(): self
    {
        $this->getSelect()->join(
            ['cat_leaf' => $this->getTable('inpost_category_mapping')],
            'main_table.category_mapping_id = cat_leaf.entity_id',
            []
        );
        $this->addFieldToFilter('cat_leaf.is_leaf', 1);
        return $this;
    }
}
