<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class InpostOrder extends AbstractDb
{
    /**
     * Resource initialization
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init('inpost_order', 'entity_id');
    }

    /**
     * Check if order with given InPost order ID exists
     *
     * @param string $inpostOrderId
     * @return bool
     */
    public function isOrderExists(string $inpostOrderId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'entity_id')
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->limit(1);

        return (bool)$connection->fetchOne($select);
    }

    /**
     * Get order ID by InPost order ID
     *
     * @param string $inpostOrderId
     * @return int|null
     */
    public function getIdByInpostOrderId(string $inpostOrderId): ?int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'entity_id')
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->limit(1);

        $id = $connection->fetchOne($select);
        return $id ? (int)$id : null;
    }

    /**
     * Update order sync time
     *
     * @param int $orderId
     * @return $this
     */
    public function updateSyncTime(int $orderId): self
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['synced_at' => new \Zend_Db_Expr('NOW()')],
            ['entity_id = ?' => $orderId]
        );

        return $this;
    }

    /**
     * Get orders by status
     *
     * @param string $status
     * @param int|null $limit
     * @return array
     */
    public function getOrdersByStatus(string $status, ?int $limit = null): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('status = ?', $status)
            ->order('created_at DESC');

        if ($limit !== null) {
            $select->limit($limit);
        }

        return $connection->fetchAll($select);
    }

    /**
     * Get orders by organization ID
     *
     * @param string $organizationId
     * @param int|null $limit
     * @return array
     */
    public function getOrdersByOrganization(string $organizationId, ?int $limit = null): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('organization_id = ?', $organizationId)
            ->order('created_at DESC');

        if ($limit !== null) {
            $select->limit($limit);
        }

        return $connection->fetchAll($select);
    }
}
