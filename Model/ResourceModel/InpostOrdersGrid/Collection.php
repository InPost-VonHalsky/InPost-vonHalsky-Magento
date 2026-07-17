<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model\ResourceModel\InpostOrdersGrid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/**
 * Collection for InPost Orders Grid - shows all InPost orders from inpost_order table
 */
class Collection extends SearchResult
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * Initialize collection
     *
     * @return void
     */
    protected function _construct()
    {
        $this->_init(\Magento\Framework\DataObject::class, \Magento\Sales\Model\ResourceModel\Order::class);
        parent::_construct();
    }

    /**
     * Initialize collection - select from inpost_order table with LEFT JOIN to sales_order
     *
     * @return void
     */
    protected function _initSelect()
    {
        try {
            // Call parent first to setup the basic select
            parent::_initSelect();

            // Reset the select to start fresh
            $this->getSelect()->reset();

            // Start with inpost_order as main table (NEW!)
            $this->getSelect()->from(
                ['main_table' => $this->getTable('inpost_order')],
                [
                    'entity_id' => 'main_table.entity_id',
                    'inpost_order_id' => 'main_table.inpost_order_id',
                    'status' => 'main_table.status',
                    'created_at' => 'main_table.created_at',
                    'updated_at' => 'main_table.updated_at',
                    'buyer_email' => 'main_table.buyer_email',
                    'buyer_name' => 'main_table.buyer_name',
                    'total_amount' => 'main_table.total_amount',
                    'total_currency' => 'main_table.total_currency',
                    'items_count' => 'main_table.items_count',
                    'organization_id' => 'main_table.organization_id',
                    'synced_at' => 'main_table.synced_at',
                    'magento_order_id' => 'main_table.magento_order_id'
                ]
            );

            // LEFT JOIN with sales_order to get Magento order data (if exists)
            $this->getSelect()->joinLeft(
                ['so' => $this->getTable('sales_order')],
                'main_table.magento_order_id = so.entity_id',
                [
                    'increment_id' => 'so.increment_id',
                    'magento_status' => 'so.status',
                    'magento_state' => 'so.state',
                    'grand_total' => 'so.grand_total',
                    'order_currency_code' => 'so.order_currency_code',
                    'customer_email' => 'so.customer_email',
                    'customer_firstname' => 'so.customer_firstname',
                    'customer_lastname' => 'so.customer_lastname'
                ]
            );

            // LEFT JOIN with inpost_order_event to get event data (if exists)
            $this->getSelect()->joinLeft(
                ['ioe' => $this->getTable('inpost_order_event')],
                'main_table.inpost_order_id = ioe.inpost_order_id',
                [
                    'order_event_type' => 'ioe.order_event_type',
                    'event_occurred_at' => 'ioe.occured_at'
                ]
            );

            // Group by inpost order ID to avoid duplicates (in case there are multiple events per order)
            $this->getSelect()->group('main_table.entity_id');

        } catch (\Exception $e) {
            // Log the error
            if (class_exists(\Psr\Log\LoggerInterface::class)) {
                $writer = new \Zend_Log_Writer_Stream(BP . '/var/log/inpost_collection.log');
                $logger = new \Zend_Log();
                $logger->addWriter($writer);
                $logger->info('InPost Collection _initSelect error: ' . $e->getMessage());
            }

            // Fallback - call parent and try basic setup
            parent::_initSelect();
        }
    }

    /**
     * Add field filter to collection
     *
     * @param array|string $field
     * @param string|int|array|null $condition
     * @return $this
     */
    public function addFieldToFilter($field, $condition = null)
    {
        // Map grid field names to actual database fields
        $fieldMapping = [
            'entity_id' => 'main_table.entity_id',
            'inpost_order_id' => 'main_table.inpost_order_id',
            'status' => 'main_table.status',
            'created_at' => 'main_table.created_at',
            'updated_at' => 'main_table.updated_at',
            'buyer_email' => 'main_table.buyer_email',
            'buyer_name' => 'main_table.buyer_name',
            'total_amount' => 'main_table.total_amount',
            'total_currency' => 'main_table.total_currency',
            'items_count' => 'main_table.items_count',
            'magento_order_id' => 'main_table.magento_order_id',
            'increment_id' => 'so.increment_id',
            'magento_status' => 'so.status',
            'customer_email' => 'so.customer_email',
            'customer_firstname' => 'so.customer_firstname',
            'customer_lastname' => 'so.customer_lastname',
            'grand_total' => 'so.grand_total',
            'order_event_type' => 'ioe.order_event_type',
            'event_occurred_at' => 'ioe.occured_at'
        ];

        if (isset($fieldMapping[$field])) {
            $field = $fieldMapping[$field];
        }

        return parent::addFieldToFilter($field, $condition);
    }

    /**
     * Get available statuses for filter
     *
     * @return array
     */
    public function getAvailableStatuses(): array
    {
        return [
            'pending' => __('Pending'),
            'processing' => __('Processing'),
            'complete' => __('Complete'),
            'canceled' => __('Canceled'),
            'closed' => __('Closed'),
            'fraud' => __('Suspected Fraud'),
            'holded' => __('On Hold'),
            'payment_review' => __('Payment Review'),
            'paypal_canceled_reversal' => __('PayPal Canceled Reversal'),
            'paypal_reversed' => __('PayPal Reversed'),
            'pending_payment' => __('Pending Payment'),
            'pending_paypal' => __('Pending PayPal')
        ];
    }

    /**
     * Add store filter
     *
     * @param array|int $storeIds
     * @return $this
     */
    public function addStoreFilter($storeIds): static
    {
        if (!is_array($storeIds)) {
            $storeIds = [$storeIds];
        }

        $this->addFieldToFilter('store_id', ['in' => $storeIds]);
        
        return $this;
    }

    /**
     * Retrieve option array of available event types
     *
     * @return array
     */
    public function getAvailableEventTypes(): array
    {
        return [
            'CREATED' => __('Created'),
            'ACCEPTED' => __('Accepted'),
            'REFUSED' => __('Refused'),
            'REJECTED' => __('Rejected'),
            'CANCELLED' => __('Cancelled'),
            'PAID' => __('Paid'),
            'PARTIALLY_REFUNDED' => __('Partially Refunded'),
            'REFUNDED' => __('Refunded'),
            'SHIPPED' => __('Shipped'),
            'RETURN_CREATED' => __('Return Created'),
            'UPDATED' => __('Updated')
        ];
    }

    /**
     * Get SQL query for debugging
     *
     * @param bool $stringMode
     * @return string
     */
    public function getSelectSql($stringMode = false)
    {
        return $this->getSelect()->__toString();
    }

    /**
     * Load data with error handling
     *
     * @param bool $printQuery
     * @param bool $logQuery
     * @return $this
     */
    public function load($printQuery = false, $logQuery = false)
    {
        try {
            return parent::load($printQuery, $logQuery);
        } catch (\Exception $e) {
            // Log the error
            if (class_exists(\Psr\Log\LoggerInterface::class)) {
                $writer = new \Zend_Log_Writer_Stream(BP . '/var/log/inpost_collection.log');
                $logger = new \Zend_Log();
                $logger->addWriter($writer);
                $logger->info('InPost Collection load error: ' . $e->getMessage());
                $logger->info('SQL: ' . $this->getSelectSql());
            }
            
            // Return empty collection on error
            $this->_items = [];
            $this->_totalRecords = 0;
            return $this;
        }
    }
}
