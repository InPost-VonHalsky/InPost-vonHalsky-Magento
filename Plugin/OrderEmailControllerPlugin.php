<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Plugin;

use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Plugin to correct admin notification when InPost order emails are blocked
 */
class OrderEmailControllerPlugin
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly MessageManagerInterface $messageManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ResourceConnection $resourceConnection,
        private readonly RequestInterface $request,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Intercept after email controller execution to fix notification message
     *
     * @param \Magento\Sales\Controller\Adminhtml\Order\Email $subject
     * @param Redirect $result
     * @return Redirect
     */
    public function afterExecute(
        \Magento\Sales\Controller\Adminhtml\Order\Email $subject,
        $result
    ): Redirect {
        try {
            // Get order ID from request
            $orderId = $this->request->getParam('order_id');
            if (!$orderId) {
                return $result;
            }

            // Load the order
            $order = $this->orderRepository->get((int)$orderId);

            // Check if email blocking is enabled
            if (!$this->isEmailBlockingEnabled($order->getStoreId())) {
                return $result;
            }

            // Check if this is an InPost order
            if (!$this->isInPostOrder((int)$orderId)) {
                return $result;
            }

            // Check if email was actually sent
            // If email_sent is not true, it means the email was blocked
            if ($order->getEmailSent() !== true) {
                // Remove the success message and add a notice instead
                $this->replaceSuccessMessage();
            }

        } catch (\Exception $e) {
            // Log the error but don't break the admin flow
            $this->logger->error(sprintf(
                'Error in OrderEmailControllerPlugin: %s',
                $e->getMessage()
            ));
        }

        return $result;
    }

    /**
     * Check if order is from InPost
     *
     * @param int $orderId
     * @return bool
     */
    private function isInPostOrder(int $orderId): bool
    {
        try {
            $connection = $this->resourceConnection->getConnection();
            $tableName = $this->resourceConnection->getTableName('inpost_order_event');

            $select = $connection->select()
                ->from($tableName, ['COUNT(*)'])
                ->where('magento_order_id = ?', $orderId);

            $count = $connection->fetchOne($select);

            return (int)$count > 0;

        } catch (\Exception $e) {
            $this->logger->error(sprintf(
                'Error checking InPost order status for order ID %d: %s',
                $orderId,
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
     * Replace the success message with a notice about blocked email
     *
     * @return void
     */
    private function replaceSuccessMessage(): void
    {
        // Get all messages
        $messages = $this->messageManager->getMessages(true);

        // Clear all messages
        $this->messageManager->getMessages(true);

        // Re-add non-success messages and replace the success message
        $successMessageFound = false;
        foreach ($messages->getItems() as $message) {
            if ($message->getType() === 'success' &&
                $message->getText() === __('You sent the order email.')) {
                // This is the message we want to replace
                $successMessageFound = true;
                $this->messageManager->addNoticeMessage(
                    __('Email was not sent (blocked for InPost orders)')
                );
            } else {
                // Keep other messages as they are
                switch ($message->getType()) {
                    case 'error':
                        $this->messageManager->addErrorMessage($message->getText());
                        break;
                    case 'warning':
                        $this->messageManager->addWarningMessage($message->getText());
                        break;
                    case 'notice':
                        $this->messageManager->addNoticeMessage($message->getText());
                        break;
                    case 'success':
                        $this->messageManager->addSuccessMessage($message->getText());
                        break;
                }
            }
        }

        // If we didn't find the success message, add the notice anyway
        if (!$successMessageFound) {
            $this->messageManager->addNoticeMessage(
                __('Email was not sent (blocked for InPost orders)')
            );
        }
    }
}
