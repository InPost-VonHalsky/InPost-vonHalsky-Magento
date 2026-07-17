<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync\Order;

use Magento\Framework\Exception\LocalizedException;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Inpost\VonHalsky\Model\OrderEvent;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent as OrderEventResource;
use Magento\Framework\ObjectManagerInterface;

/**
 * Service responsible for database operations related to orders and customers
 */
class OrderRepository
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly CustomerInterfaceFactory $customerFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly StoreManagerInterface $storeManager,
        private readonly InpostOrderDataExtractor $dataExtractor,
        private readonly LoggerInterface $logger,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Find existing Magento order by InPost order ID
     *
     * @param string $inpostOrderId
     * @return OrderInterface|null
     */
    public function findExistingMagentoOrder(string $inpostOrderId): ?OrderInterface
    {
        try {
            // Use OrderEventResource to find Magento order ID by InPost order ID
            /** @var OrderEventResource $orderEventResource */
            $orderEventResource = $this->objectManager->create(OrderEventResource::class);
            
            $magentoOrderId = $orderEventResource->findMagentoOrderIdByInpostOrderId($inpostOrderId);
            
            if ($magentoOrderId) {
                return $this->orderRepository->get($magentoOrderId);
            }
        } catch (\Exception $e) {
            $this->logger->error("Error searching for existing order: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Get or create customer for InPost order
     *
     * @param array $orderData
     * @return CustomerInterface
     * @throws LocalizedException
     */
    public function getOrCreateCustomer(array $orderData): CustomerInterface
    {
        $buyerData = $this->dataExtractor->extractBuyerData($orderData);
        $email = $buyerData['email'];

        // Try to find existing customer
        try {
            return $this->customerRepository->get($email);
        } catch (\Magento\Framework\Exception\NoSuchEntityException) {
            // Customer doesn't exist, create new one
            return $this->createCustomerFromInpostOrder($buyerData);
        }
    }

    /**
     * Save order with InPost data
     *
     * @param OrderInterface $order
     * @param string $inpostOrderId
     * @param string $language
     * @param array $orderData
     * @param float $grandTotal
     * @param string $currency
     * @return OrderInterface
     * @throws LocalizedException
     */
    public function saveOrderWithInpostData(
        OrderInterface $order,
        string $inpostOrderId,
        string $language,
        array $orderData,
        float $grandTotal,
        string $currency
    ): OrderInterface {
        try {
            // Set InPost-specific data
            $order->setData('inpost_order_id', $inpostOrderId);
            $order->setData('inpost_language', $language);
            $order->setData('inpost_status', $orderData['status'] ?? 'unknown');
            $order->setData('inpost_organization_id', $orderData['organization_id'] ?? null);

            // NOTE: do NOT overwrite the grand total here. Magento computes it from the line
            // items (priced at the InPost amount via custom price) plus the InPost shipping
            // cost. Force-setting it desynced the grand total from the visible subtotal +
            // shipping lines (e.g. grand total 68 while subtotal 34 + shipping 0). $grandTotal
            // is kept only for the sanity log below.
            $computedGrandTotal = (float)$order->getGrandTotal();
            if ($grandTotal > 0 && abs($computedGrandTotal - $grandTotal) > 0.01) {
                $this->logger->warning(sprintf(
                    'InPost order %s total (%.2f) differs from computed Magento grand total (%.2f)',
                    $inpostOrderId,
                    $grandTotal,
                    $computedGrandTotal
                ));
            }

            // Set currency
            $order->setOrderCurrencyCode($currency);
            $order->setBaseCurrencyCode($currency);

            // Save the order
            return $this->orderRepository->save($order);

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to save order with InPost data for order %s: %s',
                $inpostOrderId,
                $e->getMessage()
            ));
            throw new LocalizedException(__('Failed to save order: %1', $e->getMessage()));
        }
    }

    /**
     * Create new customer from InPost order data
     *
     * @param array $buyerData
     * @return CustomerInterface
     * @throws LocalizedException
     */
    private function createCustomerFromInpostOrder(array $buyerData): CustomerInterface
    {
        try {
            $customer = $this->customerFactory->create();
            $customer->setFirstname($buyerData['firstName']);
            $customer->setLastname($buyerData['lastName']);
            $customer->setEmail($buyerData['email']);

            // Set store
            $defaultStore = $this->storeManager->getDefaultStoreView();
            $customer->setStoreId($defaultStore->getId());
            $customer->setWebsiteId($defaultStore->getWebsiteId());

            // Save customer
            $savedCustomer = $this->customerRepository->save($customer);

            $this->logger->info(sprintf(
                'Created new customer %d for InPost order: %s %s (%s)',
                $savedCustomer->getId(),
                $buyerData['firstName'],
                $buyerData['lastName'],
                $buyerData['email']
            ));

            return $savedCustomer;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to create customer for InPost order: %s (%s) - %s',
                $buyerData['firstName'] ?? '',
                $buyerData['email'] ?? '',
                $e->getMessage()
            ));
            throw new LocalizedException(__('Failed to create customer: %1', $e->getMessage()));
        }
    }

    /**
     * Create or update order event record
     *
     * @param string $inpostOrderId
     * @param int|null $magentoOrderId
     * @param string $eventType
     * @param string|null $occurredAt
     * @return OrderEvent
     * @throws LocalizedException
     */
    public function createOrUpdateOrderEvent(
        string $inpostOrderId,
        ?int $magentoOrderId,
        string $eventType,
        ?string $occurredAt = null
    ): OrderEvent {
        try {
            /** @var OrderEvent $orderEvent */
            $orderEvent = $this->objectManager->create(OrderEvent::class);
            /** @var OrderEventResource $orderEventResource */
            $orderEventResource = $this->objectManager->create(OrderEventResource::class);

            // Try to load existing event
            $orderEventResource->loadByInpostOrderIdAndType($orderEvent, $inpostOrderId, $eventType);

            // Set or update data
            $orderEvent->setInpostOrderId($inpostOrderId);
            $orderEvent->setOrderEventType($eventType);
            $orderEvent->setMagentoOrderId($magentoOrderId);
            $orderEvent->setOccuredAt($occurredAt ?: date('Y-m-d H:i:s'));

            // Save the event
            $orderEventResource->save($orderEvent);

            $this->logger->info(sprintf(
                'Saved order event: %s for InPost order %s (Magento order: %s)',
                $eventType,
                $inpostOrderId,
                $magentoOrderId ?: 'None'
            ));

            return $orderEvent;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Failed to save order event %s for InPost order %s: %s',
                $eventType,
                $inpostOrderId,
                $e->getMessage()
            ));
            throw new LocalizedException(__('Failed to save order event: %1', $e->getMessage()));
        }
    }

    /**
     * Map InPost order status to OrderEvent event type
     *
     * @param string $inpostStatus
     * @return string
     */
    public function mapStatusToEventType(string $inpostStatus): string
    {
        $statusMapping = [
            'CREATED' => OrderEvent::EVENT_TYPE_CREATED,
            'ACCEPTED' => OrderEvent::EVENT_TYPE_ACCEPTED,
            'REFUSED' => OrderEvent::EVENT_TYPE_REFUSED,
            'REJECTED' => OrderEvent::EVENT_TYPE_REJECTED,
            'CANCELED' => OrderEvent::EVENT_TYPE_CANCELLED,  // Note: InPost uses CANCELED, we map to CANCELLED
            'CANCELLED' => OrderEvent::EVENT_TYPE_CANCELLED,
            'PAID' => OrderEvent::EVENT_TYPE_PAID,
            'PARTIALLY_REFUNDED' => OrderEvent::EVENT_TYPE_PARTIALLY_REFUNDED,
            'REFUNDED' => OrderEvent::EVENT_TYPE_REFUNDED,
            'SHIPPED' => OrderEvent::EVENT_TYPE_SHIPPED,
            'RETURN_CREATED' => OrderEvent::EVENT_TYPE_RETURN_CREATED,
            'UPDATED' => OrderEvent::EVENT_TYPE_UPDATED
        ];

        return $statusMapping[strtoupper($inpostStatus)] ?? OrderEvent::EVENT_TYPE_UPDATED;
    }
}
