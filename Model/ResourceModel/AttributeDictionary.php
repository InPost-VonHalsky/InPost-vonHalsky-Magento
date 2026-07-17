<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class AttributeDictionary extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_attribute_dictionary', 'entity_id');
    }

    /**
     * Load dictionary option by composite key
     */
    public function loadByComposite(\Inpost\VonHalsky\Model\AttributeDictionary $model, int $attributeId, string $optionId, ?string $lang = null): \Inpost\VonHalsky\Model\AttributeDictionary
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('attribute_entity_id = ?', $attributeId)
            ->where('inpost_dictionary_option_id = ?', $optionId);

        if ($lang !== null) {
            $select->where('lang = ?', $lang);
        }

        $data = $connection->fetchRow($select);
        if ($data) {
            $model->setData($data);
        }

        return $model;
    }

    /**
     * Check if dictionary option exists
     */
    public function optionExists(int $attributeId, string $optionId, ?string $lang = null): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['COUNT(*)'])
            ->where('attribute_entity_id = ?', $attributeId)
            ->where('inpost_dictionary_option_id = ?', $optionId);

        if ($lang !== null) {
            $select->where('lang = ?', $lang);
        }

        return (int)$connection->fetchOne($select) > 0;
    }

    /**
     * Get all options for an attribute
     */
    public function getOptionsForAttribute(int $attributeId, ?string $lang = null): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('attribute_entity_id = ?', $attributeId)
            ->where('active = ?', 1);

        if ($lang !== null) {
            $select->where('lang = ?', $lang);
        }

        $select->order('value ASC');

        return $connection->fetchAll($select);
    }
}
