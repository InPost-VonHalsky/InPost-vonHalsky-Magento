<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * InPost Order Line Resource Model
 */
class OrderLine extends AbstractDb
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('inpost_order_lines', 'entity_id');
    }

    /**
     * Load order line by order item ID
     *
     * @param \Inpost\VonHalsky\Model\OrderLine $orderLine
     * @param int $orderItemId
     * @return $this
     */
    public function loadByOrderItemId(\Inpost\VonHalsky\Model\OrderLine $orderLine, int $orderItemId): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('order_item_id = ?', $orderItemId);

        $data = $connection->fetchRow($select);
        if ($data) {
            $orderLine->setData($data);
        }

        return $this;
    }

    /**
     * Load order line by InPost offer ID
     *
     * @param \Inpost\VonHalsky\Model\OrderLine $orderLine
     * @param string $inpostOfferId
     * @return $this
     */
    public function loadByInpostOfferId(\Inpost\VonHalsky\Model\OrderLine $orderLine, string $inpostOfferId): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_offer_id = ?', $inpostOfferId);

        $data = $connection->fetchRow($select);
        if ($data) {
            $orderLine->setData($data);
        }

        return $this;
    }
}
