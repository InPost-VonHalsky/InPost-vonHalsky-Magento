<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Logger\DebugLogger;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use InpostApi\Api\OffersApi;
use Psr\Log\LoggerInterface;

class OffersService extends ApiServiceAbstract
{
    public function __construct(
        LoggerInterface $logger,
        OAuth2Service $oAuth2Service,
        Config $configHelper,
        ApiErrorHandler $errorHandler,
        private readonly OfferAttributeTransformer $attributeTransformer,
        ?HttpClientFactory $httpClientFactory = null,
        private readonly ?DebugLogger $debugLogger = null
    ) {
        parent::__construct($logger, $oAuth2Service, $configHelper, $errorHandler, $httpClientFactory);
    }

    /**
     * Get configured Offers API instance
     *
     * @return OffersApi
     * @throws \Exception
     */
    private function getOffersApi(): OffersApi
    {
        return new OffersApi($this->getHttpClient(), $this->getApiConfiguration());
    }

    /**
     * List all offers from InPost API
     *
     * @param string $language Accept-Language header (default: 'pl')
     * @param string|null $offerStatus Filter by offer status
     * @param int $limit Number of items to return (default: 10)
     * @param int $offset Offset for pagination (default: 0)
     * @param array|null $sort Sort parameters
     * @return array API response with offers data and HTTP info
     * @throws \Exception
     */
    public function listOffers(?string $language = null, ?string $offerStatus = null, int $limit = 10, int $offset = 0, ?array $sort = null): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Get organization ID from configuration
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'organization_id' => $orgId,
            'language' => $language,
            'offer_status' => $offerStatus,
            'limit' => $limit,
            'offset' => $offset,
            'sort' => $sort
        ]);

        return $this->executeApiCall(
            'list offers',
            $logContext,
            fn() => $this->getOffersApi()->getOffersV1WithHttpInfo(
                $orgId,
                $language,
                $offerStatus,
                $limit,
                $offset,
                $sort
            )
        );
    }

    /**
     * Fetch product hints from InPost catalog by EAN.
     *
     * Backs the productization feature (GOKINT-787): /hints returns catalog data
     * (name, brand, category, attributes, ...) matched by EAN. Used to prefill
     * offer fields. Caller is expected to treat a non-success result as "no hint"
     * and fall back to existing behavior.
     *
     * @param string $ean Product EAN to look up
     * @param string|null $language Accept-Language header (defaults to configured language)
     * @param int $limit Maximum number of hints to return (default: 1)
     * @return array Standardized response: data is an InpostApi\Model\Hints on success
     * @throws \Exception
     */
    public function getHintByEan(string $ean, ?string $language = null, int $limit = 1): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Get organization ID from configuration
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'ean' => $ean,
            'language' => $language,
            'limit' => $limit
        ]);

        return $this->executeApiCall(
            'get hint by EAN',
            $logContext,
            fn() => $this->getOffersApi()->getOffersHintV1WithHttpInfo(
                $orgId,
                $language,
                $limit,
                0,
                $ean,
                null,
                null
            )
        );
    }

    /**
     * Search product hints from InPost catalog by EAN and/or name.
     *
     * Backs the interactive productization picker (GOKINT-787, Etap 2): /hints can
     * return multiple candidates, which the merchant chooses from. At least one of
     * $ean / $name should be provided.
     *
     * @param string|null $ean Product EAN to look up (optional)
     * @param string|null $name Product name to look up (optional)
     * @param int $limit Maximum number of hints to return (default: 10)
     * @param string|null $language Accept-Language header (defaults to configured language)
     * @return array Standardized response: data is an InpostApi\Model\Hints on success
     * @throws \Exception
     */
    public function searchHints(?string $ean = null, ?string $name = null, int $limit = 10, ?string $language = null): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Get organization ID from configuration
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'ean' => $ean,
            'name' => $name,
            'limit' => $limit
        ]);

        return $this->executeApiCall(
            'search hints',
            $logContext,
            fn() => $this->getOffersApi()->getOffersHintV1WithHttpInfo(
                $orgId,
                $language,
                $limit,
                0,
                $ean,
                null,
                $name
            )
        );
    }

    /**
     * Get single offer information from InPost API
     *
     * @param string $offerId Offer ID to fetch
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with offer data and HTTP info
     * @throws \Exception
     */
    public function getOffer(string $offerId, ?string $language = null): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Get organization ID from configuration
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'organization_id' => $orgId,
            'offer_id' => $offerId,
            'language' => $language
        ]);

        return $this->executeApiCall(
            'get offer',
            $logContext,
            fn() => $this->getOffersApi()->getOffersByIdV1WithHttpInfo(
                $orgId,
                $offerId,
                $language
            )
        );
    }

    /**
     * Get the status of an asynchronous offer command from InPost API
     *
     * Used to poll the result of a create-offer command (returned as commandId
     * by createOffer). Response data is an InpostApi\Model\CommandDetails whose
     * getStatus() returns one of CommandStatus::PENDING|SUCCESS|FAILURE.
     *
     * @param string $commandId Command ID to check status for
     * @param string|null $language Accept-Language header (defaults to configured language)
     * @return array API response with command details and HTTP info
     * @throws \Exception
     */
    public function getOfferCommandStatus(string $commandId, ?string $language = null): array
    {
        // Use default language from configuration if none provided
        $language ??= $this->configHelper->getDefaultLanguage();

        // Get organization ID from configuration
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'organization_id' => $orgId,
            'command_id' => $commandId,
            'language' => $language
        ]);

        return $this->executeApiCall(
            'get offer command status',
            $logContext,
            fn() => $this->getOffersApi()->getOffersCommandsByIdV1WithHttpInfo(
                $orgId,
                $commandId,
                $language
            )
        );
    }

    /**
     * Create a new offer in InPost API
     *
     * @param array $offerCreate Offer creation data
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with created offer data and HTTP info
     * @throws \Exception
     */
    public function createOffer(array $offerCreate, string $language = 'pl'): array
    {
        // Transform dictionary UUIDs to human-readable values for API
        if (isset($offerCreate['attributes'])) {
            $offerCreate['attributes'] = $this->attributeTransformer->transformAttributesForApi(
                $offerCreate['attributes'],
                $language
            );
        }

        // Extended logging: log full request data
        if ($this->debugLogger && $this->configHelper->isExtendedLogsEnabled()) {
            $this->debugLogger->info('createOffer API request', [
                'language' => $language,
                'organization_id' => $this->getOrganizationId(),
                'full_request_data' => json_encode($offerCreate, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ]);
        }

        $logContext = $this->buildLogContext([
            'language' => $language,
            'offer_data' => $this->sanitizeOfferDataForLogging($offerCreate)
        ]);

        return $this->executeApiCall(
            'create offer',
            $logContext,
            fn() => $this->getOffersApi()->postOffersV1WithHttpInfo(
                $this->getOrganizationId(),
                $offerCreate,
                $language
            )
        );
    }

    /**
     * Update/patch an existing offer in InPost API
     *
     * @param string $offerId Offer ID to update
     * @param array $offerPatch Offer patch data
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with updated offer data and HTTP info
     * @throws \Exception
     */
    public function patchOffer(string $offerId, array $offerPatch, string $language = 'pl'): array
    {
        // Transform dictionary UUIDs to human-readable values for API
        if (isset($offerPatch['attributes'])) {
            $offerPatch['attributes'] = $this->attributeTransformer->transformAttributesForApi(
                $offerPatch['attributes'],
                $language
            );
        }

        // Extended logging: log full request data
        if ($this->debugLogger && $this->configHelper->isExtendedLogsEnabled()) {
            $this->debugLogger->info('patchOffer API request', [
                'offer_id' => $offerId,
                'language' => $language,
                'organization_id' => $this->getOrganizationId(),
                'full_request_data' => json_encode($offerPatch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ]);
        }

        $logContext = $this->buildLogContext([
            'offer_id' => $offerId,
            'language' => $language,
            'patch_data' => $this->sanitizeOfferDataForLogging($offerPatch)
        ]);

        // BYPASS SDK: Use direct Guzzle HTTP call with correct Content-Type
        $url = sprintf(
            '%s/v1/organizations/%s/offers/%s',
            rtrim($this->configHelper->getApiUrl(), '/'),
            $this->getOrganizationId(),
            $offerId
        );

        $client = new \GuzzleHttp\Client();

        $this->logger->info('Direct PATCH request', [
            'url' => $url,
            'content_type' => 'application/merge-patch+json',
            'body' => json_encode($offerPatch)
        ]);

        try {
            $response = $client->request('PATCH', $url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->oAuth2Service->getValidAccessToken(),
                    'Content-Type' => 'application/merge-patch+json',
                    'Accept' => 'application/json',
                    'Accept-Language' => $language,
                ],
                'body' => json_encode($offerPatch),  // Use body instead of json to preserve Content-Type
            ]);

            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            $this->logger->info('Patch offer success (direct HTTP)', array_merge($logContext, [
                'status_code' => $statusCode
            ]));

            return [
                'success' => true,
                'data' => $body,
                'status_code' => $statusCode,
                'headers' => $response->getHeaders()
            ];

        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $response = $e->getResponse();
            $statusCode = $response ? $response->getStatusCode() : 0;
            $responseBody = $response ? $response->getBody()->getContents() : '';

            $this->logger->error('InPost API error during patch offer (direct HTTP)', array_merge($logContext, [
                'status_code' => $statusCode,
                'error_message' => $e->getMessage(),
                'response_body' => $responseBody
            ]));

            throw new \InpostApi\ApiException(
                $e->getMessage(),
                $statusCode,
                $response ? $response->getHeaders() : [],
                $responseBody
            );
        }
    }

    /**
     * Sanitize offer data for logging by keeping only basic product identifiers
     * Excludes verbose fields like description to reduce log size
     *
     * @param array $offerData Complete offer data structure
     * @return array Sanitized offer data with only basic product info
     */
    private function sanitizeOfferDataForLogging(array $offerData): array
    {
        if (isset($offerData['product']) && is_array($offerData['product'])) {
            $product = $offerData['product'];
            return [
                'name' => $product['name'] ?? null,
                'brand' => $product['brand'] ?? null,
                'sku' => $product['sku'] ?? null,
                'ean' => $product['ean'] ?? null,
                'categoryId' => $product['categoryId'] ?? null,
            ];
        }

        return [];
    }

    /**
     * Close an offer in InPost API
     *
     * @param string $offerId Offer ID to close
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with closed offer data and HTTP info
     * @throws \Exception
     */
    public function closeOffer(string $offerId, string $language = 'pl'): array
    {
        $logContext = $this->buildLogContext([
            'offer_id' => $offerId,
            'language' => $language
        ]);

        return $this->executeApiCall(
            'close offer',
            $logContext,
            fn() => $this->getOffersApi()->postOffersCloseByOfferIdV1WithHttpInfo(
                $this->getOrganizationId(),
                $offerId,
                $language
            )
        );
    }

    /**
     * Reopen a closed offer in InPost API
     *
     * @param string $offerId Offer ID to reopen
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with reopened offer data and HTTP info
     * @throws \Exception
     */
    public function reopenOffer(string $offerId, string $language = 'pl'): array
    {
        $logContext = $this->buildLogContext([
            'offer_id' => $offerId,
            'language' => $language
        ]);

        return $this->executeApiCall(
            'reopen offer',
            $logContext,
            fn() => $this->getOffersApi()->postOffersReopenByOfferIdV1WithHttpInfo(
                $this->getOrganizationId(),
                $offerId,
                $language
            )
        );
    }

    /**
     * List offer events from InPost API
     *
     * @param string $language Accept-Language header (default: 'pl')
     * @param string|null $untilId Event ID to fetch events until (exclusive)
     * @param string|null $eventType Filter by event type
     * @param int $limit Number of items to return (default: 100)
     * @return array API response with offer events data and HTTP info
     * @throws \Exception
     */
    public function listOfferEvents(string $language = 'pl', ?string $untilId = null, ?string $eventType = null, int $limit = 100): array
    {
        $logContext = $this->buildLogContext([
            'language' => $language,
            'until_id' => $untilId,
            'event_type' => $eventType,
            'limit' => $limit
        ]);

        return $this->executeApiCall(
            'list offer events',
            $logContext,
            fn() => $this->getOffersApi()->getOffersEventsV1WithHttpInfo(
                $this->getOrganizationId(),
                $language,
                $untilId,
                $eventType,
                $limit
            )
        );
    }
}
