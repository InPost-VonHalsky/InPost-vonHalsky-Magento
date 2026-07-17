<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Api\Data\CategoryMappingInterface;
use Inpost\VonHalsky\Api\Data\CategoryMappingInterfaceFactory;
use Inpost\VonHalsky\Api\Data\CategoryMappingSearchResultsInterface;
use Inpost\VonHalsky\Api\Data\CategoryMappingSearchResultsInterfaceFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping as CategoryMappingResource;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchCriteria\CollectionProcessorInterface;
use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * CategoryMapping repository implementation
 */
class CategoryMappingRepository implements CategoryMappingRepositoryInterface
{
    public function __construct(
        private readonly CategoryMappingResource $resource,
        private readonly CategoryMappingInterfaceFactory $categoryMappingFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly CategoryMappingSearchResultsInterfaceFactory $searchResultsFactory,
        private readonly CollectionProcessorInterface $collectionProcessor
    ) {
    }

    /**
     * Save CategoryMapping
     *
     * @param CategoryMappingInterface $categoryMapping
     * @return CategoryMappingInterface
     * @throws CouldNotSaveException
     */
    public function save(CategoryMappingInterface $categoryMapping): CategoryMappingInterface
    {
        try {
            $this->resource->save($categoryMapping);
        } catch (\Exception $exception) {
            throw new CouldNotSaveException(
                __('Could not save the CategoryMapping: %1', $exception->getMessage()),
                $exception
            );
        }
        return $categoryMapping;
    }

    /**
     * Retrieve CategoryMapping
     *
     * @param int $categoryMappingId
     * @return CategoryMappingInterface
     * @throws NoSuchEntityException
     */
    public function get(int $categoryMappingId): CategoryMappingInterface
    {
        $categoryMapping = $this->categoryMappingFactory->create();
        $this->resource->load($categoryMapping, $categoryMappingId);
        if (!$categoryMapping->getEntityId()) {
            throw new NoSuchEntityException(__('CategoryMapping with id "%1" does not exist.', $categoryMappingId));
        }
        return $categoryMapping;
    }

    /**
     * Retrieve CategoryMapping by inpost_category_id and language
     *
     * @param string $inpostCategoryId
     * @param string $language
     * @return CategoryMappingInterface
     * @throws NoSuchEntityException
     */
    public function getByInpostCategoryId(string $inpostCategoryId, string $language): CategoryMappingInterface
    {
        $categoryMapping = $this->categoryMappingFactory->create();
        $this->resource->load($categoryMapping, $inpostCategoryId, 'inpost_category_id');

        if (!$categoryMapping->getEntityId() || $categoryMapping->getLanguage() !== $language) {
            throw new NoSuchEntityException(
                __(
                    'CategoryMapping with inpost_category_id "%1" and language "%2" does not exist.',
                    $inpostCategoryId,
                    $language
                )
            );
        }
        return $categoryMapping;
    }

    /**
     * Retrieve CategoryMappings matching the specified criteria
     *
     * @param SearchCriteriaInterface $criteria
     * @return CategoryMappingSearchResultsInterface
     */
    public function getList(SearchCriteriaInterface $criteria): CategoryMappingSearchResultsInterface
    {
        $collection = $this->collectionFactory->create();

        $this->collectionProcessor->process($criteria, $collection);

        $searchResults = $this->searchResultsFactory->create();
        $searchResults->setSearchCriteria($criteria);

        $items = [];
        foreach ($collection as $model) {
            $items[] = $model;
        }

        $searchResults->setItems($items);
        $searchResults->setTotalCount($collection->getSize());
        return $searchResults;
    }

    /**
     * Delete CategoryMapping
     *
     * @param CategoryMappingInterface $categoryMapping
     * @return bool true on success
     * @throws CouldNotDeleteException
     */
    public function delete(CategoryMappingInterface $categoryMapping): bool
    {
        try {
            $this->resource->delete($categoryMapping);
        } catch (\Exception $exception) {
            throw new CouldNotDeleteException(
                __('Could not delete the CategoryMapping: %1', $exception->getMessage())
            );
        }
        return true;
    }

    /**
     * Delete CategoryMapping by ID
     *
     * @param int $categoryMappingId
     * @return bool true on success
     * @throws NoSuchEntityException
     * @throws CouldNotDeleteException
     */
    public function deleteById(int $categoryMappingId): bool
    {
        return $this->delete($this->get($categoryMappingId));
    }
}
