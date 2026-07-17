<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Locale\ResolverInterface;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary\CollectionFactory as DictionaryCollectionFactory;
use Psr\Log\LoggerInterface;

class GetMultipleAttributeOptions extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offer';

    private const MAX_OPTIONS_PER_ATTRIBUTE = 100;

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly DictionaryCollectionFactory $dictionaryCollectionFactory,
        private readonly ResolverInterface $localeResolver,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - get dictionary options for multiple attributes in batch
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $attributeIds = $this->getRequest()->getParam('attribute_ids', []);

            // Get locale from request or use admin locale
            $locale = $this->getRequest()->getParam('locale');
            if (!$locale) {
                $fullLocale = $this->localeResolver->getLocale();
                $locale = substr($fullLocale, 0, 2); // Convert pl_PL to pl
            }

            if (empty($attributeIds) || !is_array($attributeIds)) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Attribute IDs array is required',
                    'options' => []
                ]);
            }

            // Convert to integers
            $attributeIds = array_map('intval', $attributeIds);

            // Limit to reasonable number of attributes
            if (count($attributeIds) > 50) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Too many attributes requested (max 50)',
                    'options' => []
                ]);
            }

            // Load all options for these attributes
            $collection = $this->dictionaryCollectionFactory->create();
            $collection->addFieldToFilter('attribute_entity_id', ['in' => $attributeIds]);
            $collection->addFieldToFilter('lang', $locale);
            $collection->setOrder('value', 'ASC');

            // Group options by attribute_id
            $optionsByAttribute = [];
            $skippedAttributes = [];

            foreach ($attributeIds as $attrId) {
                $optionsByAttribute[$attrId] = [
                    'options' => [],
                    'count' => 0,
                    'truncated' => false
                ];
            }

            foreach ($collection as $option) {
                $attrId = $option->getAttributeEntityId();

                // Check if this attribute has too many options (should use filterable select instead)
                if (!isset($skippedAttributes[$attrId])) {
                    $currentCount = $optionsByAttribute[$attrId]['count'];

                    if ($currentCount >= self::MAX_OPTIONS_PER_ATTRIBUTE) {
                        $optionsByAttribute[$attrId]['truncated'] = true;
                        $skippedAttributes[$attrId] = true;
                        continue;
                    }
                }

                if (!isset($skippedAttributes[$attrId])) {
                    $optionsByAttribute[$attrId]['options'][] = [
                        'option_id' => $option->getInpostDictionaryOptionId(),
                        'value' => $option->getValue(),
                        'attribute_id' => $attrId
                    ];
                    $optionsByAttribute[$attrId]['count']++;
                }
            }

            return $result->setData([
                'success' => true,
                'options' => $optionsByAttribute,
                'locale' => $locale,
                'message' => sprintf('Loaded options for %d attributes', count($attributeIds))
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching multiple attribute options', [
                'attribute_ids' => $attributeIds ?? null,
                'exception' => $e->getMessage()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching attribute options',
                'options' => []
            ]);
        }
    }
}
