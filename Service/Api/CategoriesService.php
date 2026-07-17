<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use InpostApi\Api\CategoriesApi;
use Magento\Framework\App\CacheInterface;
use Psr\Log\LoggerInterface;

class CategoriesService extends ApiServiceAbstract
{
    public function __construct(
        LoggerInterface $logger,
        OAuth2Service $oAuth2Service,
        Config $configHelper,
        ApiErrorHandler $errorHandler,
        private readonly CacheInterface $cache,
        ?HttpClientFactory $httpClientFactory = null
    ) {
        parent::__construct($logger, $oAuth2Service, $configHelper, $errorHandler, $httpClientFactory);
    }

    /**
     * Get configured Categories API instance
     *
     * @return CategoriesApi
     * @throws \Exception
     */
    private function getCategoriesApi(): CategoriesApi
    {
        return new CategoriesApi($this->getHttpClient(), $this->getApiConfiguration());
    }


    /**
     * List all categories from InPost API
     *
     * @param string|null $acceptLanguage Accept-Language header (default: 'pl')
     * @param string|null $categoryId Optional category ID to filter by
     * @param int $depth Depth of category tree (default: 5)
     * @return array API response with categories data and HTTP info
     * @throws \Exception
     */
    public function listCategories(?string $acceptLanguage = null, ?string $categoryId = null, int $depth = 3): array
    {
        // Use default language from configuration if none provided
        $acceptLanguage ??= $this->configHelper->getDefaultLanguage();

        // Create cache key for this specific API call
        $cacheKey = 'inpost_categories_list_' . hash('sha256', $acceptLanguage . '_' . ($categoryId ?? 'null') . '_' . $depth);

        // Try to get from cache first
        $cachedResponse = $this->cache->load($cacheKey);
        if ($cachedResponse !== false) {
            $this->logger->info('Categories list retrieved from cache', [
                'cache_key' => $cacheKey,
                'accept_language' => $acceptLanguage,
                'category_id' => $categoryId,
                'depth' => $depth
            ]);
            return json_decode($cachedResponse, true);
        }

        $logContext = $this->buildLogContext([
           'accept_language' => $acceptLanguage,
           'category_id' => $categoryId,
           'depth' => $depth
        ], false); // Categories API doesn't need organization ID

        $response = $this->executeApiCallWithoutOrgId(
            'list categories',
            $logContext,
            fn() => $this->getCategoriesApi()->getCategoriesV1WithHttpInfo($acceptLanguage, $categoryId, $depth)
        );

        // Cache successful responses for 30 minutes
        if ($response['success'] ?? false) {
            $this->cache->save(
                json_encode($response),
                $cacheKey,
                ['inpost_categories_api'],
                1800 // 30 minutes
            );
            $this->logger->info('Categories list cached for future use', [
                'cache_key' => $cacheKey,
                'ttl' => 1800
            ]);
        }

        return $response;
    }

    /**
     * Get single category information from InPost API
     *
     * @param string $categoryId Category ID to fetch
     * @param string $language Accept-Language header (default: 'pl')
     * @param int $depth Depth of category tree to fetch (default: 3, max: 3)
     * @return array API response with category data and HTTP info
     * @throws \Exception
     */
    public function getCategory(string $categoryId, ?string $language = null, int $depth = 3): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Enforce API maximum depth of 3
        $depth = min(max($depth, 0), 3);

        // Create cache key for this specific category
        $cacheKey = 'inpost_category_' . hash('sha256', $categoryId . '_' . $language . '_' . $depth);

        // Try to get from cache first
        $cachedResponse = $this->cache->load($cacheKey);
        if ($cachedResponse !== false) {
            $this->logger->info('Category retrieved from cache', [
                'cache_key' => $cacheKey,
                'category_id' => $categoryId,
                'language' => $language,
                'depth' => $depth
            ]);
            return json_decode($cachedResponse, true);
        }

        $logContext = $this->buildLogContext([
            'category_id' => $categoryId,
            'language' => $language,
            'depth' => $depth
        ], false); // Categories API doesn't need organization ID

        $response = $this->executeApiCallWithoutOrgId(
            'get category',
            $logContext,
            fn() => $this->getCategoriesApi()->getCategoriesByIdV1WithHttpInfo($categoryId, $language, $depth)
        );

        // Cache successful responses for 1 hour
        if ($response['success'] ?? false) {
            $this->cache->save(
                json_encode($response),
                $cacheKey,
                ['inpost_categories_api'],
                3600 // 1 hour
            );
            $this->logger->info('Category cached for future use', [
                'cache_key' => $cacheKey,
                'ttl' => 3600
            ]);
        }

        return $response;
    }

    /**
     * List category attributes from InPost API
     *
     * @param string $categoryId Category ID to fetch attributes for
     * @param string $language Accept-Language header (default: 'pl')
     * @param int|null $limit Number of items to return (default: null for all)
     * @param int $offset Offset for pagination (default: 0)
     * @return array API response with category attributes data and HTTP info
     * @throws \Exception
     */
    public function listCategoryAttributes(string $categoryId, ?string $language = null, ?int $limit = null, int $offset = 0): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        $logContext = $this->buildLogContext([
            'category_id' => $categoryId,
            'language' => $language,
            'limit' => $limit,
            'offset' => $offset
        ], false); // Categories API doesn't need organization ID

        return $this->executeApiCallWithoutOrgId(
            'list category attributes',
            $logContext,
            fn() => $this->getCategoriesApi()->getCategoriesAttributesByCategoryIdV1WithHttpInfo($categoryId, $language, 'application/json')
        );
    }
}
