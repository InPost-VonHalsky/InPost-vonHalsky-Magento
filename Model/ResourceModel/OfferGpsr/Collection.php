<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferGpsr;

use Inpost\VonHalsky\Model\OfferGpsr as OfferGpsrModel;
use Inpost\VonHalsky\Model\ResourceModel\OfferGpsr as OfferGpsrResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * OfferGpsr Collection
 *
 * Collection for GPSR entities
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * Initialize collection
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(OfferGpsrModel::class, OfferGpsrResource::class);
    }
}
