<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Observer to disable email communications for InPost orders
 */
class DisableOrderEmailObserver implements ObserverInterface
{
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Disable email sending for InPost orders
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            // Get the transport object from the event
            $transport = $observer->getEvent()->getTransport();
            
            if (!$transport) {
                return;
            }

            // Try to get order from various template variables
            $order = $this->extractOrderFromTransport($transport);
            
            if (!$order instanceof \Magento\Sales\Model\Order) {
                return;
            }

            // Check if this is an InPost order
            if ($this->isInPostOrder($order)) {
                // Log the email blocking action
                $this->logger->info(sprintf(
                    'Blocking email for InPost order #%s (ID: %d). Email type: %s',
                    $order->getIncrementId(),
                    $order->getId(),
                    $this->getEmailTypeFromEvent($observer->getEvent()->getName())
                ));

                // Stop the email by clearing the template
                $transport->setData('template_id', null);
                $transport->setData('template_options', null);
                $transport->setData('template_vars', []);
                
                // Or alternatively, set a flag to skip sending
                $transport->setData('skip_sending', true);
            }

        } catch (\Exception $e) {
            // Log error but don't throw exception to avoid breaking the flow
            $this->logger->error(sprintf(
                'Error in DisableOrderEmailObserver: %s',
                $e->getMessage()
            ));
        }
    }

    /**
     * Extract order from transport template variables
     *
     * @param \Magento\Framework\DataObject $transport
     * @return Order|null
     */
    private function extractOrderFromTransport($transport): ?Order
    {
        $templateVars = $transport->getData('template_vars') ?? [];
        
        // Try different variable names that might contain the order
        $orderVariables = ['order', 'invoice', 'shipment', 'creditmemo'];
        
        foreach ($orderVariables as $varName) {
            if (isset($templateVars[$varName])) {
                $object = $templateVars[$varName];
                
                // If it's directly an order
                if ($object instanceof Order) {
                    return $object;
                }
                
                // If it's an invoice, shipment, or creditmemo, get the order
                if (method_exists($object, 'getOrder')) {
                    $order = $object->getOrder();
                    if ($order instanceof Order) {
                        return $order;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Check if order is from InPost by checking if it has InPost events
     *
     * @param Order $order
     * @return bool
     */
    private function isInPostOrder(Order $order): bool
    {
        try {
            // Get the order's entity ID
            $orderId = $order->getId();
            
            if (!$orderId) {
                return false;
            }

            // Check if there are any InPost events for this order
            $resource = $order->getResource();
            $connection = $resource->getConnection();
            
            $select = $connection->select()
                ->from($resource->getTable('inpost_order_event'), ['COUNT(*)'])
                ->where('magento_order_id = ?', $orderId);
                
            $count = $connection->fetchOne($select);
            
            $isInPostOrder = (int)$count > 0;
            
            if ($isInPostOrder) {
                $this->logger->debug(sprintf(
                    'Order #%s (ID: %d) identified as InPost order (%d events found)',
                    $order->getIncrementId(),
                    $orderId,
                    $count
                ));
            }
            
            return $isInPostOrder;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Error checking InPost order status for order #%s: %s',
                $order->getIncrementId() ?? 'Unknown',
                $e->getMessage()
            ));
            return false;
        }
    }

    /**
     * Get human-readable email type from event name
     *
     * @param string $eventName
     * @return string
     */
    private function getEmailTypeFromEvent(string $eventName): string
    {
        $emailTypes = [
            'email_order_set_template_vars_before' => 'Order Confirmation',
            'email_order_comment_set_template_vars_before' => 'Order Status Update',
            'email_invoice_set_template_vars_before' => 'Invoice',
            'email_shipment_set_template_vars_before' => 'Shipment',
            'email_creditmemo_set_template_vars_before' => 'Credit Memo'
        ];

        return $emailTypes[$eventName] ?? 'Unknown Email Type';
    }
}
