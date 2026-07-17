<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Orders;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Framework\App\ResourceConnection;
use Inpost\VonHalsky\Model\InpostOrder;
use Inpost\VonHalsky\Model\ResourceModel\OrderEvent\CollectionFactory as OrderEventCollectionFactory;

class View extends Template
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ResourceConnection $resourceConnection
     * @param OrderEventCollectionFactory $orderEventCollectionFactory
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly ResourceConnection $resourceConnection,
        private readonly OrderEventCollectionFactory $orderEventCollectionFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get InPost order
     *
     * @return InpostOrder|null
     */
    public function getOrder(): ?InpostOrder
    {
        return $this->registry->registry('current_inpost_order');
    }

    /**
     * Get back URL
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('*/*/index');
    }

    /**
     * Get page header text
     *
     * @return string
     */
    public function getHeaderText(): string
    {
        $order = $this->getOrder();
        if ($order) {
            return __('InPost Order # %1', $order->getInpostOrderId());
        }
        return __('InPost Order View');
    }

    /**
     * Get order event type (latest)
     *
     * @return string|null
     */
    public function getOrderEventType(): ?string
    {
        $order = $this->getOrder();
        if (!$order) {
            return null;
        }

        try {
            $collection = $this->orderEventCollectionFactory->create();
            $collection->addFieldToFilter('inpost_order_id', $order->getInpostOrderId());
            $collection->setOrder('occured_at', 'DESC');
            $collection->setPageSize(1);

            $event = $collection->getFirstItem();
            return $event->getId() ? $event->getOrderEventType() : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get view Magento order URL
     *
     * @return string
     */
    public function getViewMagentoOrderUrl(): string
    {
        $order = $this->getOrder();
        if (!$order || !$order->getMagentoOrderId()) {
            return '';
        }
        return $this->getUrl('sales/order/view', ['order_id' => $order->getMagentoOrderId()]);
    }
}
