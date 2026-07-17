<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OrderEvent extends AbstractModel
{
    // OrderEventType enum from API specification
    const EVENT_TYPE_CREATED = 'CREATED';
    const EVENT_TYPE_ACCEPTED = 'ACCEPTED';
    const EVENT_TYPE_REFUSED = 'REFUSED';
    const EVENT_TYPE_REJECTED = 'REJECTED';
    const EVENT_TYPE_CANCELLED = 'CANCELLED';
    const EVENT_TYPE_PAID = 'PAID';
    const EVENT_TYPE_PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';
    const EVENT_TYPE_REFUNDED = 'REFUNDED';
    const EVENT_TYPE_SHIPPED = 'SHIPPED';
    const EVENT_TYPE_RETURN_CREATED = 'RETURN_CREATED';
    const EVENT_TYPE_UPDATED = 'UPDATED';

    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\OrderEvent::class);
    }

    /**
     * Get order event type
     *
     * @return string|null
     */
    public function getOrderEventType(): ?string
    {
        return $this->getData('order_event_type');
    }

    /**
     * Set order event type
     *
     * @param string $eventType
     * @return $this
     */
    public function setOrderEventType(string $eventType): self
    {
        return $this->setData('order_event_type', $eventType);
    }

    /**
     * Get occurred at timestamp
     *
     * @return string|null
     */
    public function getOccuredAt(): ?string
    {
        return $this->getData('occured_at');
    }

    /**
     * Set occurred at timestamp
     *
     * @param string $timestamp
     * @return $this
     */
    public function setOccuredAt(string $timestamp): self
    {
        return $this->setData('occured_at', $timestamp);
    }

    /**
     * Get InPost order event ID (UUID from API)
     *
     * @return string|null
     */
    public function getInpostOrderEventId(): ?string
    {
        return $this->getData('inpost_order_event_id');
    }

    /**
     * Set InPost order event ID (UUID from API)
     *
     * @param string|null $eventId
     * @return $this
     */
    public function setInpostOrderEventId(?string $eventId): self
    {
        return $this->setData('inpost_order_event_id', $eventId);
    }

    /**
     * Get InPost order ID
     *
     * @return string|null
     */
    public function getInpostOrderId(): ?string
    {
        return $this->getData('inpost_order_id');
    }

    /**
     * Set InPost order ID
     *
     * @param string $orderId
     * @return $this
     */
    public function setInpostOrderId(string $orderId): self
    {
        return $this->setData('inpost_order_id', $orderId);
    }

    /**
     * Get Magento order ID
     *
     * @return int|null
     */
    public function getMagentoOrderId(): ?int
    {
        $orderId = $this->getData('magento_order_id');
        return $orderId ? (int) $orderId : null;
    }

    /**
     * Set Magento order ID
     *
     * @param int|null $orderId
     * @return $this
     */
    public function setMagentoOrderId(?int $orderId): self
    {
        return $this->setData('magento_order_id', $orderId);
    }

    /**
     * Get all available order event types
     *
     * @return array
     */
    public static function getAvailableEventTypes(): array
    {
        return [
            self::EVENT_TYPE_CREATED => __('Created'),
            self::EVENT_TYPE_ACCEPTED => __('Accepted'),
            self::EVENT_TYPE_REFUSED => __('Refused'),
            self::EVENT_TYPE_REJECTED => __('Rejected'),
            self::EVENT_TYPE_CANCELLED => __('Cancelled'),
            self::EVENT_TYPE_PAID => __('Paid'),
            self::EVENT_TYPE_PARTIALLY_REFUNDED => __('Partially Refunded'),
            self::EVENT_TYPE_REFUNDED => __('Refunded'),
            self::EVENT_TYPE_SHIPPED => __('Shipped'),
            self::EVENT_TYPE_RETURN_CREATED => __('Return Created'),
            self::EVENT_TYPE_UPDATED => __('Updated')
        ];
    }

    /**
     * Check if event type is valid
     *
     * @param string $eventType
     * @return bool
     */
    public static function isValidEventType(string $eventType): bool
    {
        return array_key_exists($eventType, self::getAvailableEventTypes());
    }
}
