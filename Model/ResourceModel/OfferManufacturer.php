<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class OfferManufacturer extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_offer_manufacturer', 'entity_id');
    }
}
