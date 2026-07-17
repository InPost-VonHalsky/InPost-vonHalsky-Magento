<?php

declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Api;

use InpostApi\Api\OfferAttachmentsApi;

/**
 * SDK-based attachment service with deduplication support.
 * 
 * Uses InPost SDK's OfferAttachmentsApi for upload and list operations.
 * Implements pre-upload check to avoid duplicate attachments.
 */
class AttachmentsService extends ApiServiceAbstract
{
    private const MAX_LIST_LIMIT = 30;

    /**
     * Get SDK API instance for attachments
     */
    private function getAttachmentsApi(): OfferAttachmentsApi
    {
        return new OfferAttachmentsApi(
            $this->getHttpClient(),
            $this->getApiConfiguration()
        );
    }

    /**
     * List all attachments for an offer
     *
     * @param string $offerId InPost offer ID
     * @param string $language Language code (e.g., 'pl')
     * @return array Array of attachments with id, name, type, url
     */
    public function listAttachments(string $offerId, string $language = 'pl'): array
    {
        $result = $this->executeApiCall(
            'List attachments',
            $this->buildLogContext(['offer_id' => $offerId, 'language' => $language]),
            function () use ($offerId, $language) {
                return $this->getAttachmentsApi()->getOffersAttachmentsByOfferIdV1WithHttpInfo(
                    $this->getOrganizationId(),
                    $offerId,
                    $language,
                    self::MAX_LIST_LIMIT,
                    0
                );
            }
        );

        if (!$result['success']) {
            return [];
        }

        $attachments = [];
        $data = $result['data'];
        
        if ($data && method_exists($data, 'getData')) {
            foreach ($data->getData() as $attachment) {
                $attachments[] = [
                    'id' => method_exists($attachment, 'getId') ? $attachment->getId() : null,
                    'name' => method_exists($attachment, 'getName') ? $attachment->getName() : null,
                    'type' => method_exists($attachment, 'getAttachmentType') ? $attachment->getAttachmentType() : null,
                    'url' => method_exists($attachment, 'getUrl') ? $attachment->getUrl() : null,
                ];
            }
        }

        return $attachments;
    }

    /**
     * Get existing attachment filenames for an offer
     *
     * @param string $offerId InPost offer ID
     * @param string $language Language code
     * @return array<string, string> Map of filename => attachment_id
     */
    public function getExistingFilenames(string $offerId, string $language = 'pl'): array
    {
        $attachments = $this->listAttachments($offerId, $language);
        $filenames = [];
        
        foreach ($attachments as $attachment) {
            if (!empty($attachment['name'])) {
                $filenames[$attachment['name']] = $attachment['id'];
            }
        }
        
        return $filenames;
    }

    /**
     * Check if attachment with given filename already exists
     *
     * @param string $offerId InPost offer ID
     * @param string $filename Filename to check
     * @param string $language Language code
     * @return string|null Attachment ID if exists, null otherwise
     */
    public function findExistingAttachment(string $offerId, string $filename, string $language = 'pl'): ?string
    {
        $existingFilenames = $this->getExistingFilenames($offerId, $language);
        return $existingFilenames[$filename] ?? null;
    }

    /**
     * Upload attachment (raw upload without deduplication check)
     *
     * BYPASS SDK: SDK has bug where file content is not sent in multipart request.
     * Using direct Guzzle multipart upload instead (same fix as PrestaShop module).
     *
     * @param string $offerId InPost offer ID
     * @param string $filePath Local file path
     * @param string $language Language code
     * @param string $type Attachment type (IMAGE, MANUAL, etc.)
     * @return array Result with success, command_id, status, response
     */
    public function uploadAttachment(
        string $offerId,
        string $filePath,
        string $language = 'pl',
        string $type = 'IMAGE'
    ): array {
        if (!file_exists($filePath)) {
            return [
                'success' => false,
                'error' => "File not found: {$filePath}",
                'skipped' => false,
            ];
        }

        $filename = basename($filePath);
        $orgId = $this->getOrganizationId();

        $logContext = $this->buildLogContext([
            'offer_id' => $offerId,
            'filename' => $filename,
            'language' => $language,
            'type' => $type,
        ]);

        // BYPASS SDK: Direct Guzzle multipart upload
        $apiUrl = rtrim($this->configHelper->getApiUrl(), '/');
        $url = sprintf(
            '%s/v1/organizations/%s/offers/%s/attachments?attachmentType=%s',
            $apiUrl,
            $orgId,
            $offerId,
            $type
        );

        $this->logger->info('Starting upload attachment (Guzzle bypass)', array_merge($logContext, ['url' => $url]));

        try {
            $fileHandle = fopen($filePath, 'r');
            $client = new \GuzzleHttp\Client();
            $response = $client->request('POST', $url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->oAuth2Service->getValidAccessToken(),
                    'Accept' => 'application/json',
                    'Accept-Language' => $language,
                ],
                'multipart' => [
                    [
                        'name' => 'file',
                        'contents' => $fileHandle,
                        'filename' => $filename,
                        'headers' => ['Content-Type' => mime_content_type($filePath)],
                    ],
                    [
                        'name' => 'filename',
                        'contents' => $filename,
                    ],
                ],
            ]);

            $statusCode = $response->getStatusCode();
            $body = json_decode($response->getBody()->getContents(), true);

            $commandId = $body['commandId'] ?? null;
            $status = $body['status'] ?? null;
            $attachmentId = $body['id'] ?? null;

            $this->logger->info('Upload attachment completed successfully', array_merge($logContext, [
                'status_code' => $statusCode,
                'command_id' => $commandId,
                'command_status' => $status,
                'attachment_id' => $attachmentId,
            ]));

            // NOTE: InPost async API returns status "FAILURE" even when upload succeeds.
            // The FAILURE status refers to command execution, not the upload itself.
            // HTTP 202 means the request was accepted - verify by listing attachments if needed.
            $httpSuccess = $statusCode === 200 || $statusCode === 201 || $statusCode === 202;

            // If HTTP was successful but no attachment_id, try to find it by listing
            if ($httpSuccess && $attachmentId === null) {
                $existingId = $this->findExistingAttachment($offerId, $filename, $language);
                if ($existingId !== null) {
                    $attachmentId = $existingId;
                    $this->logger->info('Found attachment ID via list after upload', [
                        'offer_id' => $offerId,
                        'filename' => $filename,
                        'attachment_id' => $attachmentId,
                    ]);
                }
            }

            return [
                'success' => $httpSuccess,
                'attachment_id' => $attachmentId,
                'command_id' => $commandId,
                'async_status' => $status,
                'skipped' => false,
                'filename' => $filename,
                'response' => [
                    'http_code' => $statusCode,
                    'body' => $body,
                ],
            ];
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $statusCode = $e->hasResponse() ? $e->getResponse()->getStatusCode() : 0;
            $errorBody = $e->hasResponse() ? $e->getResponse()->getBody()->getContents() : '';

            $this->logger->error('Upload attachment failed', array_merge($logContext, [
                'status_code' => $statusCode,
                'error' => $e->getMessage(),
                'response_body' => $errorBody,
            ]));

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'skipped' => false,
                'response' => [
                    'http_code' => $statusCode,
                    'body' => $errorBody,
                ],
            ];
        } catch (\Exception $e) {
            $this->logger->error('Upload attachment exception', array_merge($logContext, [
                'error' => $e->getMessage(),
            ]));

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'skipped' => false,
            ];
        }
    }

    /**
     * Upload attachment only if it doesn't already exist (deduplication)
     *
     * This is the recommended method for production use. It:
     * 1. Lists existing attachments for the offer
     * 2. Checks if filename already exists
     * 3. Skips upload if duplicate, proceeds if new
     *
     * @param string $offerId InPost offer ID
     * @param string $filePath Local file path
     * @param string $language Language code
     * @param string $type Attachment type
     * @return array Result with success, skipped flag, existing_id if duplicate
     */
    public function uploadIfNotExists(
        string $offerId,
        string $filePath,
        string $language = 'pl',
        string $type = 'IMAGE'
    ): array {
        if (!file_exists($filePath)) {
            return [
                'success' => false,
                'error' => "File not found: {$filePath}",
                'skipped' => false,
            ];
        }

        $filename = basename($filePath);

        // Check if attachment already exists
        $existingId = $this->findExistingAttachment($offerId, $filename, $language);
        
        if ($existingId !== null) {
            $this->logger->info('Attachment already exists, skipping upload', [
                'offer_id' => $offerId,
                'filename' => $filename,
                'existing_id' => $existingId,
            ]);

            return [
                'success' => true,
                'skipped' => true,
                'existing_id' => $existingId,
                'filename' => $filename,
                'message' => 'Attachment already exists',
            ];
        }

        // Proceed with upload
        return $this->uploadAttachment($offerId, $filePath, $language, $type);
    }

    /**
     * Upload multiple attachments with deduplication
     *
     * Efficiently handles multiple files by:
     * 1. Listing existing attachments once
     * 2. Checking each file against the list
     * 3. Only uploading new files
     *
     * @param string $offerId InPost offer ID
     * @param array $filePaths Array of local file paths
     * @param string $language Language code
     * @param string $type Attachment type
     * @return array Results for each file
     */
    public function uploadMultipleIfNotExist(
        string $offerId,
        array $filePaths,
        string $language = 'pl',
        string $type = 'IMAGE'
    ): array {
        // Get existing filenames once (optimization)
        $existingFilenames = $this->getExistingFilenames($offerId, $language);
        
        $results = [];
        $uploadCount = 0;
        $skipCount = 0;

        foreach ($filePaths as $filePath) {
            if (!file_exists($filePath)) {
                $results[] = [
                    'success' => false,
                    'error' => "File not found: {$filePath}",
                    'skipped' => false,
                ];
                continue;
            }

            $filename = basename($filePath);

            // Check against pre-fetched list
            if (isset($existingFilenames[$filename])) {
                $this->logger->debug('Skipping existing attachment', [
                    'offer_id' => $offerId,
                    'filename' => $filename,
                ]);

                $results[] = [
                    'success' => true,
                    'skipped' => true,
                    'existing_id' => $existingFilenames[$filename],
                    'filename' => $filename,
                ];
                $skipCount++;
                continue;
            }

            // Upload new file
            $uploadResult = $this->uploadAttachment($offerId, $filePath, $language, $type);
            $results[] = $uploadResult;
            
            if ($uploadResult['success']) {
                $uploadCount++;
            }
        }

        $this->logger->info('Batch upload completed', [
            'offer_id' => $offerId,
            'total_files' => count($filePaths),
            'uploaded' => $uploadCount,
            'skipped' => $skipCount,
        ]);

        return $results;
    }
}
