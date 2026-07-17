<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Options;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary\CollectionFactory as DictionaryCollectionFactory;

class DictionaryOptions implements OptionSourceInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly DictionaryCollectionFactory $dictionaryCollectionFactory
    ) {
    }

    /**
     * Get dictionary options filtered by attribute ID and language
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        $attributeId = (int)($this->request->getParam('inpost_attribute_id') ?? 0);
        $lang = $this->request->getParam('lang');

        if ($attributeId === 0) {
            return [];
        }

        $collection = $this->dictionaryCollectionFactory->create();
        $collection->addFieldToFilter('attribute_entity_id', $attributeId);

        if (!empty($lang)) {
            $collection->addFieldToFilter('lang', $lang);
        }

        $collection->addFieldToFilter('active', 1);
        $collection->setOrder('value', 'ASC');

        $options = [];
        foreach ($collection as $item) {
            $options[] = [
                'value' => $item->getData('inpost_dictionary_option_id'),
                'label' => $item->getData('value')
            ];
        }

        return $options;
    }
}
