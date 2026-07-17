<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OfferAttribute;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\OfferAttribute as Model;
use Inpost\VonHalsky\Model\ResourceModel\OfferAttribute as ResourceModel;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(Model::class, ResourceModel::class);
    }
}
