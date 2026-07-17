<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\AttributeDictionaryMapping;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Inpost\VonHalsky\Model\AttributeDictionaryMapping;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionaryMapping as AttributeDictionaryMappingResource;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(AttributeDictionaryMapping::class, AttributeDictionaryMappingResource::class);
    }
}
