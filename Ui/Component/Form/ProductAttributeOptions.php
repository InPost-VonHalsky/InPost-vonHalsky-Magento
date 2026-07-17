<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Form;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Eav\Api\Data\AttributeInterface;

class ProductAttributeOptions implements OptionSourceInterface
{
    private array $options = [];

    public function __construct(
        private readonly CollectionFactory $attributeCollectionFactory
    ) {
    }

    public function toOptionArray(): array
    {
        if ($this->options === []) {
            $this->options = [
                [
                    'value' => '',
                    'label' => __('-- Please Select --')
                ]
            ];

            $attributeCollection = $this->attributeCollectionFactory->create();
            $attributeCollection->addVisibleFilter();
            $attributeCollection->setOrder('frontend_label', 'ASC');

            /** @var AttributeInterface $attribute */
            foreach ($attributeCollection as $attribute) {
                $label = $attribute->getFrontendLabel() ?: $attribute->getAttributeCode();
                $this->options[] = [
                    'value' => $attribute->getAttributeCode(),
                    'label' => $label . ' (' . $attribute->getAttributeCode() . ')'
                ];
            }
        }

        return $this->options;
    }
}
