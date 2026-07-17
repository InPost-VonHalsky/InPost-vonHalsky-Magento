<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Ui\DataProvider\AbstractDataProvider;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory;
use Magento\Framework\App\RequestInterface;

class AttributeMappingFormDataProvider extends AbstractDataProvider
{
    private array $loadedData = [];

    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        private readonly CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();
        $this->collection->joinAttributeData();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    public function getData(): array
    {
        if ($this->loadedData !== []) {
            return $this->loadedData;
        }

        // Filter collection by the requested ID to load only the specific entity
        $id = $this->request->getParam($this->requestFieldName);
        if ($id) {
            $this->collection->addFieldToFilter($this->primaryFieldName, $id);
        }

        $items = $this->collection->getItems();
        foreach ($items as $categoryAttribute) {
            $data = $categoryAttribute->getData();

            // Flatten the joined attribute data for form display
            $formData = [
                'entity_id' => $data['entity_id'],
                'category_mapping_id' => $data['category_mapping_id'] ?? null,
                'inpost_attribute_id' => $data['inpost_attribute_id'] ?? null,
                'attribute_entity_id' => $data['attribute_entity_id'] ?? null,
                'magento_attribute_code' => $data['magento_attribute_code'] ?? null,

                // Attribute details from joined table (using new column names after Collection fix)
                'name' => $data['name'] ?? null,
                'type' => $data['type'] ?? null,
                'lang' => $data['lang'] ?? null,
                'expected_value' => $data['expected_value'] ?? null,
                'description' => $data['description'] ?? null,
                'required' => $data['required'] ?? null,
            ];

            $this->loadedData[$categoryAttribute->getId()] = $formData;
        }

        return $this->loadedData;
    }
}