<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Service\Api\ApiErrorHandler;
use InpostApi\ApiException;
use Psr\Log\LoggerInterface;

/**
 * Handle offer operation exceptions with user-friendly messages and detailed logging
 *
 * Categorizes exceptions into user-facing error types and provides sanitized messages
 * while logging full technical details for developers.
 */
class OfferErrorHandler
{
    // Error category constants
    private const CATEGORY_NETWORK = 'NETWORK_ERROR';
    private const CATEGORY_AUTH = 'AUTH_ERROR';
    private const CATEGORY_VALIDATION = 'VALIDATION_ERROR';
    private const CATEGORY_RATE_LIMIT = 'RATE_LIMIT_ERROR';
    private const CATEGORY_SERVER = 'SERVER_ERROR';
    private const CATEGORY_DATA = 'DATA_ERROR';
    private const CATEGORY_UNKNOWN = 'UNKNOWN_ERROR';

    // User-friendly error messages (generic, no technical details)
    private const USER_MESSAGES = [
        self::CATEGORY_NETWORK => 'Unable to connect to InPost API. Please check your internet connection and try again.',
        self::CATEGORY_AUTH => 'InPost authentication expired. Please go to Stores > Configuration > InPost > Connection and click "Connect to InPost" to reconnect.',
        self::CATEGORY_VALIDATION => 'The offer data is invalid. Please check that all required fields are filled correctly.',
        self::CATEGORY_RATE_LIMIT => 'Too many requests to InPost API. Please wait a few minutes and try again.',
        self::CATEGORY_SERVER => 'InPost API is temporarily unavailable. Please try again later.',
        self::CATEGORY_DATA => 'Offer configuration is incomplete. Please ensure product is mapped to InPost category.',
        self::CATEGORY_UNKNOWN => 'An unexpected error occurred while sending the offer. Please contact support.',
    ];

    // Network-related error message patterns
    private const NETWORK_ERROR_PATTERNS = [
        'connection',
        'timeout',
        'timed out',
        'dns',
        'ssl',
        'tls',
        'certificate',
        'network',
        'unreachable',
        'refused',
        'reset',
    ];

    // Authentication error message patterns
    private const AUTH_ERROR_PATTERNS = [
        'no valid access token',
        'access token',
        'token expired',
        'authentication failed',
        'unauthorized',
        'please connect to inpost',
    ];

    // Data/configuration error message patterns
    private const DATA_ERROR_PATTERNS = [
        'no offer id',
        'offer must have',
        'category',
        'not found',
        'not mapped',
        'missing',
        'incomplete',
    ];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ApiErrorHandler $apiErrorHandler
    ) {
    }

    /**
     * Handle exception and return user-friendly error response
     *
     * @param \Exception $exception Exception to handle
     * @param array $context Additional context for logging
     * @return array Error response with sanitized message
     */
    public function handleException(\Exception $exception, array $context = []): array
    {
        // Categorize the exception
        $category = $this->categorizeException($exception);

        // Get user-friendly message
        $userMessage = $this->getUserMessage($category);

        // For validation errors, try to extract specific field details from API response
        if ($category === self::CATEGORY_VALIDATION) {
            $apiException = $this->findApiException($exception);
            if ($apiException !== null) {
                $validationDetails = $this->extractValidationDetails($apiException);
                if ($validationDetails !== null) {
                    $userMessage = $validationDetails;
                }
            }
        }

        // Log detailed error information (server-side only)
        $this->logDetailedError($exception, $category, $context);

        // Return sanitized error response
        return [
            'success' => false,
            'message' => $userMessage,
            'error_category' => $category,
        ];
    }

    /**
     * Categorize exception into error type
     *
     * @param \Exception $exception
     * @return string Error category constant
     */
    private function categorizeException(\Exception $exception): string
    {
        // Check for API exceptions first (including wrapped in exception chain)
        $apiException = $this->findApiException($exception);
        if ($apiException !== null) {
            return $this->categorizeApiException($apiException);
        }

        // Check for authentication errors (CRITICAL - check before generic errors)
        if ($this->isAuthException($exception)) {
            return self::CATEGORY_AUTH;
        }

        // Check for network-related exceptions
        if ($this->isNetworkException($exception)) {
            return self::CATEGORY_NETWORK;
        }

        // Check for data/configuration errors
        if ($this->isDataException($exception)) {
            return self::CATEGORY_DATA;
        }

        // Fallback to unknown
        return self::CATEGORY_UNKNOWN;
    }

    /**
     * Find ApiException in exception chain (handles wrapped exceptions)
     *
     * @param \Exception $exception
     * @return ApiException|null
     */
    private function findApiException(\Exception $exception): ?ApiException
    {
        // Check if current exception is ApiException
        if ($exception instanceof ApiException) {
            return $exception;
        }

        // Check previous exceptions in chain (wrapped exceptions)
        $previous = $exception->getPrevious();
        while ($previous !== null) {
            if ($previous instanceof ApiException) {
                return $previous;
            }
            $previous = $previous->getPrevious();
        }

        return null;
    }

    /**
     * Extract validation details from API exception response body
     *
     * Parses InPost API error response to extract specific field validation errors
     *
     * @param ApiException $exception
     * @return string|null User-friendly validation error message, or null if cannot parse
     */
    private function extractValidationDetails(ApiException $exception): ?string
    {
        try {
            // Get response body from ApiException
            $responseBody = $exception->getResponseBody();
            if (!$responseBody) {
                return null;
            }

            // Parse JSON response
            $errorData = json_decode($responseBody, true);
            if (!is_array($errorData)) {
                return null;
            }

            // Extract error message and details
            $errorMessage = $errorData['errorMessage'] ?? null;
            $details = $errorData['details'] ?? [];

            // Build user-friendly validation message
            $messages = [];

            // Add main error message if available
            if ($errorMessage && $errorMessage !== 'Validation failed') {
                $messages[] = $errorMessage;
            }

            // Extract field-specific validation errors
            if (is_array($details) && count($details) > 0) {
                $fieldErrors = [];
                foreach ($details as $detail) {
                    if (isset($detail['field'])) {
                        $field = $this->formatFieldName($detail['field']);
                        $description = $detail['description'] ?? $detail['detail'] ?? $detail['message'] ?? 'is invalid';
                        $fieldErrors[] = "{$field}: {$description}";
                    }
                }

                if (count($fieldErrors) > 0) {
                    if (count($fieldErrors) === 1) {
                        $messages[] = "Validation error - " . $fieldErrors[0];
                    } else {
                        $messages[] = "Validation errors:";
                        foreach ($fieldErrors as $error) {
                            $messages[] = "  • {$error}";
                        }
                    }
                }
            }

            // Return formatted message or null if no details found
            if (count($messages) > 0) {
                return implode("\n", $messages);
            }

            return null;

        } catch (\Exception $e) {
            // If parsing fails, log and return null (will use generic message)
            $this->logger->debug('Failed to extract validation details from API response', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Format API field name to user-friendly format
     *
     * Converts dot-notation field paths like "product.dimension.width" to readable format
     *
     * @param string $field
     * @return string
     */
    private function formatFieldName(string $field): string
    {
        // Convert dot notation to readable format
        // Example: "product.dimension.width" -> "Product Dimension Width"
        $parts = explode('.', $field);
        $formatted = array_map(function($part) {
            // Convert camelCase or snake_case to Title Case
            $part = preg_replace('/([a-z])([A-Z])/', '$1 $2', $part);
            $part = str_replace('_', ' ', $part);
            return ucfirst($part);
        }, $parts);

        return implode(' > ', $formatted);
    }

    /**
     * Categorize API exception based on HTTP status code
     *
     * @param ApiException $exception
     * @return string Error category
     */
    private function categorizeApiException(ApiException $exception): string
    {
        $statusCode = $exception->getCode();

        return match (true) {
            $statusCode === 401 || $statusCode === 403 => self::CATEGORY_AUTH,
            $statusCode === 400 || $statusCode === 422 => self::CATEGORY_VALIDATION,
            $statusCode === 429 => self::CATEGORY_RATE_LIMIT,
            $statusCode >= 500 && $statusCode < 600 => self::CATEGORY_SERVER,
            $statusCode === 502 || $statusCode === 503 || $statusCode === 504 => self::CATEGORY_NETWORK,
            default => self::CATEGORY_UNKNOWN,
        };
    }

    /**
     * Check if exception is network-related
     *
     * @param \Exception $exception
     * @return bool
     */
    private function isNetworkException(\Exception $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach (self::NETWORK_ERROR_PATTERNS as $pattern) {
            if (str_contains($message, $pattern)) {
                return true;
            }
        }

        // Check exception class name for network exceptions
        $exceptionClass = $exception::class;
        return str_contains($exceptionClass, 'Connect') ||
            str_contains($exceptionClass, 'Network') ||
            str_contains($exceptionClass, 'Timeout');
    }

    /**
     * Check if exception is authentication related
     *
     * @param \Exception $exception
     * @return bool
     */
    private function isAuthException(\Exception $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach (self::AUTH_ERROR_PATTERNS as $pattern) {
            if (str_contains($message, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if exception is data/configuration related
     *
     * @param \Exception $exception
     * @return bool
     */
    private function isDataException(\Exception $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach (self::DATA_ERROR_PATTERNS as $pattern) {
            if (str_contains($message, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get user-friendly message for error category
     *
     * @param string $category Error category constant
     * @return string User-friendly message
     */
    private function getUserMessage(string $category): string
    {
        return self::USER_MESSAGES[$category] ?? self::USER_MESSAGES[self::CATEGORY_UNKNOWN];
    }

    /**
     * Log detailed error information for developers
     * This includes full stack trace, context, and technical details
     *
     * @param \Exception $exception
     * @param string $category
     * @param array $context
     * @return void
     */
    private function logDetailedError(\Exception $exception, string $category, array $context): void
    {
        // Build comprehensive log context
        $logContext = array_merge($context, [
            'error_category' => $category,
            'exception_class' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'exception_code' => $exception->getCode(),
            'exception_file' => $exception->getFile(),
            'exception_line' => $exception->getLine(),
            'stack_trace' => $exception->getTraceAsString(),
        ]);

        // Add API-specific details for API exceptions
        if ($exception instanceof ApiException) {
            $logContext['api_response_body'] = $exception->getResponseBody();
            $logContext['api_response_headers'] = $exception->getResponseHeaders();

            // Use ApiErrorHandler to extract additional API details
            $apiErrorDetails = $this->apiErrorHandler->handleApiException(
                $exception,
                'send offer',
                $context
            );

            $logContext['rate_limit_info'] = $apiErrorDetails['rate_limit_info'] ?? [];
            $logContext['error_details'] = $apiErrorDetails['error_details'] ?? [];
            $logContext['retryable'] = $apiErrorDetails['retryable'] ?? false;
        }

        // Log with appropriate level based on category
        $logMessage = sprintf(
            'Offer operation error: %s (%s)',
            $category,
            $exception->getMessage()
        );

        match ($category) {
            self::CATEGORY_AUTH, self::CATEGORY_SERVER => $this->logger->error($logMessage, $logContext),
            self::CATEGORY_RATE_LIMIT => $this->logger->warning($logMessage, $logContext),
            self::CATEGORY_NETWORK => $this->logger->warning($logMessage, $logContext),
            default => $this->logger->info($logMessage, $logContext),
        };
    }
}
