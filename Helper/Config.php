<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\UrlInterface;

class Config extends AbstractHelper
{
    private const XML_PATH_ORGANIZATION_ID = 'inpost_vonhalsky/api_settings/organization_id';
    private const XML_PATH_CLIENT_ID = 'inpost_vonhalsky/api_settings/client_id';
    private const XML_PATH_CLIENT_SECRET = 'inpost_vonhalsky/api_settings/client_secret';
    private const XML_PATH_REDIRECT_URL = 'inpost_vonhalsky/api_settings/redirect_url';
    private const XML_PATH_API_URL = 'inpost_vonhalsky/api_settings/api_url';
    private const XML_PATH_AUTHORIZATION_SERVICE_URL = 'inpost_vonhalsky/api_settings/authorization_service_url';
    private const XML_PATH_USER_ORGANIZATIONS_ENDPOINT = 'inpost_vonhalsky/api_settings/user_organizations_endpoint';
    private const XML_PATH_ADMIN_ACCOUNT = 'inpost_vonhalsky/api_settings/admin_account';
    private const XML_PATH_DEFAULT_REGION_CODE = 'inpost_vonhalsky/delivery_mapping/default_region_code';
    private const XML_PATH_TEST_MODE = 'inpost_vonhalsky/general/test_mode';
    private const XML_PATH_OFFER_RETURN_POLICY = 'inpost_offer_defaults/policies_shipping/default_return_policy';
    private const XML_PATH_OFFER_COMPLAINT_POLICY = 'inpost_offer_defaults/policies_shipping/default_complaint_policy';
    private const XML_PATH_OFFER_SHIPPING_TIME = 'inpost_offer_defaults/policies_shipping/default_shipping_time';

    // Productization (GOKINT-787)
    private const XML_PATH_PRODUCTIZATION_ENABLED = 'inpost_offer_defaults/product_information/productization_enabled';
    private const XML_PATH_HINT_ATTRIBUTE_NAME_FALLBACK_ENABLED = 'inpost_offer_defaults/product_information/hint_attribute_name_fallback_enabled';

    // Attribute mapping configuration paths
    private const XML_PATH_ATTRIBUTE_MAPPING_NAME = 'inpost_offer_defaults/product_information/attribute_mapping_name';
    private const XML_PATH_ATTRIBUTE_MAPPING_BRAND = 'inpost_offer_defaults/product_information/attribute_mapping_brand';
    private const XML_PATH_ATTRIBUTE_MAPPING_DESCRIPTION = 'inpost_offer_defaults/product_information/attribute_mapping_description';
    private const XML_PATH_ATTRIBUTE_MAPPING_MODEL = 'inpost_offer_defaults/product_information/attribute_mapping_model';
    private const XML_PATH_ATTRIBUTE_MAPPING_SKU = 'inpost_offer_defaults/product_information/attribute_mapping_sku';
    private const XML_PATH_ATTRIBUTE_MAPPING_EAN = 'inpost_offer_defaults/product_information/attribute_mapping_ean';
    private const XML_PATH_ATTRIBUTE_MAPPING_WIDTH = 'inpost_offer_defaults/product_information/attribute_mapping_width';
    private const XML_PATH_ATTRIBUTE_MAPPING_HEIGHT = 'inpost_offer_defaults/product_information/attribute_mapping_height';
    private const XML_PATH_ATTRIBUTE_MAPPING_LENGTH = 'inpost_offer_defaults/product_information/attribute_mapping_length';
    private const XML_PATH_ATTRIBUTE_MAPPING_WEIGHT = 'inpost_offer_defaults/product_information/attribute_mapping_weight';
    private const XML_PATH_ATTRIBUTE_MAPPING_SUPER_MODEL = 'inpost_offer_defaults/product_information/attribute_mapping_super_model';
    private const XML_PATH_ATTRIBUTE_MAPPING_MANUFACTURER_PRODUCT_NUMBER = 'inpost_offer_defaults/product_information/attribute_mapping_manufacturer_product_number';

    // GPSR and Manufacturer defaults configuration paths
    private const XML_PATH_DEFAULT_MANUFACTURER_NAME = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_name';
    private const XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_STREET = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_address_street';
    private const XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_BUILDING_NUMBER = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_address_building_number';
    private const XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_POSTAL_CODE = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_address_postal_code';
    private const XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_CITY = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_address_city';
    private const XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_COUNTRY_CODE = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_address_country_code';
    private const XML_PATH_DEFAULT_MANUFACTURER_EMAIL = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_email';
    private const XML_PATH_DEFAULT_MANUFACTURER_PHONE = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_phone';
    private const XML_PATH_DEFAULT_MANUFACTURER_WEBSITE = 'inpost_offer_defaults/gpsr_manufacturer/default_manufacturer_website';
    private const XML_PATH_DEFAULT_GPSR_BATCH_NUMBER = 'inpost_offer_defaults/gpsr_manufacturer/default_gpsr_batch_number';
    private const XML_PATH_DEFAULT_GPSR_CE_MARKING = 'inpost_offer_defaults/gpsr_manufacturer/default_gpsr_ce_marking';
    private const XML_PATH_DEFAULT_GPSR_SAFETY_INFORMATION = 'inpost_offer_defaults/gpsr_manufacturer/default_gpsr_safety_information';
    private const XML_PATH_DEFAULT_GPSR_DOES_NOT_REQUIRE_INFO = 'inpost_offer_defaults/gpsr_manufacturer/default_gpsr_does_not_require_info';

    // Cron settings paths
    private const XML_PATH_CRON_SYNC_CATEGORIES = 'inpost_vonhalsky/cron_settings/sync_categories_schedule';
    private const XML_PATH_CRON_SYNC_EVENTS = 'inpost_vonhalsky/cron_settings/sync_events_schedule';
private const XML_PATH_CRON_SYNC_ORDERS = 'inpost_vonhalsky/cron_settings/sync_orders_schedule';
    private const XML_PATH_CRON_SYNC_UPDATED_OFFERS = 'inpost_vonhalsky/cron_settings/sync_updated_offers_schedule';
    private const XML_PATH_CRON_SYNC_PENDING_COMMANDS = 'inpost_vonhalsky/cron_settings/sync_pending_commands_schedule';

    // Cron enable/disable configuration paths
    private const XML_PATH_CRON_SYNC_CATEGORIES_ENABLED = 'inpost_vonhalsky/cron_settings/sync_categories_enabled';
    private const XML_PATH_CRON_SYNC_EVENTS_ENABLED = 'inpost_vonhalsky/cron_settings/sync_events_enabled';
private const XML_PATH_CRON_SYNC_ORDERS_ENABLED = 'inpost_vonhalsky/cron_settings/sync_orders_enabled';
    private const XML_PATH_CRON_SYNC_UPDATED_OFFERS_ENABLED = 'inpost_vonhalsky/cron_settings/sync_updated_offers_enabled';
    private const XML_PATH_CRON_SYNC_PENDING_COMMANDS_ENABLED = 'inpost_vonhalsky/cron_settings/sync_pending_commands_enabled';

    // Cron limit configuration paths
    private const XML_PATH_CRON_SYNC_ORDERS_LIMIT = 'inpost_vonhalsky/cron_settings/sync_orders_limit';
    private const XML_PATH_CRON_SYNC_PENDING_COMMANDS_LIMIT = 'inpost_vonhalsky/cron_settings/sync_pending_commands_limit';
    private const XML_PATH_CRON_CREATE_COMMAND_MAX_RETRIES = 'inpost_vonhalsky/cron_settings/create_command_max_retries';

    // Debug settings paths
    private const XML_PATH_EXTENDED_LOGS = 'inpost_vonhalsky/debug_settings/extended_logs';

    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        private readonly EncryptorInterface $encryptor
    ) {
        parent::__construct($context);
    }

    /**
     * Get Organization ID for store scope
     * Returns 'disabled' if the store has explicitly disabled VonHalsky
     *
     * @param int|null $storeId
     * @return string|null Returns organization ID, 'disabled' for disabled stores, or null if not configured
     */
    public function getOrganizationId(?int $storeId = null): ?string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_ORGANIZATION_ID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        // Return the value as-is, including 'disabled' if explicitly set
        return $value;
    }

    /**
     * Region code used for imported order addresses when InPost does not supply one.
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultRegionCode(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_REGION_CODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if VonHalsky is enabled for the store
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isInPostEnabled(?int $storeId = null): bool
    {
        $orgId = $this->getOrganizationId($storeId);
        return $orgId !== null && $orgId !== '' && $orgId !== '0' && $orgId !== 'disabled';
    }

    /**
     * Get Client ID
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getClientId(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CLIENT_ID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Client Secret
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getClientSecret(?int $storeId = null): ?string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_CLIENT_SECRET,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($value === null) {
            return null;
        }

        // Check if the value looks like it's encrypted (Magento encrypted values start with "0:")
        // If it's encrypted, decrypt it. Otherwise, return as-is (for backward compatibility)
        if (str_starts_with((string) $value, '0:')) {
            return $this->encryptor->decrypt($value);
        }

        return $value;
    }

    /**
     * Get Base URL from Magento store configuration
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getBaseUrl(?int $storeId = null): ?string
    {
        try {
            $store = $this->storeManager->getStore($storeId);
            return $store->getBaseUrl(UrlInterface::URL_TYPE_WEB);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Get API URL
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getApiUrl(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_API_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Authorization Service URL
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getAuthorizationServiceUrl(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_AUTHORIZATION_SERVICE_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get User Organizations Endpoint
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getUserOrganizationsEndpoint(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_USER_ORGANIZATIONS_ENDPOINT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get Admin Account
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getAdminAccount(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ADMIN_ACCOUNT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if test mode is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isTestModeEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_TEST_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if extended logging is enabled
     */
    public function isExtendedLogsEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_EXTENDED_LOGS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get default post sale return policy
     */
    public function getDefaultReturnPolicy(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_OFFER_RETURN_POLICY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    

    /**
     * Get default post sale complaint policy
     */
    public function getDefaultComplaintPolicy(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_OFFER_COMPLAINT_POLICY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }



    /**
     * Get default shipping time in days
     *
     * @param int|null $storeId
     * @return int
     */
    public function getDefaultShippingTime(?int $storeId = null): int
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_OFFER_SHIPPING_TIME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (int)$val : 2;
    }

    /**
     * Get default language for API calls
     *
     * @param int|null $storeId
     * @return string
     */
    public function getDefaultLanguage(?int $storeId = null): string
    {
        return 'pl';
    }

    /**
     * Get all API configuration as array
     *
     * @param int|null $storeId
     * @return array
     */
    public function getApiConfig(?int $storeId = null): array
    {
        return [
            'organization_id' => $this->getOrganizationId($storeId),
            'client_id' => $this->getClientId($storeId),
            'client_secret' => $this->getClientSecret($storeId),
            'base_url' => $this->getBaseUrl($storeId),
            'api_url' => $this->getApiUrl($storeId),
            'authorization_service_url' => $this->getAuthorizationServiceUrl($storeId),
            'user_organizations_endpoint' => $this->getUserOrganizationsEndpoint($storeId),
            'admin_account' => $this->getAdminAccount($storeId),
            'test_mode' => $this->isTestModeEnabled($storeId)
        ];
    }

    /**
     * Get cron schedule for sync categories
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSyncCategoriesSchedule(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_CATEGORIES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '0 2 * * *';
    }

    /**
     * Get cron schedule for sync events
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSyncEventsSchedule(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_EVENTS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '*/15 * * * *';
    }

/**
     * Get cron schedule for sync orders
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSyncOrdersSchedule(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_ORDERS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '*/30 * * * *';
    }

    /**
     * Get cron schedule for sync updated offers
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSyncUpdatedOffersSchedule(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_UPDATED_OFFERS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '*/5 * * * *';
    }

    /**
     * Get cron schedule for sync pending commands
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSyncPendingCommandsSchedule(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_PENDING_COMMANDS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '*/3 * * * *';
    }

    /**
     * Get all cron schedules as array
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllCronSchedules(?int $storeId = null): array
    {
        return [
            'sync_categories' => $this->getSyncCategoriesSchedule($storeId),
            'sync_events' => $this->getSyncEventsSchedule($storeId),
            'sync_offers' => $this->getSyncOffersSchedule($storeId),
            'sync_orders' => $this->getSyncOrdersSchedule($storeId),
            'sync_updated_offers' => $this->getSyncUpdatedOffersSchedule($storeId)
        ];
    }

    // ===============================
    // Cron Enable/Disable Methods
    // ===============================

    /**
     * Check if sync categories cron is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSyncCategoriesEnabled(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_CATEGORIES_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if sync events cron is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSyncEventsEnabled(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_EVENTS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

/**
     * Check if sync orders cron is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSyncOrdersEnabled(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_ORDERS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if sync updated offers cron is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSyncUpdatedOffersEnabled(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_UPDATED_OFFERS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if sync pending commands cron is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isSyncPendingCommandsEnabled(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_PENDING_COMMANDS_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    // ===============================
    // Cron Limit Methods
    // ===============================

    /**
     * Get sync orders limit
     *
     * @param int|null $storeId
     * @return int
     */
    public function getSyncOrdersLimit(?int $storeId = null): int
    {
        $configured = (int)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_ORDERS_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($configured <= 0) {
            $configured = 30; // default
        }
        return min(30, $configured);
    }

    /**
     * Get sync pending commands limit (max commands polled per cron run)
     *
     * @param int|null $storeId
     * @return int
     */
    public function getSyncPendingCommandsLimit(?int $storeId = null): int
    {
        $configured = (int)$this->scopeConfig->getValue(
            self::XML_PATH_CRON_SYNC_PENDING_COMMANDS_LIMIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $configured > 0 ? $configured : 50;
    }

    /**
     * Get maximum number of automatic create re-attempts after a command FAILURE
     *
     * @param int|null $storeId
     * @return int
     */
    public function getCreateCommandMaxRetries(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_CRON_CREATE_COMMAND_MAX_RETRIES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $value !== null && $value !== '' ? max(0, (int)$value) : 3;
    }

    // ===============================
    // Helper Methods
    // ===============================

    /**
     * Get all cron enabled statuses
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllCronEnabledStatuses(?int $storeId = null): array
    {
        return [
            'sync_categories' => $this->isSyncCategoriesEnabled($storeId),
            'sync_events' => $this->isSyncEventsEnabled($storeId),
            'sync_offers' => $this->isSyncOffersEnabled($storeId),
            'sync_orders' => $this->isSyncOrdersEnabled($storeId),
            'sync_updated_offers' => $this->isSyncUpdatedOffersEnabled($storeId)
        ];
    }

    /**
     * Get all cron limits
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllCronLimits(?int $storeId = null): array
    {
        return [
            'sync_events' => $this->getSyncEventsLimit($storeId),
            'sync_orders' => $this->getSyncOrdersLimit($storeId)
        ];
    }

    /**
     * Get complete cron configuration
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllCronConfiguration(?int $storeId = null): array
    {
        $config = [];
        $jobs = ['sync_categories', 'sync_events', 'sync_offers', 'sync_orders', 'sync_updated_offers'];

        foreach ($jobs as $job) {
            $methodEnabled = 'is' . str_replace('_', '', ucwords($job, '_')) . 'Enabled';
            $methodSchedule = 'get' . str_replace('_', '', ucwords($job, '_')) . 'Schedule';
            $methodLimit = 'get' . str_replace('_', '', ucwords($job, '_')) . 'Limit';

            $config[$job] = [
                'enabled' => $this->$methodEnabled($storeId),
                'schedule' => $this->$methodSchedule($storeId)
            ];

            // Only include limit if the method exists
            if (method_exists($this, $methodLimit)) {
                $config[$job]['limit'] = $this->$methodLimit($storeId);
            }
        }

        return $config;
    }

    // ===============================
    // Attribute Mapping Methods
    // ===============================

    /**
     * Get mapped attribute code for product name
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getAttributeMappingName(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: null;
    }

    /**
     * Get mapped attribute code for product brand
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingBrand(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_BRAND,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: 'manufacturer';
    }

    /**
     * Get mapped attribute code for product description
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getAttributeMappingDescription(?int $storeId = null): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_DESCRIPTION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: null;
    }

    /**
     * Get mapped attribute code for product model
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingModel(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_MODEL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for product SKU
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingSku(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_SKU,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: 'sku';
    }

    /**
     * Whether automatic productization (prefill from InPost /hints) is enabled.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isProductizationEnabled(?int $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_PATH_PRODUCTIZATION_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Whether unmatched hint category attributes may fall back to name-based matching.
     *
     * When false, only exact attribute-ID matches from /hints are applied; attributes
     * returned under a different/older catalog UUID are skipped. See OfferAttributeService.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isHintAttributeNameFallbackEnabled(?int $storeId = null): bool
    {
        return (bool) $this->scopeConfig->getValue(
            self::XML_PATH_HINT_ATTRIBUTE_NAME_FALLBACK_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get mapped attribute code for product EAN with smart fallback
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingEan(?int $storeId = null): string
    {
        $mappedAttribute = $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_EAN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        // If no mapping configured, fallback to SKU
        return $mappedAttribute ?: 'sku';
    }

    /**
     * Get mapped attribute code for product width
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingWidth(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_WIDTH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for product height
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingHeight(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_HEIGHT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for product length
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingLength(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_LENGTH,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for product weight
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingWeight(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_WEIGHT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for product super model
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingSuperModel(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_SUPER_MODEL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get mapped attribute code for manufacturer product number
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAttributeMappingManufacturerProductNumber(?int $storeId = null): string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_ATTRIBUTE_MAPPING_MANUFACTURER_PRODUCT_NUMBER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: '';
    }

    /**
     * Get all attribute mappings as array
     *
     * @param int|null $storeId
     * @return array
     */
    public function getAllAttributeMappings(?int $storeId = null): array
    {
        return [
            'name' => $this->getAttributeMappingName($storeId),
            'brand' => $this->getAttributeMappingBrand($storeId),
            'description' => $this->getAttributeMappingDescription($storeId),
            'model' => $this->getAttributeMappingModel($storeId),
            'sku' => $this->getAttributeMappingSku($storeId),
            'ean' => $this->getAttributeMappingEan($storeId)
        ];
    }

    // ===============================
    // GPSR and Manufacturer Defaults Methods
    // ===============================

    /**
     * Get default manufacturer name
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerName(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer address street
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerAddressStreet(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_STREET,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer address building number
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerAddressBuildingNumber(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_BUILDING_NUMBER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer address postal code
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerAddressPostalCode(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_POSTAL_CODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer address city
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerAddressCity(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_CITY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer address country code
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerAddressCountryCode(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_ADDRESS_COUNTRY_CODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer email
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerEmail(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer phone
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerPhone(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_PHONE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default manufacturer website
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultManufacturerWebsite(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_MANUFACTURER_WEBSITE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default GPSR batch number
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultGpsrBatchNumber(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_GPSR_BATCH_NUMBER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default GPSR CE marking
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getDefaultGpsrCeMarking(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_GPSR_CE_MARKING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get default GPSR safety information
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getDefaultGpsrSafetyInformation(?int $storeId = null): ?string
    {
        $val = $this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_GPSR_SAFETY_INFORMATION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $val !== null ? (string)$val : null;
    }

    /**
     * Get default GPSR does not require info
     *
     * @param int|null $storeId
     * @return bool
     */
    public function getDefaultGpsrDoesNotRequireInfo(?int $storeId = null): bool
    {
        return (bool)$this->scopeConfig->getValue(
            self::XML_PATH_DEFAULT_GPSR_DOES_NOT_REQUIRE_INFO,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }
}