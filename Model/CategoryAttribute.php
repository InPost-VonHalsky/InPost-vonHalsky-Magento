<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class CategoryAttribute extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute::class);
    }

    /**
     * Get InPost category UUID (business identifier)
     */
    public function getInpostCategoryId(): ?string
    {
        return $this->getData('inpost_category_id');
    }

    /**
     * Set InPost category UUID (business identifier)
     */
    public function setInpostCategoryId(string $uuid): self
    {
        return $this->setData('inpost_category_id', $uuid);
    }

    /**
     * Get category mapping entity ID (technical FK to inpost_category_mapping.entity_id)
     */
    public function getCategoryMappingId(): ?int
    {
        return $this->getData('category_mapping_id') ? (int)$this->getData('category_mapping_id') : null;
    }

    /**
     * Set category mapping entity ID (technical FK to inpost_category_mapping.entity_id)
     */
    public function setCategoryMappingId(int $id): self
    {
        return $this->setData('category_mapping_id', $id);
    }

    /**
     * @deprecated Use getCategoryMappingId() instead
     */
    public function getInpostCategoryMappingId(): ?int
    {
        return $this->getCategoryMappingId();
    }

    /**
     * @deprecated Use setCategoryMappingId() instead
     */
    public function setInpostCategoryMappingId(int $id): self
    {
        return $this->setCategoryMappingId($id);
    }

    /**
     * @deprecated Use getCategoryMappingId() instead. This column name was misleading.
     */
    public function getMagentoCategoryMappingId(): ?int
    {
        return $this->getCategoryMappingId();
    }

    public function getInpostAttributeId(): ?int
    {
        return $this->getData('inpost_attribute_id') ? (int)$this->getData('inpost_attribute_id') : null;
    }

    public function setInpostAttributeId(int $id): self
    {
        return $this->setData('inpost_attribute_id', $id);
    }

    public function getMagentoAttributeCode(): ?string
    {
        return $this->getData('magento_attribute_code');
    }

    public function setMagentoAttributeCode(?string $code): self
    {
        return $this->setData('magento_attribute_code', $code);
    }

    public function getCreatedAt(): ?string
    {
        return $this->getData('created_at');
    }

    public function getUpdatedAt(): ?string
    {
        return $this->getData('updated_at');
    }
}
