<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OrderEvent;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\OrderEvent as OrderEventModel;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent as OrderEventResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(OrderEventModel::class, OrderEventResource::class);
    }

    /**
     * Filter by InPost order ID
     *
     * @param string $inpostOrderId
     * @return $this
     */
    public function addInpostOrderIdFilter(string $inpostOrderId): self
    {
        $this->addFieldToFilter('inpost_order_id', $inpostOrderId);
        return $this;
    }

    /**
     * Filter by order event type
     *
     * @param string|array $eventType
     * @return $this
     */
    public function addOrderEventTypeFilter($eventType): self
    {
        $this->addFieldToFilter('order_event_type', $eventType);
        return $this;
    }

    /**
     * Filter by Magento order ID
     *
     * @param int $magentoOrderId
     * @return $this
     */
    public function addMagentoOrderIdFilter(int $magentoOrderId): self
    {
        $this->addFieldToFilter('magento_order_id', $magentoOrderId);
        return $this;
    }

    /**
     * Filter out events without Magento order ID
     *
     * @return $this
     */
    public function addMagentoOrderExistsFilter(): self
    {
        $this->addFieldToFilter('magento_order_id', ['notnull' => true]);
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
            'order_event_type',
            'count' => new \Zend_Db_Expr('COUNT(*)')
        ]);
        $select->group('order_event_type');

        $connection = $this->getConnection();
        return $connection->fetchAssoc($select);
    }

    /**
     * Join with sales_order table to get order details
     *
     * @param array $fields
     * @return $this
     */
    public function joinOrderTable(array $fields = ['increment_id', 'status', 'state']): self
    {
        $this->getSelect()->joinLeft(
            ['order' => $this->getTable('sales_order')],
            'main_table.magento_order_id = order.entity_id',
            $fields
        );

        return $this;
    }

    /**
     * Get events with order information
     *
     * @return $this
     */
    public function addOrderInfo(): self
    {
        return $this->joinOrderTable([
            'increment_id',
            'status' => 'order.status',
            'state' => 'order.state',
            'grand_total',
            'created_at' => 'order.created_at'
        ]);
    }
}
