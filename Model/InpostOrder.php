<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\DataObject\IdentityInterface;
use Inpost\VonHalsky\Api\Data\InpostOrderInterface;

class InpostOrder extends AbstractModel implements InpostOrderInterface, IdentityInterface
{
    /**
     * Cache tag
     */
    public const CACHE_TAG = 'inpost_vonhalsky_order';

    /**
     * @var string
     */
    protected $_cacheTag = self::CACHE_TAG;

    /**
     * @var string
     */
    protected $_eventPrefix = 'inpost_vonhalsky_order';

    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\InpostOrder::class);
    }

    /**
     * Get identities
     *
     * @return array
     */
    public function getIdentities()
    {
        return [self::CACHE_TAG . '_' . $this->getId()];
    }

    /**
     * Get entity ID
     *
     * @return int|null
     */
    public function getEntityId(): ?int
    {
        return $this->getData(self::ENTITY_ID) ? (int)$this->getData(self::ENTITY_ID) : null;
    }

    /**
     * Set entity ID
     *
     * @param int $entityId
     * @return $this
     */
    public function setEntityId($entityId): InpostOrderInterface
    {
        return $this->setData(self::ENTITY_ID, $entityId);
    }

    /**
     * Get InPost order ID
     *
     * @return string|null
     */
    public function getInpostOrderId(): ?string
    {
        return $this->getData(self::INPOST_ORDER_ID);
    }

    /**
     * Set InPost order ID
     *
     * @param string $inpostOrderId
     * @return $this
     */
    public function setInpostOrderId(string $inpostOrderId): InpostOrderInterface
    {
        return $this->setData(self::INPOST_ORDER_ID, $inpostOrderId);
    }

    /**
     * Get status
     *
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->getData(self::STATUS);
    }

    /**
     * Set status
     *
     * @param string $status
     * @return $this
     */
    public function setStatus(string $status): InpostOrderInterface
    {
        return $this->setData(self::STATUS, $status);
    }

    /**
     * Get created at
     *
     * @return string|null
     */
    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }

    /**
     * Set created at
     *
     * @param string $createdAt
     * @return $this
     */
    public function setCreatedAt(string $createdAt): InpostOrderInterface
    {
        return $this->setData(self::CREATED_AT, $createdAt);
    }

    /**
     * Get updated at
     *
     * @return string|null
     */
    public function getUpdatedAt(): ?string
    {
        return $this->getData(self::UPDATED_AT);
    }

    /**
     * Set updated at
     *
     * @param string $updatedAt
     * @return $this
     */
    public function setUpdatedAt(string $updatedAt): InpostOrderInterface
    {
        return $this->setData(self::UPDATED_AT, $updatedAt);
    }

    /**
     * Get buyer email
     *
     * @return string|null
     */
    public function getBuyerEmail(): ?string
    {
        return $this->getData(self::BUYER_EMAIL);
    }

    /**
     * Set buyer email
     *
     * @param string|null $buyerEmail
     * @return $this
     */
    public function setBuyerEmail(?string $buyerEmail): InpostOrderInterface
    {
        return $this->setData(self::BUYER_EMAIL, $buyerEmail);
    }

    /**
     * Get buyer name
     *
     * @return string|null
     */
    public function getBuyerName(): ?string
    {
        return $this->getData(self::BUYER_NAME);
    }

    /**
     * Set buyer name
     *
     * @param string|null $buyerName
     * @return $this
     */
    public function setBuyerName(?string $buyerName): InpostOrderInterface
    {
        return $this->setData(self::BUYER_NAME, $buyerName);
    }

    /**
     * Get total amount
     *
     * @return float|null
     */
    public function getTotalAmount(): ?float
    {
        return $this->getData(self::TOTAL_AMOUNT) ? (float)$this->getData(self::TOTAL_AMOUNT) : null;
    }

    /**
     * Set total amount
     *
     * @param float|null $totalAmount
     * @return $this
     */
    public function setTotalAmount(?float $totalAmount): InpostOrderInterface
    {
        return $this->setData(self::TOTAL_AMOUNT, $totalAmount);
    }

    /**
     * Get total currency
     *
     * @return string|null
     */
    public function getTotalCurrency(): ?string
    {
        return $this->getData(self::TOTAL_CURRENCY);
    }

    /**
     * Set total currency
     *
     * @param string|null $totalCurrency
     * @return $this
     */
    public function setTotalCurrency(?string $totalCurrency): InpostOrderInterface
    {
        return $this->setData(self::TOTAL_CURRENCY, $totalCurrency);
    }

    /**
     * Get items count
     *
     * @return int|null
     */
    public function getItemsCount(): ?int
    {
        return $this->getData(self::ITEMS_COUNT) ? (int)$this->getData(self::ITEMS_COUNT) : null;
    }

    /**
     * Set items count
     *
     * @param int|null $itemsCount
     * @return $this
     */
    public function setItemsCount(?int $itemsCount): InpostOrderInterface
    {
        return $this->setData(self::ITEMS_COUNT, $itemsCount);
    }

    /**
     * Get order data
     *
     * @return string|null
     */
    public function getOrderData(): ?string
    {
        return $this->getData(self::ORDER_DATA);
    }

    /**
     * Set order data
     *
     * @param string|null $orderData
     * @return $this
     */
    public function setOrderData(?string $orderData): InpostOrderInterface
    {
        return $this->setData(self::ORDER_DATA, $orderData);
    }

    /**
     * Get organization ID
     *
     * @return string|null
     */
    public function getOrganizationId(): ?string
    {
        return $this->getData(self::ORGANIZATION_ID);
    }

    /**
     * Set organization ID
     *
     * @param string|null $organizationId
     * @return $this
     */
    public function setOrganizationId(?string $organizationId): InpostOrderInterface
    {
        return $this->setData(self::ORGANIZATION_ID, $organizationId);
    }

    /**
     * Get synced at
     *
     * @return string|null
     */
    public function getSyncedAt(): ?string
    {
        return $this->getData(self::SYNCED_AT);
    }

    /**
     * Set synced at
     *
     * @param string $syncedAt
     * @return $this
     */
    public function setSyncedAt(string $syncedAt): InpostOrderInterface
    {
        return $this->setData(self::SYNCED_AT, $syncedAt);
    }

    /**
     * Get order data as array
     *
     * @return array
     */
    public function getOrderDataAsArray(): array
    {
        $orderData = $this->getOrderData();
        if (!$orderData) {
            return [];
        }

        try {
            $decoded = json_decode($orderData, true);
            return is_array($decoded) ? $decoded : [];
        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Set order data from array
     *
     * @param array $orderData
     * @return $this
     */
    public function setOrderDataFromArray(array $orderData): InpostOrderInterface
    {
        $json = json_encode($orderData, JSON_UNESCAPED_UNICODE);
        return $this->setOrderData($json);
    }

    /**
     * Get Magento order ID
     *
     * @return int|null
     */
    public function getMagentoOrderId(): ?int
    {
        return $this->getData(self::MAGENTO_ORDER_ID) ? (int)$this->getData(self::MAGENTO_ORDER_ID) : null;
    }

    /**
     * Set Magento order ID
     *
     * @param int|null $magentoOrderId
     * @return $this
     */
    public function setMagentoOrderId(?int $magentoOrderId): InpostOrderInterface
    {
        return $this->setData(self::MAGENTO_ORDER_ID, $magentoOrderId);
    }
}
