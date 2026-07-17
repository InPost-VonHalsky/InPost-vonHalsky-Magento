<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Api\AttachmentsService;
use Psr\Log\LoggerInterface;

class ImageAttachmentService
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Config $configHelper,
        private readonly AttachmentsService $attachmentsService
    ) {
    }

    /**
     * Upload all product images to InPost offer
     *
     * @param string $offerId InPost offer UUID
     * @param array $images Array of image data from product
     * @param string $language Language code (default: 'pl')
     * @param int $initialDelaySeconds Delay before starting uploads (for API propagation)
     * @param int $maxRetries Maximum retry attempts per image (default: 3)
     * @return array Results with success/failure per image
     */
    public function uploadProductImages(
        string $offerId,
        array $images,
        string $language = 'pl',
        int $initialDelaySeconds = 2,
        int $maxRetries = 3
    ): array {
        $results = [];

        if ($images === []) {
            $this->logger->info('No images to upload', ['offer_id' => $offerId]);
            return $results;
        }

        // Fetch existing attachments to skip duplicates
        $existingAttachments = [];
        try {
            $existingAttachments = $this->getExistingAttachments($offerId, 'IMAGE');
        } catch (\Exception $e) {
            $this->logger->warning('Failed to fetch existing attachments, will attempt all uploads', [
                'offer_id' => $offerId,
                'error' => $e->getMessage()
            ]);
        }

        // Add initial delay to allow API propagation after offer creation
        if ($initialDelaySeconds > 0) {
            $this->logger->info('Waiting for API propagation before image upload', [
                'offer_id' => $offerId,
                'delay_seconds' => $initialDelaySeconds
            ]);
            sleep($initialDelaySeconds);
        }

        $skippedCount = 0;

        foreach ($images as $index => $imageData) {
            try {
                $imageUrl = $imageData['url'] ?? null;
                $filename = basename($imageData['file'] ?? 'product-image.jpg');

                if (!$imageUrl) {
                    $this->logger->warning('Image data missing URL', [
                        'offer_id' => $offerId,
                        'image_index' => $index,
                        'image_data' => $imageData
                    ]);
                    continue;
                }

                // Skip if image already exists in InPost
                if (isset($existingAttachments[$filename])) {
                    $this->logger->info('Image already exists, skipping upload', [
                        'offer_id' => $offerId,
                        'filename' => $filename,
                        'existing_attachment_id' => $existingAttachments[$filename]['id']
                    ]);

                    $results[] = [
                        'image_url' => $imageUrl,
                        'image_file' => $filename,
                        'position' => $imageData['position'] ?? 0,
                        'success' => true,
                        'already_exists' => true,
                        'attachment_id' => $existingAttachments[$filename]['id']
                    ];
                    $skippedCount++;
                    continue;
                }

                // Try upload with retry logic
                $uploadResult = $this->uploadSingleImageWithRetry(
                    $offerId,
                    $imageUrl,
                    $imageData,
                    $language,
                    $maxRetries
                );

                $results[] = $uploadResult;

            } catch (\Exception $e) {
                $results[] = [
                    'image_url' => $imageUrl ?? 'unknown',
                    'image_file' => $imageData['file'] ?? 'unknown',
                    'position' => $imageData['position'] ?? 0,
                    'success' => false,
                    'error' => $e->getMessage()
                ];

                $this->logger->error('Image upload failed', [
                    'offer_id' => $offerId,
                    'image_url' => $imageUrl ?? 'unknown',
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }
        }

        $successCount = count(array_filter($results, fn($r) => ($r['success'] ?? false) && !($r['already_exists'] ?? false)));
        $totalCount = count($results);

        $this->logger->info('Image upload batch completed', [
            'offer_id' => $offerId,
            'total_images' => $totalCount,
            'successful' => $successCount,
            'already_exists' => $skippedCount,
            'failed' => $totalCount - $successCount - $skippedCount
        ]);

        return $results;
    }

    /**
     * Upload image using AttachmentsService (SDK-based)
     *
     * @param string $offerId InPost offer UUID
     * @param string $localFilePath Absolute path to local image file
     * @param string $language Language code (default: 'pl')
     * @return array Upload result with success/failure/error details
     * @throws \Exception
     */
    private function uploadImageRawHttp(
        string $offerId,
        string $localFilePath,
        string $language
    ): array {
        return $this->attachmentsService->uploadAttachment($offerId, $localFilePath, $language, 'IMAGE');
    }

    /**
     * Fetch existing attachments from InPost API
     *
     * @param string $offerId InPost offer UUID
     * @param string $attachmentType Filter by type (IMAGE, VIDEO, etc.)
     * @return array Map of filename => attachment data
     */
    public function getExistingAttachments(string $offerId, string $attachmentType = 'IMAGE'): array
    {
        $attachments = $this->attachmentsService->listAttachments($offerId, 'pl');

        // Build map: filename => attachment data (filtered by type)
        $existingMap = [];
        foreach ($attachments as $attachment) {
            if (($attachment['attachmentType'] ?? '') === $attachmentType) {
                $filename = $attachment['name'] ?? '';
                if ($filename !== '') {
                    $existingMap[$filename] = $attachment;
                }
            }
        }

        $this->logger->info('Fetched existing attachments', [
            'offer_id' => $offerId,
            'attachment_type' => $attachmentType,
            'total_found' => count($existingMap)
        ]);

        return $existingMap;
    }

    /**
     * Upload single image with retry logic and exponential backoff
     *
     * @param string $offerId InPost offer UUID
     * @param string $imageUrl Image URL to download and upload
     * @param array $imageData Full image metadata
     * @param string $language Language code
     * @param int $maxRetries Maximum retry attempts
     * @return array Upload result with success/failure details
     */
    private function uploadSingleImageWithRetry(
        string $offerId,
        string $imageUrl,
        array $imageData,
        string $language,
        int $maxRetries
    ): array {
        $attempt = 0;
        $lastError = null;
        $filename = basename($imageData['file'] ?? 'product-image.jpg');

        while ($attempt < $maxRetries) {
            $attempt++;

            try {
                $this->logger->info('Image upload attempt', [
                    'offer_id' => $offerId,
                    'image_url' => $imageUrl,
                    'attempt' => $attempt,
                    'max_retries' => $maxRetries
                ]);

                // Get actual file path (prefer local file for efficiency)
                $localFilePath = $this->getLocalFilePath($imageUrl);

                if (!$localFilePath || !file_exists($localFilePath)) {
                    throw new \Exception("Image file not found: {$imageUrl}");
                }

                // Upload via raw HTTP (proven working method)
                $result = $this->uploadImageRawHttp($offerId, $localFilePath, $language);

                $statusCode = $result['response']['http_code'] ?? 0;

                // Check for success
                if ($result['success'] ?? false) {
                    $this->logger->info('Image upload successful', [
                        'offer_id' => $offerId,
                        'image_url' => $imageUrl,
                        'attempt' => $attempt,
                        'attachment_id' => $result['attachment_id'],
                        'command_id' => $result['command_id'] ?? null,
                        'async_status' => $result['async_status'] ?? null
                    ]);

                    return [
                        'image_url' => $imageUrl,
                        'image_file' => $imageData['file'] ?? 'unknown',
                        'position' => $imageData['position'] ?? 0,
                        'success' => true,
                        'attachment_id' => $result['attachment_id'],
                        'command_id' => $result['command_id'] ?? null,
                        'async_status' => $result['async_status'] ?? null,
                        'attempts' => $attempt,
                        'response' => $result
                    ];
                }

                // Check for 409 Conflict - image already exists (treat as success)
                if ($statusCode === 409) {
                    $this->logger->info('Image already exists (409 Conflict)', [
                        'offer_id' => $offerId,
                        'image_url' => $imageUrl,
                        'status_code' => 409
                    ]);

                    return [
                        'image_url' => $imageUrl,
                        'image_file' => $imageData['file'] ?? 'unknown',
                        'position' => $imageData['position'] ?? 0,
                        'success' => true,
                        'attachment_id' => null,
                        'attempts' => $attempt,
                        'response' => $result,
                        'already_exists' => true
                    ];
                }

                // Upload failed - log error
                $errorMessage = $result['error'] ?? 'Unknown error';
                $asyncStatus = $result['async_status'] ?? null;

                $this->logger->error('Image upload failed - API returned error', [
                    'offer_id' => $offerId,
                    'image_url' => $imageUrl,
                    'attempt' => $attempt,
                    'http_code' => $statusCode,
                    'async_status' => $asyncStatus,
                    'error_message' => $errorMessage,
                    'command_id' => $result['command_id'] ?? null,
                    'full_api_response' => $result
                ]);

                // Check if this is a permanent failure from InPost API
                $isPermanentFailure = ($asyncStatus === 'FAILURE');

                if ($isPermanentFailure) {
                    $this->logger->warning('Image upload permanently rejected by InPost API', [
                        'offer_id' => $offerId,
                        'image_url' => $imageUrl,
                        'async_status' => $asyncStatus,
                        'command_id' => $result['command_id'] ?? null,
                        'note' => 'InPost returned FAILURE status - not retrying (permanent failure)'
                    ]);
                    $lastError = new \Exception(
                        'InPost API rejected image upload (status: FAILURE). ' . $errorMessage
                    );
                    break; // Don't retry permanent failures
                }

                $lastError = new \Exception($errorMessage);

                // If we have retries left and this is a retryable error, wait and retry
                if ($attempt < $maxRetries && $this->isRetryableError($result)) {
                    $delaySeconds = $this->calculateBackoffDelay($attempt);
                    $this->logger->info('Retrying image upload after delay', [
                        'offer_id' => $offerId,
                        'image_url' => $imageUrl,
                        'delay_seconds' => $delaySeconds,
                        'next_attempt' => $attempt + 1
                    ]);
                    sleep($delaySeconds);
                    continue;
                }

                // Not retryable or out of retries
                break;

            } catch (\Exception $e) {
                $lastError = $e;

                $this->logger->error('Image upload exception', [
                    'offer_id' => $offerId,
                    'image_url' => $imageUrl,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);

                // Retry on exception if we have retries left
                if ($attempt < $maxRetries) {
                    $delaySeconds = $this->calculateBackoffDelay($attempt);
                    $this->logger->info('Retrying after exception', [
                        'offer_id' => $offerId,
                        'delay_seconds' => $delaySeconds,
                        'next_attempt' => $attempt + 1
                    ]);
                    sleep($delaySeconds);
                    continue;
                }

                break;
            }
        }

        // All retries exhausted, return failure
        return [
            'image_url' => $imageUrl,
            'image_file' => $imageData['file'] ?? 'unknown',
            'position' => $imageData['position'] ?? 0,
            'success' => false,
            'attempts' => $attempt,
            'error' => $lastError instanceof \Exception ? $lastError->getMessage() : 'Unknown error after all retries'
        ];
    }

    /**
     * Check if error is retryable (timing, network, temporary issues)
     *
     * @param array $apiResult API response result from uploadImageRawHttp()
     * @return bool True if error is retryable
     */
    private function isRetryableError(array $apiResult): bool
    {
        // Extract HTTP status code from raw HTTP response structure
        $httpCode = $apiResult['response']['http_code'] ?? 0;
        $errorMessage = strtolower($apiResult['error'] ?? '');

        // Retryable HTTP status codes
        $retryableHttpCodes = [
            408, // Request Timeout
            429, // Too Many Requests
            500, // Internal Server Error
            502, // Bad Gateway
            503, // Service Unavailable
            504  // Gateway Timeout
        ];

        if (in_array($httpCode, $retryableHttpCodes)) {
            return true;
        }

        // Retryable error messages (timing issues)
        $retryableMessages = [
            'not found',
            'timeout',
            'temporary',
            'try again',
            'unavailable'
        ];

        foreach ($retryableMessages as $pattern) {
            if (str_contains($errorMessage, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calculate exponential backoff delay
     *
     * @param int $attempt Current attempt number (1-based)
     * @return int Delay in seconds
     */
    private function calculateBackoffDelay(int $attempt): int
    {
        // Exponential backoff: 2^attempt seconds (2s, 4s, 8s, ...)
        // Cap at 10 seconds to avoid excessive delays
        return min(2 ** $attempt, 10);
    }

    /**
     * Get local file path from Magento media URL
     *
     * @param string $url Image URL (can be full URL or relative path)
     * @return string|null Local file path or null if not found
     */
    private function getLocalFilePath(string $url): ?string
    {
        // Extract media path from URL
        if (preg_match('#/media/(.+)$#', $url, $matches)) {
            $relativePath = $matches[1];
            $localPath = BP . '/pub/media/' . $relativePath;

            if (file_exists($localPath) && is_readable($localPath)) {
                $this->logger->debug('Found local file path', [
                    'url' => $url,
                    'local_path' => $localPath
                ]);
                return $localPath;
            }
        }

        $this->logger->warning('Could not resolve local file path', [
            'url' => $url
        ]);

        return null;
    }
}
