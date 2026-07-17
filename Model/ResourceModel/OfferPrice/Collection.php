<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferPrice;

use Inpost\VonHalsky\Model\OfferPrice;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice as OfferPriceResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(OfferPrice::class, OfferPriceResource::class);
    }
}
