<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class CategoryMapping extends AbstractDb
{
    public const TABLE_NAME = 'inpost_category_mapping';
    public const PRIMARY_KEY = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, self::PRIMARY_KEY);
    }

    public function loadByCategoryId(\Inpost\VonHalsky\Model\CategoryMapping $categoryMapping, string $categoryId, string $language = 'pl'): \Inpost\VonHalsky\Model\CategoryMapping
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_category_id = ?', $categoryId)
            ->where('language = ?', $language);

        $data = $connection->fetchRow($select);
        if ($data) {
            $categoryMapping->setData($data);
        }

        return $categoryMapping;
    }

    public function getChildrenCategories(string $parentId, string $language = 'pl'): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_parent_id = ?', $parentId)
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->order('sort_order ASC');

        return $connection->fetchAll($select);
    }

    public function getRootCategories(string $language = 'pl'): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('inpost_parent_id IS NULL OR inpost_parent_id = ""')
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->order('sort_order ASC');

        return $connection->fetchAll($select);
    }

    public function deleteByLanguage(string $language): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()->from($this->getMainTable(), 'COUNT(*)')->where('language = ?', $language);
        $before = (int) $connection->fetchOne($select);
        $connection->delete(
            $this->getMainTable(),
            ['language = ?' => $language]
        );
        return $before;
    }

    public function getCategoriesByLevel(int $level, string $language = 'pl'): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('level = ?', $level)
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->order('sort_order ASC');

        return $connection->fetchAll($select);
    }

    public function getLeafCategories(string $language = 'pl'): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('is_leaf = ?', 1)
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->order('sort_order ASC');

        return $connection->fetchAll($select);
    }

    /**
     * Bulk save categories using INSERT ... ON DUPLICATE KEY UPDATE with transaction support
     *
     * @param array $categoriesData Array of category data arrays
     * @param int $batchSize Number of categories to process in each batch
     * @return int Total number of categories processed
     * @throws \Exception
     */
    public function bulkSaveCategories(array $categoriesData, int $batchSize = 1000): int
    {
        if ($categoriesData === []) {
            return 0;
        }

        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $totalProcessed = 0;

        // Start transaction for atomic operation
        $connection->beginTransaction();

        try {
            // Process in batches to avoid memory issues and long-running queries
            $batches = array_chunk($categoriesData, $batchSize);

            foreach ($batches as $batch) {
                $insertData = [];

                foreach ($batch as $categoryData) {
                    $insertData[] = [
                        'inpost_category_id' => $categoryData['inpost_category_id'] ?? '',
                        'inpost_parent_id' => $categoryData['inpost_parent_id'] ?? null,
                        'name' => $categoryData['name'] ?? '',
                        'description' => $categoryData['description'] ?? null,
                        'parent_id' => $categoryData['parent_id'] ?? null,
                        'level' => (int)($categoryData['level'] ?? 0),
                        'is_leaf' => (int)($categoryData['is_leaf'] ?? 0),
                        'is_active' => (int)($categoryData['is_active'] ?? 1),
                        'sort_order' => (int)($categoryData['sort_order'] ?? 0),
                        'language' => $categoryData['language'] ?? 'pl',
                        'created_at' => $categoryData['created_at'] ?? new \Zend_Db_Expr('NOW()'),
                        'updated_at' => new \Zend_Db_Expr('NOW()'),
                        'synced_at' => new \Zend_Db_Expr('NOW()')
                    ];
                }

                // Use INSERT ... ON DUPLICATE KEY UPDATE for efficient bulk upsert
                $connection->insertOnDuplicate(
                    $table,
                    $insertData,
                    [
                        'name',
                        'description',
                        'parent_id',
                        'level',
                        'is_leaf',
                        'is_active',
                        'sort_order',
                        'updated_at',
                        'synced_at'
                    ]
                );

                $totalProcessed += count($batch);
            }

            // Commit transaction if all batches successful
            $connection->commit();

        } catch (\Exception $e) {
            // Rollback transaction on any error
            $connection->rollBack();
            throw new \Exception('Bulk category save failed: ' . $e->getMessage(), 0, $e);
        }

        return $totalProcessed;
    }

    /**
     * Update parent_id references based on inpost_parent_id
     * Must be called after bulkSaveCategories to link entities by their database IDs
     *
     * @param string $language Language code to update
     * @return int Number of categories updated
     */
    public function updateParentReferences(string $language = 'pl'): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();

        // Update parent_id by joining on inpost_parent_id = parent.inpost_category_id
        $sql = "UPDATE {$table} AS child
                INNER JOIN {$table} AS parent
                    ON child.inpost_parent_id = parent.inpost_category_id
                    AND child.language = parent.language
                SET child.parent_id = parent.entity_id
                WHERE child.language = ?
                AND child.inpost_parent_id IS NOT NULL";

        return $connection->query($sql, [$language])->rowCount();
    }

    /**
     * Get children by parent ID (for tree structure)
     *
     * @param int|null $parentId
     * @param string $language
     * @return array
     */
    public function getChildrenByParentId(?int $parentId, string $language = 'pl'): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('language = ?', $language)
            ->where('is_active = ?', 1)
            ->order(['level ASC', 'sort_order ASC']);

        if ($parentId === null) {
            $select->where('parent_id IS NULL');
        } else {
            $select->where('parent_id = ?', $parentId);
        }

        return $connection->fetchAll($select);
    }

    /**
     * Update path for category and its children
     *
     * @param int $categoryId
     * @param string $path
     * @return void
     */
    public function updatePath(int $categoryId, string $path): void
    {
        $connection = $this->getConnection();
        $connection->update(
            $this->getMainTable(),
            ['path' => $path],
            ['entity_id = ?' => $categoryId]
        );
    }
}
