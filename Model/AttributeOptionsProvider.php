<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\AttributeOptionsProviderInterface;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary\CollectionFactory as DictionaryCollectionFactory;
use Psr\Log\LoggerInterface;

class AttributeOptionsProvider implements AttributeOptionsProviderInterface
{
    public function __construct(
        private readonly CategoryAttribute $categoryAttributeResource,
        private readonly DictionaryCollectionFactory $dictionaryCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Get InPost dictionary options for attribute based on category attribute mapping
     *
     * @param int $attributeMappingId Category attribute mapping entity ID
     * @return array Format: [['value' => 'option_id', 'label' => 'Option Label'], ...]
     */
    public function getOptions(int $attributeMappingId): array
    {
        try {
            // Load category attribute mapping to get the InPost attribute ID
            $categoryAttribute = $this->categoryAttributeResource->getConnection()
                ->fetchRow(
                    $this->categoryAttributeResource->getConnection()->select()
                        ->from($this->categoryAttributeResource->getMainTable())
                        ->where('entity_id = ?', $attributeMappingId)
                );

            if (!$categoryAttribute) {
                $this->logger->warning('Category attribute mapping not found', [
                    'attribute_mapping_id' => $attributeMappingId
                ]);
                return [];
            }

            $inpostAttributeId = (int) $categoryAttribute['inpost_attribute_id'];

            // Fetch dictionary options for this InPost attribute
            $dictionaryCollection = $this->dictionaryCollectionFactory->create();
            $dictionaryCollection->addFieldToFilter('attribute_entity_id', $inpostAttributeId);
            $dictionaryCollection->addFieldToFilter('active', 1);
            $dictionaryCollection->setOrder('value', 'ASC');

            $options = [];
            foreach ($dictionaryCollection as $dictionaryOption) {
                $options[] = [
                    'value' => $dictionaryOption->getData('inpost_dictionary_option_id'),
                    'label' => $dictionaryOption->getData('value') .
                              ($dictionaryOption->getData('lang') ? ' (' . $dictionaryOption->getData('lang') . ')' : '')
                ];
            }

            $this->logger->info('Loaded InPost dictionary options', [
                'attribute_mapping_id' => $attributeMappingId,
                'inpost_attribute_id' => $inpostAttributeId,
                'options_count' => count($options)
            ]);

            return $options;

        } catch (\Exception $e) {
            $this->logger->error('Failed to load InPost attribute options', [
                'attribute_mapping_id' => $attributeMappingId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
}
