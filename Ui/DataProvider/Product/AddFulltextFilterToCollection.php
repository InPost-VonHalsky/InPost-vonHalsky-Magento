<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider\Product;

use Magento\Framework\Data\Collection;
use Magento\Ui\DataProvider\AddFilterToCollectionInterface;

/**
 * Add fulltext filter to product collection for grid search
 *
 * Handles the fulltext filter dispatched by <filterSearch name="fulltext"/> in UI component XML.
 * Without this strategy, the filter falls through to parent::addFilter() which tries to use
 * 'fulltext' as an EAV attribute name → LocalizedException.
 */
class AddFulltextFilterToCollection implements AddFilterToCollectionInterface
{
    /**
     * Add fulltext filter to collection (search by name or SKU)
     *
     * @param Collection $collection
     * @param string $field
     * @param array|null $condition
     * @return void
     */
    public function addFilter(Collection $collection, $field, $condition = null): void
    {
        $value = $condition['like'] ?? null;

        if ($value === null || $value === '') {
            return;
        }

        // Search across both name and SKU attributes
        $collection->addAttributeToFilter([
            ['attribute' => 'name', 'like' => $value],
            ['attribute' => 'sku', 'like' => $value],
        ]);
    }
}
