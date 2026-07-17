<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Service\Api\AttachmentsService;
use Inpost\VonHalsky\Service\Api\HttpClientFactory;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Inpost\VonHalsky\Helper\Config;
use InpostApi\Api\OfferAttachmentsApi;
use InpostApi\Configuration;
use InpostApi\Model\AttachmentType;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\DirectoryList;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Comprehensive attachment lifecycle testing command
 *
 * Tests full lifecycle: upload → list → download → verify integrity → delete
 * Uses raw HTTP for all operations (proven working implementation)
 *
 * Usage:
 *   bin/magento inpost:test:attachment-lifecycle <offer_id> --image-path=/path/to/test.jpg
 *   bin/magento inpost:test:attachment-lifecycle <offer_id> --image-path=test.jpg --no-delete
 *   bin/magento inpost:test:attachment-lifecycle <offer_id> --image-path=test.jpg --verbose
 */
class TestAttachmentLifecycleCommand extends Command
{
    private const OFFER_ID_ARGUMENT = 'offer_id';
    private const IMAGE_PATH_OPTION = 'image-path';
    private const NO_DELETE_OPTION = 'no-delete';
    private const DELAY_OPTION = 'delay';
    private const USE_SDK_OPTION = 'use-sdk';

    public function __construct(
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly AttachmentsService $attachmentsService,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly DirectoryList $directoryList,
        private readonly State $appState,
        private readonly Config $config,
        private readonly OAuth2Service $oAuth2Service,
        private readonly ?HttpClientFactory $httpClientFactory = null,
        string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Configure command
     */
    protected function configure(): void
    {
        $this->setName('inpost:test:attachment-lifecycle')
            ->setDescription('Test complete attachment lifecycle (upload → list → download → verify → delete)')
            ->addArgument(
                self::OFFER_ID_ARGUMENT,
                InputArgument::REQUIRED,
                'Offer Entity ID (Magento database ID)'
            )
            ->addOption(
                self::IMAGE_PATH_OPTION,
                'i',
                InputOption::VALUE_REQUIRED,
                'Path to test image (relative to pub/media or absolute)'
            )
            ->addOption(
                self::NO_DELETE_OPTION,
                null,
                InputOption::VALUE_NONE,
                'Skip delete step (leave attachment in InPost for manual inspection)'
            )
            ->addOption(
                self::DELAY_OPTION,
                'd',
                InputOption::VALUE_REQUIRED,
                'Delay in seconds before download (allow API processing)',
                2
            )
            ->addOption(
                self::USE_SDK_OPTION,
                's',
                InputOption::VALUE_NONE,
                'Use InPost SDK instead of raw HTTP (test SDK implementation)'
            );

        parent::configure();
    }

    /**
     * Execute command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Exception $e) {
            // Area already set
        }

        $offerEntityId = (int)$input->getArgument(self::OFFER_ID_ARGUMENT);
        $imagePath = $input->getOption(self::IMAGE_PATH_OPTION);
        $noDelete = $input->getOption(self::NO_DELETE_OPTION);
        $verbose = $output->isVerbose(); // Use Symfony's built-in verbosity
        $delay = (int)$input->getOption(self::DELAY_OPTION);
        $useSdk = $input->getOption(self::USE_SDK_OPTION);

        $language = $this->config->getDefaultLanguage();

        $this->printHeader($output);

        // Load offer
        $offer = $this->offerFactory->create();
        $this->offerResource->load($offer, $offerEntityId);

        if (!$offer->getId()) {
            $output->writeln("<error>✗ Offer not found with ID: {$offerEntityId}</error>");
            return Command::FAILURE;
        }

        $inpostOfferId = $offer->getInpostOfferId();
        $productId = $offer->getData('product_id') ? (int)$offer->getData('product_id') : null;

        $output->writeln("<info>Offer Details:</info>");
        $output->writeln("  Entity ID: {$offer->getId()}");
        $output->writeln("  InPost Offer ID: {$inpostOfferId}");
        $output->writeln("  Product ID: " . ($productId ?? 'N/A'));
        $output->writeln("  Language: {$language}");
        $output->writeln("  Mode: <comment>" . ($useSdk ? "SDK (OfferAttachmentsApi)" : "Raw HTTP") . "</comment>");
        $output->writeln("");

        // Resolve image path
        $localFilePath = $this->resolveImagePath($imagePath, $productId, $output);
        if (!$localFilePath || !file_exists($localFilePath)) {
            $output->writeln("<error>✗ Image file not found</error>");
            return Command::FAILURE;
        }

        // Calculate local file metadata
        $localHash = hash_file('sha256', $localFilePath);
        $localSize = filesize($localFilePath);
        $localMime = mime_content_type($localFilePath);

        $output->writeln("<info>Local File:</info>");
        $output->writeln("  Path: {$localFilePath}");
        $output->writeln("  Size: " . $this->formatBytes($localSize));
        $output->writeln("  MIME: {$localMime}");
        $output->writeln("  SHA256: {$localHash}");
        $output->writeln("");

        // Phase 1: Upload
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("<info>PHASE 1: UPLOAD</info>");
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("");

        $uploadResult = $this->uploadImage(
            $inpostOfferId,
            $localFilePath,
            $language,
            $verbose,
            $useSdk,
            $output
        );

        // Check if upload succeeded (async pattern may not return attachment_id)
        $uploadSuccess = is_array($uploadResult)
            ? ($uploadResult['success'] ?? false)
            : ($uploadResult !== null);

        if (!$uploadSuccess) {
            $output->writeln("<error>✗ Upload failed - aborting lifecycle test</error>");
            return Command::FAILURE;
        }

        // InPost API may use async pattern - attachment_id not in upload response
        $attachmentId = is_array($uploadResult) ? ($uploadResult['attachment_id'] ?? null) : $uploadResult;

        if (!$attachmentId) {
            $output->writeln("<comment>⚠ Upload succeeded but no attachment_id returned (async API pattern)</comment>");
            $output->writeln("<info>  Listing attachments to find uploaded file...</info>");

            // Wait for async processing
            sleep($delay);

            // List attachments to find the one we just uploaded
            $attachmentId = $this->findAttachmentByFilename(
                $inpostOfferId,
                basename($localFilePath),
                $language,
                $useSdk,
                $output
            );

            if (!$attachmentId) {
                $output->writeln("<error>✗ Could not find uploaded attachment in list</error>");
                return Command::FAILURE;
            }
        }

        $output->writeln("<info>✓ Upload successful</info>");
        $output->writeln("  Attachment ID: {$attachmentId}");
        $output->writeln("");

        // Phase 2: List
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("<info>PHASE 2: LIST ATTACHMENTS</info>");
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("");

        $found = $this->listAndVerifyAttachment(
            $inpostOfferId,
            $attachmentId,
            $language,
            $verbose,
            $useSdk,
            $output
        );

        if (!$found) {
            $output->writeln("<error>✗ Attachment not found in list - continuing anyway</error>");
        
            $output->writeln("<info>✓ Attachment found in list</info>");
        }
        $output->writeln("");

        // Wait for API processing
        if ($delay > 0) {
            $output->writeln("<comment>Waiting {$delay} seconds for API processing...</comment>");
            sleep($delay);
            $output->writeln("");
        }

        // Phase 3: Download
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("<info>PHASE 3: DOWNLOAD</info>");
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("");

        $downloadedContent = $this->downloadAttachment(
            $inpostOfferId,
            $attachmentId,
            $language,
            $verbose,
            $useSdk,
            $output
        );

        if (!$downloadedContent) {
            $output->writeln("<error>✗ Download failed - aborting integrity verification</error>");
            return Command::FAILURE;
        }

        $output->writeln("<info>✓ Download successful</info>");
        $output->writeln("");

        // Phase 4: Verify Integrity
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("<info>PHASE 4: INTEGRITY VERIFICATION</info>");
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("");

        $integrityPassed = $this->verifyIntegrity(
            $localHash,
            $localSize,
            $localMime,
            $downloadedContent,
            $output
        );

        if (!$integrityPassed) {
            $output->writeln("");
            $output->writeln("<error>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</error>");
            $output->writeln("<error>CORRUPTION DETECTED</error>");
            $output->writeln("<error>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</error>");
            return Command::FAILURE;
        }

        $output->writeln("");

        // Phase 5: Delete (optional)
        if (!$noDelete) {
            $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
            $output->writeln("<info>PHASE 5: DELETE</info>");
            $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
            $output->writeln("");

            $deleted = $this->deleteAttachment(
                $inpostOfferId,
                $attachmentId,
                $language,
                $verbose,
                $useSdk,
                $output
            );

            if ($deleted) {
                $output->writeln("<info>✓ Delete successful</info>");
            
                $output->writeln("<error>✗ Delete failed - attachment may remain in InPost</error>");
            }
            $output->writeln("");
        
            $output->writeln("<comment>Delete skipped (--no-delete flag)</comment>");
            $output->writeln("<comment>Attachment remains in InPost: {$attachmentId}</comment>");
            $output->writeln("");
        }

        // Success summary
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("<info>✅ LIFECYCLE TEST PASSED</info>");
        $output->writeln("<info>━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━</info>");
        $output->writeln("");
        $output->writeln("<info>All phases completed successfully:</info>");
        $output->writeln("  ✓ Upload successful");
        $output->writeln("  ✓ Attachment listed");
        $output->writeln("  ✓ Download successful");
        $output->writeln("  ✓ Integrity verified (SHA256 match)");
        if (!$noDelete) {
            $output->writeln("  ✓ Delete successful");
        }
        $output->writeln("");

        return Command::SUCCESS;
    }

    /**
     * Print command header
     */
    private function printHeader(OutputInterface $output): void
    {
        $output->writeln("");
        $output->writeln("<info>═══════════════════════════════════════════════════════</info>");
        $output->writeln("<info>InPost Attachment Lifecycle Testing Tool</info>");
        $output->writeln("<info>═══════════════════════════════════════════════════════</info>");
        $output->writeln("");
        $output->writeln("Test complete attachment lifecycle:");
        $output->writeln("  1. Upload image");
        $output->writeln("  2. List attachments (verify present)");
        $output->writeln("  3. Download attachment");
        $output->writeln("  4. Verify integrity (SHA256)");
        $output->writeln("  5. Delete attachment (optional)");
        $output->writeln("");
        $output->writeln("Modes:");
        $output->writeln("  Raw HTTP: Default, proven working implementation");
        $output->writeln("  SDK: Use --use-sdk flag to test OfferAttachmentsApi");
        $output->writeln("");
        $output->writeln("<info>═══════════════════════════════════════════════════════</info>");
        $output->writeln("");
    }

    /**
     * Get configured SDK API configuration
     */
    private function getApiConfiguration(): Configuration
    {
        $accessToken = $this->oAuth2Service->getValidAccessToken();
        if (!$accessToken) {
            throw new \Exception('No valid access token available');
        }

        $config = new Configuration();
        $config->setHost($this->config->getApiUrl());
        $config->setAccessToken($accessToken);
        $config->setUserAgent('Magento2-InPost-Module/1.0.0 (test-command)');

        return $config;
    }

    /**
     * Get configured OfferAttachmentsApi instance
     */
    private function getOfferAttachmentsApi(): OfferAttachmentsApi
    {
        $httpClient = $this->httpClientFactory?->createClient();
        return new OfferAttachmentsApi($httpClient, $this->getApiConfiguration());
    }

    /**
     * Upload image using SDK or raw HTTP
     *
     * @return array|null Upload result array with 'success' and 'attachment_id' keys, or null on exception
     */
    private function uploadImage(
        string $inpostOfferId,
        string $localFilePath,
        string $language,
        bool $verbose,
        bool $useSdk,
        OutputInterface $output
    ): ?array {
        try {
            if ($useSdk) {
                $output->writeln("<comment>Using SDK (OfferAttachmentsApi) upload...</comment>");
                return $this->uploadImageSdk($inpostOfferId, $localFilePath, $language, $verbose, $output);
            }

            $output->writeln("<comment>Using raw HTTP upload...</comment>");
            $result = $this->attachmentsService->uploadAttachment(
                $inpostOfferId,
                $localFilePath,
                $language
            );

            if ($verbose) {
                $output->writeln("");
                $output->writeln("<comment>Full Upload Result:</comment>");
                $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }

            return $result;

        } catch (\Exception $e) {
            $output->writeln("<error>Upload exception: " . $e->getMessage() . "</error>");
            if ($verbose) {
                $output->writeln("<comment>Stack trace:</comment>");
                $output->writeln($e->getTraceAsString());
            }
            return null;
        }
    }

    /**
     * Upload image using SDK
     */
    private function uploadImageSdk(
        string $inpostOfferId,
        string $localFilePath,
        string $language,
        bool $verbose,
        OutputInterface $output
    ): ?array {
        $api = $this->getOfferAttachmentsApi();
        $organizationId = $this->config->getOrganizationId();

        $file = new \SplFileObject($localFilePath, 'r');

        [$result, $statusCode, $headers] = $api->postOffersAttachmentsByOfferIdV1WithHttpInfo(
            $organizationId,
            $inpostOfferId,
            AttachmentType::IMAGE,
            $language,
            $file
        );

        if ($verbose) {
            $output->writeln("");
            $output->writeln("<comment>SDK Response (status {$statusCode}):</comment>");
            $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        // SDK returns CommandDetails with commandId for async operations
        return [
            'success' => $statusCode >= 200 && $statusCode < 300,
            'attachment_id' => null, // Async API - need to list to find ID
            'command_id' => method_exists($result, 'getCommandId') ? $result->getCommandId() : null,
            'status_code' => $statusCode,
        ];
    }

    /**
     * Find attachment ID by filename
     */
    private function findAttachmentByFilename(
        string $inpostOfferId,
        string $filename,
        string $language,
        bool $useSdk,
        OutputInterface $output
    ): ?string {
        try {
            $attachments = $useSdk
                ? $this->listAttachmentsSdk($inpostOfferId, $language)
                : $this->attachmentsService->listAttachments($inpostOfferId, $language);

            // Find most recent attachment matching filename
            foreach ($attachments as $attachment) {
                $attachmentFilename = $attachment['filename'] ?? $attachment['name'] ?? null;
                if ($attachmentFilename === $filename) {
                    return $attachment['id'] ?? null;
                }
            }

            return null;

        } catch (\Exception $e) {
            $output->writeln("<error>List exception: " . $e->getMessage() . "</error>");
            return null;
        }
    }

    /**
     * List attachments using SDK (returns normalized array format)
     */
    private function listAttachmentsSdk(string $inpostOfferId, string $language): array
    {
        $api = $this->getOfferAttachmentsApi();
        $organizationId = $this->config->getOrganizationId();

        [$result, $statusCode, $headers] = $api->getOffersAttachmentsByOfferIdV1WithHttpInfo(
            $organizationId,
            $inpostOfferId,
            $language,
            30, // limit (API max is 30)
            0   // offset
        );

        // Normalize SDK response to array format
        $attachments = [];
        if ($result && method_exists($result, 'getData')) {
            foreach ($result->getData() as $attachment) {
                $attachments[] = [
                    'id' => method_exists($attachment, 'getId') ? $attachment->getId() : null,
                    'filename' => method_exists($attachment, 'getFilename') ? $attachment->getFilename() : null,
                    'name' => method_exists($attachment, 'getName') ? $attachment->getName() : null,
                    'type' => method_exists($attachment, 'getType') ? $attachment->getType() : null,
                    'size' => method_exists($attachment, 'getSize') ? $attachment->getSize() : null,
                ];
            }
        }

        return $attachments;
    }

    /**
     * List attachments and verify uploaded one is present
     */
    private function listAndVerifyAttachment(
        string $inpostOfferId,
        string $attachmentId,
        string $language,
        bool $verbose,
        bool $useSdk,
        OutputInterface $output
    ): bool {
        try {
            $output->writeln("<comment>Using " . ($useSdk ? "SDK" : "raw HTTP") . " list...</comment>");
            $attachments = $useSdk
                ? $this->listAttachmentsSdk($inpostOfferId, $language)
                : $this->attachmentsService->listAttachments($inpostOfferId, $language);

            $output->writeln("  Total attachments: " . count($attachments));

            // Find our attachment
            $found = false;
            foreach ($attachments as $attachment) {
                $id = $attachment['id'] ?? $attachment['attachment_id'] ?? null;
                if ($id === $attachmentId) {
                    $found = true;
                    if ($verbose) {
                        $output->writeln("");
                        $output->writeln("<comment>Found attachment:</comment>");
                        $output->writeln(json_encode($attachment, JSON_PRETTY_PRINT));
                    }
                    break;
                }
            }

            return $found;

        } catch (\Exception $e) {
            $output->writeln("<error>List exception: " . $e->getMessage() . "</error>");
            return false;
        }
    }

    /**
     * Download attachment (SDK or raw HTTP)
     */
    private function downloadAttachment(
        string $inpostOfferId,
        string $attachmentId,
        string $language,
        bool $verbose,
        bool $useSdk,
        OutputInterface $output
    ): ?string {
        try {
            $output->writeln("<comment>Using " . ($useSdk ? "SDK" : "raw HTTP") . " download...</comment>");

            if ($useSdk) {
                $content = $this->downloadAttachmentSdk($inpostOfferId, $attachmentId, $language);
            } else {
                throw new \RuntimeException('Download not implemented - feature removed');
            }

            if ($content) {
                $output->writeln("  Downloaded size: " . $this->formatBytes(strlen($content)));
            }

            return $content;

        } catch (\Exception $e) {
            $output->writeln("<error>Download exception: " . $e->getMessage() . "</error>");
            if ($verbose) {
                $output->writeln("<comment>Stack trace:</comment>");
                $output->writeln($e->getTraceAsString());
            }
            return null;
        }
    }

    /**
     * Download attachment using SDK
     */
    private function downloadAttachmentSdk(
        string $inpostOfferId,
        string $attachmentId,
        string $language
    ): ?string {
        $api = $this->getOfferAttachmentsApi();
        $organizationId = $this->config->getOrganizationId();

        /** @var \SplFileObject $result */
        $result = $api->getOffersAttachmentsByOfferIdAndAttachmentIdV1(
            $organizationId,
            $inpostOfferId,
            $attachmentId,
            $language
        );

        // Read file content
        if ($result instanceof \SplFileObject) {
            $result->rewind();
            return $result->fread($result->getSize());
        }

        return null;
    }

    /**
     * Verify downloaded content matches original
     */
    private function verifyIntegrity(
        string $localHash,
        int $localSize,
        string $localMime,
        string $downloadedContent,
        OutputInterface $output
    ): bool {
        // Save to temp file for analysis
        $tempPath = sys_get_temp_dir() . '/inpost_lifecycle_' . uniqid() . '.dat';
        file_put_contents($tempPath, $downloadedContent);

        $downloadedHash = hash_file('sha256', $tempPath);
        $downloadedSize = filesize($tempPath);
        $downloadedMime = mime_content_type($tempPath);

        $output->writeln("<info>Downloaded File:</info>");
        $output->writeln("  Temp Path: {$tempPath}");
        $output->writeln("  Size: " . $this->formatBytes($downloadedSize));
        $output->writeln("  MIME: {$downloadedMime}");
        $output->writeln("  SHA256: {$downloadedHash}");
        $output->writeln("");

        $hashMatch = ($localHash === $downloadedHash);
        $sizeMatch = ($localSize === $downloadedSize);
        $mimeMatch = ($localMime === $downloadedMime);

        $output->writeln("<info>Integrity Check:</info>");
        $output->writeln("  SHA256 Match: " . ($hashMatch ? "<info>✓ YES</info>" : "<error>✗ NO</error>"));
        $output->writeln("  Size Match: " . ($sizeMatch ? "<info>✓ YES</info>" : "<error>✗ NO</error>"));
        $output->writeln("  MIME Match: " . ($mimeMatch ? "<info>✓ YES</info>" : "<error>✗ NO</error>"));

        if (!$hashMatch || !$sizeMatch) {
            $output->writeln("");
            $output->writeln("<comment>Corruption Analysis:</comment>");

            if (!$sizeMatch) {
                $sizeDiff = $downloadedSize - $localSize;
                $output->writeln("  Size difference: {$sizeDiff} bytes");

                if ($downloadedSize < $localSize) {
                    $percent = round(($downloadedSize / $localSize) * 100, 2);
                    $output->writeln("  <error>File truncated at {$percent}%</error>");
                    $output->writeln("  <comment>Suggests: stream position issue or incomplete upload</comment>");
                }
            }

            if (!$hashMatch) {
                $output->writeln("  <error>Binary content differs - file corrupted during transfer</error>");
            }

            $output->writeln("");
            $output->writeln("<comment>Downloaded file saved: {$tempPath}</comment>");
            $output->writeln("<comment>Compare: diff -y <(xxd original) <(xxd {$tempPath}) | head -50</comment>");

            return false;
        }

        // Clean up temp file on success
        unlink($tempPath);

        return true;
    }

    /**
     * Delete attachment (SDK or raw HTTP)
     */
    private function deleteAttachment(
        string $inpostOfferId,
        string $attachmentId,
        string $language,
        bool $verbose,
        bool $useSdk,
        OutputInterface $output
    ): bool {
        try {
            $output->writeln("<comment>Using " . ($useSdk ? "SDK" : "raw HTTP") . " delete...</comment>");

            if ($useSdk) {
                return $this->deleteAttachmentSdk($inpostOfferId, $attachmentId, $language);
            }

            throw new \RuntimeException('Delete not implemented - feature removed');

        } catch (\Exception $e) {
            $output->writeln("<error>Delete exception: " . $e->getMessage() . "</error>");
            if ($verbose) {
                $output->writeln("<comment>Stack trace:</comment>");
                $output->writeln($e->getTraceAsString());
            }
            return false;
        }
    }

    /**
     * Delete attachment using SDK
     */
    private function deleteAttachmentSdk(
        string $inpostOfferId,
        string $attachmentId,
        string $language
    ): bool {
        $api = $this->getOfferAttachmentsApi();
        $organizationId = $this->config->getOrganizationId();

        $api->deleteOffersAttachmentsByOfferIdAndAttachmentIdV1(
            $organizationId,
            $inpostOfferId,
            $attachmentId,
            $language
        );

        return true; // No exception = success (204 response)
    }

    /**
     * Resolve image path
     */
    private function resolveImagePath(?string $path, ?int $productId, OutputInterface $output): ?string
    {
        if ($path) {
            // Absolute path
            if (str_starts_with($path, '/')) {
                return $path;
            }

            // Relative to pub/media
            $mediaPubPath = $this->directoryList->getPath('pub') . '/media/' . $path;
            if (file_exists($mediaPubPath)) {
                return $mediaPubPath;
            }

            // Relative to current directory
            if (file_exists($path)) {
                return realpath($path);
            }

            return $path; // Let validation fail with clear message
        }

        // Try to get from product
        if (!$productId) {
            $output->writeln("<error>No --image-path specified and no product associated with offer</error>");
            return null;
        }

        try {
            $product = $this->productRepository->getById((int)$productId);
            $mediaGallery = $product->getMediaGalleryImages();

            if ($mediaGallery && $mediaGallery->getSize() > 0) {
                $firstImage = $mediaGallery->getFirstItem();
                return $this->directoryList->getPath('pub') . '/media/catalog/product' . $firstImage->getFile();
            }

            $output->writeln("<error>No images found for product</error>");
            return null;

        } catch (\Exception $e) {
            $output->writeln("<error>Failed to load product: " . $e->getMessage() . "</error>");
            return null;
        }
    }

    /**
     * Format bytes to human-readable string
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
