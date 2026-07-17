<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferEvent;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\OfferEvent as OfferEventModel;
use Inpost\VonHalsky\Model\ResourceModel\OfferEvent as OfferEventResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(OfferEventModel::class, OfferEventResource::class);
    }

    /**
     * Filter by InPost offer ID
     *
     * @param string $inpostOfferId
     * @return $this
     */
    public function addInpostOfferIdFilter(string $inpostOfferId): self
    {
        $this->addFieldToFilter('inpost_offer_id', $inpostOfferId);
        return $this;
    }

    /**
     * Filter by offer event type
     *
     * @param string|array $eventType
     * @return $this
     */
    public function addOfferEventTypeFilter($eventType): self
    {
        $this->addFieldToFilter('offer_event_type', $eventType);
        return $this;
    }

    /**
     * Filter by date range
     *
     * @param string|null $from
     * @param string|null $to
     * @return $this
     */
    public function addDateFilter(?string $from = null, ?string $to = null): self
    {
        if ($from) {
            $this->addFieldToFilter('occured_at', ['gteq' => $from]);
        }

        if ($to) {
            $this->addFieldToFilter('occured_at', ['lteq' => $to]);
        }

        return $this;
    }

    /**
     * Add order by occurred at descending
     *
     * @return $this
     */
    public function addLatestFirst(): self
    {
        $this->setOrder('occured_at', 'DESC');
        return $this;
    }

    /**
     * Add order by occurred at ascending
     *
     * @return $this
     */
    public function addOldestFirst(): self
    {
        $this->setOrder('occured_at', 'ASC');
        return $this;
    }

    /**
     * Get events grouped by event type with counts
     *
     * @return array
     */
    public function getEventTypeStats(): array
    {
        $select = $this->getSelect();
        $select->reset(\Magento\Framework\DB\Select::COLUMNS);
        $select->columns([
            'offer_event_type',
            'count' => new \Zend_Db_Expr('COUNT(*)')
        ]);
        $select->group('offer_event_type');

        $connection = $this->getConnection();
        return $connection->fetchAssoc($select);
    }

    /**
     * Join with inpost_offer table to get offer details
     *
     * @param array $fields
     * @return $this
     */
    public function joinOfferTable(array $fields = ['inpost_offer_id', 'status']): self
    {
        $this->getSelect()->joinLeft(
            ['offer' => $this->getTable('inpost_offer')],
            'main_table.inpost_offer_id = offer.inpost_offer_id',
            $fields
        );

        return $this;
    }
}
