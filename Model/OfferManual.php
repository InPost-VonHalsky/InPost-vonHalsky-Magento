<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferManual extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferManual::class);
    }

    public function getOfferId(): ?int
    {
        return $this->getData('offer_id') ? (int) $this->getData('offer_id') : null;
    }

    public function setOfferId(int $offerId): self
    {
        return $this->setData('offer_id', $offerId);
    }

    public function getTitle(): ?string
    {
        return $this->getData('title');
    }

    public function setTitle(?string $title): self
    {
        return $this->setData('title', $title);
    }

    public function getUrl(): ?string
    {
        return $this->getData('url');
    }

    public function setUrl(?string $url): self
    {
        return $this->setData('url', $url);
    }
}
