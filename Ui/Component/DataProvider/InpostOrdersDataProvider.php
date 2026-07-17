<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\DataProvider;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use Magento\Framework\Api\Search\SearchResultInterface;

class InpostOrdersDataProvider extends DataProvider
{
    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ReportingInterface $reporting
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param RequestInterface $request
     * @param FilterBuilder $filterBuilder
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        ReportingInterface $reporting,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        RequestInterface $request,
        FilterBuilder $filterBuilder,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct(
            $name,
            $primaryFieldName,
            $requestFieldName,
            $reporting,
            $searchCriteriaBuilder,
            $request,
            $filterBuilder,
            $meta,
            $data
        );
    }

    /**
     * Override the searchResultToOutput method to handle DataObject items properly
     *
     * @param SearchResultInterface $searchResult
     * @return array
     */
    protected function searchResultToOutput(SearchResultInterface $searchResult): array
    {
        $arrItems = [
            'items' => [],
            'totalRecords' => $searchResult->getTotalCount()
        ];

        /** @var \Magento\Framework\DataObject $item */
        foreach ($searchResult->getItems() as $item) {
            $itemData = [];
            
            // For DataObject items, use getData() instead of getCustomAttributes()
            if (method_exists($item, 'getData')) {
                $itemData = $item->getData();
            } elseif (method_exists($item, 'getCustomAttributes')) {
                // Fallback to custom attributes if available
                foreach ($item->getCustomAttributes() as $attribute) {
                    $itemData[$attribute->getAttributeCode()] = $attribute->getValue();
                }
            }
            
            $arrItems['items'][] = $itemData;
        }

        return $arrItems;
    }

    /**
     * Get data
     *
     * @return array
     */
    public function getData(): array
    {
        try {
            $data = $this->searchResultToOutput($this->getSearchResult());
        } catch (\Exception $e) {
            // If there's an error getting data, return empty result
            return [
                'totalRecords' => 0,
                'items' => [],
                'errorMessage' => $e->getMessage()
            ];
        }
        
        // Ensure data is array and has items
        if (!is_array($data)) {
            return [
                'totalRecords' => 0,
                'items' => []
            ];
        }
        
        // Ensure items is an array
        if (!isset($data['items']) || !is_array($data['items'])) {
            $data['items'] = [];
            $data['totalRecords'] = 0;
        }
        
        // Format data for display if needed
        if (isset($data['items']) && $data['items'] !== []) {
            foreach ($data['items'] as &$item) {
                // Ensure item is array
                if (!is_array($item)) {
                    continue;
                }
                
                // Format dates
                if (isset($item['created_at'])) {
                    $item['created_at_formatted'] = date('Y-m-d H:i:s', strtotime((string) $item['created_at']));
                }
                
                if (isset($item['updated_at'])) {
                    $item['updated_at_formatted'] = date('Y-m-d H:i:s', strtotime((string) $item['updated_at']));
                }
                
                // Format grand total with currency
                if (isset($item['grand_total']) && isset($item['order_currency_code'])) {
                    $item['grand_total_formatted'] = number_format((float)$item['grand_total'], 2) . ' ' . $item['order_currency_code'];
                }
                
                // Truncate long InPost order IDs for display
                if (isset($item['inpost_order_id']) && strlen((string) $item['inpost_order_id']) > 30) {
                    $item['inpost_order_id_short'] = substr((string) $item['inpost_order_id'], 0, 30) . '...';
                }
            }
        }
        
        return $data;
    }

    /**
     * Get search result
     *
     * @return SearchResultInterface
     */
    public function getSearchResult(): SearchResultInterface
    {
        $searchCriteria = $this->getSearchCriteria();
        $result = $this->reporting->search($searchCriteria);

        return $result;
    }
}
