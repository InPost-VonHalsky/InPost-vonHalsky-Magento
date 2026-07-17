<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Column component for displaying truncated InPost Order ID with tooltip
 */
class InpostOrderId extends Column
{
    /**
     * Constructor
     *
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare Data Source
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (isset($dataSource['data']['items'])) {
            $fieldName = $this->getData('name');

            foreach ($dataSource['data']['items'] as &$item) {
                if (isset($item[$fieldName]) && !empty($item[$fieldName])) {
                    $fullId = (string) $item[$fieldName];

                    // Create truncated version (first 8 characters + "...")
                    $truncatedId = $this->truncateId($fullId);

                    // Store both values for template usage
                    $item[$fieldName . '_full'] = $fullId;
                    $item[$fieldName . '_truncated'] = $truncatedId;

                    // Keep original value for filtering/sorting but template will use truncated
                    // Don't override the original value to maintain grid functionality
                }
            }
        }

        return $dataSource;
    }

    /**
     * Truncate ID to display format
     *
     * @param string $id
     * @return string
     */
    private function truncateId(string $id): string
    {
        if (strlen($id) <= 12) {
            return $id;
        }
        
        return substr($id, 0, 8) . '...';
    }
}
