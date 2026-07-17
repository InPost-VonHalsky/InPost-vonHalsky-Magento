<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api\Organization;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Api\ApiErrorHandler;
use Inpost\VonHalsky\Service\Api\ApiServiceAbstract;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

/**
 * Service for managing organization data with three-tier caching
 */
class OrganizationService extends ApiServiceAbstract
{
    private const CACHE_KEY_PREFIX = 'inpost_organization_';
    private const CACHE_LIFETIME_DEFAULT = 86400; // 24 hours
    private const CACHE_LIFETIME_ADMIN = 7200; // 2 hours for admin interfaces
    public const CACHE_TAG_LIST = 'inpost_organizations';

    public function __construct(
        LoggerInterface $logger,
        OAuth2Service $oauth2Service,
        Config $configHelper,
        ApiErrorHandler $errorHandler,
        private readonly Json $json,
        private readonly CacheInterface $cache,
        private readonly ResourceConnection $resourceConnection
    ) {
        parent::__construct($logger, $oauth2Service, $configHelper, $errorHandler);
    }

    /**
     * Get appropriate cache lifetime based on context
     *
     * @param bool $isAdminContext Whether this is called from admin interface
     * @return int Cache lifetime in seconds
     */
    private function getCacheLifetime(bool $isAdminContext = false): int
    {
        return $isAdminContext ? self::CACHE_LIFETIME_ADMIN : self::CACHE_LIFETIME_DEFAULT;
    }

    /**
     * Get organization by ID with three-tier caching
     *
     * @param string $organizationId
     * @param bool $isAdminContext Whether this is called from admin interface
     * @return array|null
     */
    public function getOrganization(string $organizationId, bool $isAdminContext = false): ?array
    {
        // Tier 1: Check Magento cache
        $cacheKey = self::CACHE_KEY_PREFIX . $organizationId;
        $cached = $this->cache->load($cacheKey);

        if ($cached) {
            $data = $this->json->unserialize($cached);
            return $data;
        }

        // Tier 2: Check database cache
        $dbData = $this->getFromDatabase($organizationId);
        if ($dbData) {
            // Refresh Magento cache with appropriate lifetime
            $cacheLifetime = $this->getCacheLifetime($isAdminContext);
            $this->cache->save(
                $this->json->serialize($dbData),
                $cacheKey,
                ['inpost_organization'],
                $cacheLifetime
            );
            return $dbData;
        }

        // Tier 3: Try to sync all organizations from API
        // This will populate the database with all organizations
        $this->logger->debug('Organization not in cache or DB, syncing all organizations', [
            'organization_id' => $organizationId
        ]);
        
        $synced = $this->syncAllOrganizations();
        
        if ($synced > 0) {
            // Try to get from database again after sync
            $dbData = $this->getFromDatabase($organizationId);
            if ($dbData) {
                // Save to Magento cache with appropriate lifetime
                $cacheLifetime = $this->getCacheLifetime($isAdminContext);
                $this->cache->save(
                    $this->json->serialize($dbData),
                    $cacheKey,
                    ['inpost_organization'],
                    $cacheLifetime
                );
                
                $this->logger->info('Organization found after sync', ['id' => $organizationId]);
                return $dbData;
            }
        }

        $this->logger->warning('Organization not found after sync attempt', [
            'organization_id' => $organizationId,
            'synced_count' => $synced
        ]);

        return null;
    }

    /**
     * Get all organizations for configured organization IDs
     *
     * @param array $organizationIds
     * @return array
     */
    public function getOrganizations(array $organizationIds): array
    {
        $organizations = [];

        foreach ($organizationIds as $organizationId) {
            $org = $this->getOrganization($organizationId);
            if ($org) {
                $organizations[] = $org;
            }
        }

        return $organizations;
    }

    /**
     * Get all active organizations from database
     * Triggers sync if no organizations found
     *
     * @return array Array of normalized organization data
     */
    public function getActiveOrganizations(): array
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($this->resourceConnection->getTableName('inpost_organization'))
                ->where('is_active = ?', 1)
                ->order('name ASC');

            $rows = $connection->fetchAll($select);

            // If no organizations in database, try to sync from API
            if (empty($rows)) {
                $this->logger->info('No organizations in database, attempting sync from API');
                
                $synced = $this->syncAllOrganizations();
                
                if ($synced > 0) {
                    // Fetch again after sync
                    $rows = $connection->fetchAll($select);
                }
            }

            // Normalize organization data
            $organizations = [];
            foreach ($rows as $row) {
                $organizations[] = [
                    'organization_id' => $row['organization_id'],
                    'name' => $row['name'],
                    'type' => $row['type'] ?? null,
                    'status' => $row['is_active'] ? 'active' : 'inactive'
                ];
            }

            $this->logger->debug('Retrieved active organizations', [
                'count' => count($organizations)
            ]);

            return $organizations;

        } catch (\Exception $e) {
            $this->logger->error('Error fetching active organizations from database', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Refresh organization data from API
     *
     * @param string $organizationId
     * @return array|null
     */
    public function refreshOrganization(string $organizationId): ?array
    {
        // Clear caches for this organization and related caches
        $this->clearCache($organizationId, true);

        // Fetch fresh data from API
        $apiData = $this->fetchFromApi($organizationId);

        if ($apiData) {
            // Update database
            $this->saveToDatabase($apiData);

            // Update Magento cache with default lifetime
            $cacheKey = self::CACHE_KEY_PREFIX . $organizationId;
            $this->cache->save(
                $this->json->serialize($apiData),
                $cacheKey,
                ['inpost_organization'],
                self::CACHE_LIFETIME_DEFAULT
            );

            $this->logger->info('Organization refreshed from API', ['id' => $organizationId]);
            return $apiData;
        }

        return null;
    }

    /**
     * Refresh all configured organizations
     *
     * @param array $organizationIds
     * @return int Number of organizations refreshed
     */
    public function refreshAllOrganizations(array $organizationIds): int
    {
        $refreshed = 0;

        foreach ($organizationIds as $organizationId) {
            if ($this->refreshOrganization($organizationId)) {
                $refreshed++;
            }
        }

        return $refreshed;
    }

    /**
     * Get organization from database cache
     *
     * @param string $organizationId
     * @return array|null
     */
    private function getFromDatabase(string $organizationId): ?array
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($this->resourceConnection->getTableName('inpost_organization'))
                ->where('organization_id = ?', $organizationId);

            $row = $connection->fetchRow($select);

            if ($row) {
                return [
                    'organization_id' => $row['organization_id'],
                    'name' => $row['name'],
                    'type' => $row['type'] ?? null,
                    'is_active' => (bool) $row['is_active'],
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at']
                ];
            }
        } catch (\Exception $e) {
            $this->logger->error('Error reading organization from database', [
                'organization_id' => $organizationId,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }

    /**
     * Save organization to database cache
     *
     * @param array $organizationData
     * @return void
     */
    private function saveToDatabase(array $organizationData): void
    {
        try {
            $connection = $this->resourceConnection->getConnection();

            // Map API status to is_active (1 for active/enabled, 0 for others)
            $status = $organizationData['status'] ?? 'active';
            $isActive = in_array(strtolower((string) $status), ['active', 'enabled']) ? 1 : 0;

            $data = [
                'organization_id' => $organizationData['organization_id'],
                'name' => $organizationData['name'],
                'type' => $organizationData['type'] ?? null,
                'is_active' => $isActive,
                'updated_at' => (new \DateTime())->format('Y-m-d H:i:s'),
                'cached_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ];

            // Insert or update
            $connection->insertOnDuplicate(
                $this->resourceConnection->getTableName('inpost_organization'),
                $data,
                ['name', 'type', 'is_active', 'updated_at', 'cached_at']
            );
        } catch (\Exception $e) {
            $this->logger->error('Error saving organization to database', [
                'organization_id' => $organizationData['organization_id'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Fetch organization from API
     *
     * @param string $organizationId
     * @return array|null
     */
    private function fetchFromApi(string $organizationId): ?array
    {
        try {
            // Get access token
            $accessToken = $this->oAuth2Service->getValidAccessToken();
            if (!$accessToken) {
                $this->logger->error('No valid access token for organization fetch', [
                    'organization_id' => $organizationId
                ]);
                return null;
            }

            // Get API base URL from config
            $apiConfig = $this->getApiConfiguration();
            $baseUrl = $apiConfig->getHost();

            // Build full URL
            $url = rtrim($baseUrl, '/') . '/v1/organizations/' . $organizationId;

            // Make HTTP request using Guzzle
            $client = new \GuzzleHttp\Client();
            $response = $client->get($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json'
                ],
                'timeout' => 10
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode !== 200) {
                $this->logger->warning('Non-200 status code fetching organization', [
                    'organization_id' => $organizationId,
                    'status_code' => $statusCode
                ]);
                return null;
            }

            $body = $response->getBody()->getContents();
            $data = json_decode($body, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->logger->error('JSON decode error fetching organization', [
                    'organization_id' => $organizationId,
                    'json_error' => json_last_error_msg()
                ]);
                return null;
            }

            if ($data && isset($data['data'])) {
                return [
                    'organization_id' => $organizationId,
                    'name' => $data['data']['name'] ?? 'Organization ' . $organizationId,
                    'status' => $data['data']['status'] ?? 'active'
                ];
            }
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            $this->logger->error('HTTP error fetching organization from API', [
                'organization_id' => $organizationId,
                'error' => $e->getMessage()
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Error fetching organization from API', [
                'organization_id' => $organizationId,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }

    /**
     * Fetch all organizations from API
     *
     * @return array Array of organizations
     */
    private function fetchAllOrganizationsFromApi(): array
    {
        try {
            // Get access token
            $accessToken = $this->oAuth2Service->getValidAccessToken();
            if (!$accessToken) {
                $this->logger->error('No valid access token for organizations fetch');
                return [];
            }

            // Get API base URL from config
            $apiConfig = $this->getApiConfiguration();
            $baseUrl = $apiConfig->getHost();
            
            // Remove /inpsa suffix if present (organizations endpoint is at root level)
            $baseUrl = preg_replace('#/inpsa/?$#', '', $baseUrl);

            // Build full URL - this endpoint returns ALL user organizations
            $url = rtrim((string) $baseUrl, '/') . '/organizations';

            $this->logger->debug('Fetching organizations from URL', ['url' => $url]);

            // Make HTTP request using Guzzle
            $client = new \GuzzleHttp\Client();
            $response = $client->get($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json'
                ],
                'timeout' => 10
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode !== 200) {
                $this->logger->warning('Non-200 status code fetching organizations', [
                    'status_code' => $statusCode,
                    'url' => $url
                ]);
                return [];
            }

            $body = $response->getBody()->getContents();
            $data = json_decode($body, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->logger->error('JSON decode error fetching organizations', [
                    'json_error' => json_last_error_msg()
                ]);
                return [];
            }

            $organizations = [];

            // Process organizations response - handle different response structures
            if (is_array($data)) {
                // Direct array of organizations
                if (isset($data[0])) {
                    $organizations = $data;
                }
                // Response with data wrapper
                elseif (isset($data['data']) && is_array($data['data'])) {
                    $organizations = $data['data'];
                }
                // Response with organizations wrapper
                elseif (isset($data['organizations']) && is_array($data['organizations'])) {
                    $organizations = $data['organizations'];
                }
                // Single organization object
                elseif (isset($data['id'])) {
                    $organizations = [$data];
                }
            }

            // Normalize organization data
            $normalized = [];
            foreach ($organizations as $org) {
                if (isset($org['id'])) {
                    $normalized[] = [
                        'organization_id' => $org['id'],
                        'name' => $org['name'] ?? 'Organization ' . $org['id'],
                        'type' => $org['type'] ?? null,
                        'status' => $org['status'] ?? 'active'
                    ];
                }
            }

            $this->logger->info('Fetched organizations from API', [
                'count' => count($normalized),
                'url' => $url
            ]);

            return $normalized;

        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            $this->logger->error('HTTP error fetching organizations from API', [
                'error' => $e->getMessage()
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Error fetching organizations from API', [
                'error' => $e->getMessage()
            ]);
        }

        return [];
    }

    /**
     * Sync all organizations from API to database
     *
     * @return int Number of organizations synced
     */
    public function syncAllOrganizations(): int
    {
        $organizations = $this->fetchAllOrganizationsFromApi();
        
        if ($organizations === []) {
            $this->logger->warning('No organizations fetched from API for sync');
            return 0;
        }

        $synced = 0;
        foreach ($organizations as $orgData) {
            try {
                $this->saveToDatabase($orgData);
                
                // Also update Magento cache with default lifetime
                $cacheKey = self::CACHE_KEY_PREFIX . $orgData['organization_id'];
                $this->cache->save(
                    $this->json->serialize($orgData),
                    $cacheKey,
                    ['inpost_organization'],
                    self::CACHE_LIFETIME_DEFAULT
                );
                
                $synced++;
            } catch (\Exception $e) {
                $this->logger->error('Error syncing organization', [
                    'organization_id' => $orgData['organization_id'] ?? 'unknown',
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->logger->info('Organizations synced to database', [
            'total_fetched' => count($organizations),
            'successfully_synced' => $synced
        ]);

        return $synced;
    }

    /**
     * Clear organization cache
     *
     * @param string|null $organizationId If null, clears all organization cache
     * @param bool $clearRelatedCaches Whether to clear related caches (like dropdown lists)
     * @return void
     */
    public function clearCache(?string $organizationId = null, bool $clearRelatedCaches = true): void
    {
        if ($organizationId) {
            $cacheKey = self::CACHE_KEY_PREFIX . $organizationId;
            $this->cache->remove($cacheKey);
            $this->logger->info('Cleared cache for organization', ['id' => $organizationId]);
        } else {
            // Clear all organization-related cache tags
            $this->cache->clean(['inpost_organization', self::CACHE_TAG_LIST]);
            $this->logger->info('Cleared all organization cache');
        }
        
        // Clear related caches if requested
        if ($clearRelatedCaches) {
            $this->clearRelatedCaches();
        }
    }

    /**
     * Clear related organization caches (dropdown lists, etc.)
     *
     * @return void
     */
    private function clearRelatedCaches(): void
    {
        // Clear any organization list caches that might exist
        $relatedCacheKeys = [
            'inpost_organizations_list',
            'inpost_organizations_dropdown',
            'inpost_active_organizations'
        ];
        
        foreach ($relatedCacheKeys as $cacheKey) {
            $this->cache->remove($cacheKey);
        }
        
        $this->logger->debug('Cleared related organization caches');
    }

    /**
     * Warm up cache for frequently accessed organizations
     * This method pre-loads organizations into cache to improve performance
     *
     * @param array $organizationIds Optional list of specific organization IDs to warm
     * @return int Number of organizations successfully warmed
     */
    public function warmCache(array $organizationIds = []): int
    {
        $warmed = 0;
        
        try {
            // If no specific IDs provided, warm all active organizations
            if ($organizationIds === []) {
                $activeOrganizations = $this->getActiveOrganizations();
                $organizationIds = array_column($activeOrganizations, 'organization_id');
            }
            
            $this->logger->info('Starting cache warming for organizations', [
                'count' => count($organizationIds)
            ]);
            
            foreach ($organizationIds as $organizationId) {
                try {
                    // This will populate cache through the three-tier system
                    $organization = $this->getOrganization($organizationId, false);
                    
                    if ($organization) {
                        $warmed++;
                        $this->logger->debug('Warmed cache for organization', [
                            'id' => $organizationId,
                            'name' => $organization['name'] ?? 'Unknown'
                        ]);
                    }
                } catch (\Exception $e) {
                    $this->logger->warning('Failed to warm cache for organization', [
                        'organization_id' => $organizationId,
                        'error' => $e->getMessage()
                    ]);
                }
            }
            
            $this->logger->info('Cache warming completed', [
                'requested' => count($organizationIds),
                'successfully_warmed' => $warmed
            ]);
            
        } catch (\Exception $e) {
            $this->logger->error('Error during cache warming', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $warmed;
    }
}