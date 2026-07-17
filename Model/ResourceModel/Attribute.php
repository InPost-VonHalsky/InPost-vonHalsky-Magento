<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Attribute extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_attribute', 'entity_id');
    }

    /**
     * Load attribute by InPost attribute ID and language
     */
    public function loadByInpostIdAndLang(\Inpost\VonHalsky\Model\Attribute $model, string $inpostAttributeId, ?string $lang = null): \Inpost\VonHalsky\Model\Attribute
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_attribute_id = ?', $inpostAttributeId);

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
     * Check if attribute exists by InPost ID and language
     */
    public function attributeExists(string $inpostAttributeId, ?string $lang = null): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['COUNT(*)'])
            ->where('inpost_attribute_id = ?', $inpostAttributeId);

        if ($lang !== null) {
            $select->where('lang = ?', $lang);
        }

        return (int)$connection->fetchOne($select) > 0;
    }
}
