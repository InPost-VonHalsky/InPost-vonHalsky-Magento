<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;
use Magento\Framework\DB\Transaction;
use Inpost\VonHalsky\Model\OrderLineFactory;
use Inpost\VonHalsky\Model\ResourceModel\OrderLine as OrderLineResource;
use Inpost\VonHalsky\Model\OrderEventFactory;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent as OrderEventResource;
use Psr\Log\LoggerInterface;

/**
 * Observer to save InPost order lines after order is created
 * and set appropriate order status based on InPost order status
 *
 * Listens to: sales_model_service_quote_submit_success
 */
class SaveInpostOrderLinesObserver implements ObserverInterface
{
    public function __construct(
        private readonly OrderLineFactory $orderLineFactory,
        private readonly OrderLineResource $orderLineResource,
        private readonly OrderEventFactory $orderEventFactory,
        private readonly OrderEventResource $orderEventResource,
        private readonly InvoiceService $invoiceService,
        private readonly Transaction $transaction,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Save InPost offer IDs to inpost_order_lines table
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var Order $order */
        $order = $observer->getEvent()->getData('order');

        /** @var \Magento\Quote\Model\Quote $quote */
        $quote = $observer->getEvent()->getData('quote');

        if (!$order || !$quote) {
            return;
        }

        try {
            // Map quote item IDs to their inpost_offer_id values
            $quoteItemOfferIds = [];
            foreach ($quote->getAllItems() as $quoteItem) {
                $inpostOfferId = $quoteItem->getData('inpost_offer_id');
                if ($inpostOfferId) {
                    $quoteItemOfferIds[$quoteItem->getId()] = $inpostOfferId;
                }
            }

            if (empty($quoteItemOfferIds)) {
                return;
            }

            // Get InPost order ID from order custom attributes
            $inpostOrderId = $order->getData('inpost_order_id');

            // Save InPost offer IDs for order items
            foreach ($order->getAllItems() as $orderItem) {
                $quoteItemId = $orderItem->getQuoteItemId();

                if ($quoteItemId && isset($quoteItemOfferIds[$quoteItemId])) {
                    $inpostOfferId = $quoteItemOfferIds[$quoteItemId];

                    // Create new order line record
                    $orderLine = $this->orderLineFactory->create();
                    $orderLine->setOrderItemId((int)$orderItem->getItemId());
                    $orderLine->setInpostOfferId($inpostOfferId);
                    $orderLine->setQuantity((int)$orderItem->getQtyOrdered());
                    $orderLine->setPrice((float)$orderItem->getPrice());

                    if ($inpostOrderId) {
                        $orderLine->setInpostOrderId($inpostOrderId);
                    }

                    $this->orderLineResource->save($orderLine);

                    $this->logger->info('Saved InPost order line', [
                        'order_item_id' => $orderItem->getItemId(),
                        'inpost_offer_id' => $inpostOfferId,
                        'quantity' => $orderItem->getQtyOrdered(),
                        'price' => $orderItem->getPrice()
                    ]);
                }
            }

            // Set order status based on InPost order event type
            if ($inpostOrderId) {
                $this->handleInpostOrderStatus($order, $inpostOrderId);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to save InPost order lines: ' . $e->getMessage(), [
                'order_id' => $order->getId(),
                'exception' => $e
            ]);
        }
    }

    /**
     * Handle order status based on InPost order event type
     *
     * @param Order $order
     * @param string $inpostOrderId
     * @return void
     */
    private function handleInpostOrderStatus(Order $order, string $inpostOrderId = '0'): void
    {
        try {
            // Load InPost order event
            $orderEvent = $this->orderEventFactory->create();
            $this->orderEventResource->loadByInpostOrderId($orderEvent, $inpostOrderId);

            if (!$orderEvent->getId()) {
                $this->logger->warning('No InPost order event found for order', [
                    'inpost_order_id' => $inpostOrderId,
                    'magento_order_id' => $order->getId()
                ]);
                return;
            }

            $eventType = strtoupper((string)$orderEvent->getOrderEventType());

            $this->logger->info('Processing InPost order status', [
                'inpost_order_id' => $inpostOrderId,
                'event_type' => $eventType,
                'magento_order_id' => $order->getId()
            ]);

            switch ($eventType) {
                case 'ACCEPTED':
                    $this->processAcceptedOrder($order);
                    break;

                case 'REFUSED':
                    $this->processRefusedOrder($order);
                    break;

                default:
                    $this->logger->info('No status change needed for event type: ' . $eventType);
                    break;
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to handle InPost order status: ' . $e->getMessage(), [
                'inpost_order_id' => $inpostOrderId,
                'magento_order_id' => $order->getId(),
                'exception' => $e
            ]);
        }
    }

    /**
     * Process ACCEPTED order - set to processing and create invoice
     *
     * @param Order $order
     * @return void
     */
    private function processAcceptedOrder(Order $order): void
    {
        try {
            // Set order status to processing
            $order->setState(Order::STATE_PROCESSING);
            $order->setStatus(Order::STATE_PROCESSING);
            $order->addCommentToStatusHistory(
                'Order accepted by InPost - payment confirmed. Invoice created automatically.'
            );

            // Create invoice if order can be invoiced
            if ($order->canInvoice()) {
                $invoice = $this->invoiceService->prepareInvoice($order);
                $invoice->setRequestedCaptureCase(Invoice::CAPTURE_OFFLINE);
                $invoice->register();

                $invoice->getOrder()->setIsInProcess(true);

                $transactionSave = $this->transaction
                    ->addObject($invoice)
                    ->addObject($invoice->getOrder());

                $transactionSave->save();

                $this->logger->info('Created invoice for ACCEPTED InPost order', [
                    'order_id' => $order->getId(),
                    'invoice_id' => $invoice->getId()
                ]);

                $order->addCommentToStatusHistory(
                    sprintf('Invoice #%s created automatically for InPost ACCEPTED order', $invoice->getIncrementId())
                );
            }

            $order->save();

            $this->logger->info('Set order status to processing for ACCEPTED InPost order', [
                'order_id' => $order->getId()
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Failed to process ACCEPTED order: ' . $e->getMessage(), [
                'order_id' => $order->getId(),
                'exception' => $e
            ]);
        }
    }

    /**
     * Process REFUSED order - set to canceled
     *
     * @param Order $order
     * @return void
     */
    private function processRefusedOrder(Order $order): void
    {
        try {
            if ($order->canCancel()) {
                $order->cancel();
                $order->addCommentToStatusHistory(
                    'Order refused by InPost - automatically canceled'
                );
                $order->save();

                $this->logger->info('Canceled REFUSED InPost order', [
                    'order_id' => $order->getId()
                ]);
            } else {
                $this->logger->warning('Cannot cancel order - order state does not allow cancellation', [
                    'order_id' => $order->getId(),
                    'state' => $order->getState()
                ]);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to process REFUSED order: ' . $e->getMessage(), [
                'order_id' => $order->getId(),
                'exception' => $e
            ]);
        }
    }
}
