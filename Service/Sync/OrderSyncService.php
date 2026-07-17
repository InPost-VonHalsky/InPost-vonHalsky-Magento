<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync;

use Inpost\VonHalsky\Service\Api\OrdersService;
use Inpost\VonHalsky\Service\Order\MagentoOrderCreator;
use Inpost\VonHalsky\Service\Sync\Order\InpostOrderDataExtractor;
use Inpost\VonHalsky\Model\InpostOrder;
use Inpost\VonHalsky\Model\InpostOrderFactory;
use Inpost\VonHalsky\Model\ResourceModel\InpostOrder as InpostOrderResource;
use Magento\Framework\App\Area;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;

/**
 * Main service for synchronizing InPost orders with Magento
 * Now saves orders to inpost_order table instead of creating Magento orders directly
 */
class OrderSyncService
{
    /** Delay between paginated batches to avoid rate limiting (microseconds). */
    private const BATCH_DELAY_MICROSECONDS = 500_000;

    /** Safety cap on number of paginated batches per language run. */
    private const MAX_BATCHES = 10;

    /** InPost order status that means the order was accepted on the marketplace side. */
    private const STATUS_ACCEPTED = 'ACCEPTED';

    public function __construct(
        private readonly OrdersService $ordersService,
        private readonly LoggerInterface $logger,
        private readonly InpostOrderDataExtractor $dataExtractor,
        private readonly InpostOrderFactory $inpostOrderFactory,
        private readonly InpostOrderResource $inpostOrderResource,
        private readonly DateTime $dateTime,
        private readonly MagentoOrderCreator $magentoOrderCreator,
        private readonly AppState $appState
    ) {
    }

    /**
     * Synchronize orders for a specific language and parameters
     *
     * @param string $language
     * @param string|null $orderStatus Filter by order status
     * @param int $limit Number of items to return
     * @param int $offset Offset for pagination
     * @param bool $dryRun Perform a dry run without saving
     * @param callable|null $progressCallback Optional callback for progress updates
     * @return array Result with saved/error counts
     * @throws LocalizedException
     */
    public function syncOrdersForLanguage(
        string $language,
        ?string $orderStatus = null,
        int $limit = 30,
        int $offset = 0,
        bool $dryRun = false,
        ?callable $progressCallback = null
    ): array {
        $this->logger->info("Starting order sync for language: {$language}");

        // Fetch orders from API (clamp limit to API max 30)
        $effectiveLimit = max(1, min($limit, 30));
        $apiResponse = $this->ordersService->listOrders($language, $orderStatus, $effectiveLimit, $offset);

        // Validate API response
        if (!($apiResponse['success'] ?? false)) {
            $errorMessage = $apiResponse['error'] ?? 'Unknown error while fetching orders.';
            $this->logger->error(sprintf('API error while fetching orders for language %s: %s', $language, $errorMessage));
            throw new LocalizedException(__('Failed to fetch orders from InPost API: %1', $errorMessage));
        }

        // Extract orders from response
        $result = $apiResponse['data'] ?? null;
        if (is_object($result) && method_exists($result, 'getData')) {
            $orders = $result->getData() ?? [];
        } elseif (is_array($result)) {
            $orders = $result;
        } else {
            $orders = [];
        }

        if (empty($orders)) {
            $this->logger->info("No orders received from API for language: {$language}");
            return ['saved' => 0, 'errors' => 0, 'error_details' => []];
        }

        $this->logger->info(sprintf('Received %d orders from API for language: %s', count($orders), $language));

        // Process and save orders
        $saved = 0;
        $errors = 0;
        $errorDetails = [];
        $updated = 0; // Track updated existing orders

        foreach ($orders as $orderData) {
            try {
                $orderArray = $this->dataExtractor->normalizeOrderData($orderData);

                if ($dryRun) {
                    $this->logDryRunOrder($orderArray);
                    $saved++;
                } else {
                    $result = $this->saveOrder($orderArray, $language);

                    if ($result['is_new']) {
                        $saved++;
                    } else {
                        $updated++;
                    }

                    // Accepted orders must materialise as real Magento orders.
                    $this->createMagentoOrderIfAccepted($result['order'], $language);
                }

                // Call progress callback if provided
                if ($progressCallback) {
                    $progressCallback($saved + $updated, $orderArray);
                }

            } catch (\Exception $e) {
                $errors++;
                $orderId = $this->extractOrderId($orderData);
                $errorMessage = sprintf('Error saving order %s for language %s: %s', $orderId, $language, $e->getMessage());
                $this->logger->error($errorMessage);
                $errorDetails[] = $errorMessage;
            }
        }

        $this->logger->info(sprintf(
            'Order sync for language %s completed. Saved: %d new orders, Updated: %d existing orders, Errors: %d',
            $language,
            $saved,
            $updated,
            $errors
        ));

        return [
            'saved' => $saved,
            'updated' => $updated,
            'errors' => $errors,
            'error_details' => $errorDetails
        ];
    }

    /**
     * Clean existing orders for a language (optional, if needed)
     *
     * @param string $language
     * @return int Number of deleted orders
     */
    public function cleanOrdersByLanguage(string $language): int
    {
        // For Magento orders, we typically don't delete them
        // Instead, we might cancel or mark them as synchronized
        $this->logger->info("Order cleanup not implemented for Magento orders - they will be preserved");
        return 0;
    }

    /**
     * Save individual order to inpost_order table (without creating Magento order)
     *
     * @param array $orderData
     * @param string $language
     * @return array Array with 'order' and 'is_new' keys
     * @throws LocalizedException
     */
    private function saveOrder(array $orderData, string $language): array
    {
        if (!isset($orderData['id'])) {
            throw new LocalizedException(__('InPost Order ID is required'));
        }

        $inpostOrderId = $orderData['id'];

        try {
            // Load or create InPost order record
            $inpostOrder = $this->inpostOrderFactory->create();
            $this->inpostOrderResource->load($inpostOrder, $inpostOrderId, 'inpost_order_id');

            $isNew = !$inpostOrder->getId();

            // Set basic order data
            $inpostOrder->setInpostOrderId($inpostOrderId);
            $inpostOrder->setStatus($orderData['status'] ?? 'UNKNOWN');

            // Extract and set customer/buyer data from normalized order
            $customerData = $orderData['customer'] ?? [];
            $inpostOrder->setBuyerEmail($customerData['email'] ?? null);
            $inpostOrder->setBuyerName($customerData['name'] ?? null);

            // Extract and set totals from normalized data
            $totalData = $orderData['total'] ?? [];
            $totalAmount = isset($totalData['amount']) ? (float)$totalData['amount'] : $this->dataExtractor->extractTotalAmount($orderData);
            $totalCurrency = $totalData['currency'] ?? $this->dataExtractor->extractTotalCurrency($orderData);
            $inpostOrder->setTotalAmount($totalAmount);
            $inpostOrder->setTotalCurrency($totalCurrency);

            // Count items
            $itemsCount = isset($orderData['items']) ? count($orderData['items']) : 0;
            $inpostOrder->setItemsCount($itemsCount);

            // Set organization ID if available
            if (isset($orderData['organization_id'])) {
                $inpostOrder->setOrganizationId($orderData['organization_id']);
            }

            // Store complete order data as JSON
            $inpostOrder->setOrderDataFromArray($orderData);

            // Update synced_at timestamp (Magento timezone-aware)
            $inpostOrder->setSyncedAt($this->dateTime->gmtDate());

            // Note: magento_order_id stays NULL until manual approval

            // Save to database
            $this->inpostOrderResource->save($inpostOrder);

            if ($isNew) {
                $this->logger->info(sprintf(
                    'Saved new InPost order %s to inpost_order table (status: %s, amount: %s %s)',
                    $inpostOrderId,
                    $orderData['status'] ?? 'UNKNOWN',
                    $totalAmount,
                    $totalCurrency
                ));
            } else {
                $this->logger->info(sprintf(
                    'Updated existing InPost order %s in inpost_order table (status: %s)',
                    $inpostOrderId,
                    $orderData['status'] ?? 'UNKNOWN'
                ));
            }

            return ['order' => $inpostOrder, 'is_new' => $isNew];

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to save InPost order %s to inpost_order table: %s',
                $inpostOrderId,
                $e->getMessage()
            ));
            throw new LocalizedException(__('Failed to save order: %1', $e->getMessage()));
        }
    }

    /**
     * Create a Magento order for a synced InPost order that is already ACCEPTED upstream.
     *
     * The order was accepted on the InPost marketplace side, so we only need to materialise
     * the corresponding Magento order locally — we must NOT re-call the InPost accept API
     * (hence callApi: false). Quote building, shipping-rate collection and payment selection
     * require the frontend area, which the sync cron does not run in, so we emulate it here.
     *
     * Failures are isolated per-order: a single conversion error is logged and swallowed so it
     * never aborts the rest of the sync batch.
     *
     * @param InpostOrder $inpostOrder
     * @param string $language
     */
    private function createMagentoOrderIfAccepted(InpostOrder $inpostOrder, string $language): void
    {
        // Only accepted orders become Magento orders.
        if (strtoupper((string)$inpostOrder->getStatus()) !== self::STATUS_ACCEPTED) {
            return;
        }

        // Already converted — nothing to do.
        if ($inpostOrder->getMagentoOrderId()) {
            return;
        }

        $inpostOrderId = (string)$inpostOrder->getInpostOrderId();

        try {
            $this->appState->emulateAreaCode(
                Area::AREA_FRONTEND,
                fn () => $this->magentoOrderCreator->createForInpostOrder($inpostOrderId, $language)
            );

            $this->logger->info(
                'Auto-created Magento order for accepted InPost order during sync',
                ['inpost_order_id' => $inpostOrderId]
            );
        } catch (\Exception $e) {
            // Do not fail the whole sync batch because one order could not be converted.
            $this->logger->error(
                'Failed to auto-create Magento order for accepted InPost order during sync',
                ['inpost_order_id' => $inpostOrderId, 'error' => $e->getMessage()]
            );
        }
    }

    /**
     * Log dry run order information
     *
     * @param array $orderArray
     */
    private function logDryRunOrder(array $orderArray): void
    {
        $orderId = $orderArray['id'] ?? 'No ID';
        $orderStatus = $orderArray['status'] ?? 'Unknown';
        $amount = $orderArray['total']['amount'] ?? '0';
        $currency = $orderArray['total']['currency'] ?? 'N/A';

        $this->logger->info(sprintf(
            'Would save order: %s - Status: %s - Total: %s %s',
            $orderId,
            $orderStatus,
            $amount,
            $currency
        ));
    }

    /**
     * Extract order ID from raw order data
     *
     * @return string
     */
    private function extractOrderId(mixed $orderData): string
    {
        if (is_object($orderData)) {
            return $orderData->getId() ?? 'Unknown';
        }
        
        if (is_array($orderData)) {
            return $orderData['id'] ?? 'Unknown';
        }

        return 'Unknown';
    }

    /**
     * Synchronize all orders for a specific language using pagination
     *
     * @param string $language
     * @param string|null $orderStatus Filter by order status
     * @param int $batchSize Number of items to return per batch
     * @param bool $dryRun Perform a dry run without saving
     * @param callable|null $progressCallback Optional callback for progress updates
     * @return array Result with saved/error counts
     * @throws LocalizedException
     */
    public function syncAllOrdersForLanguage(
        string $language,
        ?string $orderStatus = null,
        int $batchSize = 30,
        bool $dryRun = false,
        ?callable $progressCallback = null
    ): array {
        $this->logger->info("Starting batch order sync for language: {$language}");

        $totalSaved = 0;
        $totalUpdated = 0;
        $totalErrors = 0;
        $errorChunks = [];
        $currentOffset = 0;
        $maxOffset = $batchSize * self::MAX_BATCHES;

        do {
            try {
                $result = $this->syncOrdersForLanguage(
                    $language,
                    $orderStatus,
                    $batchSize,
                    $currentOffset,
                    $dryRun,
                    $progressCallback
                );

                $batchProcessed = $result['saved'] + ($result['updated'] ?? 0) + $result['errors'];
                $totalSaved += $result['saved'];
                $totalUpdated += $result['updated'] ?? 0;
                $totalErrors += $result['errors'];
                // Collect chunks and merge once after the loop — O(n) instead of O(n²)
                $errorChunks[] = $result['error_details'];

                $this->logger->info(sprintf(
                    'Batch %d completed. New: %d, Updated: %d, Errors: %d, Offset: %d',
                    intdiv($currentOffset, $batchSize) + 1,
                    $result['saved'],
                    $result['updated'] ?? 0,
                    $result['errors'],
                    $currentOffset
                ));

                $currentOffset += $batchSize;

                // End of data: fewer items returned than requested.
                // Each returned order increments exactly one of saved/updated/errors,
                // so $batchProcessed equals the number of orders the API returned.
                if ($batchProcessed < $batchSize) {
                    $this->logger->info('Reached end of data — no more orders to sync');
                    break;
                }

                // Small delay between batches to avoid hammering the InPost API
                usleep(self::BATCH_DELAY_MICROSECONDS);

            } catch (LocalizedException $e) {
                $this->logger->error(sprintf(
                    'Batch sync failed at offset %d: %s',
                    $currentOffset,
                    $e->getMessage()
                ));
                throw $e;
            }

            // Safety cap — prevents runaway pagination if the API misbehaves
            if ($currentOffset >= $maxOffset) {
                $this->logger->warning(sprintf(
                    'Reached maximum batch limit (%d batches), stopping sync',
                    self::MAX_BATCHES
                ));
                break;
            }

        } while (true);

        $allErrors = array_merge([], ...$errorChunks);

        $this->logger->info(sprintf(
            'Batch order sync for language %s completed. Total - New: %d, Updated: %d, Errors: %d',
            $language,
            $totalSaved,
            $totalUpdated,
            $totalErrors
        ));

        return [
            'saved' => $totalSaved,
            'updated' => $totalUpdated,
            'errors' => $totalErrors,
            'error_details' => $allErrors
        ];
    }

}
