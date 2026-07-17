<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\Data\CategoryMappingInterface;
use Magento\Framework\Model\AbstractModel;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping as CategoryMappingResource;

class CategoryMapping extends AbstractModel implements CategoryMappingInterface
{
    public const ENTITY_ID = 'entity_id';
    public const INPOST_CATEGORY_ID = 'inpost_category_id';
    public const INPOST_PARENT_ID = 'inpost_parent_id';
    public const NAME = 'name';
    public const DESCRIPTION = 'description';
    public const PARENT_ID = 'parent_id';
    public const LEVEL = 'level';
    public const IS_LEAF = 'is_leaf';
    public const IS_ACTIVE = 'is_active';
    public const SORT_ORDER = 'sort_order';
    public const LANGUAGE = 'language';
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = 'updated_at';
    public const SYNCED_AT = 'synced_at';

    // Legacy constants for backward compatibility
    public const CATEGORY_ID = 'inpost_category_id';

    protected function _construct(): void
    {
        $this->_init(CategoryMappingResource::class);
    }

    // Interface implementation methods
    public function getEntityId(): ?int
    {
        $id = $this->getData(self::ENTITY_ID);
        return $id ? (int) $id : null;
    }

    public function setEntityId($entityId)
    {
        return $this->setData(self::ENTITY_ID, $entityId);
    }

    public function getInpostCategoryId(): string
    {
        return $this->getData(self::INPOST_CATEGORY_ID) ?? '';
    }

    public function setInpostCategoryId(string $inpostCategoryId): CategoryMappingInterface
    {
        return $this->setData(self::INPOST_CATEGORY_ID, $inpostCategoryId);
    }

    public function getInpostParentId(): ?string
    {
        return $this->getData(self::INPOST_PARENT_ID);
    }

    public function setInpostParentId(?string $inpostParentId): CategoryMappingInterface
    {
        return $this->setData(self::INPOST_PARENT_ID, $inpostParentId);
    }

    public function getName(): string
    {
        return $this->getData(self::NAME) ?? '';
    }

    public function setName(string $name): CategoryMappingInterface
    {
        return $this->setData(self::NAME, $name);
    }

    public function getDescription(): ?string
    {
        return $this->getData(self::DESCRIPTION);
    }

    public function setDescription(?string $description): CategoryMappingInterface
    {
        return $this->setData(self::DESCRIPTION, $description);
    }

    public function getParentId(): ?int
    {
        $parentId = $this->getData(self::PARENT_ID);
        return $parentId ? (int) $parentId : null;
    }

    public function setParentId(?int $parentId): CategoryMappingInterface
    {
        return $this->setData(self::PARENT_ID, $parentId);
    }

    public function getLevel(): int
    {
        return (int) $this->getData(self::LEVEL);
    }

    public function setLevel(int $level): CategoryMappingInterface
    {
        return $this->setData(self::LEVEL, $level);
    }

    public function getIsLeaf(): bool
    {
        return (bool) $this->getData(self::IS_LEAF);
    }

    public function setIsLeaf(bool $isLeaf): CategoryMappingInterface
    {
        return $this->setData(self::IS_LEAF, $isLeaf ? 1 : 0);
    }

    public function getIsActive(): bool
    {
        return (bool) $this->getData(self::IS_ACTIVE);
    }

    public function setIsActive(bool $isActive): CategoryMappingInterface
    {
        return $this->setData(self::IS_ACTIVE, $isActive ? 1 : 0);
    }

    public function getSortOrder(): int
    {
        return (int) $this->getData(self::SORT_ORDER);
    }

    public function setSortOrder(int $sortOrder): CategoryMappingInterface
    {
        return $this->setData(self::SORT_ORDER, $sortOrder);
    }

    public function getLanguage(): string
    {
        return $this->getData(self::LANGUAGE) ?? 'pl';
    }

    public function setLanguage(string $language): CategoryMappingInterface
    {
        return $this->setData(self::LANGUAGE, $language);
    }

    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }

    public function setCreatedAt(string $createdAt): CategoryMappingInterface
    {
        return $this->setData(self::CREATED_AT, $createdAt);
    }

    public function getUpdatedAt(): ?string
    {
        return $this->getData(self::UPDATED_AT);
    }

    public function setUpdatedAt(string $updatedAt): CategoryMappingInterface
    {
        return $this->setData(self::UPDATED_AT, $updatedAt);
    }

    public function getSyncedAt(): ?string
    {
        return $this->getData(self::SYNCED_AT);
    }

    public function setSyncedAt(?string $syncedAt): CategoryMappingInterface
    {
        return $this->setData(self::SYNCED_AT, $syncedAt);
    }

    // Legacy methods for backward compatibility
    public function getCategoryId(): ?string
    {
        return $this->getInpostCategoryId();
    }

    public function setCategoryId(string $categoryId): self
    {
        $this->setInpostCategoryId($categoryId);
        return $this;
    }

    public function isActive(): bool
    {
        return $this->getIsActive();
    }
}
