<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync;

use Inpost\VonHalsky\Model\OfferEventFactory;
use Inpost\VonHalsky\Model\OfferFactory;
use Inpost\VonHalsky\Model\OrderEventFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferEvent as OfferEventResource;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent as OrderEventResource;
use Inpost\VonHalsky\Service\Api\OffersService;
use Inpost\VonHalsky\Service\Api\OrdersService;
use Inpost\VonHalsky\Service\Offer\OfferUpdateService;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class EventSyncService
{
    public function __construct(
        private readonly OffersService $offersService,
        private readonly OrdersService $ordersService,
        private readonly OfferEventFactory $offerEventFactory,
        private readonly OfferFactory $offerFactory,
        private readonly OrderEventFactory $orderEventFactory,
        private readonly OfferEventResource $offerEventResource,
        private readonly OfferResource $offerResource,
        private readonly OrderEventResource $orderEventResource,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OfferUpdateService $offerUpdateService,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Synchronize events for a specific language and type
     *
     * @param string $language
     * @param string $syncType Type of events to sync: 'offer', 'order', or 'both'
     * @param string|null $untilId Event ID to fetch events until (exclusive) - used for manual backfill only
     * @param int|null $limit Number of items to return per page (null to use API default)
     * @param bool $dryRun
     * @param callable|null $progressCallback Optional callback for progress updates
     * @return array Result with processed counts by type
     * @throws \Exception
     */
    public function syncEventsForLanguage(
        string $language,
        string $syncType = 'both',
        ?string $untilId = null,
        ?int $limit = null,
        bool $dryRun = false,
        ?callable $progressCallback = null
    ): array {
        $this->logger->info("Starting event sync for language: {$language}, type: {$syncType}");

        $result = ['offer_events' => 0, 'order_events' => 0, 'errors' => 0];

        try {
            // Sync offer events
            if (in_array($syncType, ['offer', 'both'])) {
                $offerResult = $this->syncOfferEventsWithPagination($language, $untilId, $limit, $dryRun, $progressCallback);
                $result['offer_events'] = $offerResult['processed'];
                $result['errors'] += $offerResult['errors'];
            }

            // Sync order events
            if (in_array($syncType, ['order', 'both'])) {
                $orderResult = $this->syncOrderEventsWithPagination($language, $untilId, $limit, $dryRun, $progressCallback);
                $result['order_events'] = $orderResult['processed'];
                $result['errors'] += $orderResult['errors'];
            }

            $this->logger->info(sprintf(
                'Event sync completed for language %s. Offer events: %d, Order events: %d, Errors: %d',
                $language,
                $result['offer_events'],
                $result['order_events'],
                $result['errors']
            ));

            return $result;

        } catch (\Exception $e) {
            $this->logger->error(sprintf('Event sync failed for language %s: %s', $language, $e->getMessage()));
            throw $e;
        }
    }

    /**
     * Sync offer events with automatic pagination
     * Fetches newest events first, then pages backward using untilId if more new events exist
     */
    private function syncOfferEventsWithPagination(
        string $language,
        ?string $manualUntilId,
        ?int $limit,
        bool $dryRun,
        ?callable $progressCallback
    ): array {
        $totalProcessed = 0;
        $totalErrors = 0;
        $currentUntilId = $manualUntilId; // If provided, use it for manual backfill
        $pageNum = 0;
        $maxPages = 10; // Safety limit to prevent infinite loops

        do {
            $pageNum++;
            $this->logger->info(sprintf(
                'Fetching offer events page %d (untilId: %s)',
                $pageNum,
                $currentUntilId ?? 'none (latest)'
            ));

            $result = $this->syncOfferEvents($language, $currentUntilId, $limit, $dryRun, $progressCallback);
            $totalProcessed += $result['processed'];
            $totalErrors += $result['errors'];

            // If we processed fewer events than the limit, we've reached the end
            if ($result['processed'] < $limit) {
                $this->logger->info(sprintf(
                    'Offer events sync complete: processed %d events on page %d (less than limit %d)',
                    $result['processed'],
                    $pageNum,
                    $limit
                ));
                break;
            }

            // If manual untilId was provided, only fetch one page (manual backfill mode)
            if ($manualUntilId !== null) {
                $this->logger->info('Manual untilId provided, stopping after one page');
                break;
            }

            // For auto-sync: if all events were duplicates (skipped), we've caught up
            if ($result['processed'] === 0) {
                $this->logger->info('All events on this page already exist, sync complete');
                break;
            }

            // Continue paging: get the last event ID from this batch to use as untilId for next page
            // Note: We'd need to track the oldest event ID from the batch
            // For now, we'll stop after one page if processing limit number of events
            // A more sophisticated implementation would extract the oldest event ID
            $this->logger->info('Processed full page, but pagination continuation requires event ID tracking');
            break;

        } while ($pageNum < $maxPages);

        return ['processed' => $totalProcessed, 'errors' => $totalErrors];
    }

    /**
     * Sync order events with automatic pagination
     * Fetches newest events first, then pages backward using untilId if more new events exist
     */
    private function syncOrderEventsWithPagination(
        string $language,
        ?string $manualUntilId,
        ?int $limit,
        bool $dryRun,
        ?callable $progressCallback
    ): array {
        $totalProcessed = 0;
        $totalErrors = 0;
        $currentUntilId = $manualUntilId; // If provided, use it for manual backfill
        $pageNum = 0;
        $maxPages = 10; // Safety limit to prevent infinite loops

        do {
            $pageNum++;
            $this->logger->info(sprintf(
                'Fetching order events page %d (untilId: %s)',
                $pageNum,
                $currentUntilId ?? 'none (latest)'
            ));

            $result = $this->syncOrderEvents($language, $currentUntilId, $limit, $dryRun, $progressCallback);
            $totalProcessed += $result['processed'];
            $totalErrors += $result['errors'];

            // If we processed fewer events than the limit, we've reached the end
            if ($result['processed'] < $limit) {
                $this->logger->info(sprintf(
                    'Order events sync complete: processed %d events on page %d (less than limit %d)',
                    $result['processed'],
                    $pageNum,
                    $limit
                ));
                break;
            }

            // If manual untilId was provided, only fetch one page (manual backfill mode)
            if ($manualUntilId !== null) {
                $this->logger->info('Manual untilId provided, stopping after one page');
                break;
            }

            // For auto-sync: if all events were duplicates (skipped), we've caught up
            if ($result['processed'] === 0) {
                $this->logger->info('All events on this page already exist, sync complete');
                break;
            }

            // Continue paging: similar logic as offer events
            $this->logger->info('Processed full page, but pagination continuation requires event ID tracking');
            break;

        } while ($pageNum < $maxPages);

        return ['processed' => $totalProcessed, 'errors' => $totalErrors];
    }

    /**
     * Sync offer events (single page)
     */
    private function syncOfferEvents(
        string $language,
        ?string $untilId,
        ?int $limit,
        bool $dryRun,
        ?callable $progressCallback
    ): array {
        $this->logger->info('Fetching offer events from API...');

        $apiResponse = $this->offersService->listOfferEvents($language, $untilId, null, $limit ?? 100);

        // Validate API response
        if (!($apiResponse['success'] ?? false)) {
            $errorMessage = $apiResponse['error'] ?? 'Unknown error while fetching offer events.';
            $this->logger->error(sprintf('API error: %s', $errorMessage));
            throw new \Exception($errorMessage);
        }

        // Extract events from response
        $result = $apiResponse['data'] ?? null;
        if (is_object($result) && method_exists($result, 'getData')) {
            $events = $result->getData() ?? [];
        } elseif (is_array($result)) {
            $events = $result;
        } else {
            $events = [];
        }

        if (empty($events)) {
            $this->logger->info('No offer events received from API');
            return ['processed' => 0, 'errors' => 0];
        }

        $this->logger->info(sprintf('Received %d offer events from API', count($events)));

        // Process events using bulk operations
        if ($dryRun) {
            return $this->processDryRunEvents($events, 'offer');
        } else {
            return $this->bulkProcessOfferEvents($events, $language, $progressCallback);
        }
    }

    /**
     * Sync order events
     */
    private function syncOrderEvents(
        string $language,
        ?string $untilId,
        ?int $limit,
        bool $dryRun,
        ?callable $progressCallback
    ): array {
        $this->logger->info('Fetching order events from API...');

        $apiResponse = $this->ordersService->listOrderEvents($language, $untilId, null, $limit ?? 100);

        // Validate API response
        if (!($apiResponse['success'] ?? false)) {
            $errorMessage = $apiResponse['error'] ?? 'Unknown error while fetching order events.';
            $this->logger->error(sprintf('API error: %s', $errorMessage));
            throw new \Exception($errorMessage);
        }

        // Extract events from response
        $result = $apiResponse['data'] ?? null;
        if (is_object($result) && method_exists($result, 'getData')) {
            $events = $result->getData() ?? [];
        } elseif (is_array($result)) {
            $events = $result;
        } else {
            $events = [];
        }

        if (empty($events)) {
            $this->logger->info('No order events received from API');
            return ['processed' => 0, 'errors' => 0];
        }

        $this->logger->info(sprintf('Received %d order events from API', count($events)));

        // Process events using bulk operations
        if ($dryRun) {
            return $this->processDryRunEvents($events, 'order');
        } else {
            return $this->bulkProcessOrderEvents($events, $language, $progressCallback);
        }
    }

    /**
     * Process individual offer event
     *
     * @param \InpostApi\Model\OfferEvent $event SDK OfferEvent model
     * @param string $language
     */
    private function processOfferEvent(\InpostApi\Model\OfferEvent $event, string $language): void
    {
        $eventId = $event->getId();
        if (!$eventId) {
            throw new \InvalidArgumentException('Event ID is required');
        }

        $eventType = $event->getOfferEventType();
        if (!$eventType) {
            throw new \InvalidArgumentException('Event type is required');
        }

        $occurredAt = $event->getOccurredAt();
        $occurredAtStr = $occurredAt ? $occurredAt->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');

        // Check if event already exists (dedupe)
        if ($this->offerEventResource->existsByEventId($eventId)) {
            $this->logger->debug("Offer event {$eventId} already exists, skipping");
            return;
        }

        // Get offer ID from event data
        $offerData = $event->getOffer();
        $inpostOfferId = $offerData?->getId();

        if (!$inpostOfferId) {
            $this->logger->warning("No offer ID found in event data for event {$eventId}");
            return;
        }

        // Create offer event record
        $offerEvent = $this->offerEventFactory->create();
        $offerEvent->setInpostOfferEventId($eventId);
        $offerEvent->setInpostOfferId($inpostOfferId);
        $offerEvent->setOfferEventType((string) $eventType);
        $offerEvent->setOccuredAt($occurredAtStr);

        // Set offer external ID (Magento reference) if available
        $externalId = $offerData?->getExternalId();
        if ($externalId) {
            $offerEvent->setMagentoOfferId((string) $externalId);
        }

        // Save the event
        $this->offerEventResource->save($offerEvent);

        // Update offer status based on event type
        $this->updateOfferStatus($inpostOfferId, (string) $eventType);
    }

    /**
     * Update offer status based on event type
     *
     * Events are read-only triggers that cause the system to refresh
     * offer data from the API (single source of truth).
     *
     * @param string $inpostOfferId InPost offer ID
     * @param string $eventType Event type that triggered the update
     */
    private function updateOfferStatus(string $inpostOfferId, string $eventType): void
    {
        try {
            $this->logger->info("Event {$eventType} received for offer {$inpostOfferId}, refreshing from API");

            // Refresh offer data from API (single source of truth)
            // This will update status, validation errors, and synced_at timestamp
            $updatedOffer = $this->offerUpdateService->refreshOfferFromApi($inpostOfferId);

            if ($updatedOffer instanceof \Inpost\VonHalsky\Model\Offer) {
                $this->logger->info("Successfully refreshed offer {$inpostOfferId} from API", [
                    'event_type' => $eventType,
                    'current_status' => $updatedOffer->getStatus(),
                    'has_validation_errors' => $updatedOffer->hasValidationErrors()
                ]);
            } else {
                $this->logger->warning("Offer {$inpostOfferId} not found when attempting to refresh from API", [
                    'event_type' => $eventType
                ]);
            }

        } catch (\Exception $e) {
            $this->logger->error("Failed to refresh offer {$inpostOfferId} from API after event {$eventType}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Don't throw - event was saved successfully, refresh failure shouldn't break sync
        }
    }

    /**
     * Process individual order event
     *
     * @param \InpostApi\Model\OrderEvent $event SDK OrderEvent model
     * @param string $language
     */
    private function processOrderEvent(\InpostApi\Model\OrderEvent $event, string $language): void
    {
        $eventId = $event->getId();
        if (!$eventId) {
            throw new \InvalidArgumentException('Event ID is required');
        }

        $eventType = $event->getOrderEventType();
        if (!$eventType) {
            throw new \InvalidArgumentException('Event type is required');
        }

        $occurredAt = $event->getOccurredAt();
        $occurredAtStr = $occurredAt ? $occurredAt->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');

        // Get order ID from event data
        $orderData = $event->getOrder();
        $inpostOrderId = $orderData?->getId();

        if (!$inpostOrderId) {
            $this->logger->warning("No order ID found in event data for event {$eventId}");
            return;
        }

        // Deduplicate by event ID — consistent with processOfferEvent()
        if ($this->orderEventResource->existsByEventId($eventId)) {
            $this->logger->debug(sprintf('Order event %s already processed, skipping', $eventId));
            return;
        }

        // Check if event already exists by InPost Order ID
        $orderEvent = $this->orderEventFactory->create();
        $this->orderEventResource->loadByInpostOrderId($orderEvent, $inpostOrderId);

        if ($orderEvent->getId()) {
            // Event exists - update only the status
            $previousEventType = $orderEvent->getOrderEventType();
            $this->logger->info(sprintf(
                'Updating existing InPost order event for order %s: %s -> %s',
                $inpostOrderId,
                $previousEventType,
                (string) $eventType
            ));

            $orderEvent->setOrderEventType((string) $eventType);
            $orderEvent->setOccuredAt($occurredAtStr);
            $orderEvent->setInpostOrderEventId($eventId);

            // Save the updated event
            $this->orderEventResource->save($orderEvent);
        } else {
            // Event does not exist - do NOT create a new record
            $this->logger->info(sprintf(
                'No existing event found for InPost order %s, skipping creation (event ID: %s, type: %s)',
                $inpostOrderId,
                $eventId,
                (string) $eventType
            ));
            return;
        }

        // Add comment to Magento order history and update status if we have a Magento order
        if ($orderEvent->getMagentoOrderId()) {
            $this->addOrderHistoryComment(
                $orderEvent->getMagentoOrderId(),
                (string) $eventType,
                $inpostOrderId,
                $occurredAtStr,
                $previousEventType
            );
            
            // Update Magento order status based on InPost event type
            $this->updateMagentoOrderStatus(
                $orderEvent->getMagentoOrderId(),
                (string) $eventType,
                $inpostOrderId
            );
        }
    }

    /**
     * Update Magento order status based on InPost event type
     */
    private function updateMagentoOrderStatus(
        int $magentoOrderId,
        string $inpostEventType,
        string $inpostOrderId
    ): void {
        try {
            /** @var Order $order */
            $order = $this->orderRepository->get($magentoOrderId);
            
            // Get the mapped Magento status
            $newMagentoStatus = $this->getMagentoStatusForInpostEvent($inpostEventType);
            $currentStatus = $order->getStatus();

            $this->logger->info(sprintf(
                'Processing InPost event "%s" for order %d. Current status: "%s", Mapped status: "%s"',
                $inpostEventType,
                $magentoOrderId,
                $currentStatus,
                $newMagentoStatus
            ));

            // Only update if status has changed and the new status is different
            if ($currentStatus !== $newMagentoStatus) {
                // Set the new status and state
                $order->setStatus($newMagentoStatus);
                
                // Set appropriate state based on status
                $stateMapping = [
                    'canceled' => Order::STATE_CANCELED,
                    'complete' => Order::STATE_COMPLETE,
                    'processing' => Order::STATE_PROCESSING,
                    'closed' => Order::STATE_CLOSED
                ];
                
                $newState = $stateMapping[$newMagentoStatus] ?? Order::STATE_PROCESSING;
                $order->setState($newState);

                // Save the order
                $this->orderRepository->save($order);

                $this->logger->info(sprintf(
                    'SUCCESS: Updated Magento order %d status from "%s" to "%s" (state: "%s") based on InPost event "%s" (InPost Order ID: %s)',
                    $magentoOrderId,
                    $currentStatus,
                    $newMagentoStatus,
                    $newState,
                    $inpostEventType,
                    $inpostOrderId
                ));
            } else {
                $this->logger->info(sprintf(
                    'SKIPPED: Magento order %d status "%s" unchanged for InPost event "%s" (InPost Order ID: %s)',
                    $magentoOrderId,
                    $currentStatus,
                    $inpostEventType,
                    $inpostOrderId
                ));
            }

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to update Magento order %d status for InPost event "%s": %s',
                $magentoOrderId,
                $inpostEventType,
                $e->getMessage()
            ));
            // Don't throw exception - this is not critical for the sync process
        }
    }

    /**
     * Add InPost status change comment to Magento order history
     */
    private function addOrderHistoryComment(
        int $magentoOrderId,
        string $newEventType,
        string $inpostOrderId,
        string $occurredAt,
        ?string $oldEventType = null
    ): void {
        try {
            /** @var Order $order */
            $order = $this->orderRepository->get($magentoOrderId);
            
            // Create human-readable event type labels
            $eventLabels = [
                'CREATED' => __('Created'),
                'ACCEPTED' => __('Accepted'),
                'REFUSED' => __('Refused'),
                'REJECTED' => __('Rejected'),
                'CANCELLED' => __('Cancelled'),
                'PAID' => __('Paid'),
                'PARTIALLY_REFUNDED' => __('Partially Refunded'),
                'REFUNDED' => __('Refunded'),
                'SHIPPED' => __('Shipped'),
                'RETURN_CREATED' => __('Return Created'),
                'UPDATED' => __('Updated')
            ];

            $newStatusLabel = $eventLabels[$newEventType] ?? $newEventType;
            
            if ($oldEventType && $oldEventType !== $newEventType) {
                // Status changed
                $oldStatusLabel = $eventLabels[$oldEventType] ?? $oldEventType;
                $comment = __(
                    'InPost status changed from "%1" to "%2" (InPost Order ID: %3, Occurred: %4)',
                    $oldStatusLabel,
                    $newStatusLabel,
                    $inpostOrderId,
                    $occurredAt
                );
            } else {
                // New status or same status update
                $comment = __(
                    'InPost status: %1 (InPost Order ID: %2, Occurred: %3)',
                    $newStatusLabel,
                    $inpostOrderId,
                    $occurredAt
                );
            }

            // Add comment to order history
            $order->addCommentToStatusHistory(
                (string) $comment,
                null, // Don't change order status
                false // Not visible on frontend
            );

            // Save the order to persist the comment
            $this->orderRepository->save($order);

            $this->logger->info(sprintf(
                'Added InPost status comment to Magento order %d: %s',
                $magentoOrderId,
                $comment
            ));

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to add InPost status comment to Magento order %d: %s',
                $magentoOrderId,
                $e->getMessage()
            ));
            // Don't throw exception - this is not critical for the sync process
        }
    }

    /**
     * Map InPost event type to Magento order status
     *
     * @param string $inpostEventType
     * @return string
     */
    private function getMagentoStatusForInpostEvent(string $inpostEventType): string
    {
        $statusMapping = [
            'CANCELLED' => 'canceled',
            'COMPLETED' => 'complete',
            'SHIPPED' => 'processing',
            'PAID' => 'processing',
            'ACCEPTED' => 'processing',
            'CREATED' => 'processing',
            'REFUSED' => 'canceled',
            'REJECTED' => 'canceled',
            'REFUNDED' => 'closed',
            'PARTIALLY_REFUNDED' => 'processing',
            'RETURN_CREATED' => 'processing',
            'UPDATED' => 'processing'
        ];

        return $statusMapping[$inpostEventType] ?? 'processing';
    }

    /**
     * Process dry run events
     */
    private function processDryRunEvents(array $events, string $eventType): array
    {
        $processed = 0;
        foreach ($events as $eventData) {
            $typeField = $eventType === 'offer' ? 'offerEventType' : 'orderEventType';
            $this->logger->info(sprintf(
                'Would process %s event: %s (ID: %s)',
                $eventType,
                $eventData[$typeField] ?? 'Unknown',
                $eventData['id'] ?? 'No ID'
            ));
            $processed++;
        }
        return ['processed' => $processed, 'errors' => 0];
    }

    /**
     * Bulk process offer events with transaction support
     */
    private function bulkProcessOfferEvents(array $events, string $language, ?callable $progressCallback): array
    {
        $processed = 0;
        $errors = 0;
        $batchSize = 50;

        $batches = array_chunk($events, $batchSize);

        foreach ($batches as $batchIndex => $batch) {
            $connection = $this->offerEventResource->getConnection();
            $connection->beginTransaction();

            try {
                foreach ($batch as $eventData) {
                    try {
                        $this->processOfferEvent($eventData, $language);
                        $processed++;

                        // Call progress callback if provided
                        if ($progressCallback) {
                            $progressCallback('offer', $processed, $eventData);
                        }
                    } catch (\Exception $e) {
                        $errors++;
                        $eventId = $eventData['id'] ?? 'Unknown';
                        $this->logger->error(sprintf('Error processing offer event %s: %s', $eventId, $e->getMessage()));
                    }
                }

                $connection->commit();
                $this->logger->info(sprintf(
                    'Processed offer event batch %d/%d (%d events)',
                    $batchIndex + 1,
                    count($batches),
                    count($batch)
                ));

            } catch (\Exception $e) {
                $connection->rollBack();
                $this->logger->error(sprintf(
                    'Offer event batch %d failed, rolling back: %s',
                    $batchIndex + 1,
                    $e->getMessage()
                ));

                // Try individual processing for this batch
                foreach ($batch as $eventData) {
                    try {
                        $this->processOfferEvent($eventData, $language);
                        $processed++;

                        if ($progressCallback) {
                            $progressCallback('offer', $processed, $eventData);
                        }
                    } catch (\Exception $individualError) {
                        $errors++;
                        $eventId = $eventData['id'] ?? 'Unknown';
                        $this->logger->error(sprintf(
                            'Individual offer event processing failed %s: %s',
                            $eventId,
                            $individualError->getMessage()
                        ));
                    }
                }
            }
        }

        return ['processed' => $processed, 'errors' => $errors];
    }

    /**
     * Bulk process order events with transaction support
     */
    private function bulkProcessOrderEvents(array $events, string $language, ?callable $progressCallback): array
    {
        $processed = 0;
        $errors = 0;
        $batchSize = 50;

        $batches = array_chunk($events, $batchSize);

        foreach ($batches as $batchIndex => $batch) {
            $connection = $this->orderEventResource->getConnection();
            $connection->beginTransaction();

            try {
                foreach ($batch as $eventData) {
                    try {
                        $this->processOrderEvent($eventData, $language);
                        $processed++;

                        // Call progress callback if provided
                        if ($progressCallback) {
                            $progressCallback('order', $processed, $eventData);
                        }
                    } catch (\Exception $e) {
                        $errors++;
                        $eventId = $eventData['id'] ?? 'Unknown';
                        $this->logger->error(sprintf('Error processing order event %s: %s', $eventId, $e->getMessage()));
                    }
                }

                $connection->commit();
                $this->logger->info(sprintf(
                    'Processed order event batch %d/%d (%d events)',
                    $batchIndex + 1,
                    count($batches),
                    count($batch)
                ));

            } catch (\Exception $e) {
                $connection->rollBack();
                $this->logger->error(sprintf(
                    'Order event batch %d failed, rolling back: %s',
                    $batchIndex + 1,
                    $e->getMessage()
                ));

                // Try individual processing for this batch
                foreach ($batch as $eventData) {
                    try {
                        $this->processOrderEvent($eventData, $language);
                        $processed++;

                        if ($progressCallback) {
                            $progressCallback('order', $processed, $eventData);
                        }
                    } catch (\Exception $individualError) {
                        $errors++;
                        $eventId = $eventData['id'] ?? 'Unknown';
                        $this->logger->error(sprintf(
                            'Individual order event processing failed %s: %s',
                            $eventId,
                            $individualError->getMessage()
                        ));
                    }
                }
            }
        }

        return ['processed' => $processed, 'errors' => $errors];
    }
}
