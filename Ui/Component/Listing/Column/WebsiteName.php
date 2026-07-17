<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Column renderer for displaying website names instead of IDs
 */
class WebsiteName extends Column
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
     * Prepare data source - replace website IDs with names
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

                $websiteId = $item[$fieldName];

                if (empty($websiteId)) {
                    $item[$fieldName] = '<span style="color: #999;">Not assigned</span>';
                    continue;
                }

                try {
                    // Get website by ID
                    $website = $this->storeManager->getWebsite($websiteId);

                    if ($website && $website->getId()) {
                        // Display name with ID in smaller text
                        $item[$fieldName] = sprintf(
                            '<strong>%s</strong><br/><small style="color: #666;">ID: %s</small>',
                            htmlspecialchars($website->getName()),
                            htmlspecialchars((string)$websiteId)
                        );
                    } else {
                        // Fallback to just ID if website not found
                        $item[$fieldName] = sprintf(
                            '<span style="color: #666;">Website %s</span><br/><small style="color: #999;">(Not found)</small>',
                            htmlspecialchars((string)$websiteId)
                        );
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Error fetching website name for grid', [
                        'website_id' => $websiteId,
                        'error' => $e->getMessage()
                    ]);

                    // Show just the ID on error
                    $item[$fieldName] = sprintf(
                        'Website %s',
                        htmlspecialchars((string)$websiteId)
                    );
                }
            }
        }

        return $dataSource;
    }
}
