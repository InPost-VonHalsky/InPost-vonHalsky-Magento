<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class OfferPrice extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_offer_price', 'entity_id');
    }
}
