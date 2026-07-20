<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Orders\View;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Inpost\VonHalsky\Model\InpostOrder;
use Magento\Framework\Pricing\PriceCurrencyInterface;

class Info extends Template
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param PriceCurrencyInterface $priceCurrency
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly PriceCurrencyInterface $priceCurrency,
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
     * Format price with currency
     *
     * @param float|null $amount
     * @param string|null $currency
     * @return string
     */
    public function formatPrice(?float $amount, ?string $currency = null): string
    {
        if ($amount === null) {
            return '-';
        }

        if ($currency) {
            return sprintf('%s %s', number_format($amount, 2, '.', ' '), strtoupper($currency));
        }

        return number_format($amount, 2, '.', ' ');
    }

    /**
     * Format InPost date
     *
     * @param string|null $date
     * @return string
     */
    public function formatInpostDate(?string $date): string
    {
        if (!$date) {
            return '-';
        }

        try {
            return $this->formatTime($date, \IntlDateFormatter::MEDIUM, true);
        } catch (\Exception $e) {
            return $date;
        }
    }

    /**
     * Get status label with color
     *
     * @param string|null $status
     * @return string
     */
    public function getStatusLabel(?string $status): string
    {
        if (!$status) {
            return '<span class="inpost-status-badge is-notice"><span>-</span></span>';
        }

        $statusUpper = strtoupper($status);
        $cssClass = match ($statusUpper) {
            'ACCEPTED', 'PAID', 'SHIPPED' => 'inpost-status-badge is-success',
            'REFUSED', 'CANCELLED' => 'inpost-status-badge is-critical',
            default => 'inpost-status-badge is-notice'
        };

        return sprintf(
            '<span class="%s"><span>%s</span></span>',
            $cssClass,
            $this->escapeHtml(__($statusUpper))
        );
    }

    /**
     * Get the InPost delivery (shipping) cost, formatted, or null when unavailable.
     *
     * @return string|null
     */
    public function getShippingCost(): ?string
    {
        $delivery = $this->getDeliveryInfo();
        $amount = $delivery['price']['amount'] ?? null;

        if ($amount === null) {
            return null;
        }

        return $this->formatPrice((float)$amount, $delivery['price']['currency'] ?? null);
    }

    /**
     * Get order data as array
     *
     * @return array
     */
    public function getOrderDataArray(): array
    {
        $order = $this->getOrder();
        if (!$order) {
            return [];
        }

        return $order->getOrderDataAsArray();
    }

    /**
     * Get buyer full name
     *
     * @return string
     */
    public function getBuyerFullName(): string
    {
        $order = $this->getOrder();
        if (!$order) {
            return '-';
        }

        $orderData = $this->getOrderDataArray();

        // Try to get from order_data JSON first
        if (isset($orderData['buyer']['name'])) {
            return $orderData['buyer']['name'];
        }

        // Fallback to buyer_name field
        return $order->getBuyerName() ?? '-';
    }

    /**
     * Get delivery address from order data.
     *
     * For APM orders the relevant address is the physical location of the parcel machine,
     * stored under delivery.address. The customer's personal address (orderData['address'])
     * is a fallback for courier orders where the delivery goes to a home address.
     *
     * @return array
     */
    public function getBuyerAddress(): array
    {
        $orderData = $this->getOrderDataArray();

        // Prefer delivery point address (APM machine or courier delivery address)
        if (!empty($orderData['delivery']['address']['city'])) {
            return $orderData['delivery']['address'];
        }

        // Fallback: customer personal address (courier orders)
        if (isset($orderData['address'])) {
            return $orderData['address'];
        }

        return [];
    }

    /**
     * Get delivery info (type, APM code/name, address).
     *
     * @return array
     */
    public function getDeliveryInfo(): array
    {
        $orderData = $this->getOrderDataArray();
        return $orderData['delivery'] ?? [];
    }

    /**
     * Format address.
     *
     * Handles both 'postCode' (from extractAddressFromObject) and
     * 'postalCode' key variants defensively.
     *
     * @param array $address
     * @return string
     */
    public function formatAddress(array $address): string
    {
        if (empty($address)) {
            return '-';
        }

        $parts = [];

        if (!empty($address['street'])) {
            $parts[] = $address['street'];
        }

        // building/buildingNumber are stored under both keys — use whichever is set
        $building = $address['buildingNumber'] ?? $address['building'] ?? '';
        if ($building !== '') {
            $parts[] = $building;
        }

        $flat = $address['apartmentNumber'] ?? $address['flat'] ?? '';
        if ($flat !== '') {
            $parts[] = '/' . $flat;
        }

        $line1 = implode(' ', $parts);

        $line2Parts = [];
        // Support both 'postCode' (extractAddressFromObject) and 'postalCode' variants
        $postalCode = $address['postCode'] ?? $address['postalCode'] ?? '';
        if ($postalCode !== '') {
            $line2Parts[] = $postalCode;
        }

        if (!empty($address['city'])) {
            $line2Parts[] = $address['city'];
        }

        $line2 = implode(' ', $line2Parts);

        $result = [];
        if ($line1) {
            $result[] = $line1;
        }
        if ($line2) {
            $result[] = $line2;
        }

        if (!empty($address['countryCode'])) {
            $result[] = strtoupper($address['countryCode']);
        }

        return implode(', ', $result);
    }
}
