<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Column renderer for displaying store names instead of IDs
 */
class StoreName extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare data source - replace store IDs with names
     *
     * @param array $dataSource
     * @return array
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (isset($dataSource['data']['items'])) {
            foreach ($dataSource['data']['items'] as &$item) {
                $fieldName = $this->getData('name');

                if (!isset($item[$fieldName])) {
                    $item[$fieldName] = '';
                    continue;
                }

                $storeId = $item[$fieldName];

                if (empty($storeId) && $storeId !== 0 && $storeId !== '0') {
                    $item[$fieldName] = '<span style="color: #999;">Not assigned</span>';
                    continue;
                }

                try {
                    // Get store by ID
                    $store = $this->storeManager->getStore($storeId);

                    if ($store && $store->getId()) {
                        // Display name with ID in smaller text
                        $item[$fieldName] = sprintf(
                            '<strong>%s</strong><br/><small style="color: #666;">ID: %s</small>',
                            htmlspecialchars($store->getName()),
                            htmlspecialchars((string)$storeId)
                        );
                    } else {
                        // Fallback to just ID if store not found
                        $item[$fieldName] = sprintf(
                            '<span style="color: #666;">Store %s</span><br/><small style="color: #999;">(Not found)</small>',
                            htmlspecialchars((string)$storeId)
                        );
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Error fetching store name for grid', [
                        'store_id' => $storeId,
                        'error' => $e->getMessage()
                    ]);

                    // Show just the ID on error
                    $item[$fieldName] = sprintf(
                        'Store %s',
                        htmlspecialchars((string)$storeId)
                    );
                }
            }
        }

        return $dataSource;
    }
}
