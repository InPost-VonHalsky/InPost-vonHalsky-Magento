<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferProduct extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferProduct::class);
    }

    /**
     * Get offer ID
     *
     * @return int|null
     */
    public function getOfferId(): ?int
    {
        return $this->getData('offer_id') ? (int) $this->getData('offer_id') : null;
    }

    /**
     * Set offer ID
     *
     * @param int $offerId
     * @return $this
     */
    public function setOfferId(int $offerId): self
    {
        return $this->setData('offer_id', $offerId);
    }

    /**
     * Get product ID
     *
     * @return int|null
     */
    public function getProductId(): ?int
    {
        return $this->getData('product_id') ? (int) $this->getData('product_id') : null;
    }

    /**
     * Set product ID
     *
     * @param int $productId
     * @return $this
     */
    public function setProductId(int $productId): self
    {
        return $this->setData('product_id', $productId);
    }

    /**
     * Get product name
     *
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->getData('name');
    }

    /**
     * Set product name
     *
     * @param string $name
     * @return $this
     */
    public function setName(string $name): self
    {
        return $this->setData('name', $name);
    }

    /**
     * Get description
     *
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->getData('description');
    }

    /**
     * Set description
     *
     * @param string $description
     * @return $this
     */
    public function setDescription(string $description): self
    {
        return $this->setData('description', $description);
    }

    /**
     * Get brand
     *
     * @return string|null
     */
    public function getBrand(): ?string
    {
        return $this->getData('brand');
    }

    /**
     * Set brand
     *
     * @param string $brand
     * @return $this
     */
    public function setBrand(string $brand): self
    {
        return $this->setData('brand', $brand);
    }

    /**
     * Get model
     *
     * @return string|null
     */
    public function getModel(): ?string
    {
        return $this->getData('model');
    }

    /**
     * Set model
     *
     * @param string $model
     * @return $this
     */
    public function setModel(string $model): self
    {
        return $this->setData('model', $model);
    }

    /**
     * Get SKU
     *
     * @return string|null
     */
    public function getSku(): ?string
    {
        return $this->getData('sku');
    }

    /**
     * Set SKU
     *
     * @param string $sku
     * @return $this
     */
    public function setSku(string $sku): self
    {
        return $this->setData('sku', $sku);
    }

    /**
     * Get EAN
     *
     * @return string|null
     */
    public function getEan(): ?string
    {
        return $this->getData('ean');
    }

    /**
     * Set EAN
     *
     * @param string $ean
     * @return $this
     */
    public function setEan(string $ean): self
    {
        return $this->setData('ean', $ean);
    }

    /**
     * Get InPost category mapping ID
     *
     * @deprecated Category is now stored at offer level. Use $offer->getInpostCategoryId() instead.
     * @return int|null
     */
    public function getCategoryMappingId(): ?int
    {
        $value = $this->getData('category_mapping_id');
        return $value !== null ? (int) $value : null;
    }

    /**
     * Set InPost category mapping ID
     *
     * @deprecated Category is now stored at offer level. Use $offer->setInpostCategoryId() instead.
     * @param int|null $categoryMappingId
     * @return $this
     */
    public function setCategoryMappingId(?int $categoryMappingId): self
    {
        return $this->setData('category_mapping_id', $categoryMappingId);
    }

    /**
     * Get dimension width in millimeters
     *
     * @return int|null
     */
    public function getDimensionWidth(): ?int
    {
        $value = $this->getData('dimension_width');
        return $value !== null ? (int) $value : null;
    }

    /**
     * Set dimension width in millimeters
     *
     * @param int $width
     * @return $this
     */
    public function setDimensionWidth(int $width): self
    {
        return $this->setData('dimension_width', $width);
    }

    /**
     * Get dimension height in millimeters
     *
     * @return int|null
     */
    public function getDimensionHeight(): ?int
    {
        $value = $this->getData('dimension_height');
        return $value !== null ? (int) $value : null;
    }

    /**
     * Set dimension height in millimeters
     *
     * @param int $height
     * @return $this
     */
    public function setDimensionHeight(int $height): self
    {
        return $this->setData('dimension_height', $height);
    }

    /**
     * Get dimension length in millimeters
     *
     * @return int|null
     */
    public function getDimensionLength(): ?int
    {
        $value = $this->getData('dimension_length');
        return $value !== null ? (int) $value : null;
    }

    /**
     * Set dimension length in millimeters
     *
     * @param int $length
     * @return $this
     */
    public function setDimensionLength(int $length): self
    {
        return $this->setData('dimension_length', $length);
    }

    /**
     * Get dimension weight in grams
     *
     * @return int|null
     */
    public function getDimensionWeight(): ?int
    {
        $value = $this->getData('dimension_weight');
        return $value !== null ? (int) $value : null;
    }

    /**
     * Set dimension weight in grams
     *
     * @param int $weight
     * @return $this
     */
    public function setDimensionWeight(int $weight): self
    {
        return $this->setData('dimension_weight', $weight);
    }

    /**
     * Get super model
     *
     * @return string|null
     */
    public function getSuperModel(): ?string
    {
        return $this->getData('super_model');
    }

    /**
     * Set super model
     *
     * @param string $superModel
     * @return $this
     */
    public function setSuperModel(string $superModel): self
    {
        return $this->setData('super_model', $superModel);
    }

    /**
     * Get manufacturer product number
     *
     * @return string|null
     */
    public function getManufacturerProductNumber(): ?string
    {
        return $this->getData('manufacturer_product_number');
    }

    /**
     * Set manufacturer product number
     *
     * @param string $mpn
     * @return $this
     */
    public function setManufacturerProductNumber(string $mpn): self
    {
        return $this->setData('manufacturer_product_number', $mpn);
    }
}