<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\CatalogInventory\Api\StockStateInterface;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\Offer as OfferResource;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice\CollectionFactory as OfferPriceCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferPrice as OfferPriceResource;
use Inpost\VonHalsky\Model\OfferPriceFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock\CollectionFactory as OfferStockCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferStock as OfferStockResource;
use Inpost\VonHalsky\Model\OfferStockFactory;
use Psr\Log\LoggerInterface;

class ProductUpdateObserver implements ObserverInterface
{
    public function __construct(
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly OfferResource $offerResource,
        private readonly StockStateInterface $stockState,
        private readonly OfferPriceCollectionFactory $offerPriceCollectionFactory,
        private readonly OfferPriceResource $offerPriceResource,
        private readonly OfferPriceFactory $offerPriceFactory,
        private readonly OfferStockCollectionFactory $offerStockCollectionFactory,
        private readonly OfferStockResource $offerStockResource,
        private readonly OfferStockFactory $offerStockFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Update offer price and inventory when product data changes
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $product = $observer->getEvent()->getProduct();
            $productId = $product->getId();

            if (!$productId) {
                return;
            }

            // Find all offers connected to this product
            $offerCollection = $this->offerCollectionFactory->create();
            $offerCollection->addFieldToFilter('product_id', $productId);

            if ($offerCollection->getSize() === 0) {
                return;
            }

            $updatedOfferCount = 0;
            $currentTime = date('Y-m-d H:i:s');

            // Get new price and stock data from product
            $newPrice = (float) $product->getPrice();
            $newStockQty = (int) $this->stockState->getStockQty($productId);

            foreach ($offerCollection as $offer) {
                $offerId = $offer->getId();
                $priceUpdated = false;
                $stockUpdated = false;

                // Update offer price
                $priceCollection = $this->offerPriceCollectionFactory->create();
                $priceCollection->addFieldToFilter('offer_id', $offerId);
                $offerPrice = $priceCollection->getFirstItem();

                if (!$offerPrice->getId()) {
                    // Create new price record
                    $offerPrice = $this->offerPriceFactory->create();
                    $offerPrice->setOfferId((int) $offerId);
                    $offerPrice->setGrossPriceAmount($newPrice);
                    $offerPrice->setGrossPriceCurrency('PLN');
                    $this->offerPriceResource->save($offerPrice);
                    $priceUpdated = true;
                } elseif ($offerPrice->getGrossPriceAmount() !== $newPrice) {
                    // Update existing price
                    $offerPrice->setGrossPriceAmount($newPrice);
                    $this->offerPriceResource->save($offerPrice);
                    $priceUpdated = true;
                }

                // Update offer stock
                $stockCollection = $this->offerStockCollectionFactory->create();
                $stockCollection->addFieldToFilter('offer_id', $offerId);
                $offerStock = $stockCollection->getFirstItem();

                if (!$offerStock->getId()) {
                    // Create new stock record
                    $offerStock = $this->offerStockFactory->create();
                    $offerStock->setOfferId((int) $offerId);
                    $offerStock->setQuantity($newStockQty);
                    $offerStock->setUnit('PIECE');
                    $this->offerStockResource->save($offerStock);
                    $stockUpdated = true;
                } elseif ($offerStock->getQuantity() !== $newStockQty) {
                    // Update existing stock
                    $offerStock->setQuantity($newStockQty);
                    $this->offerStockResource->save($offerStock);
                    $stockUpdated = true;
                }

                // Always flag offer for resync on any product save
                // This covers price, stock and image changes (images are part of the offer payload)
                $offer->setRequireApiSync(true);
                $offer->setUpdatedAt($currentTime);
                $this->offerResource->save($offer);
                $updatedOfferCount++;

                $this->logger->info(
                    'Flagged offer for resync after product save',
                    [
                        'product_id' => $productId,
                        'offer_id' => $offer->getInpostOfferId(),
                        'price_updated' => $priceUpdated,
                        'stock_updated' => $stockUpdated,
                        'new_price' => $newPrice,
                        'new_stock' => $newStockQty
                    ]
                );
            }

            if ($updatedOfferCount > 0) {
                $this->logger->info(
                    'Product save triggered offer resync flag',
                    [
                        'product_id' => $productId,
                        'updated_offers' => $updatedOfferCount,
                        'new_price' => $newPrice,
                        'new_stock' => $newStockQty
                    ]
                );
            }

        } catch (\Exception $e) {
            $this->logger->error(
                'Error updating offers after product save: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
