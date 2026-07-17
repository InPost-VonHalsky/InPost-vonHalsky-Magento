<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class OfferEvent extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_offer_event', 'entity_id');
    }

    /**
     * Load offer event by InPost offer ID and event type
     *
     * @param \Inpost\VonHalsky\Model\OfferEvent $object
     * @param string $inpostOfferId
     * @param string $eventType
     * @return $this
     */
    public function loadByInpostOfferIdAndType(\Inpost\VonHalsky\Model\OfferEvent $object, string $inpostOfferId, string $eventType): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_offer_id = ?', $inpostOfferId)
            ->where('offer_event_type = ?', $eventType)
            ->order('occured_at DESC')
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }

    /**
     * Delete offer events by InPost offer ID
     *
     * @param string $inpostOfferId
     * @return int Number of deleted records
     */
    public function deleteByInpostOfferId(string $inpostOfferId): int
    {
        $connection = $this->getConnection();
        return $connection->delete(
            $this->getMainTable(),
            ['inpost_offer_id = ?' => $inpostOfferId]
        );
    }

    /**
     * Get latest offer events by InPost offer ID
     *
     * @param string $inpostOfferId
     * @param int $limit
     * @return array
     */
    public function getLatestEventsByInpostOfferId(string $inpostOfferId, int $limit = 10): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_offer_id = ?', $inpostOfferId)
            ->order('occured_at DESC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Get offer events count by event type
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
            ->where('offer_event_type = ?', $eventType);

        if ($dateFrom) {
            $select->where('occured_at >= ?', $dateFrom);
        }

        if ($dateTo) {
            $select->where('occured_at <= ?', $dateTo);
        }

        return (int) $connection->fetchOne($select);
    }

    /**
     * Get the latest event ID (for untilId parameter)
     * Returns the inpost_offer_event_id of the most recent event
     *
     * @return string|null
     */
    public function getLatestEventId(): ?string
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'inpost_offer_event_id')
            ->where('inpost_offer_event_id IS NOT NULL')
            ->order('occured_at DESC')
            ->limit(1);

        $result = $connection->fetchOne($select);
        return $result ?: null;
    }

    /**
     * Check if offer event exists by event ID
     *
     * @param string $eventId
     * @return bool
     */
    public function existsByEventId(string $eventId): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), 'COUNT(*)')
            ->where('inpost_offer_event_id = ?', $eventId);

        return (int) $connection->fetchOne($select) > 0;
    }

    /**
     * Load offer event by InPost event ID
     *
     * @param \Inpost\VonHalsky\Model\OfferEvent $object
     * @param string $eventId
     * @return $this
     */
    public function loadByEventId(\Inpost\VonHalsky\Model\OfferEvent $object, string $eventId): self
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_offer_event_id = ?', $eventId)
            ->limit(1);

        $data = $connection->fetchRow($select);
        if ($data) {
            $object->setData($data);
        }

        $this->unserializeFields($object);
        $this->_afterLoad($object);

        return $this;
    }
}
