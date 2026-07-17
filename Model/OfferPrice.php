<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferPrice extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferPrice::class);
    }

    public function getOfferId(): ?int
    {
        return $this->getData('offer_id') ? (int) $this->getData('offer_id') : null;
    }

    public function setOfferId(int $offerId): self
    {
        return $this->setData('offer_id', $offerId);
    }

    public function getGrossPriceAmount(): ?float
    {
        return $this->getData('gross_price_amount') ? (float) $this->getData('gross_price_amount') : null;
    }

    public function setGrossPriceAmount(?float $amount): self
    {
        return $this->setData('gross_price_amount', $amount);
    }

    public function getGrossPriceCurrency(): ?string
    {
        return $this->getData('gross_price_currency');
    }

    public function setGrossPriceCurrency(?string $currency): self
    {
        return $this->setData('gross_price_currency', $currency);
    }
}
