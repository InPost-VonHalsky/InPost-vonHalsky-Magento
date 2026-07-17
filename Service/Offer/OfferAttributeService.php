<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Model\ResourceModel\OfferAttribute\CollectionFactory as OfferAttributeCollectionFactory;
use Inpost\VonHalsky\Model\OfferAttributeFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferAttribute as OfferAttributeResource;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary as AttributeDictionaryResource;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory as CategoryAttributeCollectionFactory;
use Inpost\VonHalsky\Service\Offer\OfferValidationService;
use Psr\Log\LoggerInterface;

class OfferAttributeService
{
    public function __construct(
        private readonly OfferAttributeCollectionFactory $offerAttributeCollectionFactory,
        private readonly OfferAttributeFactory $offerAttributeFactory,
        private readonly OfferAttributeResource $offerAttributeResource,
        private readonly CategoryAttributeCollectionFactory $categoryAttributeCollectionFactory,
        private readonly OfferValidationService $offerValidationService,
        private readonly LoggerInterface $logger,
        private readonly AttributeDictionaryResource $attributeDictionaryResource
    ) {
    }

    /**
     * Get attributes for a category with their metadata
     * 
     * Now uses inpost_category_id (UUID) instead of category_mapping_id (entity_id)
     *
     * @param string $inpostCategoryId InPost category UUID
     * @param string $locale
     * @return array
     */
    public function getCategoryAttributes(string $inpostCategoryId, string $locale = 'pl'): array
    {
        try {
            $collection = $this->categoryAttributeCollectionFactory->create();
            $collection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
            $collection->addFieldToFilter('main_table.is_active', 1); // Only active category-attribute links
            $collection->joinAttributeData($locale); // This also filters attr.is_active = 1

            $attributes = [];
            foreach ($collection as $catAttr) {
                $attributes[] = [
                    'attribute_id' => (string)$catAttr->getData('attribute_inpost_id'), // Use InPost UUID, not internal entity_id
                    'name' => $catAttr->getData('name'),
                    'type' => $catAttr->getData('type'),
                    'required' => (bool) $catAttr->getData('required'),
                    'expected_value' => $catAttr->getData('expected_value'),
                    'description' => $catAttr->getData('description'),
                    'magento_attribute_code' => $catAttr->getMagentoAttributeCode()
                ];
            }

            return $attributes;

        } catch (\Exception $e) {
            $this->logger->error('Error loading category attributes', [
                'inpost_category_id' => $inpostCategoryId,
                'locale' => $locale,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get saved attribute values for an offer product
     *
     * @param int $offerProductId
     * @param string|null $categoryId Filter by specific category (optional)
     * @return array Indexed by attribute_id with simple values
     */
    public function getOfferAttributeValues(int $offerProductId, ?string $categoryId = null): array
    {
        try {
            $collection = $this->offerAttributeCollectionFactory->create();
            $collection->addFieldToFilter('offer_product_id', $offerProductId);
            
            if ($categoryId !== null) {
                $collection->addFieldToFilter('category_mapping_id', $categoryId);
            }

            $values = [];
            foreach ($collection as $attribute) {
                $attributeId = $attribute->getInpostAttributeId();
                $attributeValues = json_decode((string) $attribute->getAttributeValues(), true);

                // Extract simple value (handle both old and new formats)
                $simpleValue = $this->extractSimpleValue($attributeValues);

                $values[$attributeId] = $simpleValue;
            }

            return $values;

        } catch (\Exception $e) {
            $this->logger->error('Error loading offer attribute values', [
                'offer_product_id' => $offerProductId,
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get saved attribute values grouped by category
     *
     * @param int $offerProductId
     * @return array Indexed by category_id, then attribute_id
     */
    public function getOfferAttributeValuesByCategory(int $offerProductId): array
    {
        try {
            $collection = $this->offerAttributeCollectionFactory->create();
            $collection->addFieldToFilter('offer_product_id', $offerProductId);

            $valuesByCategory = [];
            foreach ($collection as $attribute) {
                $categoryId = $attribute->getInpostCategoryId();
                $attributeId = $attribute->getInpostAttributeId();
                $attributeValues = json_decode((string) $attribute->getAttributeValues(), true);

                // Extract simple value
                $simpleValue = $this->extractSimpleValue($attributeValues);

                if (!isset($valuesByCategory[$categoryId])) {
                    $valuesByCategory[$categoryId] = [];
                }
                
                $valuesByCategory[$categoryId][$attributeId] = $simpleValue;
            }

            return $valuesByCategory;

        } catch (\Exception $e) {
            $this->logger->error('Error loading offer attribute values by category', [
                'offer_product_id' => $offerProductId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Save offer attributes for a specific category
     * Deletes old attributes for THIS CATEGORY ONLY and inserts new ones
     *
     * @param int $offerProductId
     * @param string $categoryId
     * @param array $attributesData Array of [attribute_id => value]
     * @param string $locale
     * @return void
     * @throws \Exception
     */
    public function saveOfferAttributes(int $offerProductId, string $categoryId, array $attributesData, string $locale = 'pl'): void
    {
        try {
            // Delete existing attributes for this offer product AND category only
            $this->deleteOfferAttributesForCategory($offerProductId, $categoryId);

            // Build UUID → entity_id map for this category
            $uuidToEntityIdMap = $this->buildAttributeIdMap($categoryId, $locale);

            // Insert new attributes
            foreach ($attributesData as $attributeId => $value) {
                if ($value === null || $value === '') {
                    continue; // Skip empty values
                }

                $offerAttribute = $this->offerAttributeFactory->create();
                $offerAttribute->setOfferProductId($offerProductId);
                $offerAttribute->setInpostCategoryId($categoryId);
                $offerAttribute->setInpostAttributeId((string)$attributeId); // UUID
                $offerAttribute->setMagentoAttributeId($uuidToEntityIdMap[$attributeId] ?? null);
                $offerAttribute->setLang($locale);

                // Prepare attribute values - now stores simple value
                $attributeValues = $this->prepareAttributeValuesJson($value);
                $offerAttribute->setAttributeValues(json_encode($attributeValues));

                $this->offerAttributeResource->save($offerAttribute);
            }

            $this->logger->info('Offer attributes saved successfully', [
                'offer_product_id' => $offerProductId,
                'category_id' => $categoryId,
                'attribute_count' => count($attributesData)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error saving offer attributes', [
                'offer_product_id' => $offerProductId,
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Build a map of InPost UUID → Magento entity_id for attributes in a category
     * 
     * Now uses inpost_category_id (UUID) instead of category_mapping_id (entity_id)
     *
     * @param string $inpostCategoryId InPost category UUID
     * @param string $locale
     * @return array [uuid => entity_id]
     */
    private function buildAttributeIdMap(string $inpostCategoryId, string $locale): array
    {
        $map = [];

        try {
            $collection = $this->categoryAttributeCollectionFactory->create();
            $collection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
            $collection->joinAttributeData($locale);

            foreach ($collection as $catAttr) {
                $uuid = (string)$catAttr->getData('attribute_inpost_id');
                $entityId = (int)$catAttr->getData('attribute_entity_id');
                if ($uuid && $entityId) {
                    $map[$uuid] = $entityId;
                }
            }
        } catch (\Exception $e) {
            $this->logger->warning('Could not build attribute ID map', [
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage()
            ]);
        }

        return $map;
    }

    /**
     * Build a [attributeUuid => storedValue] map from a hint's category attributes.
     *
     * Productization (GOKINT-787, Etap 2): the /hints endpoint returns human-readable
     * attribute values, but dictionary attributes are persisted/displayed by their
     * dictionary option UUID. This method:
     *  - keeps only attributes that belong to the given category,
     *  - reverse-maps a human dictionary value to its option UUID (so the ui-select
     *    field shows the right option after reload and OfferAttributeTransformer can
     *    turn it back into a value on API send),
     *  - passes text/numeric values through unchanged.
     *
     * The result is ready to be passed straight to saveOfferAttributes().
     *
     * @param string $categoryId InPost category UUID (offer's locked category)
     * @param array $hintAttributes List of ['id' => uuid, 'values' => string[]]
     * @param string $locale
     * @param bool $allowNameFallback When false, only exact attribute-ID matches are applied
     *                                (name-based stage is skipped). Driven by the module setting
     *                                "Match hint attributes by name (fallback)".
     * @return array<string, string> [attributeUuid => storedValue]
     */
    public function mapHintAttributesToValues(
        string $categoryId,
        array $hintAttributes,
        string $locale = 'pl',
        bool $allowNameFallback = true
    ): array {
        // Matching hint attributes to a category's attributes happens in two stages:
        //
        //  1) BY ID (preferred): when the /hints endpoint returns the same UUID the category
        //     links to, that is the most reliable match — use it directly.
        //  2) BY NAME (fallback, optional): the InPost catalog stores MANY attribute definitions
        //     with the same name but different UUIDs (e.g. dozens of "Kolor" rows). Hints often
        //     return a UUID from a different/older space than the category's link, so the id
        //     match misses. The only stable key left is the attribute NAME, so we resolve the
        //     hint UUID -> name and match that against the category's attributes. This stage can
        //     be disabled via $allowNameFallback (module setting) when name collisions are a risk.
        //
        // Either way the value is stored under the CATEGORY's UUID so the form renders it.
        $categoryByUuid = $this->buildAttributeIdMap($categoryId, $locale);       // [categoryUuid => entityId]
        $categoryByName = $allowNameFallback
            ? $this->buildCategoryAttributeNameMap($categoryId, $locale)          // [normName => [uuid, entity_id]]
            : [];
        if ($categoryByUuid === [] && $categoryByName === []) {
            return [];
        }

        // Only the UUIDs that did NOT match by id need a name lookup (and only when the
        // name fallback is enabled — otherwise we skip the extra query entirely).
        $hintNames = [];
        if ($categoryByName !== []) {
            $unmatchedUuids = array_values(array_filter(array_map(
                static fn ($a) => (string) ($a['id'] ?? ''),
                $hintAttributes
            ), fn ($uuid) => $uuid !== '' && !isset($categoryByUuid[$uuid])));
            $hintNames = $this->resolveAttributeNamesByUuid($unmatchedUuids, $locale);
        }

        $result = [];
        foreach ($hintAttributes as $attr) {
            $hintUuid = (string) ($attr['id'] ?? '');
            if ($hintUuid === '') {
                continue;
            }

            // Stage 1: direct id match against the category's attribute UUIDs.
            if (isset($categoryByUuid[$hintUuid])) {
                $categoryUuid = $hintUuid;
                $entityId = $categoryByUuid[$hintUuid];
            } else {
                // Stage 2: fall back to matching by normalized attribute name.
                $name = $hintNames[$hintUuid] ?? null;
                $normName = $name !== null ? $this->normalizeAttributeName($name) : null;
                if ($normName === null || !isset($categoryByName[$normName])) {
                    continue; // hint attribute is not part of this category
                }
                $categoryUuid = $categoryByName[$normName]['uuid'];
                $entityId = $categoryByName[$normName]['entity_id'];
            }

            $values = $attr['values'] ?? [];
            $rawValue = is_array($values) ? ($values[0] ?? null) : $values;
            if ($rawValue === null || $rawValue === '') {
                continue;
            }
            $rawValue = (string) $rawValue;

            // Dictionary attribute? reverse-map human value -> option UUID.
            $optionId = $this->resolveDictionaryOptionId($entityId, $rawValue, $locale);
            $result[$categoryUuid] = $optionId ?? $rawValue;
        }

        return $result;
    }

    /**
     * Build [normalizedName => ['uuid' => categoryAttrUuid, 'entity_id' => int]] for a category.
     *
     * Name is the stable matching key against hint attributes (see mapHintAttributesToValues).
     */
    private function buildCategoryAttributeNameMap(string $inpostCategoryId, string $locale): array
    {
        $map = [];
        try {
            $collection = $this->categoryAttributeCollectionFactory->create();
            $collection->addFieldToFilter('inpost_category_id', $inpostCategoryId);
            $collection->joinAttributeData($locale);

            foreach ($collection as $catAttr) {
                $name = (string) $catAttr->getData('name');
                $uuid = (string) $catAttr->getData('attribute_inpost_id');
                $entityId = (int) $catAttr->getData('attribute_entity_id');
                if ($name === '' || $uuid === '' || $entityId === 0) {
                    continue;
                }
                $map[$this->normalizeAttributeName($name)] = ['uuid' => $uuid, 'entity_id' => $entityId];
            }
        } catch (\Exception $e) {
            $this->logger->warning('Could not build category attribute name map', [
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage(),
            ]);
        }

        return $map;
    }

    /**
     * Resolve [hintUuid => attributeName] from inpost_attribute for the given UUIDs.
     *
     * No is_active filter here: hint attributes may reference definitions that are
     * inactive in our local snapshot but still need their name for matching.
     *
     * @param string[] $uuids
     * @return array<string, string>
     */
    private function resolveAttributeNamesByUuid(array $uuids, string $locale): array
    {
        $uuids = array_values(array_unique(array_filter($uuids)));
        if ($uuids === []) {
            return [];
        }

        try {
            $connection = $this->attributeDictionaryResource->getConnection();
            $table = $connection->getTableName('inpost_attribute');
            $select = $connection->select()
                ->from($table, ['inpost_attribute_id', 'name'])
                ->where('inpost_attribute_id IN (?)', $uuids)
                ->where('lang = ?', $locale);

            $map = [];
            foreach ($connection->fetchAll($select) as $row) {
                $uuid = (string) $row['inpost_attribute_id'];
                if (!isset($map[$uuid]) && $row['name'] !== null && $row['name'] !== '') {
                    $map[$uuid] = (string) $row['name'];
                }
            }

            return $map;
        } catch (\Exception $e) {
            $this->logger->warning('Could not resolve hint attribute names', [
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * Normalize an attribute name for case/whitespace-insensitive matching.
     */
    private function normalizeAttributeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * Reverse dictionary lookup: human value -> dictionary option UUID for an attribute.
     *
     * Inverse of OfferAttributeTransformer::getValuesByUuids(). Returns null when the
     * attribute has no matching dictionary option (i.e. a text/numeric attribute).
     */
    private function resolveDictionaryOptionId(int $attributeEntityId, string $value, string $locale): ?string
    {
        try {
            $connection = $this->attributeDictionaryResource->getConnection();
            $select = $connection->select()
                ->from($this->attributeDictionaryResource->getMainTable(), ['inpost_dictionary_option_id'])
                ->where('attribute_entity_id = ?', $attributeEntityId)
                ->where('value = ?', $value)
                ->where('lang = ?', $locale)
                ->where('active = ?', 1)
                ->limit(1);

            $optionId = $connection->fetchOne($select);

            return $optionId !== false && $optionId !== null && $optionId !== '' ? (string) $optionId : null;
        } catch (\Exception $e) {
            $this->logger->warning('Could not resolve dictionary option id from hint value', [
                'attribute_entity_id' => $attributeEntityId,
                'value' => $value,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Delete all attributes for an offer product
     *
     * @param int $offerProductId
     * @return void
     */
    public function deleteOfferAttributes(int $offerProductId): void
    {
        try {
            $collection = $this->offerAttributeCollectionFactory->create();
            $collection->addFieldToFilter('offer_product_id', $offerProductId);

            foreach ($collection as $attribute) {
                $this->offerAttributeResource->delete($attribute);
            }

            $this->logger->info('Offer attributes deleted', [
                'offer_product_id' => $offerProductId,
                'deleted_count' => $collection->getSize()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error deleting offer attributes', [
                'offer_product_id' => $offerProductId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Delete attributes for a specific category only
     *
     * @param int $offerProductId
     * @param string $categoryId
     * @return void
     */
    public function deleteOfferAttributesForCategory(int $offerProductId, string $categoryId): void
    {
        try {
            $collection = $this->offerAttributeCollectionFactory->create();
            $collection->addFieldToFilter('offer_product_id', $offerProductId);
            $collection->addFieldToFilter('category_mapping_id', $categoryId);

            $deletedCount = 0;
            foreach ($collection as $attribute) {
                $this->offerAttributeResource->delete($attribute);
                $deletedCount++;
            }

            $this->logger->info('Offer attributes deleted for category', [
                'offer_product_id' => $offerProductId,
                'category_id' => $categoryId,
                'deleted_count' => $deletedCount
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error deleting offer attributes for category', [
                'offer_product_id' => $offerProductId,
                'category_id' => $categoryId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Extract simple value from various formats
     * Handles backward compatibility with old {"type":"text","value":"X"} format
     *
     * @return string
     */
    private function extractSimpleValue(mixed $data): string
    {
        // Already simple value
        if (is_string($data) || is_numeric($data)) {
            return (string)$data;
        }

        // Old format: {"type":"text","value":"X"} or {"value":"X"}
        if (is_array($data) && isset($data['value'])) {
            return (string)$data['value'];
        }

        // Array (future multi-select support)
        if (is_array($data)) {
            return implode(',', $data);
        }

        // Fallback
        return '';
    }

    /**
     * Prepare attribute values JSON structure
     * Now returns simple value directly (no wrapper)
     *
     * @return string|array
     */
    private function prepareAttributeValuesJson(mixed $value): string
    {
        // If value is an array (multi-select future support)
        if (is_array($value)) {
            // Return comma-separated string
            return implode(',', $value);
        }

        // Simple value - return as-is
        return (string)$value;
    }

    /**
     * Validate that all required attributes are filled
     * 
     * Now uses inpost_category_id (UUID) instead of category_mapping_id (entity_id)
     *
     * @param string $inpostCategoryId InPost category UUID
     * @param array $attributesData Array keyed by attribute UUID (string)
     * @return array Array of validation errors
     */
    public function validateRequiredAttributes(string $inpostCategoryId, array $attributesData): array
    {
        $errors = [];

        try {
            $categoryAttributes = $this->getCategoryAttributes($inpostCategoryId);

            foreach ($categoryAttributes as $attribute) {
                if ($attribute['required']) {
                    $attributeId = $attribute['attribute_id'];
                    $value = $attributesData[$attributeId] ?? null;

                    if (empty($value)) {
                        $errors[] = sprintf(
                            'Required attribute "%s" is missing',
                            $attribute['name']
                        );
                    }
                }
            }

        } catch (\Exception $e) {
            $this->logger->error('Error validating required attributes', [
                'inpost_category_id' => $inpostCategoryId,
                'error' => $e->getMessage()
            ]);
            $errors[] = 'Error validating attributes: ' . $e->getMessage();
        }

        return $errors;
    }

    /**
     * Validate offer readiness for sending to InPost API
     * Checks EAN, category selection, and required attributes
     *
     * @param \Inpost\VonHalsky\Model\Offer $offer
     * @param \Inpost\VonHalsky\Model\OfferProduct $offerProduct
     * @return array Array of validation error messages (empty if valid)
     */
    public function validateOfferForSend(
        \Inpost\VonHalsky\Model\Offer $offer,
        \Inpost\VonHalsky\Model\OfferProduct $offerProduct
    ): array {
        $errors = [];

        // 1. Check if InPost category is selected (now at offer level)
        $inpostCategoryId = $offer->getInpostCategoryId();
        if (!$inpostCategoryId) {
            $errors[] = 'You must select an InPost category before sending the offer.';
            return $errors; // No point checking further without category
        }

        // 2. Validate EAN — required unless brand + MPN provide alternative identification
        $ean   = $offerProduct->getEan();
        $brand = $offerProduct->getBrand();
        $mpn   = $offerProduct->getManufacturerProductNumber();

        if (empty($ean) && !$this->offerValidationService->hasAlternativeIdentification($brand, $mpn)) {
            $errors[] = 'Fill in EAN or provide both Brand and Manufacturer Product Number.';
        } elseif (!empty($ean)) {
            $eanError = $this->offerValidationService->validateEan($ean, false);
            if ($eanError !== null) {
                $errors[] = $eanError;
            }
        }

        // 3. Validate brand field (required by InPost API - non-nullable)
        if (empty($brand)) {
            $errors[] = 'Brand is required. Please fill in the brand field before sending the offer.';
        }

        // 4. Validate required attributes for selected category
        try {
            $savedValues = $this->getOfferAttributeValues((int)$offerProduct->getId());
            
            // Keep attribute IDs as strings (UUID format)
            $attributeData = [];
            foreach ($savedValues as $attributeId => $value) {
                $attributeData[$attributeId] = (string)$value;
            }

            // Validate using existing method (now with UUID)
            $validationErrors = $this->validateRequiredAttributes(
                $inpostCategoryId,
                $attributeData
            );

            if ($validationErrors !== []) {
                $errors = array_merge($errors, $validationErrors);
            }

            $this->logger->info('Offer validation completed', [
                'offer_id' => $offer->getId(),
                'inpost_category_id' => $inpostCategoryId,
                'attribute_count' => count($attributeData),
                'validation_errors' => count($validationErrors)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error validating offer attributes', [
                'offer_id' => $offer->getId(),
                'error' => $e->getMessage()
            ]);
            $errors[] = 'Unable to validate offer attributes: ' . $e->getMessage();
        }

        return $errors;
    }

}