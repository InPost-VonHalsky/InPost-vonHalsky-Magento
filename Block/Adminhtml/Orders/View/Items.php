<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Orders\View;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Inpost\VonHalsky\Model\InpostOrder;

class Items extends Template
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get InPost order
     *
     * @return InpostOrder|null
     */
    public function getOrder(): ?InpostOrder
    {
        return $this->registry->registry('current_inpost_order');
    }

    /**
     * Get order items from JSON data
     *
     * @return array
     */
    public function getItems(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        $orderData = $order->getOrderDataAsArray();

        if (isset($orderData['orderLines']) && is_array($orderData['orderLines'])) {
            return $orderData['orderLines'];
        }

        // Alternative path in JSON structure
        if (isset($orderData['items']) && is_array($orderData['items'])) {
            return $orderData['items'];
        }

        return [];
    }

    /**
     * Format price
     *
     * @param array $price
     * @return string
     */
    public function formatPrice(array $price): string
    {
        if (isset($price['amount'], $price['currency'])) {
            return sprintf(
                '%s %s',
                number_format((float)$price['amount'], 2, '.', ' '),
                strtoupper($price['currency'])
            );
        }

        return '-';
    }

    /**
     * Get the unit price Money array for an item (real API shape: offer.price).
     *
     * @param array $item
     * @return array|null
     */
    private function getItemPriceData(array $item): ?array
    {
        if (isset($item['offer']['price']['amount'])) {
            return $item['offer']['price'];
        }

        // Legacy fallback
        if (isset($item['price']['amount'])) {
            return $item['price'];
        }

        return null;
    }

    /**
     * Get formatted unit price for an item.
     *
     * @param array $item
     * @return string
     */
    public function getItemPrice(array $item): string
    {
        $price = $this->getItemPriceData($item);

        return $price ? $this->formatPrice($price) : '-';
    }

    /**
     * Calculate item total
     *
     * @param array $item
     * @return string
     */
    public function getItemTotal(array $item): string
    {
        $price = $this->getItemPriceData($item);
        if ($price === null) {
            return '-';
        }

        $amount = (float)$price['amount'];
        $quantity = (int)($item['quantity'] ?? 1);
        $total = $amount * $quantity;

        return sprintf(
            '%s %s',
            number_format($total, 2, '.', ' '),
            strtoupper($price['currency'] ?? '')
        );
    }

    /**
     * Get order total
     *
     * @return string
     */
    public function getOrderTotal(): string
    {
        $order = $this->getOrder();
        if (!$order) {
            return '-';
        }

        $amount = $order->getTotalAmount();
        $currency = $order->getTotalCurrency();

        if ($amount === null) {
            // Try to calculate from items
            $items = $this->getItems();
            $total = 0;
            $curr = '';

            foreach ($items as $item) {
                if (isset($item['price']['amount'], $item['quantity'])) {
                    $total += (float)$item['price']['amount'] * (int)$item['quantity'];
                    if (!$curr && isset($item['price']['currency'])) {
                        $curr = $item['price']['currency'];
                    }
                }
            }

            if ($total > 0) {
                return sprintf(
                    '%s %s',
                    number_format($total, 2, '.', ' '),
                    strtoupper($curr)
                );
            }

            return '-';
        }

        return sprintf(
            '%s %s',
            number_format($amount, 2, '.', ' '),
            strtoupper($currency ?? '')
        );
    }

    /**
     * Get item name
     *
     * @param array $item
     * @return string
     */
    public function getItemName(array $item): string
    {
        // Try different possible keys for product name
        if (isset($item['offer']['product']['name'])) {
            return $item['offer']['product']['name'];
        }

        if (isset($item['product']['name'])) {
            return $item['product']['name'];
        }

        if (isset($item['name'])) {
            return $item['name'];
        }

        if (isset($item['offer']['externalId'])) {
            return 'Product ' . $item['offer']['externalId'];
        }

        return __('Unknown Product')->render();
    }

    /**
     * Get item SKU
     *
     * @param array $item
     * @return string
     */
    public function getItemSku(array $item): string
    {
        if (isset($item['offer']['product']['sku'])) {
            return $item['offer']['product']['sku'];
        }

        if (isset($item['product']['sku'])) {
            return $item['product']['sku'];
        }

        if (isset($item['sku'])) {
            return $item['sku'];
        }

        if (isset($item['offer']['externalId'])) {
            return $item['offer']['externalId'];
        }

        return '-';
    }

    /**
     * Get item quantity
     *
     * @param array $item
     * @return int
     */
    public function getItemQuantity(array $item): int
    {
        return (int)($item['quantity'] ?? 1);
    }
}
