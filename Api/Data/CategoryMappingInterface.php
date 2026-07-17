<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api\Data;

interface CategoryMappingInterface
{
    const ENTITY_ID = 'entity_id';
    const INPOST_CATEGORY_ID = 'inpost_category_id';
    const INPOST_PARENT_ID = 'inpost_parent_id';
    const NAME = 'name';
    const DESCRIPTION = 'description';
    const PARENT_ID = 'parent_id';
    const LEVEL = 'level';
    const IS_LEAF = 'is_leaf';
    const IS_ACTIVE = 'is_active';
    const SORT_ORDER = 'sort_order';
    const STATUS = 'status';
    const LANGUAGE = 'language';
    const CREATED_AT = 'created_at';
    const UPDATED_AT = 'updated_at';
    const SYNCED_AT = 'synced_at';

    /**
     * Get entity_id
     *
     * @return int|null
     */
    public function getEntityId(): ?int;

    /**
     * Set entity_id
     *
     * @param int $entityId
     * @return $this
     */
    public function setEntityId($entityId);

    /**
     * Get inpost_category_id
     *
     * @return string
     */
    public function getInpostCategoryId(): string;

    /**
     * Set inpost_category_id
     *
     * @param string $inpostCategoryId
     * @return CategoryMappingInterface
     */
    public function setInpostCategoryId(string $inpostCategoryId): CategoryMappingInterface;

    /**
     * Get inpost_parent_id
     *
     * @return string|null
     */
    public function getInpostParentId(): ?string;

    /**
     * Set inpost_parent_id
     *
     * @param string|null $inpostParentId
     * @return CategoryMappingInterface
     */
    public function setInpostParentId(?string $inpostParentId): CategoryMappingInterface;

    /**
     * Get name
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Set name
     *
     * @param string $name
     * @return CategoryMappingInterface
     */
    public function setName(string $name): CategoryMappingInterface;

    /**
     * Get description
     *
     * @return string|null
     */
    public function getDescription(): ?string;

    /**
     * Set description
     *
     * @param string|null $description
     * @return CategoryMappingInterface
     */
    public function setDescription(?string $description): CategoryMappingInterface;

    /**
     * Get parent_id
     *
     * @return int|null
     */
    public function getParentId(): ?int;

    /**
     * Set parent_id
     *
     * @param int|null $parentId
     * @return CategoryMappingInterface
     */
    public function setParentId(?int $parentId): CategoryMappingInterface;

    /**
     * Get level
     *
     * @return int
     */
    public function getLevel(): int;

    /**
     * Set level
     *
     * @param int $level
     * @return CategoryMappingInterface
     */
    public function setLevel(int $level): CategoryMappingInterface;

    /**
     * Get is_leaf
     *
     * @return bool
     */
    public function getIsLeaf(): bool;

    /**
     * Set is_leaf
     *
     * @param bool $isLeaf
     * @return CategoryMappingInterface
     */
    public function setIsLeaf(bool $isLeaf): CategoryMappingInterface;

    /**
     * Get is_active
     *
     * @return bool
     */
    public function getIsActive(): bool;

    /**
     * Set is_active
     *
     * @param bool $isActive
     * @return CategoryMappingInterface
     */
    public function setIsActive(bool $isActive): CategoryMappingInterface;

    /**
     * Get sort_order
     *
     * @return int
     */
    public function getSortOrder(): int;

    /**
     * Set sort_order
     *
     * @param int $sortOrder
     * @return CategoryMappingInterface
     */
    public function setSortOrder(int $sortOrder): CategoryMappingInterface;

    /**
     * Get language
     *
     * @return string
     */
    public function getLanguage(): string;

    /**
     * Set language
     *
     * @param string $language
     * @return CategoryMappingInterface
     */
    public function setLanguage(string $language): CategoryMappingInterface;

    /**
     * Get created_at
     *
     * @return string|null
     */
    public function getCreatedAt(): ?string;

    /**
     * Set created_at
     *
     * @param string $createdAt
     * @return CategoryMappingInterface
     */
    public function setCreatedAt(string $createdAt): CategoryMappingInterface;

    /**
     * Get updated_at
     *
     * @return string|null
     */
    public function getUpdatedAt(): ?string;

    /**
     * Set updated_at
     *
     * @param string $updatedAt
     * @return CategoryMappingInterface
     */
    public function setUpdatedAt(string $updatedAt): CategoryMappingInterface;

    /**
     * Get synced_at
     *
     * @return string|null
     */
    public function getSyncedAt(): ?string;

    /**
     * Set synced_at
     *
     * @param string|null $syncedAt
     * @return CategoryMappingInterface
     */
    public function setSyncedAt(?string $syncedAt): CategoryMappingInterface;
}
