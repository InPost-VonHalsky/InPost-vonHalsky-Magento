<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class CategoryLink extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\CategoryLink::class);
    }

    /**
     * Get Magento Category ID
     *
     * @return int|null
     */
    public function getMagentoCategoryId(): ?int
    {
        $id = $this->getData('magento_category_id');
        return $id !== null ? (int)$id : null;
    }

    /**
     * Set Magento Category ID
     *
     * @param int $categoryId
     * @return $this
     */
    public function setMagentoCategoryId(int $categoryId): self
    {
        return $this->setData('magento_category_id', $categoryId);
    }

    /**
     * Get InPost Category ID
     *
     * @return string|null
     */
    public function getInpostCategoryId(): ?string
    {
        return $this->getData('inpost_category_id');
    }

    /**
     * Set InPost Category ID
     *
     * @param string $categoryId
     * @return $this
     */
    public function setInpostCategoryId(string $categoryId): self
    {
        return $this->setData('inpost_category_id', $categoryId);
    }

    /**
     * Get Store ID
     *
     * @return int|null
     */
    public function getStoreId(): ?int
    {
        $id = $this->getData('store_id');
        return $id !== null ? (int)$id : null;
    }

    /**
     * Set Store ID
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId(int $storeId): self
    {
        return $this->setData('store_id', $storeId);
    }

    /**
     * Get Mapping ID
     *
     * @return int|null
     */
    public function getMappingId(): ?int
    {
        $id = $this->getData('mapping_id');
        return $id !== null ? (int)$id : null;
    }

    /**
     * Set Mapping ID
     *
     * @param int $mappingId
     * @return $this
     */
    public function setMappingId(int $mappingId): self
    {
        return $this->setData('mapping_id', $mappingId);
    }
}
