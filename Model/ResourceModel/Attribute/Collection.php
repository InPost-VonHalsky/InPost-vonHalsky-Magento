<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\Attribute;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(
            \Inpost\VonHalsky\Model\Attribute::class,
            \Inpost\VonHalsky\Model\ResourceModel\Attribute::class
        );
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
     * Add filter by InPost attribute IDs
     */
    public function addInpostAttributeIdFilter(array $inpostAttributeIds): self
    {
        $this->addFieldToFilter('inpost_attribute_id', ['in' => $inpostAttributeIds]);
        return $this;
    }

    /**
     * Add filter by attribute type
     */
    public function addTypeFilter(string $type): self
    {
        $this->addFieldToFilter('type', $type);
        return $this;
    }
}
