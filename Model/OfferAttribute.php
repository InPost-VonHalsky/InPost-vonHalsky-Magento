<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferAttribute extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferAttribute::class);
    }

    /**
     * Get InPost category ID (UUID)
     * 
     * Note: Database column is 'category_mapping_id' which stores UUID strings.
     * Column was historically named for FK but now stores UUIDs directly.
     *
     * @return string|null
     */
    public function getInpostCategoryId(): ?string
    {
        return $this->getData('category_mapping_id');
    }

    /**
     * Set InPost category ID (UUID)
     * 
     * Note: Database column is 'category_mapping_id' which stores UUID strings.
     * Column was historically named for FK but now stores UUIDs directly.
     *
     * @param string $categoryId UUID string
     * @return $this
     */
    public function setInpostCategoryId(string $categoryId): self
    {
        return $this->setData('category_mapping_id', $categoryId);
    }

    /**
     * Get Magento attribute ID (FK to inpost_attribute.entity_id)
     *
     * @return int|null
     */
    public function getMagentoAttributeId(): ?int
    {
        $value = $this->getData('attribute_id');
        return $value !== null ? (int)$value : null;
    }

    /**
     * Set Magento attribute ID
     *
     * @param int|null $id
     * @return $this
     */
    public function setMagentoAttributeId(?int $id): self
    {
        return $this->setData('attribute_id', $id);
    }
}