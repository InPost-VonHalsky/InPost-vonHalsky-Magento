<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Setup\Patch\Schema;

use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Remove redundant category columns from inpost_offer_product table
 *
 * Removes:
 * - category_id (InPost UUID stored redundantly, never used by code)
 * - inpost_category_id (empty column, never used)
 *
 * Keeps:
 * - category_mapping_id (FK to inpost_category_mapping - single source of truth)
 */
class RemoveRedundantCategoryColumns implements SchemaPatchInterface
{
    public function __construct(
        private SchemaSetupInterface $schemaSetup
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(): void
    {
        $this->schemaSetup->startSetup();

        $connection = $this->schemaSetup->getConnection();
        $tableName = $this->schemaSetup->getTable('inpost_offer_product');

        // Drop category_id column if it exists
        if ($connection->tableColumnExists($tableName, 'category_id')) {
            $connection->dropColumn($tableName, 'category_id');
        }

        // Drop inpost_category_id column if it exists
        if ($connection->tableColumnExists($tableName, 'inpost_category_id')) {
            $connection->dropColumn($tableName, 'inpost_category_id');
        }

        $this->schemaSetup->endSetup();
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
