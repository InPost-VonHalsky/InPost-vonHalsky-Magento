<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Inpost\VonHalsky\Helper\Config;
use Psr\Http\Message\RequestInterface;
use Inpost\VonHalsky\Logger\DebugLogger;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

class HttpClientFactory
{
    public function __construct(
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger,
        private readonly ?DebugLogger $debugLogger = null
    ) {
    }

    /**
     * Create HTTP client with test mode mock bypass support
     *
     * @param array $options Additional Guzzle options
     * @return Client
     */
    public function createClient(array $options = []): Client
    {
        $stack = HandlerStack::create();

        // Add middleware to handle test mode mock bypass
        $stack->push(Middleware::mapRequest(fn(RequestInterface $request): \Psr\Http\Message\RequestInterface => $this->addTestModeHeaders($request)), 'inpost_test_mode');

        // Add API logging middleware when extended logs enabled
        if ($this->debugLogger && $this->configHelper->isExtendedLogsEnabled()) {
            $stack->push($this->createLoggingMiddleware(), 'inpost_api_logging');
        }

        $defaultOptions = [
            'handler' => $stack,
            'timeout' => 30,
            'connect_timeout' => 10,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
        ];

        $clientOptions = array_merge($defaultOptions, $options);

        return new Client($clientOptions);
    }

    /**
     * Create middleware that logs API requests and responses
     */
    private function createLoggingMiddleware(): callable
    {
        return function (callable $handler) {
            return function (RequestInterface $request, array $options) use ($handler) {
                $startTime = microtime(true);
                $requestBody = (string) $request->getBody();
                $request->getBody()->rewind();

                // Log request
                $this->debugLogger->info('API Request', [
                    'method' => $request->getMethod(),
                    'uri' => (string) $request->getUri(),
                    'body' => $this->truncateBody($requestBody),
                ]);

                return $handler($request, $options)->then(
                    function (ResponseInterface $response) use ($request, $startTime) {
                        $duration = round((microtime(true) - $startTime) * 1000, 2);
                        $responseBody = (string) $response->getBody();
                        $response->getBody()->rewind();

                        // Log response
                        $this->debugLogger->info('API Response', [
                            'method' => $request->getMethod(),
                            'uri' => (string) $request->getUri(),
                            'status' => $response->getStatusCode(),
                            'duration_ms' => $duration,
                            'body' => $this->truncateBody($responseBody),
                        ]);

                        return $response;
                    },
                    function (\Exception $e) use ($request, $startTime) {
                        $duration = round((microtime(true) - $startTime) * 1000, 2);

                        // Log error
                        $this->debugLogger->error('API Error', [
                            'method' => $request->getMethod(),
                            'uri' => (string) $request->getUri(),
                            'duration_ms' => $duration,
                            'error' => $e->getMessage(),
                        ]);

                        throw $e;
                    }
                );
            };
        };
    }

    /**
     * Truncate large response bodies
     */
    private function truncateBody(string $body, int $maxLength = 5000): string
    {
        if (strlen($body) <= $maxLength) {
            return $body;
        }
        return substr($body, 0, $maxLength) . '... [TRUNCATED]';
    }

    /**
     * Add test mode headers to request if test mode is enabled
     *
     * @param RequestInterface $request
     * @return RequestInterface
     */
    private function addTestModeHeaders(RequestInterface $request): RequestInterface
    {
        // Check if test mode is enabled
        if (!$this->configHelper->isTestModeEnabled()) {
            return $request;
        }

        // Add X-Mock-Bypass header for test mode
        $modifiedRequest = $request->withHeader('X-Mock-Bypass', 'mock');

        $this->logger->debug('Test mode enabled: Added X-Mock-Bypass header to InPost API request', [
            'method' => $request->getMethod(),
            'uri' => (string)$request->getUri(),
            'test_mode' => true,
            'header_value' => '1'
        ]);

        return $modifiedRequest;
    }
}
