<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider\Product;

use Magento\Framework\Data\Collection;
use Magento\Ui\DataProvider\AddFieldToCollectionInterface;

/**
 * Add quantity field to product collection for grid filtering
 */
class AddQuantityFieldToCollection implements AddFieldToCollectionInterface
{
    /**
     * Add quantity field to collection
     *
     * @param Collection $collection
     * @param string $field
     * @param string|null $alias
     * @return void
     */
    public function addField(Collection $collection, $field, $alias = null): void
    {
        $collection->joinField(
            'qty',
            'cataloginventory_stock_item',
            'qty',
            'product_id=entity_id',
            '{{table}}.stock_id=1',
            'left'
        );
    }
}
