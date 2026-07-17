<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Magento\Eav\Api\AttributeRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Data\OptionSourceInterface;
use Psr\Log\LoggerInterface;

class ProductAttributes implements OptionSourceInterface
{
    public function __construct(
        private readonly AttributeRepositoryInterface $attributeRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Return array of product attribute options for select field
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        try {
            $options = [];
            
            // Add empty option
            $options[] = [
                'value' => '',
                'label' => __('-- Please select attribute --')
            ];

            // Get all catalog product attributes
            $this->searchCriteriaBuilder->setPageSize(1000); // Get all attributes
            $attributes = $this->attributeRepository->getList('catalog_product', $this->searchCriteriaBuilder->create());
            
            $textAttributes = [];
            $otherAttributes = [];

            foreach ($attributes->getItems() as $attribute) {
                $attributeCode = $attribute->getAttributeCode();
                $frontendLabel = $attribute->getFrontendLabel() ?: $attributeCode;
                $frontendInput = $attribute->getFrontendInput();

                // Skip system attributes that shouldn't be mapped
                if (in_array($attributeCode, ['entity_id', 'type_id', 'attribute_set_id', 'created_at', 'updated_at'])) {
                    continue;
                }

                $option = [
                    'value' => $attributeCode,
                    'label' => sprintf('%s (%s)', $frontendLabel, $attributeCode)
                ];

                // Group text attributes separately for better UX
                if (in_array($frontendInput, ['text', 'textarea'])) {
                    $textAttributes[] = $option;
                } else {
                    $otherAttributes[] = $option;
                }
            }

            // Add text attributes first (most relevant for base offer fields)
            if (!empty($textAttributes)) {
                $options[] = [
                    'value' => '',
                    'label' => __('-- Text Attributes --'),
                    'disabled' => true
                ];
                $options = array_merge($options, $textAttributes);
            }

            // Add other attributes
            if (!empty($otherAttributes)) {
                $options[] = [
                    'value' => '',
                    'label' => __('-- Other Attributes --'),
                    'disabled' => true
                ];
                $options = array_merge($options, $otherAttributes);
            }

            $this->logger->info('Successfully loaded product attributes for dropdown', [
                'text_attributes_count' => count($textAttributes),
                'other_attributes_count' => count($otherAttributes),
                'total_options' => count($options) - 2 // Exclude separators
            ]);

            return $options;

        } catch (\Exception $e) {
            $this->logger->error('Error loading product attributes for dropdown', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                [
                    'value' => '',
                    'label' => __('Error loading attributes')
                ]
            ];
        }
    }
}
