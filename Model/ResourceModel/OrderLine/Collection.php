<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\OrderLine;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

/**
 * InPost Order Line Collection
 */
class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'inpost_order_line_collection';

    /**
     * Initialize collection model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(
            \Inpost\VonHalsky\Model\OrderLine::class,
            \Inpost\VonHalsky\Model\ResourceModel\OrderLine::class
        );
    }
}
