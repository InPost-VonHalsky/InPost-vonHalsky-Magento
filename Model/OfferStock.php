<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferStock extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferStock::class);
    }

    public function getOfferId(): ?int
    {
        return $this->getData('offer_id') ? (int) $this->getData('offer_id') : null;
    }

    public function setOfferId(int $offerId): self
    {
        return $this->setData('offer_id', $offerId);
    }

    public function getQuantity(): ?int
    {
        return $this->getData('quantity') ? (int) $this->getData('quantity') : null;
    }

    public function setQuantity(?int $quantity): self
    {
        return $this->setData('quantity', $quantity);
    }

    public function getUnit(): ?string
    {
        return $this->getData('unit');
    }

    public function setUnit(?string $unit): self
    {
        return $this->setData('unit', $unit);
    }
}
