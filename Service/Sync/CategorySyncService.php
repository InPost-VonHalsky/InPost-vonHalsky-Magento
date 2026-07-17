<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync;

use Inpost\VonHalsky\Model\CategoryMappingFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping as CategoryMappingResource;
use Inpost\VonHalsky\Service\Api\CategoriesService;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Process;

class CategorySyncService
{
    public function __construct(
        private readonly CategoriesService $categoriesService,
        private readonly CategoryMappingFactory $categoryMappingFactory,
        private readonly CategoryMappingResource $categoryMappingResource,
        private readonly AttributeSyncService $attributeSyncService,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Synchronize categories for a specific language
     *
     * @param string $language
     * @param int|null $websiteId Website ID (if null, uses default website)
     * @param bool $dryRun
     * @param callable|null $progressCallback Optional callback for progress updates
     * @param bool $debug Enable debug logging for debugging
     * @param bool $skipAttributes Skip attribute sync for leaf categories
     * @param string|null \$categoryId Optional specific category ID to sync
     * @param int \$parallel Number of parallel workers for attribute sync (default: 1)
     * @return array Result with saved/error counts
     * @throws \Exception
     */
    public function syncCategoriesForLanguage(
        string $language,
        ?int $websiteId = null,
        bool $dryRun = false,
        ?callable $progressCallback = null,
        bool $debug = false,
        bool $skipAttributes = false,
        ?string $categoryId = null,
        int $parallel = 1
    ): array
    {
       // Use API depth of 3, as that's the maximum allowed by the API
        $apiDepth = 3;

        // Capture sync start time for orphan detection
        $syncStartTime = new \DateTime();

        // Get default website if not provided
        if ($websiteId === null) {
            $websiteId = (int)$this->storeManager->getWebsite()->getId();
        }

        $this->logger->info("Starting category sync for language: {$language}, website: {$websiteId}, API depth: {$apiDepth} (will fetch all depths recursively until no more children)");

       // Fetch categories from API
        if ($categoryId) {
            $this->logger->info("Fetching specific category: {$categoryId}");
            $apiResponse = $this->categoriesService->getCategory($categoryId, $language);
        } else {
            $apiResponse = $this->categoriesService->listCategories($language, null, $apiDepth);
        }

        // Validate API response
        if (!($apiResponse['success'] ?? false)) {
            $errorMessage = $apiResponse['error'] ?? 'Unknown error while fetching categories.';
            $this->logger->error(sprintf('API error while fetching categories for language %s: %s', $language, $errorMessage));
            throw new \Exception($errorMessage);
        }

        // Extract categories from response
        $result = $apiResponse['data'] ?? null;
        if (is_object($result) && method_exists($result, 'getData')) {
            $categories = $result->getData() ?? [];
        } elseif (is_array($result)) {
            $categories = $result;
        } else {
            $categories = [];
        }

        // When syncing a specific category, wrap it in an array for consistent processing
        if ($categoryId && !empty($categories) && !isset($categories[0])) {
            $categories = [$categories];
        }

        if (empty($categories)) {
            $this->logger->warning("No categories received from API for language: {$language}");
            return ['saved' => 0, 'errors' => 0];
        }

        $this->logger->info(sprintf('Received %d root categories from API for language: %s, API depth: %d', count($categories), $language, $apiDepth));

        // Convert API objects to normalized arrays first to avoid reference issues
        $normalizedCategories = array_map([$this, 'normalizeCategoryData'], $categories);

        // Process categories - collect all in memory first for bulk processing
        $allCategories = [];
        $leafCategories = [];
        $saved = 0;
        $errors = 0;

        // Flatten the tree structure to collect all categories
        foreach ($normalizedCategories as $categoryData) {
            try {
                // Already normalized, no need to normalize again
                $this->collectCategoriesFromTree($categoryData, $language, $websiteId, $allCategories, $leafCategories);
            } catch (\Exception $e) {
                $errors++;
                $categoryId = $categoryData['id'] ?? 'Unknown';
                $this->logger->error(sprintf('Error processing category %s for language %s: %s', $categoryId, $language, $e->getMessage()));
            }
        }

        $this->logger->info(sprintf('Collected %d total categories for bulk processing, %d leaf categories for language: %s', count($allCategories), count($leafCategories), $language));

        if ($dryRun) {
            $saved = count($allCategories);
            $this->logger->info(sprintf('DRY RUN: Would save %d categories for language: %s', $saved, $language));
        } else {
            try {
                // Use bulk save for much better performance
                $saved = $this->categoryMappingResource->bulkSaveCategories($allCategories);
                $this->logger->info(sprintf('Bulk saved %d categories for language: %s', $saved, $language));

                // Update parent_id references now that all categories are saved
                $updated = $this->categoryMappingResource->updateParentReferences($language);
                $this->logger->info(sprintf('Updated parent references for %d categories', $updated));

                // Recursively fetch incomplete categories beyond API depth
                if (!$categoryId) { // Only for full sync, not specific category
                    $saved = $this->fetchIncompleteCategoriesRecursively($language, $websiteId, $debug, $apiDepth, $progressCallback, $saved);
                }

                // Sync attributes for ALL leaf categories from database (includes level 4+ from recursive fetch)
                if (!$skipAttributes) {
                    // Query ALL leaf categories from DB after full sync (not just initial API response)
                    $allLeafCategories = $this->categoryMappingResource->getLeafCategories($language);
                    $leafCategoriesForSync = array_map(function ($row) {
                        return [
                            'id' => $row['inpost_category_id'],
                            'name' => $row['name'],
                            'entity_id' => $row['entity_id'],
                        ];
                    }, $allLeafCategories);

                    $this->logger->info(sprintf(
                        'Found %d leaf categories in database for attribute sync (initial: %d)',
                        count($leafCategoriesForSync),
                        count($leafCategories)
                    ));

                    if (!empty($leafCategoriesForSync)) {
                        $attributeResults = $this->syncAttributesForLeafCategories($leafCategoriesForSync, $language, $progressCallback, $parallel);
                        $this->logger->info(sprintf(
                            'Attribute sync completed: %d successful, %d failed out of %d leaf categories',
                            $attributeResults['synced'],
                            $attributeResults['errors'],
                            count($leafCategoriesForSync)
                        ));
                    }
                } else {
                    $allLeafCount = count($this->categoryMappingResource->getLeafCategories($language));
                    $this->logger->info(sprintf('Skipped attribute sync for %d leaf categories (--skip-attributes flag)', $allLeafCount));
                }

                // Call progress callback if provided
                if ($progressCallback) {
                    $progressCallback($saved);
                }
            } catch (\Exception $e) {
                $errors++;
                $this->logger->error(sprintf('Error bulk saving categories for language %s: %s', $language, $e->getMessage()));
            }
        }

        // Detect and deactivate orphaned categories (categories not in current sync)
        if (!$dryRun && !$categoryId) { // Only for full sync, not specific category or dry run
            $orphanedCount = $this->deactivateOrphanCategories($language, $syncStartTime);
            if ($orphanedCount > 0) {
                $this->logger->warning(sprintf('Deactivated %d orphaned categories for language: %s', $orphanedCount, $language));
            } else {
                $this->logger->info(sprintf('No orphaned categories found for language: %s', $language));
            }
        }

        $this->logger->info(sprintf('Category sync for language %s, API depth %d (unlimited recursive depth) completed. Saved: %d, Errors: %d', $language, $apiDepth, $saved, $errors));

        return ['saved' => $saved, 'errors' => $errors];
    }

    /**
     * Recursively fetch incomplete categories beyond API depth
     * Continues until no more incomplete categories found at any depth level
     *
     * @param string $language
     * @param int|null $websiteId
     * @param bool $debug
     * @param int $currentLevel Starting level (typically API depth)
     * @param callable|null $progressCallback Optional callback for progress updates
     $1 * @return int Total cumulative count including initial count
     */
    private function fetchIncompleteCategoriesRecursively(string $language, ?int $websiteId, bool $debug, int $currentLevel, ?callable $progressCallback = null, int $initialCount = 0): int
    {
        $this->logger->info(sprintf('Starting recursive fetch from level %d (unlimited depth, will fetch until no more incomplete categories)', $currentLevel));

        // Start from current level and continue until no incomplete categories found
        $level = $currentLevel;
        $totalProcessed = 0;
        $cumulativeCount = $initialCount;

        while (true) {
            // Find categories at this level that have is_leaf=false but no children in database
            $incompleteCategories = $this->findIncompleteCategoriesByLevel($language, $level);

            if ($incompleteCategories === []) {
                $this->logger->info(sprintf('No incomplete categories found at level %d, stopping recursion (processed %d levels total)', $level, $level - $currentLevel));
                break;
            }

            $this->logger->info(sprintf('Found %d incomplete categories at level %d', count($incompleteCategories), $level));

            $fetched = 0;
            $updated = 0;

            foreach ($incompleteCategories as $category) {
                try {
                    // Fetch this specific category from API (will return full tree for this category)
                    $children = $this->fetchAndSaveCategoryChildren($category, $language, $websiteId, $debug);

                    if ($children > 0) {
                        $fetched++;
                        if ($debug) {
                            $this->logger->debug(sprintf(
                                'Fetched %d children for category %s (ID: %s) at level %d',
                                $children,
                                $category['name'],
                                $category['inpost_category_id'],
                                $level
                            ));
                        }
                    } else {
                        // No children found, update category as true leaf
                        $this->updateCategoryAsLeaf($category['inpost_category_id'], $language);
                        $updated++;
                    }
                } catch (\Exception $e) {
                    $this->logger->error(sprintf(
                        'Error fetching children for category %s (ID: %s): %s',
                        $category['name'],
                        $category['inpost_category_id'],
                        $e->getMessage()
                    ));
                }
            }

            $totalProcessed += count($incompleteCategories);
            $cumulativeCount += count($incompleteCategories);

            // Call progress callback with cumulative count
            if ($progressCallback) {
                $progressCallback($cumulativeCount);
            }

            $this->logger->info(sprintf(
                'Level %d processing complete: %d categories with children fetched, %d marked as true leaf (total processed: %d, cumulative: %d)',
                $level,
                $fetched,
                $updated,
                $totalProcessed,
                $cumulativeCount
            ));

            // Move to next level
            $level++;
        }

        $this->logger->info(sprintf('Recursive category fetch completed: processed %d categories across %d levels', $totalProcessed, $level - $currentLevel));

        return $cumulativeCount;
    }

    /**
     * Find incomplete categories at a specific level
     * (categories with is_leaf=false but no actual children in database)
     * 
     * @param string $language
     * @param int $level
     * @return array
     */
    private function findIncompleteCategoriesByLevel(string $language, int $level): array
    {
        $connection = $this->categoryMappingResource->getConnection();
        $table = $this->categoryMappingResource->getMainTable();
        
        $select = $connection->select()
            ->from($table, ['entity_id', 'inpost_category_id', 'name', 'level'])
            ->where('language = ?', $language)
            ->where('level = ?', $level)
            ->where('is_leaf = ?', 0); // is_leaf is false
        
        $categories = $connection->fetchAll($select);
        
        // Filter to only those with no children in database
        $incomplete = [];
        foreach ($categories as $category) {
            $childCount = $connection->fetchOne(
                $connection->select()
                    ->from($table, ['COUNT(*)'])
                    ->where('parent_id = ?', $category['entity_id'])
            );
            
            if ($childCount == 0) {
                $incomplete[] = $category;
            }
        }
        
        return $incomplete;
    }

    /**
     * Fetch and save children for a specific category
     * 
     * @param array $category
     * @param string $language
     * @param int|null $websiteId
     * @param bool $debug
     * @return int Number of children saved
     */
    private function fetchAndSaveCategoryChildren(array $category, string $language, ?int $websiteId, bool $debug): int
    {
        // Fetch this specific category from API with maximum depth to get all nested children
        $apiCategory = $this->categoriesService->getCategory($category['inpost_category_id'], $language, 3);

        if (!($apiCategory['success'] ?? false)) {
            $this->logger->warning(sprintf(
                'API returned unsuccessful response for category %s',
                $category['inpost_category_id']
            ));
            return 0;
        }
        
        $categoryData = $apiCategory['data'] ?? null;
        if (!$categoryData) {
            return 0;
        }
        
        // Normalize the category data
        $normalized = $this->normalizeCategoryData($categoryData);

        // Check if it has children
        $children = $normalized['children'] ?? [];
        if (empty($children)) {
            // Log InPost API inconsistency: category marked as is_leaf=0 but no children returned
            $this->logger->warning(sprintf(
                'InPost API data inconsistency detected: Category "%s" (ID: %s) at level %d has is_leaf=0 (indicating children) but API returned no children. This should be reported to InPost for correction.',
                $category['name'],
                $category['inpost_category_id'],
                $category['level']
            ));
            return 0;
        }

        // Normalize children (they are still objects from getChildren())
        $normalizedChildren = array_map([$this, 'normalizeCategoryData'], $children);

        // Collect all children categories recursively
        $childrenToSave = [];
        $leafCategories = [];
        $parentLevel = $category['level']; // Parent's level
        $parentInpostId = $category['inpost_category_id']; // Parent's InPost ID
        
        foreach ($normalizedChildren as $child) {
            // Pass parent InPost ID and calculate correct level (parent level + 1)
            $this->collectCategoriesFromTree(
                $child,
                $language,
                $websiteId,
                $childrenToSave,
                $leafCategories,
                $parentInpostId,
                $parentLevel + 1
            );
        }
        
        // Set parent_id for direct children to link to database parent
        foreach ($childrenToSave as &$child) {
            if (isset($child['inpost_parent_id']) && $child['inpost_parent_id'] === $category['inpost_category_id']) {
                $child['parent_id'] = $category['entity_id'];
            }
        }
        unset($child);
        
        // Save children to database
        if (!empty($childrenToSave)) {
            $saved = $this->categoryMappingResource->bulkSaveCategories($childrenToSave);
            
            // Update parent references for the newly saved children
            $this->categoryMappingResource->updateParentReferences($language);
            
            if ($debug) {
                $this->logger->debug(sprintf('Saved %d children for category %s', $saved, $category['name']));
            }
            
            return $saved;
        }
        
        return 0;
    }

    /**
     * Update a category to mark it as a true leaf (is_leaf=1)
     * 
     * @param string $inpostCategoryId
     * @param string $language
     */
    private function updateCategoryAsLeaf(string $inpostCategoryId, string $language): void
    {
        $connection = $this->categoryMappingResource->getConnection();
        $table = $this->categoryMappingResource->getMainTable();
        
        $connection->update(
            $table,
            ['is_leaf' => 1],
            [
                'inpost_category_id = ?' => $inpostCategoryId,
                'language = ?' => $language
            ]
        );
    }

     /**
      * Extend the category tree beyond the API depth using getCategory
      *
      * @param array $categories
      * @param int $currentDepth
      * @param int $maxDepth
      * @param string $language
      */
     /**
      * Extend the category tree beyond the API depth using iterative processing
      * Uses array paths instead of references to avoid issues with API objects
      *
      * @param array $categories
      * @param int $currentDepth
      * @param int $maxDepth
      * @param string $language
      */
    private function extendCategoryTree(array &$categories, int $currentDepth, int $maxDepth, string $language): void
    {
        $this->logger->info(sprintf('Starting tree extension: current depth=%d, max depth=%d, language=%s', $currentDepth, $maxDepth, $language));

        // Use iterative approach with queue instead of recursion for better memory management
        // Store paths (array indices) instead of references to avoid API object issues
        $queue = [];

        // Initialize queue with root categories - store paths instead of references
        foreach ($categories as $index => $category) {
            if ($currentDepth < $maxDepth && !($category['is_leaf'] ?? false)) {
                $queue[] = [
                    'path' => [$index],  // Path to this category in the array
                    'category_data' => $category,
                    'depth' => $currentDepth
                ];
            }
        }

        $this->logger->info(sprintf('Tree extension queue initialized with %d categories', count($queue)));

        // Process queue iteratively
        $processed = 0;
        $extended = 0;
        while ($queue !== []) {
            $item = array_shift($queue);
            $path = $item['path'];
            $categoryData = $item['category_data'];
            $depth = $item['depth'];
            $processed++;

            if ($depth >= $maxDepth) {
                continue;
            }

            try {
                $apiResponse = $this->categoriesService->getCategory($categoryData['id'], $language);
                if ($apiResponse['success'] ?? false) {
                    $categoryDataFromApi = $apiResponse['data'];
                    if (is_object($categoryDataFromApi) && method_exists($categoryDataFromApi, 'getChildren')) {
                        $children = $categoryDataFromApi->getChildren() ?? [];

                        if (!empty($children)) {
                            // Normalize children to arrays
                            $normalizedChildren = array_map([$this, 'normalizeCategoryData'], $children);

                            $this->logger->debug(sprintf(
                                'Extending category %s (depth %d): found %d children',
                                $categoryData['name'] ?? $categoryData['id'],
                                $depth,
                                count($normalizedChildren)
                            ));

                            // Navigate to the category using the path and set children
                            $this->setCategoryChildrenByPath($categories, $path, $normalizedChildren);
                            $extended++;

                            // Add children to queue for further processing
                            foreach ($normalizedChildren as $childIndex => $child) {
                                if ($depth + 1 < $maxDepth && !($child['is_leaf'] ?? false)) {
                                    // Build path to this child: parent_path + ['children', child_index]
                                    $childPath = array_merge($path, ['children', $childIndex]);
                                    $queue[] = [
                                        'path' => $childPath,
                                        'category_data' => $child,
                                        'depth' => $depth + 1
                                    ];
                                }
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                $this->logger->warning(sprintf('Failed to extend category %s at depth %d: %s', $categoryData['id'], $depth, $e->getMessage()));
            }
        }

        $this->logger->info(sprintf('Tree extension completed: processed %d categories, extended %d categories with children', $processed, $extended));
    }

    /**
     * Set children for a category at the given path
     *
     * @param array $categories Root categories array (passed by reference)
     * @param array $path Path to the category (array of indices)
     * @param array $children Normalized children array to set
     */
    private function setCategoryChildrenByPath(array &$categories, array $path, array $children): void
    {
        // Navigate to the target category using the path
        $current = &$categories;
        foreach ($path as $key) {
            $current = &$current[$key];
        }

        // Set the children
        $current['children'] = $children;
    }

     /**
      * Clean existing categories for a language
      *
      * @param string $language
      * @return int Number of deleted categories
      */
    public function cleanCategoriesByLanguage(string $language): int
    {
        $deleted = $this->categoryMappingResource->deleteByLanguage($language);
        $this->logger->info("Deleted {$deleted} existing categories for language: {$language}");
        return $deleted;
    }

    /**
     * Sync attributes for leaf categories directly (immediate processing)
     *
     * @param array $leafCategories Array of leaf category data
     * @param string $language Language code
     * @param callable|null $progressCallback Optional callback for progress updates
     * @param int $parallel Number of parallel workers (default: 1 = sequential)
     * @return array Results with counts: ['synced' => int, 'errors' => int]
     */
    private function syncAttributesForLeafCategories(
        array $leafCategories,
        string $language,
        ?callable $progressCallback = null,
        int $parallel = 1
    ): array {
        $total = count($leafCategories);

        // Capture sync start time for orphan detection (before processing any categories)
        $syncStartTime = new \DateTime();

        $this->logger->info(sprintf(
            'Starting attribute sync for %d leaf categories (language: %s, parallel: %d)',
            $total,
            $language,
            $parallel
        ));

        // Use parallel processing if requested and we have enough categories
        if ($parallel > 1 && $total > 1) {
            $result = $this->syncAttributesParallel($leafCategories, $language, $parallel, $progressCallback);
        } else {
            $result = $this->syncAttributesSequential($leafCategories, $language, $progressCallback);
        }

        // Cleanup orphaned global attributes once after all categories processed
        try {
            $orphanedGlobal = $this->attributeSyncService->deactivateOrphanGlobalAttributes($language, $syncStartTime);
            if ($orphanedGlobal > 0) {
                $this->logger->warning(sprintf(
                    'Deactivated %d orphaned global attributes for language: %s',
                    $orphanedGlobal,
                    $language
                ));
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to deactivate orphaned global attributes: ' . $e->getMessage());
        }

        return $result;
    }


    /**
     * Sync attributes sequentially (original behavior)
     */
    private function syncAttributesSequential(
        array $leafCategories,
        string $language,
        ?callable $progressCallback = null
    ): array {
        $synced = 0;
        $errors = 0;
        $total = count($leafCategories);

        foreach ($leafCategories as $index => $categoryData) {
            $categoryId = $categoryData['id'] ?? null;

            if (!$categoryId) {
                $errors++;
                $this->logger->warning('Skipping leaf category without ID', ['category_data' => $categoryData]);
                continue;
            }

            try {
                $categoryMapping = $this->categoryMappingFactory->create();
                $this->categoryMappingResource->loadByCategoryId($categoryMapping, $categoryId, $language);

                if (!$categoryMapping->getEntityId()) {
                    $errors++;
                    $this->logger->warning(sprintf('Category mapping not found for category ID: %s, language: %s', $categoryId, $language));
                    continue;
                }

                $attributesProcessed = $this->attributeSyncService->syncCategoryAttributes($categoryMapping, false);
                $synced++;

                $this->logger->info(sprintf(
                    'Synced attributes for leaf category %s (%s): %d attributes [%d/%d]',
                    $categoryData['name'] ?? $categoryId,
                    $language,
                    $attributesProcessed,
                    $index + 1,
                    $total
                ));

                if ($progressCallback) {
                    $progressCallback($index + 1);
                }

            } catch (\Exception $e) {
                $errors++;
                $this->logger->error(sprintf(
                    'Failed to sync attributes for category %s: %s',
                    $categoryId,
                    $e->getMessage()
                ));
            }
        }

        return ['synced' => $synced, 'errors' => $errors];
    }

    /**
     * Sync attributes in parallel using worker processes
     */
    private function syncAttributesParallel(
        array $leafCategories,
        string $language,
        int $parallel,
        ?callable $progressCallback = null
    ): array {
        // Extract category IDs
        $categoryIds = array_filter(array_map(fn($cat) => $cat['id'] ?? null, $leafCategories));
        $total = count($categoryIds);

        if ($total === 0) {
            return ['synced' => 0, 'errors' => 0];
        }

        // Split into chunks for parallel processing
        $chunkSize = (int) ceil($total / $parallel);
        $chunks = array_chunk($categoryIds, max(1, $chunkSize));

        $this->logger->info(sprintf(
            'Starting parallel attribute sync: %d categories in %d chunks (workers: %d)',
            $total,
            count($chunks),
            $parallel
        ));

        // Find PHP binary and Magento root
        $phpBinary = PHP_BINARY;
        $magentoRoot = BP;

        // Start all worker processes
        $processes = [];
        foreach ($chunks as $index => $chunk) {
            $categoryIdsStr = implode(',', $chunk);
            $command = [
                $phpBinary,
                $magentoRoot . '/bin/magento',
                'inpost:attributes:sync-worker',
                $categoryIdsStr,
                '--language=' . $language
            ];

            $process = new Process($command);
            $process->setTimeout(300); // 5 minutes per worker
            $process->start();

            $processes[] = [
                'process' => $process,
                'chunk_index' => $index,
                'category_count' => count($chunk)
            ];

            $this->logger->info(sprintf(
                'Started worker %d with %d categories',
                $index + 1,
                count($chunk)
            ));
        }

        // Wait for all processes and collect results
        $synced = 0;
        $errors = 0;
        $completed = 0;

        foreach ($processes as $processInfo) {
            /** @var Process $process */
            $process = $processInfo['process'];
            $process->wait();

            $output = trim($process->getOutput());
            $exitCode = $process->getExitCode();

            // Try to parse JSON result from worker
            $result = json_decode($output, true);
            if (is_array($result)) {
                $synced += $result['synced'] ?? 0;
                $errors += $result['errors'] ?? 0;
            } else {
                // If output isn't valid JSON, count all as errors
                $errors += $processInfo['category_count'];
                $this->logger->error(sprintf(
                    'Worker %d failed with exit code %d: %s',
                    $processInfo['chunk_index'] + 1,
                    $exitCode,
                    $process->getErrorOutput() ?: $output
                ));
            }

            $completed += $processInfo['category_count'];

            if ($progressCallback) {
                $progressCallback($completed);
            }

            $this->logger->info(sprintf(
                'Worker %d completed: synced=%d, errors=%d',
                $processInfo['chunk_index'] + 1,
                $result['synced'] ?? 0,
                $result['errors'] ?? 0
            ));
        }

        $this->logger->info(sprintf(
            'Parallel attribute sync completed: %d synced, %d errors',
            $synced,
            $errors
        ));

        return ['synced' => $synced, 'errors' => $errors];
    }

    /**
     * Save category with its children recursively
     *
     * @param array $categoryData
     * @param string $language
     * @param int|null $parentEntityId
     * @param bool $debug Enable debug logging
     * @return int Total categories saved including children
     * @throws LocalizedException
     */
    private function saveCategoryWithChildren(array $categoryData, string $language, ?int $parentEntityId = null, bool $debug = false): int
    {
        // Save the current category
        $categoryMapping = $this->saveCategory($categoryData, $language, $parentEntityId);

        // Only sync attributes for leaf categories (categories without children)
        $isLeaf = $categoryMapping->getData('is_leaf');
        if ($isLeaf) {
            // After saving a leaf category, sync its attributes
            try {
                $this->logger->info('Starting attribute sync for leaf category', [
                    'category_id' => $categoryMapping->getData('inpost_category_id'),
                    'language' => $categoryMapping->getData('language'),
                    'category_mapping_id' => $categoryMapping->getData('entity_id'),
                    'is_leaf' => $isLeaf
                ]);

                $attributesProcessed = $this->attributeSyncService->syncCategoryAttributes($categoryMapping, $debug);

                $this->logger->info('Completed attribute sync for leaf category', [
                    'category_id' => $categoryMapping->getData('inpost_category_id'),
                    'language' => $categoryMapping->getData('language'),
                    'attributes_processed' => $attributesProcessed
                ]);
            } catch (\Throwable $e) {
                $this->logger->error('Failed to sync attributes for leaf category', [
                    'category_id' => $categoryMapping->getData('inpost_category_id'),
                    'language' => $categoryMapping->getData('language'),
                    'category_mapping_id' => $categoryMapping->getData('entity_id'),
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                // Re-throw to ensure the error is not silently ignored
                throw $e;
            }
        } elseif ($debug) {
            $this->logger->info('Skipping attribute sync for non-leaf category', [
                'category_id' => $categoryMapping->getData('inpost_category_id'),
                'language' => $categoryMapping->getData('language'),
                'is_leaf' => $isLeaf
            ]);
        }

        $totalSaved = 1;

        // Save children if they exist
        if (!empty($categoryData['children']) && is_array($categoryData['children'])) {
            foreach ($categoryData['children'] as $childData) {
                $childArray = $this->normalizeCategoryData($childData);
                $childArray['children'] ??= [];

                // Recursively save child with current category as parent
                $totalSaved += $this->saveCategoryWithChildren(
                    $childArray,
                    $language,
                    $categoryMapping->getEntityId() !== null ? (int)$categoryMapping->getEntityId() : null,
                    $debug
                );
            }
        }

        return $totalSaved;
    }

    /**
     * Save individual category
     *
     * @param array $categoryData
     * @param string $language
     * @param int|null $parentEntityId
     * @return \Inpost\VonHalsky\Model\CategoryMapping
     * @throws LocalizedException
     */
    private function saveCategory(array $categoryData, string $language, ?int $parentEntityId = null): \Inpost\VonHalsky\Model\CategoryMapping
    {
        if (!isset($categoryData['id'])) {
            throw new LocalizedException(__('Category ID is required'));
        }

        // Try to load existing category
        $categoryMapping = $this->categoryMappingFactory->create();
        $this->categoryMappingResource->loadByCategoryId($categoryMapping, $categoryData['id'], $language);

        // Set category data
        $categoryMapping->setInpostCategoryId($categoryData['id']);
        $categoryMapping->setName($categoryData['name'] ?? '');
        $categoryMapping->setDescription($categoryData['description'] ?? null);
        $categoryMapping->setInpostParentId($categoryData['parent_id'] ?? null);

        // Set parent_id based on parentEntityId parameter or fallback to default logic
        if ($parentEntityId !== null) {
            $categoryMapping->setParentId($parentEntityId);
        } else {
            // Set parent_id to 1 (Inpost Root Category) if no parent_id is provided
            $parentId = $categoryData['parent_id'] ?? null;
            $categoryMapping->setParentId($parentId);
        }

        $categoryMapping->setLevel($categoryData['level'] ?? 0);
        $categoryMapping->setIsLeaf($categoryData['is_leaf'] ?? false);
        $categoryMapping->setSortOrder($categoryData['sort_order'] ?? 0);
        $categoryMapping->setLanguage($language);
        $categoryMapping->setSyncedAt(date('Y-m-d H:i:s'));

        $this->categoryMappingResource->save($categoryMapping);

        return $categoryMapping;
    }

    /**
     * Collect all categories from tree structure into flat arrays for bulk processing
     *
     * @param array $categoryData
     * @param string $language
     * @param int|null $websiteId
     * @param array $allCategories Reference to collect all categories
     * @param array $leafCategories Reference to collect leaf categories
     * @param string|null $parentInpostId InPost API parent category ID
     * @param int $level Category level in hierarchy (0 = root)
     * @return void
     */
    private function collectCategoriesFromTree(
        array $categoryData,
        string $language,
        ?int $websiteId,
        array &$allCategories,
        array &$leafCategories,
        ?string $parentInpostId = null,
        int $level = 0
    ): void
    {
        // Generate unique key for this category
        $categoryKey = $categoryData['id'] . '_' . $language;

        // Prepare category data for bulk insert
        $categoryRecord = [
            'inpost_category_id' => $categoryData['id'],
            'inpost_parent_id' => $parentInpostId,
            'name' => $categoryData['name'] ?? '',
            'description' => $categoryData['description'] ?? null,
            'parent_id' => null, // Will be set in a second pass after all categories are inserted
            'level' => $level,
            'is_leaf' => ($categoryData['leaf'] ?? $categoryData['is_leaf'] ?? false) ? 1 : 0,
            'is_active' => 1,
            'sort_order' => $categoryData['sort_order'] ?? 0,
            'language' => $language
        ];

        $allCategories[$categoryKey] = $categoryRecord;

        // Track leaf categories for later attribute sync
        if ($categoryData['leaf'] ?? $categoryData['is_leaf'] ?? false) {
            $leafCategories[] = $categoryData;
        }

        // Process children if they exist
        $children = $categoryData['children'] ?? [];
        if (is_array($children) && $children !== []) {
            foreach ($children as $childData) {
                $childArray = $this->normalizeCategoryData($childData);
                $childArray['children'] ??= [];

                // Pass this category's ID as parent and increment level
                $this->collectCategoriesFromTree($childArray, $language, $websiteId, $allCategories, $leafCategories, $categoryData['id'], $level + 1);
            }
        }
    }

    private function countCategoryTree(array $categoryData): int
    {
        $count = 1;
        $children = $categoryData['children'] ?? [];

        if (is_array($children)) {
            foreach ($children as $childData) {
                $childArray = $this->normalizeCategoryData($childData);
                $childArray['children'] ??= [];
                $count += $this->countCategoryTree($childArray);
            }
        }

        return $count;
    }

    private function normalizeCategoryData(mixed $categoryData): array
    {
        if (is_object($categoryData)) {
            return [
                'id' => $categoryData->getId(),
                'name' => $categoryData->getName(),
                'description' => $categoryData->getDescription(),
                'is_leaf' => $categoryData->getLeaf(),
                'children' => $categoryData->getChildren() ?? []
            ];
        }

        if (is_array($categoryData)) {
            // Normalize field names for consistency
            $normalized = $categoryData;
            if (isset($categoryData['leaf']) && !isset($categoryData['is_leaf'])) {
                $normalized['is_leaf'] = $categoryData['leaf'];
            }
            return $normalized;
        }

        return [];
    }

    /**
     * Detect orphaned categories (not updated in current sync)
     *
     * @param string $language
     * @param \DateTime $syncStartTime
     * @return array Array of orphaned category IDs
     */
    private function detectOrphanCategories(string $language, \DateTime $syncStartTime): array
    {
        $connection = $this->categoryMappingResource->getConnection();
        $table = $this->categoryMappingResource->getMainTable();

        $select = $connection->select()
            ->from($table, ['entity_id', 'inpost_category_id', 'name'])
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->where('synced_at < ? OR synced_at IS NULL', $syncStartTime->format('Y-m-d H:i:s'));

        $orphans = $connection->fetchAll($select);

        if (!empty($orphans)) {
            $this->logger->info(sprintf(
                'Found %d orphaned categories for language %s (not synced since %s)',
                count($orphans),
                $language,
                $syncStartTime->format('Y-m-d H:i:s')
            ));

            foreach ($orphans as $orphan) {
                $this->logger->debug(sprintf(
                    'Orphan detected: ID=%s, Name=%s',
                    $orphan['inpost_category_id'],
                    $orphan['name']
                ));
            }
        }

        return array_column($orphans, 'inpost_category_id');
    }

    /**
     * Deactivate orphaned categories
     *
     * @param string $language
     * @param \DateTime $syncStartTime
     * @return int Number of categories deactivated
     */
    private function deactivateOrphanCategories(string $language, \DateTime $syncStartTime): int
    {
        $orphanIds = $this->detectOrphanCategories($language, $syncStartTime);

        if (empty($orphanIds)) {
            return 0;
        }

        $connection = $this->categoryMappingResource->getConnection();
        $table = $this->categoryMappingResource->getMainTable();

        $updated = $connection->update(
            $table,
            ['is_active' => 0, 'updated_at' => new \Zend_Db_Expr('NOW()')],
            [
                'inpost_category_id IN (?)' => $orphanIds,
                'language = ?' => $language
            ]
        );

        $this->logger->info(sprintf(
            'Deactivated %d orphaned categories for language: %s (IDs: %s)',
            $updated,
            $language,
            implode(', ', array_slice($orphanIds, 0, 10)) . (count($orphanIds) > 10 ? '...' : '')
        ));

        return $updated;
    }
}