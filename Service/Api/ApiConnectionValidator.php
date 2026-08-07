<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Psr\Log\LoggerInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;

class ApiConnectionValidator
{
    /** Admin scope - configuration falls back to the default scope. */
    private const ADMIN_STORE_ID = 0;

    public function __construct(
        private readonly Config $configHelper,
        private readonly OAuth2Service $oauth2Service,
        private readonly LoggerInterface $logger,
        private readonly CategoryMappingRepositoryInterface $categoryMappingRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder
    ) {
    }

    /**
     * Check if API credentials are configured
     *
     * @return bool
     */
    public function isApiConfigured(): bool
    {
        // This validator is only used from adminhtml controllers and the config observer.
        // Reading with the default (null) store id resolves through StoreManager's current
        // store, which in the admin area is the default store view - not the admin scope.
        // A store view set to "No Organization, Disable Current StoreView From VonHalsky"
        // would therefore disable the whole admin UI of the module. Read the admin scope
        // (store id 0) instead, which falls back to the default configuration scope.
        $clientId = $this->configHelper->getClientId(self::ADMIN_STORE_ID);
        $organizationId = $this->configHelper->getOrganizationId(self::ADMIN_STORE_ID);

        // Check if required configuration exists and is not 'disabled'
        return $clientId !== null && $clientId !== '' && $clientId !== '0'
            && ($organizationId !== null && $organizationId !== '' && $organizationId !== '0')
            && $organizationId !== 'disabled';
    }

    /**
     * Check if API connection is available
     * Validates configuration exists and can obtain valid access token
     *
     * @return bool
     */
    public function canConnectToApi(): bool
    {
        // First check if API is configured
        if (!$this->isApiConfigured()) {
            $this->logger->info('InPost API not configured');
            return false;
        }

        // Check if OAuth connection exists (has tokens)
        if (!$this->oauth2Service->isConnected()) {
            $this->logger->info('InPost API not connected - no valid tokens');
            return false;
        }

        // Try to get valid access token
        try {
            $accessToken = $this->oauth2Service->getValidAccessToken();

            if ($accessToken === null) {
                $this->logger->info('InPost API connection failed - no access token available');
                return false;
            }

            // Successfully obtained token
            return true;

        } catch (\Exception $e) {
            $this->logger->warning('InPost API connection check failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get warning message to display when API is not available
     *
     * @return string
     */
    public function getWarningMessage(): string
    {
        return 'InPost API connection not available. Please check your API configuration.';
    }

    /**
     * Get category mapping status with message
     *
     * Returns status array with:
     * - status: 'api_unavailable', 'awaiting_import', or 'ready'
     * - message: Localized message to display (empty if ready)
     *
     * @return array
     */
    public function getCategoryMappingStatus(): array
    {
        // 1. Check API connection first
        if (!$this->canConnectToApi()) {
            return [
                'status' => 'api_unavailable',
                'message' => $this->getWarningMessage()
            ];
        }

        // 2. Get default language from config
        $language = $this->configHelper->getDefaultLanguage();

        // 3. Check if categories exist for this language
        if ($this->hasCategoriesForLanguage($language)) {
            // Categories exist - system is ready (no message needed)
            return [
                'status' => 'ready',
                'message' => ''
            ];
        }

        // 4. No categories exist - awaiting import
        return [
            'status' => 'awaiting_import',
            'message' => (string)__('Category mappings not yet imported from InPost API.')
        ];
    }

    /**
     * Check if categories exist for the given language
     *
     * @param string $language
     * @return bool
     */
    private function hasCategoriesForLanguage(string $language): bool
    {
        try {
            $searchCriteria = $this->createSearchCriteria($language);
            $result = $this->categoryMappingRepository->getList($searchCriteria);
            
            return $result->getTotalCount() > 0;
            
        } catch (\Exception $e) {
            $this->logger->warning('Error checking categories for language', [
                'language' => $language,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Create search criteria for category language check
     *
     * @param string $language
     * @return \Magento\Framework\Api\SearchCriteriaInterface
     */
    private function createSearchCriteria(string $language): \Magento\Framework\Api\SearchCriteriaInterface
    {
        return $this->searchCriteriaBuilder
            ->addFilter('language', $language)
            ->addFilter('is_active', 1)
            ->setPageSize(1)
            ->create();
    }

}
