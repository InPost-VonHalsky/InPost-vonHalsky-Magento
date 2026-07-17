<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider\Product;

use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\Data\Collection;
use Magento\Ui\DataProvider\AddFilterToCollectionInterface;

/**
 * Add quantity filter to product collection for grid filtering
 */
class AddQuantityFilterToCollection implements AddFilterToCollectionInterface
{
    /**
     * Add quantity filter to collection
     *
     * @param Collection $collection
     * @param string $field
     * @param array|null $condition
     * @return void
     */
    public function addFilter(Collection $collection, $field, $condition = null): void
    {
        if (isset($condition['gteq'])) {
            $collection->getSelect()->where(
                AbstractCollection::ATTRIBUTE_TABLE_ALIAS_PREFIX . 'qty.qty >= ?',
                (float)$condition['gteq']
            );
        }
        if (isset($condition['lteq'])) {
            $collection->getSelect()->where(
                AbstractCollection::ATTRIBUTE_TABLE_ALIAS_PREFIX . 'qty.qty <= ?',
                (float)$condition['lteq']
            );
        }
    }
}
