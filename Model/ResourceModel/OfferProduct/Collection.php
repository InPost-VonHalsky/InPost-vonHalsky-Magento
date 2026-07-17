<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferProduct;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\OfferProduct as OfferProductModel;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct as OfferProductResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(OfferProductModel::class, OfferProductResource::class);
    }

    /**
     * Filter by offer ID
     *
     * @param int $offerId
     * @return $this
     */
    public function addOfferIdFilter(int $offerId): self
    {
        $this->addFieldToFilter('offer_id', $offerId);
        return $this;
    }
}
