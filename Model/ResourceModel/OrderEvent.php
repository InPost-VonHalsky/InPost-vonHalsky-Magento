<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class OrderEvent extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_order_event', 'entity_id');
    }

    /**
     * Load order event by InPost order ID and event type
     *
     * @param \Inpost\VonHalsky\Model\OrderEvent $object
     * @param string $inpostOrderId
     * @param string $eventType
     * @return $this
     */
    public function loadByInpostOrderIdAndType(\Inpost\VonHalsky\Model\OrderEvent $object, string $inpostOrderId, string $eventType): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->order('occured_at DESC')
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
            // Critical: Set the ID so Magento knows this is an existing record
            if (isset($data['entity_id'])) {
                $object->setId($data['entity_id']);
            }
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }

    /**
     * Load order event by Magento order ID and event type
     *
     * @param \Inpost\VonHalsky\Model\OrderEvent $object
     * @param int $magentoOrderId
     * @param string $eventType
     * @return $this
     */
    public function loadByMagentoOrderIdAndType(\Inpost\VonHalsky\Model\OrderEvent $object, int $magentoOrderId, string $eventType): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('magento_order_id = ?', $magentoOrderId)
            ->where('order_event_type = ?', $eventType)
            ->order('occured_at DESC')
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
            // Critical: Set the ID so Magento knows this is an existing record
            if (isset($data['entity_id'])) {
                $object->setId($data['entity_id']);
            }
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }

    /**
     * Delete order events by InPost order ID
     *
     * @param string $inpostOrderId
     * @return int Number of deleted records
     */
    public function deleteByInpostOrderId(string $inpostOrderId): int
    {
        $connection = $this->getConnection();
        return $connection->delete(
            $this->getMainTable(),
            ['inpost_order_id = ?' => $inpostOrderId]
        );
    }

    /**
     * Delete order events by Magento order ID
     *
     * @param int $magentoOrderId
     * @return int Number of deleted records
     */
    public function deleteByMagentoOrderId(int $magentoOrderId): int
    {
        $connection = $this->getConnection();
        return $connection->delete(
            $this->getMainTable(),
            ['magento_order_id = ?' => $magentoOrderId]
        );
    }

    /**
     * Get latest order events by InPost order ID
     *
     * @param string $inpostOrderId
     * @param int $limit
     * @return array
     */
    public function getLatestEventsByInpostOrderId(string $inpostOrderId, int $limit = 10): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->order('occured_at DESC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Get latest order events by Magento order ID
     *
     * @param int $magentoOrderId
     * @param int $limit
     * @return array
     */
    public function getLatestEventsByMagentoOrderId(int $magentoOrderId, int $limit = 10): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('magento_order_id = ?', $magentoOrderId)
            ->order('occured_at DESC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Get order events count by event type
     *
     * @param string $eventType
     * @param string|null $dateFrom
     * @param string|null $dateTo
     * @return int
     */
    public function getEventCountByType(string $eventType, ?string $dateFrom = null, ?string $dateTo = null): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'COUNT(*)')
            ->where('order_event_type = ?', $eventType);

        if ($dateFrom) {
            $select->where('occured_at >= ?', $dateFrom);
        }

        if ($dateTo) {
            $select->where('occured_at <= ?', $dateTo);
        }

        return (int) $connection->fetchOne($select);
    }

    /**
     * Find Magento order ID by InPost order ID
     *
     * @param string $inpostOrderId
     * @return int|null
     */
    public function findMagentoOrderIdByInpostOrderId(string $inpostOrderId): ?int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'magento_order_id')
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->where('magento_order_id IS NOT NULL')
            ->order('occured_at DESC')
            ->limit(1);

        $result = $connection->fetchOne($select);
        return $result ? (int) $result : null;
    }

    /**
     * Load order event by InPost order ID (latest record)
     *
     * @param \Inpost\VonHalsky\Model\OrderEvent $object
     * @param string $inpostOrderId
     * @param string $field
     * @return $this
     */
    public function load(\Magento\Framework\Model\AbstractModel $object, $value, $field = null): self
    {
        if ($field === 'inpost_order_id') {
            return $this->loadByInpostOrderId($object, $value);
        }

        return parent::load($object, $value, $field);
    }

    /**
     * Load latest order event by InPost order ID
     *
     * @param \Inpost\VonHalsky\Model\OrderEvent $object
     * @param string $inpostOrderId
     * @return $this
     */
    public function loadByInpostOrderId(\Inpost\VonHalsky\Model\OrderEvent $object, string $inpostOrderId): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_order_id = ?', $inpostOrderId)
            ->order('occured_at DESC')
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
            // Critical: Set the ID so Magento knows this is an existing record
            if (isset($data['entity_id'])) {
                $object->setId($data['entity_id']);
            }
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }

    /**
     * Get the latest event ID (for untilId parameter)
     * Returns the inpost_order_event_id of the most recent event
     *
     * @return string|null
     */
    public function getLatestEventId(): ?string
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'inpost_order_event_id')
            ->where('inpost_order_event_id IS NOT NULL')
            ->order('occured_at DESC')
            ->limit(1);

        $result = $connection->fetchOne($select);
        return $result ?: null;
    }

    /**
     * Check if order event exists by event ID
     *
     * @param string $eventId
     * @return bool
     */
    public function existsByEventId(string $eventId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'COUNT(*)')
            ->where('inpost_order_event_id = ?', $eventId);

        return (int) $connection->fetchOne($select) > 0;
    }

    /**
     * Load order event by InPost event ID
     *
     * @param \Inpost\VonHalsky\Model\OrderEvent $object
     * @param string $eventId
     * @return $this
     */
    public function loadByEventId(\Inpost\VonHalsky\Model\OrderEvent $object, string $eventId): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_order_event_id = ?', $eventId)
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
            // Critical: Set the ID so Magento knows this is an existing record
            if (isset($data['entity_id'])) {
                $object->setId($data['entity_id']);
            }
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }
}
