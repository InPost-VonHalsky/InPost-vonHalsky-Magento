<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Orders\View;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Inpost\VonHalsky\Model\InpostOrder;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent\CollectionFactory as OrderEventCollectionFactory;

class Events extends Template
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param OrderEventCollectionFactory $orderEventCollectionFactory
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly OrderEventCollectionFactory $orderEventCollectionFactory,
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
     * Get order events
     *
     * @return \Inpost\VonHalsky\Model\ResourceModel\OrderEvent\Collection
     */
    public function getEvents()
    {
        $order = $this->getOrder();
        if (!$order) {
            return $this->orderEventCollectionFactory->create();
        }

        $collection = $this->orderEventCollectionFactory->create();
        $collection->addFieldToFilter('inpost_order_id', $order->getInpostOrderId());
        $collection->setOrder('occured_at', 'DESC');

        return $collection;
    }

    /**
     * Format event date
     *
     * @param string|null $date
     * @return string
     */
    public function formatEventDate(?string $date): string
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
     * Get event type label with styling
     *
     * @param string $eventType
     * @return string
     */
    public function getEventTypeLabel(string $eventType): string
    {
        $eventTypeUpper = strtoupper($eventType);

        $cssClass = match ($eventTypeUpper) {
            'CREATED' => 'grid-severity-notice',
            'ACCEPTED' => 'grid-severity-minor',
            'REFUSED', 'CANCELLED', 'REJECTED' => 'grid-severity-critical',
            'PAID' => 'grid-severity-minor',
            'SHIPPED' => 'grid-severity-minor',
            'PARTIALLY_REFUNDED', 'REFUNDED' => 'grid-severity-major',
            'RETURN_CREATED' => 'grid-severity-major',
            default => 'grid-severity-notice'
        };

        $label = $this->getEventTypeText($eventTypeUpper);

        return sprintf(
            '<span class="%s"><span>%s</span></span>',
            $cssClass,
            $this->escapeHtml($label)
        );
    }

    /**
     * Get human-readable event type text
     *
     * @param string $eventType
     * @return string
     */
    private function getEventTypeText(string $eventType): string
    {
        return match ($eventType) {
            'CREATED' => __('Created')->render(),
            'ACCEPTED' => __('Accepted')->render(),
            'REFUSED' => __('Refused')->render(),
            'REJECTED' => __('Rejected')->render(),
            'CANCELLED' => __('Cancelled')->render(),
            'PAID' => __('Paid')->render(),
            'PARTIALLY_REFUNDED' => __('Partially Refunded')->render(),
            'REFUNDED' => __('Refunded')->render(),
            'SHIPPED' => __('Shipped')->render(),
            'RETURN_CREATED' => __('Return Created')->render(),
            'UPDATED' => __('Updated')->render(),
            default => __(ucfirst(strtolower($eventType)))->render()
        };
    }

    /**
     * Check if there are any events
     *
     * @return bool
     */
    public function hasEvents(): bool
    {
        return $this->getEvents()->getSize() > 0;
    }

    /**
     * Get event icon class
     *
     * @param string $eventType
     * @return string
     */
    public function getEventIconClass(string $eventType): string
    {
        $eventTypeUpper = strtoupper($eventType);

        return match ($eventTypeUpper) {
            'CREATED' => 'icon-success',
            'ACCEPTED' => 'icon-success',
            'PAID' => 'icon-success',
            'SHIPPED' => 'icon-success',
            'REFUSED', 'REJECTED', 'CANCELLED' => 'icon-error',
            'PARTIALLY_REFUNDED', 'REFUNDED' => 'icon-warning',
            'RETURN_CREATED' => 'icon-warning',
            default => 'icon-info'
        };
    }
}
