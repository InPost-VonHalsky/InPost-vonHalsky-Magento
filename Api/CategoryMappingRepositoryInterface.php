<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api;

use Inpost\VonHalsky\Api\Data\CategoryMappingInterface;
use Inpost\VonHalsky\Api\Data\CategoryMappingSearchResultsInterface;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

interface CategoryMappingRepositoryInterface
{
    /**
     * Save CategoryMapping
     *
     * @param CategoryMappingInterface $categoryMapping
     * @return CategoryMappingInterface
     * @throws LocalizedException
     */
    public function save(CategoryMappingInterface $categoryMapping): CategoryMappingInterface;

    /**
     * Retrieve CategoryMapping
     *
     * @param int $categoryMappingId
     * @return CategoryMappingInterface
     * @throws LocalizedException
     */
    public function get(int $categoryMappingId): CategoryMappingInterface;

    /**
     * Retrieve CategoryMapping by inpost_category_id and language
     *
     * @param string $inpostCategoryId
     * @param string $language
     * @return CategoryMappingInterface
     * @throws NoSuchEntityException
     */
    public function getByInpostCategoryId(string $inpostCategoryId, string $language): CategoryMappingInterface;

    /**
     * Retrieve CategoryMappings matching the specified criteria
     *
     * @param SearchCriteriaInterface $searchCriteria
     * @return CategoryMappingSearchResultsInterface
     * @throws LocalizedException
     */
    public function getList(SearchCriteriaInterface $searchCriteria): CategoryMappingSearchResultsInterface;

    /**
     * Delete CategoryMapping
     *
     * @param CategoryMappingInterface $categoryMapping
     * @return bool true on success
     * @throws LocalizedException
     */
    public function delete(CategoryMappingInterface $categoryMapping): bool;

    /**
     * Delete CategoryMapping by ID
     *
     * @param int $categoryMappingId
     * @return bool true on success
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function deleteById(int $categoryMappingId): bool;
}
