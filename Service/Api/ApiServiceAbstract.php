<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use InpostApi\ApiException;
use InpostApi\Configuration;
use Psr\Log\LoggerInterface;

abstract class ApiServiceAbstract
{
    public function __construct(
        protected LoggerInterface $logger,
        protected OAuth2Service $oAuth2Service,
        protected Config $configHelper,
        protected ApiErrorHandler $errorHandler,
        protected ?HttpClientFactory $httpClientFactory = null
    ) {
    }

    /**
     * Get configured InPost API Configuration instance
     *
     * @return Configuration
     * @throws \Exception
     */
    protected function getApiConfiguration(): Configuration
    {
        // Get valid access token
        $accessToken = $this->oAuth2Service->getValidAccessToken();

        if (!$accessToken) {
            throw new \Exception('No valid access token available. Please connect to InPost first.');
        }

        // Configure InPost API client
        $config = new Configuration();
        $config->setHost($this->configHelper->getApiUrl());
        $config->setAccessToken($accessToken);

        // Set custom user agent to identify our integration
        $userAgent = 'Magento2-InPost-Module/1.0.0';
        if ($this->configHelper->isTestModeEnabled()) {
            $userAgent .= ' (test-mode)';
        }
        $config->setUserAgent($userAgent);

        return $config;
    }

    /**
     * Get HTTP client with test mode support
     *
     * @return \GuzzleHttp\ClientInterface|null
     */
    protected function getHttpClient(): ?\GuzzleHttp\ClientInterface
    {
        if (!$this->httpClientFactory instanceof \Inpost\VonHalsky\Service\Api\HttpClientFactory) {
            return null; // Use default client
        }

        return $this->httpClientFactory->createClient();
    }

    /**
     * Get organization ID from configuration
     *
     * @param int|null $storeId Optional store ID to get configuration from
     * @return string
     * @throws \Exception
     */
    public function getOrganizationId(?int $storeId = null): string
    {
        // Get from configuration for specific store
        $organizationId = $this->configHelper->getOrganizationId($storeId);

        // Check if InPost is explicitly disabled for this store
        if ($organizationId === 'disabled') {
            throw new \Exception('VonHalsky is disabled for this store view.');
        }

        if (!$organizationId) {
            throw new \Exception('Organization ID not configured. Please check your VonHalsky configuration.');
        }

        return $organizationId;
    }

    /**
     * Handle API call execution with standardized error handling and logging
     *
     * @param string $operation Operation name for logging
     * @param array $logContext Additional context for logging
     * @param callable $apiCall The API call to execute
     * @return array Standardized response array
     */
    protected function executeApiCall(string $operation, array $logContext, callable $apiCall): array
    {
        try {
            $this->logger->info("Starting {$operation}", $logContext);

            // Execute the API call - expecting [$result, $statusCode, $headers]
            [$result, $statusCode, $headers] = $apiCall();

            $successContext = array_merge($logContext, [
                'status_code' => $statusCode,
                'operation_success' => true
            ]);

            // Add count information if result has getData method
            if ($result && method_exists($result, 'getData') && $result->getData()) {
                $successContext['items_count'] = count($result->getData());
            }

            $this->logger->info("{$operation} completed successfully", $successContext);

            return [
                'success' => true,
                'data' => $result,
                'status_code' => $statusCode,
                'headers' => $headers
            ];

        } catch (ApiException $e) {
            return $this->errorHandler->handleApiException($e, $operation, $logContext);

        } catch (\Exception $e) {
            $errorContext = array_merge($logContext, [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'operation_success' => false
            ]);

            $this->logger->error("Service error during {$operation}", $errorContext);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Build log context with organization ID if available
     *
     * @param array $additionalContext Additional context to include
     * @param bool $includeOrganizationId Whether to include organization ID (default: true)
     * @return array Complete log context
     */
    protected function buildLogContext(array $additionalContext = [], bool $includeOrganizationId = true): array
    {
        $context = $additionalContext;

        if ($includeOrganizationId) {
            $context['organization_id'] = $this->configHelper->getOrganizationId() ?? 'unknown';
        }

        return $context;
    }

    /**
     * Execute API call without organization ID requirement
     * Useful for APIs that don't require organization context (like Categories API)
     *
     * @param string $operation Operation name for logging
     * @param array $logContext Additional context for logging
     * @param callable $apiCall The API call to execute
     * @return array Standardized response array
     */
    protected function executeApiCallWithoutOrgId(string $operation, array $logContext, callable $apiCall): array
    {
        try {
            $this->logger->info("Starting {$operation}", $logContext);

            // Execute the API call - expecting [$result, $statusCode, $headers]
            [$result, $statusCode, $headers] = $apiCall();

            $successContext = array_merge($logContext, [
                'status_code' => $statusCode,
                'operation_success' => true
            ]);

            // Add count information if result has getData method
            if (is_array($result)) {
                $successContext['items_count'] = count($result);
            }

            $this->logger->info("{$operation} completed successfully", $successContext);

            return [
                'success' => true,
                'data' => $result,
                'status_code' => $statusCode,
                'headers' => $headers
            ];

        } catch (ApiException $e) {
            return $this->errorHandler->handleApiException($e, $operation, $logContext);

        } catch (\Exception $e) {
            $errorContext = array_merge($logContext, [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'operation_success' => false
            ]);

            $this->logger->error("Service error during {$operation}", $errorContext);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}
