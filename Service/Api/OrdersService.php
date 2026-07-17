<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use InpostApi\Api\OrdersApi;

class OrdersService extends ApiServiceAbstract
{
    /**
     * @param \Psr\Log\LoggerInterface $logger
     * @param \Inpost\VonHalsky\Service\Auth\OAuth2Service $oAuth2Service
     * @param \Inpost\VonHalsky\Helper\Config $configHelper
     * @param ApiErrorHandler $errorHandler
     * @param HttpClientFactory|null $httpClientFactory
     */
    public function __construct(
        \Psr\Log\LoggerInterface $logger,
        \Inpost\VonHalsky\Service\Auth\OAuth2Service $oAuth2Service,
        \Inpost\VonHalsky\Helper\Config $configHelper,
        ApiErrorHandler $errorHandler,
        ?HttpClientFactory $httpClientFactory = null
    ) {
        parent::__construct($logger, $oAuth2Service, $configHelper, $errorHandler, $httpClientFactory);
    }
    /**
     * Get configured Orders API instance
     *
     * @return OrdersApi
     * @throws \Exception
     */
    private function getOrdersApi(): OrdersApi
    {
        return new OrdersApi($this->getHttpClient(), $this->getApiConfiguration());
    }

    /**
     * List all orders from InPost API
     *
     * @param string $language Accept-Language header (default: 'pl')
     * @param string|null $orderStatus Filter by order status
     * @param int $limit Number of items to return (default: 10)
     * @param int $offset Offset for pagination (default: 0)
     * @param array|null $sort Sort parameters
     * @return array API response with orders data and HTTP info
     * @throws \Exception
     */
    public function listOrders(string $language = 'pl', ?string $orderStatus = null, int $limit = 10, int $offset = 0, ?array $sort = null): array
    {
        $logContext = $this->buildLogContext([
            'language' => $language,
            'order_status' => $orderStatus,
            'limit' => $limit,
            'offset' => $offset,
            'sort' => $sort
        ]);

        // Respect API maximum page size of 30
        $effectiveLimit = max(1, min($limit, 30));

        return $this->executeApiCall(
            'list orders',
            $logContext,
            fn() => $this->getOrdersApi()->getOrdersV1WithHttpInfo(
                $this->getOrganizationId(),
                $language,
                $orderStatus,
                $effectiveLimit,
                $offset,
                $sort
            )
        );
    }

    /**
     * Get single order information from InPost API
     *
     * @param string $orderId Order ID to fetch
     * @param string $language Accept-Language header (default: 'pl')
     * @return array API response with order data and HTTP info
     * @throws \Exception
     */
    public function getOrder(string $orderId, string $language = 'pl'): array
    {
        $logContext = $this->buildLogContext([
            'order_id' => $orderId,
            'language' => $language
        ]);

        return $this->executeApiCall(
            'get order',
            $logContext,
            fn() => $this->getOrdersApi()->getOrdersByIdV1WithHttpInfo(
                $this->getOrganizationId(),
                $orderId,
                $language
            )
        );
    }

    /**
     * List order events from InPost API
     *
     * @param string $language Accept-Language header (default: 'pl')
     * @param string|null $untilId Event ID to fetch events until (exclusive)
     * @param string|null $eventType Filter by event type
     * @param int $limit Number of items to return (default: 100)
     * @return array API response with order events data and HTTP info
     * @throws \Exception
     */
    public function listOrderEvents(string $language = 'pl', ?string $untilId = null, ?string $eventType = null, int $limit = 100): array
    {
        $logContext = $this->buildLogContext([
            'language' => $language,
            'until_id' => $untilId,
            'event_type' => $eventType,
            'limit' => $limit
        ]);

        return $this->executeApiCall(
            'list order events',
            $logContext,
            fn() => $this->getOrdersApi()->getOrdersEventsV1WithHttpInfo(
                $this->getOrganizationId(),
                $language,
                $untilId,
                $eventType,
                $limit
            )
        );
    }
}
