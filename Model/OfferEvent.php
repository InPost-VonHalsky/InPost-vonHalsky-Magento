<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferEvent extends AbstractModel
{
    // OfferEventType enum from API specification
    const EVENT_TYPE_CREATED = 'CREATED';
    const EVENT_TYPE_REJECTED = 'REJECTED';
    const EVENT_TYPE_REOPENED = 'REOPENED';
    const EVENT_TYPE_CLOSED = 'CLOSED';
    const EVENT_TYPE_PUBLISHED = 'PUBLISHED';
    const EVENT_TYPE_VALIDATION_FAILED = 'VALIDATION_FAILED';
    const EVENT_TYPE_SOLDOUT = 'SOLDOUT';
    const EVENT_TYPE_UPDATED = 'UPDATED';

    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\OfferEvent::class);
    }

    /**
     * Get offer event type
     *
     * @return string|null
     */
    public function getOfferEventType(): ?string
    {
        return $this->getData('offer_event_type');
    }

    /**
     * Set offer event type
     *
     * @param string $eventType
     * @return $this
     */
    public function setOfferEventType(string $eventType): self
    {
        return $this->setData('offer_event_type', $eventType);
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
     * Get InPost offer event ID (UUID from API)
     *
     * @return string|null
     */
    public function getInpostOfferEventId(): ?string
    {
        return $this->getData('inpost_offer_event_id');
    }

    /**
     * Set InPost offer event ID (UUID from API)
     *
     * @param string|null $eventId
     * @return $this
     */
    public function setInpostOfferEventId(?string $eventId): self
    {
        return $this->setData('inpost_offer_event_id', $eventId);
    }

    /**
     * Get InPost offer ID
     *
     * @return string|null
     */
    public function getInpostOfferId(): ?string
    {
        return $this->getData('inpost_offer_id');
    }

    /**
     * Set InPost offer ID
     *
     * @param string $offerId
     * @return $this
     */
    public function setInpostOfferId(string $offerId): self
    {
        return $this->setData('inpost_offer_id', $offerId);
    }

    /**
     * Get all available offer event types
     *
     * @return array
     */
    public static function getAvailableEventTypes(): array
    {
        return [
            self::EVENT_TYPE_CREATED => __('Created'),
            self::EVENT_TYPE_REJECTED => __('Rejected'),
            self::EVENT_TYPE_REOPENED => __('Reopened'),
            self::EVENT_TYPE_CLOSED => __('Closed'),
            self::EVENT_TYPE_PUBLISHED => __('Published'),
            self::EVENT_TYPE_VALIDATION_FAILED => __('Validation Failed'),
            self::EVENT_TYPE_SOLDOUT => __('Sold Out'),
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
