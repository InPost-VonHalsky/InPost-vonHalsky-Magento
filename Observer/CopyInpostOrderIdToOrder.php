<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;

/**
 * Observer to copy inpost_order_id from quote to order
 *
 * Listens to: sales_model_service_quote_submit_before
 */
class CopyInpostOrderIdToOrder implements ObserverInterface
{
    /**
     * Copy InPost order ID from quote to order
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var Quote $quote */
        $quote = $observer->getEvent()->getData('quote');

        /** @var Order $order */
        $order = $observer->getEvent()->getData('order');

        if ($quote && $order) {
            $inpostOrderId = $quote->getData('inpost_order_id');

            if ($inpostOrderId) {
                $order->setData('inpost_order_id', $inpostOrderId);
            }
        }
    }
}
