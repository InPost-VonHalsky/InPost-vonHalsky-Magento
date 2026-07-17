<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(
            \Inpost\VonHalsky\Model\AttributeDictionary::class,
            \Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary::class
        );
    }

    /**
     * Add filter by attribute ID
     */
    public function addAttributeFilter(int $attributeId): self
    {
        $this->addFieldToFilter('attribute_entity_id', $attributeId);
        return $this;
    }

    /**
     * Add filter by language
     */
    public function addLanguageFilter(?string $lang): self
    {
        if ($lang !== null) {
            $this->addFieldToFilter('lang', $lang);
        }
        return $this;
    }

    /**
     * Add filter to show only active options
     */
    public function addActiveFilter(): self
    {
        $this->addFieldToFilter('active', 1);
        return $this;
    }

    /**
     * Join with attribute table to get attribute details
     */
    public function joinAttributeData(): self
    {
        $this->getSelect()->join(
            ['attr' => $this->getTable('inpost_attribute')],
            'main_table.attribute_entity_id = attr.entity_id',
            [
                'attribute_name' => 'attr.name',
                'attribute_type' => 'attr.type',
                'inpost_api_attribute_id' => 'attr.inpost_attribute_id'
            ]
        );
        return $this;
    }
}
