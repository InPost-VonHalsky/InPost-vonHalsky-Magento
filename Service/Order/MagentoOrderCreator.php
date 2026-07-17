<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Order;

use Inpost\VonHalsky\Model\InpostOrderFactory;
use Inpost\VonHalsky\Model\OrderEvent;
use Inpost\VonHalsky\Model\ResourceModel\InpostOrder as InpostOrderResource;
use Inpost\VonHalsky\Service\Sync\Order\InpostOrderDataExtractor;
use Inpost\VonHalsky\Service\Sync\Order\MagentoOrderBuilder;
use Inpost\VonHalsky\Service\Sync\Order\OrderRepository;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Quote\Api\CartManagementInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates a Magento order from a synced InPost order.
 *
 * InPost orders arrive from the marketplace already in ACCEPTED status, so there is no
 * separate manual acceptance step: this service only materialises the corresponding
 * Magento order (customer, quote, order, shipment) and links it back to the InPost order.
 */
class MagentoOrderCreator
{
    public function __construct(
        private readonly InpostOrderFactory $inpostOrderFactory,
        private readonly InpostOrderResource $inpostOrderResource,
        private readonly LoggerInterface $logger,
        private readonly CartManagementInterface $cartManagement,
        private readonly InpostOrderDataExtractor $dataExtractor,
        private readonly MagentoOrderBuilder $orderBuilder,
        private readonly OrderRepository $orderRepository,
        private readonly InpostShipmentCreator $shipmentCreator,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Create the Magento order for an already-accepted InPost order.
     *
     * @param string $inpostOrderId
     * @param string $language
     * @return array
     * @throws LocalizedException
     */
    public function createForInpostOrder(string $inpostOrderId, string $language = 'pl'): array
    {
        try {
            // 1. Load InPost order from database
            $inpostOrder = $this->inpostOrderFactory->create();
            $this->inpostOrderResource->load($inpostOrder, $inpostOrderId, 'inpost_order_id');

            if (!$inpostOrder->getId()) {
                throw new LocalizedException(__('InPost order not found: %1', $inpostOrderId));
            }

            // 2. Skip if already converted to a Magento order
            if ($inpostOrder->getMagentoOrderId()) {
                throw new LocalizedException(
                    __('Order already converted to Magento order #%1', $inpostOrder->getMagentoOrderId())
                );
            }

            // 3. Get order data from JSON
            $orderData = $inpostOrder->getOrderDataAsArray();
            if (empty($orderData)) {
                throw new LocalizedException(__('Order data is missing or invalid'));
            }

            // 4. Create customer if doesn't exist
            $customer = $this->orderRepository->getOrCreateCustomer($orderData);

            // 5. Create quote from InPost order
            $quote = $this->orderBuilder->createQuoteFromInpostOrder($orderData, $customer, $language);

            // 6. Convert quote to Magento order
            $magentoOrder = $this->cartManagement->submit($quote);

            if (!$magentoOrder || !$magentoOrder->getId()) {
                throw new LocalizedException(__('Failed to create Magento order'));
            }

            // 7. Link the InPost order to the created Magento order
            $inpostOrder->setMagentoOrderId((int)$magentoOrder->getId());
            $this->inpostOrderResource->save($inpostOrder);

            // 8. Save order with InPost data for tracking
            $grandTotal = $this->dataExtractor->extractTotalAmount($orderData);
            $currency = $this->dataExtractor->extractTotalCurrency($orderData);

            $savedOrder = $this->orderRepository->saveOrderWithInpostData(
                $magentoOrder,
                $inpostOrderId,
                $language,
                $orderData,
                $grandTotal,
                $currency
            );

            // 9. Record the order event
            $this->orderRepository->createOrUpdateOrderEvent(
                $inpostOrderId,
                (int)$savedOrder->getId(),
                OrderEvent::EVENT_TYPE_ACCEPTED,
                $this->dateTime->gmtDate()
            );

            // 10. Auto-create the InPost ShipX shipment via Smartmage (best-effort,
            //     never blocks order creation — failures are logged inside the service).
            $this->shipmentCreator->createForOrder($savedOrder);

            $this->logger->info(sprintf(
                'Created Magento order %s for InPost order %s',
                $magentoOrder->getIncrementId(),
                $inpostOrderId
            ));

            return [
                'success' => true,
                'message' => sprintf('Magento order #%s created.', $magentoOrder->getIncrementId()),
                'magento_order' => $magentoOrder,
                'inpost_order' => $inpostOrder
            ];

        } catch (LocalizedException $e) {
            $this->logger->error(sprintf(
                'Failed to create Magento order for InPost order %s: %s',
                $inpostOrderId,
                $e->getMessage()
            ));
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Unexpected error creating Magento order for InPost order %s: %s',
                $inpostOrderId,
                $e->getMessage()
            ));
            throw new LocalizedException(
                __('Failed to create Magento order: %1', $e->getMessage())
            );
        }
    }
}
