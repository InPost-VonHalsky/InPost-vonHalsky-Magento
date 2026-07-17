<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer;

use Inpost\VonHalsky\Model\OfferManufacturer;
use Inpost\VonHalsky\Model\ResourceModel\OfferManufacturer as OfferManufacturerResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(OfferManufacturer::class, OfferManufacturerResource::class);
    }
}
