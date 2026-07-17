<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Ui\DataProvider\AbstractDataProvider;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;

class CategoryMappingDataProvider extends AbstractDataProvider
{
    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        private readonly CollectionFactory $collectionFactory,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $this->collectionFactory->create();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }
}
