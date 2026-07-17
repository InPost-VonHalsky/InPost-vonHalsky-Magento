<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\Data\CategoryMappingSearchResultsInterface;
use Magento\Framework\Api\SearchResults;

/**
 * CategoryMapping search results implementation
 */
class CategoryMappingSearchResults extends SearchResults implements CategoryMappingSearchResultsInterface
{
    /**
     * Set items list
     *
     * @param array $items
     * @return CategoryMappingSearchResultsInterface
     */
    public function setItems(array $items): CategoryMappingSearchResultsInterface
    {
        return parent::setItems($items);
    }

    /**
     * Get items list
     *
     * @return \Inpost\VonHalsky\Api\Data\CategoryMappingInterface[]
     */
    public function getItems(): array
    {
        return parent::getItems();
    }
}
