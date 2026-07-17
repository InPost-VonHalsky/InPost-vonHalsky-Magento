<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\CategoryMapping;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Category Mapping Options Provider
 */
class Options implements OptionSourceInterface
{
    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(private readonly CollectionFactory $collectionFactory)
    {
    }

    /**
     * Get options
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['entity_id', 'name', 'level'])
                  ->addOrder('level', 'ASC')
                  ->addOrder('name', 'ASC');

        $options = [];
        foreach ($collection as $category) {
            $prefix = str_repeat('-- ', $category->getLevel());
            $options[] = [
                'value' => $category->getEntityId(),
                'label' => $prefix . $category->getName()
            ];
        }

        return $options;
    }
}
