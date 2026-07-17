<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferStock;

use Inpost\VonHalsky\Model\OfferStock;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock as OfferStockResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(OfferStock::class, OfferStockResource::class);
    }
}
