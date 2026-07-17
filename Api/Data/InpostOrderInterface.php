<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api\Data;

interface InpostOrderInterface
{
    /**
     * Constants for keys of data array. Identical to the name of the getter in snake case
     */
    public const ENTITY_ID = 'entity_id';
    public const INPOST_ORDER_ID = 'inpost_order_id';
    public const STATUS = 'status';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const BUYER_EMAIL = 'buyer_email';
    public const BUYER_NAME = 'buyer_name';
    public const TOTAL_AMOUNT = 'total_amount';
    public const TOTAL_CURRENCY = 'total_currency';
    public const ITEMS_COUNT = 'items_count';
    public const ORDER_DATA = 'order_data';
    public const ORGANIZATION_ID = 'organization_id';
    public const SYNCED_AT = 'synced_at';
    public const MAGENTO_ORDER_ID = 'magento_order_id';

    /**
     * Get entity ID
     *
     * @return int|null
     */
    public function getEntityId(): ?int;

    /**
     * Set entity ID
     *
     * @param int $entityId
     * @return $this
     */
    public function setEntityId($entityId): InpostOrderInterface;

    /**
     * Get InPost order ID
     *
     * @return string|null
     */
    public function getInpostOrderId(): ?string;

    /**
     * Set InPost order ID
     *
     * @param string $inpostOrderId
     * @return $this
     */
    public function setInpostOrderId(string $inpostOrderId): InpostOrderInterface;

    /**
     * Get status
     *
     * @return string|null
     */
    public function getStatus(): ?string;

    /**
     * Set status
     *
     * @param string $status
     * @return $this
     */
    public function setStatus(string $status): InpostOrderInterface;

    /**
     * Get created at
     *
     * @return string|null
     */
    public function getCreatedAt(): ?string;

    /**
     * Set created at
     *
     * @param string $createdAt
     * @return $this
     */
    public function setCreatedAt(string $createdAt): InpostOrderInterface;

    /**
     * Get updated at
     *
     * @return string|null
     */
    public function getUpdatedAt(): ?string;

    /**
     * Set updated at
     *
     * @param string $updatedAt
     * @return $this
     */
    public function setUpdatedAt(string $updatedAt): InpostOrderInterface;

    /**
     * Get buyer email
     *
     * @return string|null
     */
    public function getBuyerEmail(): ?string;

    /**
     * Set buyer email
     *
     * @param string|null $buyerEmail
     * @return $this
     */
    public function setBuyerEmail(?string $buyerEmail): InpostOrderInterface;

    /**
     * Get buyer name
     *
     * @return string|null
     */
    public function getBuyerName(): ?string;

    /**
     * Set buyer name
     *
     * @param string|null $buyerName
     * @return $this
     */
    public function setBuyerName(?string $buyerName): InpostOrderInterface;

    /**
     * Get total amount
     *
     * @return float|null
     */
    public function getTotalAmount(): ?float;

    /**
     * Set total amount
     *
     * @param float|null $totalAmount
     * @return $this
     */
    public function setTotalAmount(?float $totalAmount): InpostOrderInterface;

    /**
     * Get total currency
     *
     * @return string|null
     */
    public function getTotalCurrency(): ?string;

    /**
     * Set total currency
     *
     * @param string|null $totalCurrency
     * @return $this
     */
    public function setTotalCurrency(?string $totalCurrency): InpostOrderInterface;

    /**
     * Get items count
     *
     * @return int|null
     */
    public function getItemsCount(): ?int;

    /**
     * Set items count
     *
     * @param int|null $itemsCount
     * @return $this
     */
    public function setItemsCount(?int $itemsCount): InpostOrderInterface;

    /**
     * Get order data
     *
     * @return string|null
     */
    public function getOrderData(): ?string;

    /**
     * Set order data
     *
     * @param string|null $orderData
     * @return $this
     */
    public function setOrderData(?string $orderData): InpostOrderInterface;

    /**
     * Get organization ID
     *
     * @return string|null
     */
    public function getOrganizationId(): ?string;

    /**
     * Set organization ID
     *
     * @param string|null $organizationId
     * @return $this
     */
    public function setOrganizationId(?string $organizationId): InpostOrderInterface;

    /**
     * Get synced at
     *
     * @return string|null
     */
    public function getSyncedAt(): ?string;

    /**
     * Set synced at
     *
     * @param string $syncedAt
     * @return $this
     */
    public function setSyncedAt(string $syncedAt): InpostOrderInterface;

    /**
     * Get Magento order ID
     *
     * @return int|null
     */
    public function getMagentoOrderId(): ?int;

    /**
     * Set Magento order ID
     *
     * @param int|null $magentoOrderId
     * @return $this
     */
    public function setMagentoOrderId(?int $magentoOrderId): InpostOrderInterface;
}
