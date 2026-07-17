<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Listing\Column;

use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Psr\Log\LoggerInterface;

/**
 * Column renderer for displaying organization names instead of IDs
 */
class OrganizationName extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param OrganizationService $organizationService
     * @param LoggerInterface $logger
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly OrganizationService $organizationService,
        private readonly LoggerInterface $logger,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * Prepare data source - replace organization IDs with names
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

                $organizationId = $item[$fieldName];

                if (empty($organizationId)) {
                    $item[$fieldName] = '<span style="color: #999;">Not assigned</span>';
                    continue;
                }

                try {
                    // Get organization data from service (uses cache)
                    $organizationData = $this->organizationService->getOrganization($organizationId);

                    if ($organizationData && isset($organizationData['name'])) {
                        // Display name with ID in smaller text
                        $item[$fieldName] = sprintf(
                            '<strong>%s</strong><br/><small style="color: #666;">ID: %s</small>',
                            htmlspecialchars((string) $organizationData['name']),
                            htmlspecialchars((string) $organizationId)
                        );
                    } else {
                        // Fallback to just ID if name not available
                        $item[$fieldName] = sprintf(
                            '<span style="color: #666;">%s</span><br/><small style="color: #999;">(Name not available)</small>',
                            htmlspecialchars((string) $organizationId)
                        );
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Error fetching organization name for grid', [
                        'organization_id' => $organizationId,
                        'error' => $e->getMessage()
                    ]);

                    // Show just the ID on error
                    $item[$fieldName] = htmlspecialchars((string) $organizationId);
                }
            }
        }

        return $dataSource;
    }
}