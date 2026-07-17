<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary as AttributeDictionaryResource;
use Psr\Log\LoggerInterface;

/**
 * Transforms offer attributes for InPost API compatibility
 * 
 * Converts dictionary UUIDs to human-readable values with fallback handling
 * for missing dictionary options.
 */
class OfferAttributeTransformer
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly AttributeDictionaryResource $attributeDictionaryResource
    ) {
    }

    /**
     * Transform attributes for API submission
     *
     * Converts dictionary option UUIDs to human-readable values.
     * Falls back to UUID if dictionary option not found.
     *
     * @param array $attributes Attributes with potential UUID values
     * @param string $locale Language code (e.g., 'pl', 'en')
     * @return array Transformed attributes with human-readable values
     */
    public function transformAttributesForApi(array $attributes, string $locale): array
    {
        foreach ($attributes as &$attr) {
            if (!isset($attr['id']) || !isset($attr['values'])) {
                continue;
            }

            // Check if this attribute uses dictionary
            if ($this->isDictionaryAttribute($attr)) {
                $uuids = is_array($attr['values']) ? $attr['values'] : [$attr['values']];
                
                // Resolve UUIDs to values with fallback
                $attr['values'] = $this->resolveDictionaryValuesWithFallback(
                    $uuids,
                    $locale,
                    $attr['id']
                );
            }
        }

        return $attributes;
    }

    /**
     * Resolve dictionary UUIDs to human-readable values with fallback
     *
     * @param array $uuids Dictionary option UUIDs to resolve
     * @param string $locale Language code
     * @param string $attributeId Attribute ID for logging context
     * @return array Resolved values (or UUID fallback if not found)
     */
    private function resolveDictionaryValuesWithFallback(
        array $uuids,
        string $locale,
        string $attributeId
    ): array {
        // Batch query for all UUIDs
        $resolved = $this->getValuesByUuids($uuids, $locale);
        
        $result = [];
        foreach ($uuids as $uuid) {
            if (isset($resolved[$uuid])) {
                // Found: use human-readable value
                $result[] = $resolved[$uuid];
            } else {
                // NOT found: fallback to UUID + log warning
                $this->logger->warning('Dictionary option not found, using UUID fallback', [
                    'uuid' => $uuid,
                    'attribute_id' => $attributeId,
                    'locale' => $locale,
                    'context' => 'api_transformation'
                ]);
                
                // Use UUID as fallback value (within API's 1024 char limit)
                $result[] = $uuid;
            }
        }
        
        return $result;
    }

    /**
     * Get dictionary values by UUIDs
     *
     * @param array $uuids Dictionary option UUIDs
     * @param string $locale Language code
     * @return array Map of UUID => value (only for found options)
     */
    private function getValuesByUuids(array $uuids, string $locale): array
    {
        if (empty($uuids)) {
            return [];
        }

        $connection = $this->attributeDictionaryResource->getConnection();
        $select = $connection->select()
            ->from($this->attributeDictionaryResource->getMainTable(), ['inpost_dictionary_option_id', 'value'])
            ->where('inpost_dictionary_option_id IN (?)', $uuids)
            ->where('lang = ?', $locale)
            ->where('active = ?', 1);

        $rows = $connection->fetchAll($select);
        
        // Build map: UUID => value
        $result = [];
        foreach ($rows as $row) {
            $result[$row['inpost_dictionary_option_id']] = $row['value'];
        }
        
        return $result;
    }

    /**
     * Check if attribute uses dictionary (has select type values)
     *
     * Currently checks if values look like UUIDs (simple heuristic).
     * Can be enhanced with attribute metadata check if needed.
     *
     * @param array $attr Attribute data
     * @return bool True if attribute uses dictionary
     */
    private function isDictionaryAttribute(array $attr): bool
    {
        if (!isset($attr['values']) || empty($attr['values'])) {
            return false;
        }

        $values = is_array($attr['values']) ? $attr['values'] : [$attr['values']];
        
        // Check if first value looks like UUID (36 chars with hyphens)
        $firstValue = reset($values);
        
        return is_string($firstValue) && 
               strlen($firstValue) === 36 && 
               substr_count($firstValue, '-') === 4;
    }
}
