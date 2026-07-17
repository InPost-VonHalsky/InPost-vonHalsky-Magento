<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * OfferGpsr Resource Model
 *
 * Handles database operations for GPSR data
 */
class OfferGpsr extends AbstractDb
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init('inpost_offer_gpsr', 'entity_id');
    }
}
