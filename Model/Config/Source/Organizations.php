<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\Config\Source;

use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\App\RequestInterface;
use Psr\Log\LoggerInterface;

class Organizations implements OptionSourceInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly OrganizationService $organizationService,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * Return array of organization options for select field
     *
     * @return array
     */
    public function toOptionArray(): array
    {
        try {
            // Use OrganizationService directly - it handles caching internally
            $organizations = $this->organizationService->getActiveOrganizations();
            
            return $this->formatOptions($organizations);
            
        } catch (\Exception $e) {
            $this->logger->error('Error fetching organizations for dropdown', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                [
                    'value' => '',
                    'label' => __('Error loading organizations')
                ]
            ];
        }
    }

    /**
     * Format organizations data into dropdown options
     *
     * @param array $organizations
     * @return array
     */
    private function formatOptions(array $organizations): array
    {
        $options = [];

        // Add empty option
        $options[] = [
            'value' => '',
            'label' => __('-- Please select organization --')
        ];

        // If no organizations found
        if ($organizations === []) {
            return [
                [
                    'value' => '',
                    'label' => __('Connect to InPost first')
                ]
            ];
        }

        // Only show "disabled" option when configuring a specific store view, not in default scope
        // This option doesn't make sense at default level since it's for disabling specific store views
        $storeId = $this->request->getParam('store');
        if ($storeId) {
            $options[] = [
                'value' => 'disabled',
                'label' => __('No Organization, Disable Current StoreView From VonHalsky')
            ];
        }

        // Build options from organization data
        foreach ($organizations as $organization) {
            $options[] = [
                'value' => $organization['organization_id'],
                'label' => $this->formatOrganizationLabel($organization)
            ];
        }

        $this->logger->info('Successfully loaded organizations for dropdown', [
            'count' => count($options) - 1, // Exclude empty option
            'scope' => $storeId ? 'store' : 'default'
        ]);

        return $options;
    }

    /**
     * Format organization label for display
     *
     * @param array $organization
     * @return string
     */
    private function formatOrganizationLabel(array $organization): string
    {
        $name = $organization['name'] ?? '';
        $id = $organization['organization_id'] ?? '';
        $type = $organization['type'] ?? '';
        
        if ($name && $id) {
            if ($type) {
                return sprintf('%s (%s) - %s', $name, $type, $id);
            } else {
                return sprintf('%s - %s', $name, $id);
            }
        } elseif ($name) {
            return $name;
        } elseif ($id) {
            return $id;
        } else {
            return (string)__('Unknown Organization');
        }
    }
}
