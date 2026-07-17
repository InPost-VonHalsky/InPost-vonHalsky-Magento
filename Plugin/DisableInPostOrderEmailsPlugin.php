<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Plugin;

use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\ShipmentSender;
use Magento\Sales\Model\Order\Email\Sender\CreditmemoSender;
use Magento\Sales\Model\Order\Email\Sender\OrderCommentSender;
use Magento\Sales\Model\Order;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Plugin to disable email sending for InPost orders
 */
class DisableInPostOrderEmailsPlugin
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Disable order confirmation email for InPost orders
     *
     * @param OrderSender $subject
     * @param Order $order
     * @param bool $forceSyncMode
     * @return array|null
     */
    public function beforeSend(
        $subject,
        Order $order,
        bool $forceSyncMode = false
    ): ?array {
        // Check if email blocking is enabled in configuration
        if (!$this->isEmailBlockingEnabled($order->getStoreId())) {
            return [$order, $forceSyncMode];
        }

        // Check if this is an InPost order
        if ($this->isInPostOrder($order)) {
            // Check if this specific email type should be blocked
            $senderClass = get_parent_class($subject);
            if ($this->shouldBlockEmailType($senderClass, (int)$order->getStoreId())) {
                $this->logEmailBlocking($order, $senderClass);
                return null; // Skip sending by returning null
            }
        }

        return [$order, $forceSyncMode];
    }

    /**
     * Check if order is from InPost
     *
     * @param Order $order
     * @return bool
     */
    private function isInPostOrder(Order $order): bool
    {
        try {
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

            return (int)$count > 0;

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
     * Check if email blocking is enabled in configuration
     *
     * @param int|null $storeId
     * @return bool
     */
    private function isEmailBlockingEnabled($storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            'inpost_vonhalsky/email_settings/disable_customer_emails',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if specific email type should be blocked
     *
     * @param string $senderClass
     * @param int|null $storeId
     * @return bool
     */
    private function shouldBlockEmailType(string $senderClass, ?int $storeId = null): bool
    {
        // Get configured email types to disable
        $disabledTypes = $this->scopeConfig->getValue(
            'inpost_vonhalsky/email_settings/email_types_to_disable',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        // If no specific types configured, block all emails
        if (empty($disabledTypes)) {
            return true;
        }

        // Convert comma-separated string to array
        $disabledTypesArray = explode(',', (string) $disabledTypes);

        // Map sender classes to configuration values
        $senderTypeMapping = [
            OrderSender::class => 'order_confirmation',
            InvoiceSender::class => 'invoice',
            ShipmentSender::class => 'shipment',
            CreditmemoSender::class => 'creditmemo',
            OrderCommentSender::class => 'order_status_update'
        ];

        $emailType = $senderTypeMapping[$senderClass] ?? null;

        return $emailType && in_array($emailType, $disabledTypesArray);
    }

    /**
     * Check if logging is enabled
     *
     * @param int|null $storeId
     * @return bool
     */
    private function isLoggingEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            'inpost_vonhalsky/email_settings/log_blocked_emails',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Log email blocking action
     *
     * @param Order $order
     * @param string $senderClass
     * @return void
     */
    private function logEmailBlocking(Order $order, string $senderClass): void
    {
        // Only log if logging is enabled
        if (!$this->isLoggingEnabled((int)$order->getStoreId())) {
            return;
        }

        $emailTypes = [
            OrderSender::class => 'Order Confirmation',
            InvoiceSender::class => 'Invoice',
            ShipmentSender::class => 'Shipment',
            CreditmemoSender::class => 'Credit Memo',
            OrderCommentSender::class => 'Order Comment'
        ];

        $emailType = $emailTypes[$senderClass] ?? basename($senderClass);

        $this->logger->info(sprintf(
            'BLOCKED: %s email for InPost order #%s (ID: %d)',
            $emailType,
            $order->getIncrementId(),
            $order->getId()
        ));
    }
}
