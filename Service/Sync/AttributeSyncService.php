<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync;

use Inpost\VonHalsky\Model\AttributeDictionaryFactory;
use Inpost\VonHalsky\Model\AttributeFactory;
use Inpost\VonHalsky\Model\CategoryAttributeFactory;
use Inpost\VonHalsky\Model\CategoryMapping as CategoryMappingModel;
use Inpost\VonHalsky\Model\ResourceModel\Attribute as AttributeResource;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary as AttributeDictionaryResource;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute as CategoryAttributeResource;
use Inpost\VonHalsky\Service\Api\CategoriesService;
use Psr\Log\LoggerInterface;

class AttributeSyncService
{
    public function __construct(
        private readonly CategoriesService $categoriesService,
        private readonly AttributeFactory $attributeFactory,
        private readonly AttributeResource $attributeResource,
        private readonly CategoryAttributeFactory $categoryAttributeFactory,
        private readonly CategoryAttributeResource $categoryAttributeResource,
        private readonly AttributeDictionaryFactory $dictionaryFactory,
        private readonly AttributeDictionaryResource $dictionaryResource,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Sync attributes for given category mapping using normalized structure
     *
     * @param CategoryMappingModel $categoryMapping
     * @param bool $debug Enable debug logging for debugging
     * @return int number of attributes processed
     * @throws \Exception
     */
    public function syncCategoryAttributes(CategoryMappingModel $categoryMapping, bool $debug = false): int
    {
        $categoryId = (string)$categoryMapping->getData('inpost_category_id');
        $language = (string)$categoryMapping->getData('language');
        $categoryMappingId = (int)$categoryMapping->getData('entity_id');

        // Capture sync start time for orphan detection
        $syncStartTime = new \DateTime();

        if (!$categoryId || !$language || !$categoryMappingId) {
            $this->logger->warning('Attribute sync skipped due to missing identifiers', [
                'category_mapping_id' => $categoryId,
                'language' => $language,
                'category_mapping_id' => $categoryMappingId,
            ]);
            return 0;
        }

        if ($debug) {
            $this->logger->info('Fetching category attributes from API', [
                'category_mapping_id' => $categoryId,
                'language' => $language,
                'category_mapping_id' => $categoryMappingId
            ]);
        }

        $apiResponse = $this->categoriesService->listCategoryAttributes($categoryId, $language);

        if ($debug) {
            $this->logger->info('API response received for category attributes', [
                'category_mapping_id' => $categoryId,
                'language' => $language,
                'success' => $apiResponse['success'] ?? false,
                'status_code' => $apiResponse['status_code'] ?? 'unknown',
                'has_data' => !empty($apiResponse['data'])
            ]);
        }

        if (!($apiResponse['success'] ?? false)) {
            $this->logger->error('Failed to fetch category attributes', [
                'category_mapping_id' => $categoryId,
                'language' => $language,
                'error' => $apiResponse['error'] ?? 'Unknown',
                'status_code' => $apiResponse['status_code'] ?? 'unknown'
            ]);
            return 0;
        }

        $result = $apiResponse['data'] ?? null;

        // Normalize result into array of attribute arrays
        if (is_object($result) && method_exists($result, 'getItems')) {
            $items = $result->getItems() ?? [];
        } elseif (is_object($result) && method_exists($result, 'getData')) {
            $items = $result->getData() ?? [];
        } else {
            $items = is_array($result) ? $result : [];
        }

        if ($debug) {
            $this->logger->info('Processing category attributes', [
                'category_mapping_id' => $categoryId,
                'language' => $language,
                'total_attributes' => count($items),
                'attributes_structure' => $this->getItemsStructureInfo($items)
            ]);
        }

        // Use bulk processing for better performance
        $processed = $this->bulkSaveCategoryAttributes($items, $categoryId, $categoryMappingId, $language, $debug);
        $skipped = count($items) - $processed;

        // Detect and deactivate orphaned category-attribute links for this specific category
        // NOTE: Global attribute orphan detection should NOT run per-category!
        // Running it per-category would deactivate ALL attributes not in the current category.
        // Global orphan detection should only run once at the end of ALL category syncs.
        // $orphanedGlobal = $this->deactivateOrphanGlobalAttributes($language, $syncStartTime);
        $orphanedLinks = $this->deactivateOrphanCategoryAttributeLinks($categoryMappingId, $syncStartTime);

        if ($orphanedLinks > 0) {
            $this->logger->warning(sprintf(
                'Deactivated orphaned category links: %d for category: %s',
                $orphanedLinks,
                $categoryId
            ));
        }

        $this->logger->info('Category attributes synced with normalized structure', [
            'category_mapping_id' => $categoryId,
            'language' => $language,
            'processed' => $processed,
            'skipped' => $skipped,
            'orphaned_links' => $orphanedLinks
        ]);

        return $processed;
    }

    /**
     * Save attribute using normalized structure with bulk operations
     */
    private function saveNormalizedAttribute(array $attr, string $categoryId, int $categoryMappingId, string $language, bool $debug = false): void
    {
        $inpostAttributeId = (string)$attr['id'];
        $lang = (string)($attr['lang'] ?? $language);

        // Normalize language to 2-letter lowercase (e.g., pl_PL → pl, en_US → en)
        $lang = strtolower(substr($lang, 0, 2));

        // Step 1: Save/update global attribute
        $globalAttribute = $this->attributeFactory->create();
        $this->attributeResource->loadByInpostIdAndLang($globalAttribute, $inpostAttributeId, $lang);

        $globalAttribute->setInpostAttributeId($inpostAttributeId);
        $globalAttribute->setName($attr['name'] ?? '');
        $globalAttribute->setType($attr['type'] ?? null);
        $globalAttribute->setLang($lang);
        // expected_value from API (supports both camelCase and snake_case)
        $expected = $attr['expectedValue'] ?? ($attr['expected_value'] ?? null);
        $globalAttribute->setExpectedValue($expected);
        $globalAttribute->setDescription($attr['description'] ?? null);
        // Derive "required" from expected_value according to OpenAPI spec:
        // ONE or AT_LEAST_ONE => required
        $expectedNorm = $expected !== null ? strtoupper((string)$expected) : null;
        $derivedRequired = in_array((string)$expectedNorm, ['ONE', 'AT_LEAST_ONE'], true);
        $globalAttribute->setRequired($derivedRequired);

        // Mark attribute as active (reactivate if previously deactivated by orphan cleanup)
        $globalAttribute->setIsActive(1);

        // Update timestamp to prevent orphan detection from deactivating this attribute
        $globalAttribute->setUpdatedAt(date('Y-m-d H:i:s'));

        $this->attributeResource->save($globalAttribute);
        $attributeEntityId = (int)$globalAttribute->getId();

        if ($debug) {
            $this->logger->info('Saved global attribute', [
                'global_attribute_id' => $attributeEntityId,
                'inpost_attribute_id' => $inpostAttributeId,
                'name' => $attr['name'] ?? 'Unknown',
                'type' => $attr['type'] ?? 'Unknown'
            ]);
        }

        // Step 2: Create/update category-attribute relationship
        // $categoryId is now a parameter, no need to load!
        $categoryAttribute = $this->categoryAttributeFactory->create();
        $this->categoryAttributeResource->loadByCategoryAndAttribute($categoryAttribute, $categoryMappingId, $attributeEntityId);

        // Set both the UUID (business identifier) and entity_id (technical FK)
        $categoryAttribute->setInpostCategoryId($categoryId); // UUID from API
        $categoryAttribute->setCategoryMappingId($categoryMappingId); // Entity ID (FK)
        $categoryAttribute->setInpostAttributeId($attributeEntityId);
        // Preserve existing Magento attribute mapping if it exists
        // (don't overwrite during sync)

        $this->categoryAttributeResource->save($categoryAttribute);

        if ($debug) {
            $this->logger->info('Saved category-attribute relationship', [
                'category_attribute_id' => $categoryAttribute->getId(),
                'category_mapping_id' => $categoryMappingId,
                'attribute_entity_id' => $attributeEntityId,
                'existing_magento_mapping' => $categoryAttribute->getMagentoAttributeCode()
            ]);
        }

        // Step 3: Sync dictionary options for this attribute if present
        $dictionary = $attr['dictionary'] ?? null;
        if ($debug) {
            $this->logger->info('Processing attribute dictionary', [
                'inpost_attribute_id' => $inpostAttributeId,
                'attribute_entity_id' => $attributeEntityId,
                'has_dictionary' => !empty($dictionary),
                'dictionary_type' => get_debug_type($dictionary)
            ]);
        }

        $this->syncNormalizedAttributeDictionary($attributeEntityId, $dictionary, $debug);
    }

    /**
     * Bulk save attributes for better performance
     */
    public function bulkSaveCategoryAttributes(array $attributesData, string $categoryId, int $categoryMappingId, string $language, bool $debug = false): int
    {
        $processed = 0;
        $errors = 0;

        if ($attributesData === []) {
            return 0;
        }

        // Process in batches to avoid memory issues
        $batchSize = 100;
        $batches = array_chunk($attributesData, $batchSize);

        foreach ($batches as $batchIndex => $batch) {
            if ($debug) {
                $this->logger->info('Processing attribute batch', [
                    'batch_index' => $batchIndex + 1,
                    'batch_size' => count($batch),
                    'total_batches' => count($batches)
                ]);
            }

            $connection = $this->attributeResource->getConnection();
            $connection->beginTransaction();

            try {
                foreach ($batch as $attr) {
                    $data = $this->normalizeAttribute($attr);

                    if (!isset($data['id']) || empty($data['id'])) {
                        if ($debug) {
                            $this->logger->warning('Skipping attribute due to missing ID in bulk operation', [
                                'normalized_data' => $data
                            ]);
                        }
                        continue;
                    }

                    $this->saveNormalizedAttribute($data, $categoryId, $categoryMappingId, $language, $debug);
                    $processed++;
                }

                $connection->commit();

                if ($debug) {
                    $this->logger->info('Batch processed successfully', [
                        'batch_index' => $batchIndex + 1,
                        'processed_in_batch' => count($batch)
                    ]);
                }

            } catch (\Exception $e) {
                $connection->rollBack();
                $errors++;
                $this->logger->error('Batch processing failed, rolling back', [
                    'batch_index' => $batchIndex + 1,
                    'error' => $e->getMessage()
                ]);

                // Try individual processing for this batch
                foreach ($batch as $attr) {
                    try {
                        $data = $this->normalizeAttribute($attr);
                        if (isset($data['id']) && !empty($data['id'])) {
                            $this->saveNormalizedAttribute($data, $categoryId, $categoryMappingId, $language, $debug);
                            $processed++;
                        }
                    } catch (\Exception $individualError) {
                        $this->logger->error('Individual attribute processing failed', [
                            'attribute_id' => $data['id'] ?? 'unknown',
                            'error' => $individualError->getMessage()
                        ]);
                    }
                }
            }
        }

        $this->logger->info('Bulk attribute processing completed', [
            'total_processed' => $processed,
            'errors' => $errors,
            'category_mapping_id' => $categoryMappingId
        ]);

        return $processed;
    }

    /**
     * Sync attribute dictionary options using normalized structure
     */
    public function syncNormalizedAttributeDictionary(int $attributeEntityId, mixed $dictionary, bool $debug = false): void
    {
        if (!$dictionary) {
            return;
        }

        // DEBUG: Log raw dictionary structure before processing
        if ($debug) {
            $this->logger->info('RAW DICTIONARY STRUCTURE', [
                'attribute_entity_id' => $attributeEntityId,
                'dictionary_type' => gettype($dictionary),
                'is_object' => is_object($dictionary),
                'is_array' => is_array($dictionary),
                'object_class' => is_object($dictionary) ? $dictionary::class : 'N/A',
                
                'array_keys' => is_array($dictionary) ? array_keys($dictionary) : 'N/A',
                'has_options_key' => is_array($dictionary) && isset($dictionary['options']),
                'options_key_value' => is_array($dictionary) ? ($dictionary['options'] ?? 'KEY_MISSING') : 'NOT_ARRAY'
            ]);
        }

        $options = [];
        // Dictionary can be array or object with getOptions
        if (is_object($dictionary)) {
            if (method_exists($dictionary, 'getOptions')) {
                $options = $dictionary->getOptions() ?? [];
                if ($debug) {
                    $this->logger->info('Extracted options via getOptions()', [
                        'attribute_entity_id' => $attributeEntityId,
                        'options_count' => is_array($options) ? count($options) : 0,
                        'options_sample' => is_array($options) && $options !== [] ? reset($options) : 'EMPTY'
                    ]);
                }
            } elseif (method_exists($dictionary, 'getData')) {
                $data = $dictionary->getData();
                $options = is_array($data) ? ($data['options'] ?? []) : [];
                if ($debug) {
                    $this->logger->info('Extracted options via getData()', [
                        'attribute_entity_id' => $attributeEntityId,
                        'data_keys' => is_array($data) ? array_keys($data) : 'NOT_ARRAY',
                        'options_count' => is_array($options) ? count($options) : 0
                    ]);
                }
            }
        } elseif (is_array($dictionary)) {
            $options = $dictionary['options'] ?? [];
            if ($debug) {
                $this->logger->info('Extracted options from array', [
                    'attribute_entity_id' => $attributeEntityId,
                    'dictionary_keys' => array_keys($dictionary),
                    'has_options_key' => isset($dictionary['options']),
                    'options_count' => is_array($options) ? count($options) : 0,
                    'options_available' => is_array($options) && $options !== []
                ]);
            }
        }

        if (empty($options) || !is_array($options)) {
            if ($debug) {
                $this->logger->info('No dictionary options to process', [
                    'attribute_entity_id' => $attributeEntityId,
                    'options_empty' => empty($options),
                    'options_is_array' => is_array($options)
                ]);
            }
            return;
        }

        if ($debug) {
            $this->logger->info('Processing dictionary options', [
                'attribute_entity_id' => $attributeEntityId,
                'total_options' => count($options)
            ]);
        }

        $processed = 0;
        $skipped = 0;
        foreach ($options as $index => $opt) {
            $row = $this->normalizeDictionaryOption($opt);

            if ($debug) {
                $this->logger->info('Processing dictionary option', [
                    'attribute_entity_id' => $attributeEntityId,
                    'option_index' => $index,
                    'option_id' => $row['id'] ?? 'MISSING',
                    'option_value' => $row['value'] ?? 'MISSING',
                    'normalized_data' => $row
                ]);
            }

            if (!$row['id']) {
                $skipped++;
                if ($debug) {
                    $this->logger->warning('Skipping dictionary option due to missing ID', [
                        'attribute_entity_id' => $attributeEntityId,
                        'option_index' => $index,
                        'raw_option' => get_debug_type($opt),
                        'normalized_data' => $row
                    ]);
                }
                continue;
            }

            try {
                $model = $this->dictionaryFactory->create();

                // Normalize language to 2-letter lowercase (e.g., pl_PL → pl, en_US → en)
                // MUST normalize BEFORE load to match existing DB records
                $lang = $row['lang'] ?? null;
                $normalizedLang = $lang ? strtolower(substr((string)$lang, 0, 2)) : null;

                $this->dictionaryResource->loadByComposite($model, $attributeEntityId, (string)$row['id'], $normalizedLang);

                $model->setAttributeEntityId($attributeEntityId);
                $model->setInpostDictionaryOptionId((string)$row['id']);
                $model->setLang($normalizedLang);
                $model->setValue($row['value']);
                $model->setActive((bool)$row['active']);

                $this->dictionaryResource->save($model);
                $processed++;

                if ($debug) {
                    $this->logger->info('Successfully saved normalized dictionary mapping', [
                        'attribute_entity_id' => $attributeEntityId,
                        'dictionary_id' => $model->getId(),
                        'option_id' => $row['id'],
                        'option_value' => $row['value']
                    ]);
                }
            } catch (\Exception $e) {
                $this->logger->error('Failed to save normalized dictionary mapping', [
                    'attribute_entity_id' => $attributeEntityId,
                    'option_id' => $row['id'],
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                throw $e;
            }
        }

        if ($debug) {
            $this->logger->info('Dictionary options processing completed', [
                'attribute_entity_id' => $attributeEntityId,
                'processed' => $processed,
                'skipped' => $skipped
            ]);
        }
    }

    private function normalizeDictionaryOption(mixed $opt): array
    {
        static $sampleLogged = false;
        
        if (is_object($opt)) {
            // Try SDK model class methods first (proper OpenAPI models)
            if (method_exists($opt, 'getId')) {
                $id = $opt->getId();
                $lang = method_exists($opt, 'getLang') ? $opt->getLang() : (method_exists($opt, 'getLanguage') ? $opt->getLanguage() : null);
                $value = method_exists($opt, 'getValue') ? $opt->getValue() : null;
                $active = method_exists($opt, 'getActive') ? $opt->getActive() : (method_exists($opt, 'isActive') ? $opt->isActive() : null);
            } else {
                // Fallback for stdClass objects (API returns these when SDK types are wrong)
                // Use get_object_vars() for more reliable extraction
                $vars = get_object_vars($opt);

                $id = $vars['id'] ?? null;
                $lang = $vars['lang'] ?? null;
                $value = $vars['value'] ?? null;
                $active = $vars['active'] ?? null;
            }
            
            // Log only first option as sample
            if (!$sampleLogged) {
                $this->logger->debug('normalizeDictionaryOption - sample entry', [
                    'id' => $id,
                    'value' => $value
                ]);
                $sampleLogged = true;
            }

            return [
                'id' => $id,
                'lang' => $lang,
                'value' => $value,
                'active' => $active,
            ];
        }

        // Not an object, try array
        $arr = is_array($opt) ? $opt : [];
        return [
            'id' => $arr['id'] ?? null,
            'lang' => $arr['lang'] ?? null,
            'value' => $arr['value'] ?? null,
            'active' => $arr['active'] ?? null,
        ];
    }

    /**
     * Get structure information for debugging
     */
    private function getItemsStructureInfo(array $items): array
    {
        if ($items === []) {
            return ['count' => 0, 'types' => []];
        }

        $types = [];
        foreach (array_slice($items, 0, 5) as $item) { // Only check first 5 items
            $type = get_debug_type($item);
            $types[] = $type;
        }

        return [
            'count' => count($items),
            'types' => array_unique($types),
            'sample_size' => min(5, count($items))
        ];
    }

    /**
     * Normalize attribute object|array into array
     */
    private function normalizeAttribute(mixed $item): array
    {
        if (is_object($item)) {
            // Try common getters used by OpenAPI-generated SDKs
            $data = [];
            $data['id'] = method_exists($item, 'getId') ? $item->getId() : null;
            $data['name'] = method_exists($item, 'getName') ? $item->getName() : null;
            $data['type'] = method_exists($item, 'getType') ? $item->getType() : null;
            $data['lang'] = method_exists($item, 'getLang') ? $item->getLang() : null;
            $data['expectedValue'] = method_exists($item, 'getExpectedValue') ? $item->getExpectedValue() : null;
            $data['description'] = method_exists($item, 'getDescription') ? $item->getDescription() : null;
            $data['required'] = method_exists($item, 'getRequired') ? $item->getRequired() : null;
            $data['dictionary'] = method_exists($item, 'getDictionary') ? $item->getDictionary() : null;

            // DEBUG: Log dictionary extraction for DICTIONARY type attributes
            if ($data['type'] === 'DICTIONARY' && method_exists($item, 'getDictionary')) {
                $rawDictionary = $item->getDictionary();
                $optionCount = 0;
                if (is_array($rawDictionary) && isset($rawDictionary['options'])) {
                    $optionCount = count($rawDictionary['options']);
                }
                
                $this->logger->info('NORMALIZE: getDictionary() called', [
                    'attribute_id' => $data['id'],
                    'attribute_name' => $data['name'],
                    'option_count' => $optionCount
                ]);
            }

            // Fallback for different casing
            if ($data['lang'] === null && method_exists($item, 'getLanguage')) {
                $data['lang'] = $item->getLanguage();
            }

            // Try alternative methods if standard ones don't work
            if ($data['id'] === null && method_exists($item, 'getAttributeId')) {
                $data['id'] = $item->getAttributeId();
            }
            if ($data['name'] === null && method_exists($item, 'getAttributeName')) {
                $data['name'] = $item->getAttributeName();
            }

            // Check if object has a toArray method
            if (method_exists($item, 'toArray')) {
                $arrayData = $item->toArray();
                if (is_array($arrayData)) {
                    // Merge with priority to getter methods
                    $data = array_merge($arrayData, array_filter($data, fn($v): bool => $v !== null));
                }
            }

            return $data;
        }

        return is_array($item) ? $item : [];
    }

    /**
     * Deactivate orphaned global attributes (not updated in current sync)
     *
     * @param string $language
     * @param \DateTime $syncStartTime
     * @return int Number of attributes deactivated
     */
    public function deactivateOrphanGlobalAttributes(string $language, \DateTime $syncStartTime): int
    {
        $connection = $this->attributeResource->getConnection();
        $table = $this->attributeResource->getMainTable();

        // Find global attributes that weren't touched in this sync
        $select = $connection->select()
            ->from($table, ['entity_id', 'inpost_attribute_id', 'name'])
            ->where('lang = ?', $language)
            ->where('is_active = ?', 1)
            ->where('updated_at < ? OR updated_at IS NULL', $syncStartTime->format('Y-m-d H:i:s'));

        $orphans = $connection->fetchAll($select);

        if (empty($orphans)) {
            return 0;
        }

        $this->logger->info(sprintf(
            'Found %d orphaned global attributes for language %s (not synced since %s)',
            count($orphans),
            $language,
            $syncStartTime->format('Y-m-d H:i:s')
        ));

        $orphanIds = array_column($orphans, 'entity_id');

        $updated = $connection->update(
            $table,
            ['is_active' => 0, 'updated_at' => new \Zend_Db_Expr('NOW()')],
            [
                'entity_id IN (?)' => $orphanIds,
                'lang = ?' => $language
            ]
        );

        $this->logger->info(sprintf(
            'Deactivated %d orphaned global attributes for language: %s',
            $updated,
            $language
        ));

        return $updated;
    }

    /**
     * Deactivate orphaned category-attribute links (not updated in current sync)
     *
     * @param int $categoryMappingId
     * @param \DateTime $syncStartTime
     * @return int Number of links deactivated
     */
    private function deactivateOrphanCategoryAttributeLinks(int $categoryMappingId, \DateTime $syncStartTime): int
    {
        $connection = $this->categoryAttributeResource->getConnection();
        $table = $this->categoryAttributeResource->getMainTable();

        // Find category-attribute links that weren't touched in this sync
        $select = $connection->select()
            ->from($table, ['entity_id', 'inpost_category_id', 'inpost_attribute_id'])
            ->where('category_mapping_id = ?', $categoryMappingId)
            ->where('is_active = ?', 1)
            ->where('updated_at < ? OR updated_at IS NULL', $syncStartTime->format('Y-m-d H:i:s'));

        $orphans = $connection->fetchAll($select);

        if (empty($orphans)) {
            return 0;
        }

        $this->logger->info(sprintf(
            'Found %d orphaned category-attribute links for category %d (not synced since %s)',
            count($orphans),
            $categoryMappingId,
            $syncStartTime->format('Y-m-d H:i:s')
        ));

        $orphanIds = array_column($orphans, 'entity_id');

        $updated = $connection->update(
            $table,
            ['is_active' => 0, 'updated_at' => new \Zend_Db_Expr('NOW()')],
            [
                'entity_id IN (?)' => $orphanIds,
                'category_mapping_id = ?' => $categoryMappingId
            ]
        );

        $this->logger->info(sprintf(
            'Deactivated %d orphaned category-attribute links for category: %d',
            $updated,
            $categoryMappingId
        ));

        return $updated;
    }
}