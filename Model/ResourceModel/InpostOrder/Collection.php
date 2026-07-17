<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\InpostOrder;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\InpostOrder;
use Inpost\VonHalsky\Model\ResourceModel\InpostOrder as InpostOrderResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * Resource initialization
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(InpostOrder::class, InpostOrderResource::class);
    }

    /**
     * Add status filter
     *
     * @param string|array $status
     * @return $this
     */
    public function addStatusFilter($status): self
    {
        if (is_array($status)) {
            $this->addFieldToFilter('status', ['in' => $status]);
        } else {
            $this->addFieldToFilter('status', $status);
        }

        return $this;
    }

    /**
     * Add organization filter
     *
     * @param string $organizationId
     * @return $this
     */
    public function addOrganizationFilter(string $organizationId): self
    {
        $this->addFieldToFilter('organization_id', $organizationId);
        return $this;
    }

    /**
     * Add buyer email filter
     *
     * @param string $buyerEmail
     * @return $this
     */
    public function addBuyerEmailFilter(string $buyerEmail): self
    {
        $this->addFieldToFilter('buyer_email', ['like' => '%' . $buyerEmail . '%']);
        return $this;
    }

    /**
     * Add created date range filter
     *
     * @param string|null $from
     * @param string|null $to
     * @return $this
     */
    public function addCreatedDateFilter(?string $from = null, ?string $to = null): self
    {
        $dateFilter = [];

        if ($from !== null) {
            $dateFilter['gteq'] = $from;
        }

        if ($to !== null) {
            $dateFilter['lteq'] = $to;
        }

        if ($dateFilter !== []) {
            $this->addFieldToFilter('created_at', $dateFilter);
        }

        return $this;
    }

    /**
     * Add recent orders filter (last N days)
     *
     * @param int $days
     * @return $this
     */
    public function addRecentFilter(int $days = 30): self
    {
        $date = new \DateTime();
        $date->modify('-' . $days . ' days');

        $this->addFieldToFilter('created_at', ['gteq' => $date->format('Y-m-d H:i:s')]);
        return $this;
    }

    /**
     * Order by creation date
     *
     * @param string $direction
     * @return $this
     */
    public function orderByCreatedAt(string $direction = 'DESC'): self
    {
        $this->addOrder('created_at', $direction);
        return $this;
    }

    /**
     * Order by update date
     *
     * @param string $direction
     * @return $this
     */
    public function orderByUpdatedAt(string $direction = 'DESC'): self
    {
        $this->addOrder('updated_at', $direction);
        return $this;
    }

    /**
     * Get status summary
     *
     * @return array
     */
    public function getStatusSummary(): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['status', 'COUNT(*) as count'])
            ->group('status');

        return $connection->fetchPairs($select);
    }

    /**
     * Get orders count by organization
     *
     * @return array
     */
    public function getOrganizationSummary(): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['organization_id', 'COUNT(*) as count'])
            ->group('organization_id');

        return $connection->fetchPairs($select);
    }
}
