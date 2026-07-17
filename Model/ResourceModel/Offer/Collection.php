<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\Offer;

use Inpost\VonHalsky\Model\Offer as OfferModel;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Psr\Log\LoggerInterface;

class Collection extends AbstractCollection
{
    private ?int $productNameAttributeId = null;

    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        private readonly EavConfig $eavConfig,
        AdapterInterface $connection = null,
        AbstractDb $resource = null
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $connection, $resource);
    }

    protected function _construct(): void
    {
        $this->_init(OfferModel::class, OfferResource::class);
    }

    /**
     * Get product name attribute ID (cached)
     *
     * @return int
     */
    private function getProductNameAttributeId(): int
    {
        if ($this->productNameAttributeId === null) {
            try {
                $attribute = $this->eavConfig->getAttribute('catalog_product', 'name');
                $this->productNameAttributeId = (int) $attribute->getAttributeId();
            } catch (\Exception) {
                // Fallback to 0 if attribute not found (shouldn't happen)
                $this->productNameAttributeId = 0;
            }
        }
        return $this->productNameAttributeId;
    }

    protected function _initSelect(): self
    {
        parent::_initSelect();

        // CRITICAL FIX: Reset columns to include ALL main_table columns
        // When JOINs have explicit column selections, they can prevent automatic
        // selection of main_table columns. We must explicitly reset the columns
        // list to ensure GPSR fields are included.
        $this->getSelect()->reset(\Magento\Framework\DB\Select::COLUMNS);
        $this->getSelect()->columns('main_table.*');

        // Get cached attribute ID to avoid nested subquery
        $nameAttributeId = $this->getProductNameAttributeId();

        $this->getSelect()->joinLeft(
            ['cpe' => $this->getTable('catalog_product_entity')],
            'main_table.product_id = cpe.entity_id',
            ['sku']
        )->joinLeft(
            ['cpev' => $this->getTable('catalog_product_entity_varchar')],
            'cpe.entity_id = cpev.entity_id
             AND cpev.attribute_id = ' . $nameAttributeId . '
             AND cpev.store_id = 0',
            ['product_name' => 'value']
        );

        return $this;
    }

    public function addFieldToFilter($field, $condition = null)
    {
        if ($field === 'sku') {
            // Handle SKU filter by using the joined table alias
            // SKU comes from catalog_product_entity table (aliased as 'cpe')
            if (is_array($condition)) {
                if (isset($condition['like'])) {
                    $this->getSelect()->where('cpe.sku LIKE ?', $condition['like']);
                } elseif (isset($condition['eq'])) {
                    $this->getSelect()->where('cpe.sku = ?', $condition['eq']);
                } else {
                    // Handle other condition types generically
                    $conditionKey = array_key_first($condition);
                    $conditionValue = $condition[$conditionKey];
                    $this->getSelect()->where("cpe.sku $conditionKey ?", $conditionValue);
                }
            } else {
                // Simple string condition - treat as equals
                $this->getSelect()->where('cpe.sku = ?', $condition);
            }

            return $this;
        }

        if ($field === 'product_name') {
            // Handle product_name filter by using the actual column alias, not the SELECT alias
            // Map to the real table columns to avoid SQL error with aliases in WHERE clause
            if (is_array($condition)) {
                if (isset($condition['like'])) {
                    $this->getSelect()->where(
                        'cpe.sku LIKE ? OR cpev.value LIKE ?',
                        $condition['like'],
                        $condition['like']
                    );
                } elseif (isset($condition['eq'])) {
                    $this->getSelect()->where(
                        'cpe.sku = ? OR cpev.value = ?',
                        $condition['eq'],
                        $condition['eq']
                    );
                } else {
                    // Handle other condition types generically
                    $conditionKey = array_key_first($condition);
                    $conditionValue = $condition[$conditionKey];
                    $this->getSelect()->where(
                        "cpe.sku $conditionKey ? OR cpev.value $conditionKey ?",
                        $conditionValue,
                        $conditionValue
                    );
                }
            } else {
                // Simple string condition - treat as equals
                $this->getSelect()->where(
                    'cpe.sku = ? OR cpev.value = ?',
                    $condition,
                    $condition
                );
            }
            return $this;
        }

        if ($field === 'entity_id') {
            $field = 'main_table.entity_id';
        }

        return parent::addFieldToFilter($field, $condition);
    }

    public function addOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        if ($field === 'product_name') {
            $this->getSelect()->order('cpev.value ' . $direction);
            return $this;
        }

        return parent::addOrder($field, $direction);
    }
}