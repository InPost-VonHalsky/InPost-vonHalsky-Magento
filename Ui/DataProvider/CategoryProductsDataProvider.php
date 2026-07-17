<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\DataProvider;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;
use Magento\Store\Model\StoreManagerInterface;

/**
 * CategoryProducts data provider for listing products in mapped categories
 */
class CategoryProductsDataProvider extends AbstractDataProvider
{
    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ProductCollectionFactory $productCollectionFactory
     * @param RequestInterface $request
     * @param StoreManagerInterface $storeManager
     * @param array $meta
     * @param array $data
     * @param array $addFieldStrategies
     * @param array $addFilterStrategies
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager,
        array $meta = [],
        array $data = [],
        private readonly array $addFieldStrategies = [],
        private readonly array $addFilterStrategies = []
    ) {
        $this->collection = $productCollectionFactory->create();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);

        // Apply field strategies to collection
        foreach ($addFieldStrategies as $strategy) {
            $strategy->addField($this->collection, 'qty');
        }
    }

    /**
     * Add filter to collection
     *
     * @param \Magento\Framework\Api\Filter $filter
     * @return void
     */
    public function addFilter(\Magento\Framework\Api\Filter $filter): void
    {
        // Check if we have a custom filter strategy for this field
        if (isset($this->addFilterStrategies[$filter->getField()])) {
            $this->addFilterStrategies[$filter->getField()]->addFilter(
                $this->getCollection(),
                $filter->getField(),
                [$filter->getConditionType() => $filter->getValue()]
            );
        } else {
            // Use default behavior for other fields
            parent::addFilter($filter);
        }
    }

    /**
     * Get data
     *
     * @return array
     */
    public function getData(): array
    {
        // Get categoryMappingId from request params
        $categoryMappingId = (int)$this->request->getParam('id');

        if ($categoryMappingId !== 0) {
            // Get product IDs from database
            $connection = $this->collection->getConnection();
            $productIds = $connection->fetchCol(
                $connection->select()
                    ->from(['ccp' => $this->collection->getTable('catalog_category_product')], ['product_id'])
                    ->join(
                        ['icl' => $this->collection->getTable('inpost_category_link')],
                        'ccp.category_id = icl.magento_category_id',
                        []
                    )
                    ->where('icl.mapping_id = ?', $categoryMappingId)
                    ->group('ccp.product_id')
            );

            if (!empty($productIds)) {
                // Set store for proper attribute value retrieval
                $this->collection->setStore($this->storeManager->getStore());

                // Set up collection with all required configuration BEFORE loading
                $this->collection->addFieldToFilter('entity_id', ['in' => $productIds]);

                $this->collection->addAttributeToSelect([
                    'name',
                    'sku',
                    'price',
                    'status',
                    'thumbnail',
                    'small_image'
                ]);

                // Add website information
                $this->collection->joinField(
                    'websites',
                    'catalog_product_website',
                    'website_id',
                    'product_id=entity_id',
                    null,
                    'left'
                );

                // Prevent duplicate rows for products assigned to multiple websites (multi-website setup)
                // Without GROUP BY, each website assignment creates a separate row → "Item with the same ID already exists"
                $this->collection->getSelect()->group('e.entity_id');
            } else {
                // No products found, return empty collection
                $this->collection->addFieldToFilter('entity_id', -1);
            }
        } else {
            // If no category mapping ID, return empty collection
            $this->collection->addFieldToFilter('entity_id', -1);
        }

        // Get data from collection
        $items = [];
        foreach ($this->collection->getItems() as $item) {
            $items[] = $item->getData();
        }

        return [
            'totalRecords' => $this->collection->getSize(),
            'items' => $items
        ];
    }
}
