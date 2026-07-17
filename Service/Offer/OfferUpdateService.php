<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Model\Offer;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Service\Api\OffersService;
use Psr\Log\LoggerInterface;

/**
 * Service for updating local offer data from InPost API
 *
 * This service is used to refresh offer status and validation errors
 * from the InPost API (single source of truth).
 */
class OfferUpdateService
{
    public function __construct(
        private readonly OffersService $offersService,
        private readonly OfferFactory $offerFactory,
        private readonly OfferResource $offerResource,
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Refresh offer data from InPost API
     *
     * Fetches the current offer state from the API and updates the local database
     * with fresh status and validation errors.
     *
     * @param string $inpostOfferId InPost offer ID to refresh
     * @param string|null $language Language for API request (optional, uses default if not provided)
     * @return Offer|null Updated offer object, or null if offer not found
     * @throws \Exception If API call fails
     */
    public function refreshOfferFromApi(string $inpostOfferId, ?string $language = null): ?Offer
    {
        $this->logger->info("Refreshing offer data from API", [
            'inpost_offer_id' => $inpostOfferId,
            'language' => $language ?? 'default'
        ]);

        try {
            // Load local offer
            $offer = $this->offerFactory->create();
            $this->offerResource->load($offer, $inpostOfferId, 'inpost_offer_id');

            if (!$offer->getId()) {
                $this->logger->warning("Offer not found in local database", [
                    'inpost_offer_id' => $inpostOfferId
                ]);
                return null;
            }

            // Use default language if not provided
            $language ??= $this->configHelper->getDefaultLanguage();

            // Fetch fresh offer data from API
            $apiResponse = $this->offersService->getOffer($inpostOfferId, $language);

            if ($apiResponse === [] || !($apiResponse['success'] ?? false) || empty($apiResponse['data'])) {
                $errorMsg = $apiResponse['error'] ?? 'empty response';
                $this->logger->error("Empty or invalid API response when fetching offer", [
                    'inpost_offer_id' => $inpostOfferId,
                    'error' => $errorMsg
                ]);
                throw new \RuntimeException("Failed to fetch offer from API: {$errorMsg}");
            }

            $offerWithMetadata = $apiResponse['data']; // OfferWithMetadata object (implements ArrayAccess)

            // Extract offer and metadata from response structure
            $offerData = $offerWithMetadata['offer'] ?? null;
            $metadata = $offerWithMetadata['metadata'] ?? null;

            if (!$offerData) {
                throw new \RuntimeException("Failed to fetch offer from API: missing offer data in response");
            }

            // Update status (API returns uppercase status like "PUBLISHED", "VALIDATION_FAILED")
            if (isset($offerData['status'])) {
                $newStatus = (string)$offerData['status'];
                $oldStatus = $offer->getStatus();

                if ($oldStatus !== $newStatus) {
                    $offer->setStatus($newStatus);
                    $this->logger->info("Updated offer status", [
                        'inpost_offer_id' => $inpostOfferId,
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus
                    ]);
                }
            }

            // Update validation errors from metadata if present
            if ($metadata && isset($metadata['validation_errors']) && is_array($metadata['validation_errors'])) {
                $validationErrors = $metadata['validation_errors'];

                if ($validationErrors !== []) {
                    $offer->setValidationErrors($validationErrors);
                    $this->logger->info("Updated validation errors", [
                        'inpost_offer_id' => $inpostOfferId,
                        'error_count' => count($validationErrors)
                    ]);
                } else {
                    // Clear validation errors if API returns empty array
                    $offer->setValidationErrors([]);
                    $this->logger->info("Cleared validation errors (none from API)", [
                        'inpost_offer_id' => $inpostOfferId
                    ]);
                }
            } else {
                // No validation errors field in response - clear them
                $offer->setValidationErrors([]);
                $this->logger->info("Cleared validation errors (no field in API response)", [
                    'inpost_offer_id' => $inpostOfferId
                ]);
            }

            // Update rejection reasons from metadata (GOKINT-614)
            // OfferMetadata.rejectionReasons is populated when offer is blocked in InPost backoffice
            $rejectionReasons = [];
            if ($metadata && isset($metadata['rejection_reasons']) && is_array($metadata['rejection_reasons'])) {
                foreach ($metadata['rejection_reasons'] as $reason) {
                    if (method_exists($reason, 'getReasonMessage')) {
                        $rejectionReasons[] = $reason->getReasonMessage();
                    } elseif (isset($reason['reasonMessage'])) {
                        $rejectionReasons[] = $reason['reasonMessage'];
                    }
                }
            }
            $offer->setRejectionReasons($rejectionReasons);
            if ($rejectionReasons !== []) {
                $this->logger->warning("Offer has rejection reasons from InPost backoffice", [
                    'inpost_offer_id' => $inpostOfferId,
                    'rejection_reasons' => $rejectionReasons
                ]);
            }

            // Update synced_at timestamp
            $offer->setData('synced_at', date('Y-m-d H:i:s'));

            // Save updated offer
            $this->offerResource->save($offer);

            $this->logger->info("Successfully refreshed offer from API", [
                'inpost_offer_id' => $inpostOfferId,
                'status' => $offer->getStatus(),
                'has_validation_errors' => $offer->hasValidationErrors()
            ]);

            return $offer;

        } catch (\Exception $e) {
            $this->logger->error("Failed to refresh offer from API", [
                'inpost_offer_id' => $inpostOfferId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    /**
     * Batch refresh multiple offers from API
     *
     * @param array $inpostOfferIds Array of InPost offer IDs to refresh
     * @param string|null $language Language for API requests
     * @return array Results with 'success' and 'failed' arrays
     */
    public function batchRefreshOffers(array $inpostOfferIds, ?string $language = null): array
    {
        $this->logger->info("Starting batch offer refresh", [
            'offer_count' => count($inpostOfferIds)
        ]);

        $results = [
            'success' => [],
            'failed' => []
        ];

        foreach ($inpostOfferIds as $inpostOfferId) {
            try {
                $offer = $this->refreshOfferFromApi($inpostOfferId, $language);
                if ($offer instanceof \Inpost\VonHalsky\Model\Offer) {
                    $results['success'][] = $inpostOfferId;
                } else {
                    $results['failed'][] = [
                        'offer_id' => $inpostOfferId,
                        'reason' => 'Offer not found in local database'
                    ];
                }
            } catch (\Exception $e) {
                $results['failed'][] = [
                    'offer_id' => $inpostOfferId,
                    'reason' => $e->getMessage()
                ];
            }
        }

        $this->logger->info("Batch offer refresh completed", [
            'success_count' => count($results['success']),
            'failed_count' => count($results['failed'])
        ]);

        return $results;
    }
}
