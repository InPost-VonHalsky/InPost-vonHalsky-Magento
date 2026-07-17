<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferManual;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\OfferManual as OfferManualModel;
use Inpost\VonHalsky\Model\ResourceModel\OfferManual as OfferManualResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(OfferManualModel::class, OfferManualResource::class);
    }
}
