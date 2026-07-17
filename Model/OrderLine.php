<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * InPost Order Line Model
 *
 * Links Magento order items with InPost offer IDs
 */
class OrderLine extends AbstractModel
{
    /**
     * @var string
     */
    protected $_eventPrefix = 'inpost_order_line';

    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\OrderLine::class);
    }

    /**
     * Get order item ID
     *
     * @return int|null
     */
    public function getOrderItemId(): ?int
    {
        return $this->getData('order_item_id') ? (int)$this->getData('order_item_id') : null;
    }

    /**
     * Set order item ID
     *
     * @param int $orderItemId
     * @return $this
     */
    public function setOrderItemId(int $orderItemId): self
    {
        return $this->setData('order_item_id', $orderItemId);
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
     * @param string $inpostOfferId
     * @return $this
     */
    public function setInpostOfferId(string $inpostOfferId): self
    {
        return $this->setData('inpost_offer_id', $inpostOfferId);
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
     * @param string|null $inpostOrderId
     * @return $this
     */
    public function setInpostOrderId(?string $inpostOrderId): self
    {
        return $this->setData('inpost_order_id', $inpostOrderId);
    }

    /**
     * Get quantity
     *
     * @return int|null
     */
    public function getQuantity(): ?int
    {
        return $this->getData('quantity') ? (int)$this->getData('quantity') : null;
    }

    /**
     * Set quantity
     *
     * @param int|null $quantity
     * @return $this
     */
    public function setQuantity(?int $quantity): self
    {
        return $this->setData('quantity', $quantity);
    }

    /**
     * Get price
     *
     * @return float|null
     */
    public function getPrice(): ?float
    {
        return $this->getData('price') ? (float)$this->getData('price') : null;
    }

    /**
     * Set price
     *
     * @param float|null $price
     * @return $this
     */
    public function setPrice(?float $price): self
    {
        return $this->setData('price', $price);
    }
}
