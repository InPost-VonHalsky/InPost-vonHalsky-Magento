<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/**
 * Interface for CategoryMapping search results
 * @api
 */
interface CategoryMappingSearchResultsInterface extends SearchResultsInterface
{
    /**
     * Get CategoryMapping list
     *
     * @return CategoryMappingInterface[]
     */
    public function getItems(): array;

    /**
     * Set CategoryMapping list
     *
     * @param CategoryMappingInterface[] $items
     * @return CategoryMappingSearchResultsInterface
     */
    public function setItems(array $items): CategoryMappingSearchResultsInterface;
}
