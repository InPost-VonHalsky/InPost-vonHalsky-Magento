<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service;

use Inpost\VonHalsky\Model\CategoryLink;
use Inpost\VonHalsky\Model\CategoryLinkFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink as CategoryLinkResource;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing category links between InPost categories and Magento categories
 */
class CategoryLinkService
{
    public function __construct(
        private readonly CategoryLinkFactory $categoryLinkFactory,
        private readonly CategoryLinkResource $categoryLinkResource,
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Save category links for a mapping
     *
     * @param int $mappingId
     * @param array $categoryIds
     * @param int|null $storeId Store ID (if null, uses current store)
     * @return void
     * @throws LocalizedException
     */
    public function saveCategoryLinks(int $mappingId, array $categoryIds, ?int $storeId = null): void
    {
        try {
            // Get store ID if not provided
            if ($storeId === null) {
                $storeId = (int)$this->storeManager->getStore()->getId();
            }

            // Delete ALL existing links for this mapping, regardless of store.
            // The form reads links store-agnostically (getCategoryIdsByMapping filters by
            // mapping_id only), so deletion MUST be symmetric. Scoping the delete to a single
            // store leaves links created under a different scope (admin store vs a store view,
            // legacy NULL store_id, or the CreateMappingFromHint flow) undeletable: they still
            // show as checked in the form but unchecking + saving never removes them.
            $this->deleteCategoryLinks($mappingId, null);

            // Create new links
            foreach ($categoryIds as $categoryId) {
                if (!empty($categoryId)) {
                    $categoryLink = $this->categoryLinkFactory->create();
                    $categoryLink->setMappingId($mappingId);
                    $categoryLink->setMagentoCategoryId((int) $categoryId);
                    $categoryLink->setStoreId($storeId);
                    $this->categoryLinkResource->save($categoryLink);
                }
            }

            $this->logger->info('Category links saved successfully', [
                'mapping_id' => $mappingId,
                'category_ids' => $categoryIds,
                'store_id' => $storeId
            ]);

        } catch (\Throwable $e) {
            $this->logger->error('Error saving category links', [
                'mapping_id' => $mappingId,
                'category_ids' => $categoryIds,
                'error' => $e->getMessage()
            ]);
            throw new LocalizedException(__('Error saving category links: %1', $e->getMessage()));
        }
    }

    /**
     * Delete all category links for a mapping
     *
     * @param int $mappingId
     * @param int|null $storeId Store ID to filter by (if null, deletes all)
     * @return void
     * @throws LocalizedException
     */
    public function deleteCategoryLinks(int $mappingId, ?int $storeId = null): void
    {
        try {
            $collection = $this->collectionFactory->create();
            $collection->addMappingIdFilter($mappingId);

            if ($storeId !== null) {
                $collection->addStoreIdFilter($storeId);
            }

            foreach ($collection->getItems() as $categoryLink) {
                $this->categoryLinkResource->delete($categoryLink);
            }

            $this->logger->info('Category links deleted successfully', [
                'mapping_id' => $mappingId,
                'store_id' => $storeId
            ]);

        } catch (\Throwable $e) {
            $this->logger->error('Error deleting category links', [
                'mapping_id' => $mappingId,
                'error' => $e->getMessage()
            ]);
            throw new LocalizedException(__('Error deleting category links: %1', $e->getMessage()));
        }
    }

    /**
     * Get category IDs for a mapping
     *
     * @param int $mappingId
     * @return array
     */
    public function getCategoryIdsByMapping(int $mappingId): array
    {
        try {
            $collection = $this->collectionFactory->create();
            return $collection->getCategoryIdsByMapping($mappingId);

        } catch (\Throwable $e) {
            $this->logger->error('Error getting category IDs by mapping', [
                'mapping_id' => $mappingId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Batch get all linked categories for multiple mapping IDs
     *
     * @param array $mappingIds
     * @return array Map of mapping_id => [category_ids]
     */
    public function getAllLinkedCategoriesByMappings(array $mappingIds): array
    {
        try {
            $collection = $this->collectionFactory->create();
            return $collection->getAllLinkedCategoriesByMappings($mappingIds);

        } catch (\Throwable $e) {
            $this->logger->error('Error getting all linked categories by mappings', [
                'mapping_ids' => $mappingIds,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Check if a category is linked to any mapping
     *
     * @param int $categoryId
     * @return bool
     */
    public function isCategoryLinked(int $categoryId): bool
    {
        try {
            $collection = $this->collectionFactory->create();
            $collection->addMagentoCategoryIdFilter($categoryId);
            return $collection->getSize() > 0;

        } catch (\Throwable $e) {
            $this->logger->error('Error checking if category is linked', [
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get all mappings for a specific Magento category
     *
     * @param int $categoryId
     * @return array
     */
    public function getMappingsByCategoryId(int $categoryId): array
    {
        try {
            $collection = $this->collectionFactory->create();
            $collection->addMagentoCategoryIdFilter($categoryId);
            $collection->addFieldToSelect('mapping_id');

            $mappingIds = [];
            foreach ($collection->getItems() as $item) {
                $mappingIds[] = $item->getMappingId();
            }

            return $mappingIds;

        } catch (\Throwable $e) {
            $this->logger->error('Error getting mappings by category ID', [
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Bulk delete category links by category ID
     *
     * @param int $categoryId
     * @return void
     * @throws LocalizedException
     */
    public function deleteCategoryLinksByCategory(int $categoryId): void
    {
        try {
            $collection = $this->collectionFactory->create();
            $collection->addMagentoCategoryIdFilter($categoryId);

            foreach ($collection->getItems() as $categoryLink) {
                $this->categoryLinkResource->delete($categoryLink);
            }

            $this->logger->info('Category links deleted by category ID', [
                'category_id' => $categoryId
            ]);

        } catch (\Throwable $e) {
            $this->logger->error('Error deleting category links by category ID', [
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            throw new LocalizedException(__('Error deleting category links: %1', $e->getMessage()));
        }
    }
}
