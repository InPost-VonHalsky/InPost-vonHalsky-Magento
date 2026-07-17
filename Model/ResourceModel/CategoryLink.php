<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class CategoryLink extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('inpost_category_link', 'link_id');
    }
}
