<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Plugin\Sales\Order\Item;

use Magento\Sales\Model\Order\Item;
use Inpost\VonHalsky\Model\OrderLineFactory;
use Inpost\VonHalsky\Model\ResourceModel\OrderLine as OrderLineResource;

/**
 * Plugin to add InPost Offer ID to product name in order item view
 */
class AddInpostOfferIdToName
{
    private array $orderLineCache = [];

    public function __construct(
        private readonly OrderLineFactory $orderLineFactory,
        private readonly OrderLineResource $orderLineResource
    ) {
    }

    /**
     * Add InPost Offer ID to product name if it exists
     *
     * @param Item $subject
     * @param string $result
     * @return string
     */
    public function afterGetName(Item $subject, string $result): string
    {
        $orderItemId = $subject->getItemId();

        if (!$orderItemId) {
            return $result;
        }

        // Check cache first
        if (!isset($this->orderLineCache[$orderItemId])) {
            // Load from database
            $orderLine = $this->orderLineFactory->create();
            $this->orderLineResource->loadByOrderItemId($orderLine, (int)$orderItemId);

            $this->orderLineCache[$orderItemId] = $orderLine->getInpostOfferId();
        }

        $inpostOfferId = $this->orderLineCache[$orderItemId];

        if ($inpostOfferId) {
            $result .= ' (InPost Offer: ' . $inpostOfferId . ')';
        }

        return $result;
    }
}
