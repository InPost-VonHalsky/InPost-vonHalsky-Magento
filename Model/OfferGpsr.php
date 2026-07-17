<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\Data\OfferGpsrInterface;
use Magento\Framework\Model\AbstractModel;

/**
 * OfferGpsr Model
 *
 * Represents GPSR (General Product Safety Regulation) data for an offer
 */
class OfferGpsr extends AbstractModel implements OfferGpsrInterface
{
    /**
     * Initialize resource model
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferGpsr::class);
    }

    /**
     * @inheritDoc
     */
    public function getOfferId(): ?int
    {
        $offerId = $this->getData(self::OFFER_ID);
        return $offerId !== null ? (int)$offerId : null;
    }

    /**
     * @inheritDoc
     */
    public function setOfferId(int $offerId): OfferGpsrInterface
    {
        return $this->setData(self::OFFER_ID, $offerId);
    }

    /**
     * @inheritDoc
     */
    public function getBatchNumber(): ?string
    {
        return $this->getData(self::BATCH_NUMBER);
    }

    /**
     * @inheritDoc
     */
    public function setBatchNumber(?string $batchNumber): OfferGpsrInterface
    {
        return $this->setData(self::BATCH_NUMBER, $batchNumber);
    }

    /**
     * @inheritDoc
     */
    public function getCeMarking(): ?bool
    {
        $value = $this->getData(self::CE_MARKING);
        return $value !== null ? (bool)$value : null;
    }

    /**
     * @inheritDoc
     */
    public function setCeMarking(?bool $ceMarking): OfferGpsrInterface
    {
        return $this->setData(self::CE_MARKING, $ceMarking ? 1 : 0);
    }

    /**
     * @inheritDoc
     */
    public function getSafetyInformation(): ?string
    {
        return $this->getData(self::SAFETY_INFORMATION);
    }

    /**
     * @inheritDoc
     */
    public function setSafetyInformation(?string $safetyInformation): OfferGpsrInterface
    {
        return $this->setData(self::SAFETY_INFORMATION, $safetyInformation);
    }

    /**
     * @inheritDoc
     */
    public function getDoesNotRequireInfo(): ?bool
    {
        $value = $this->getData(self::DOES_NOT_REQUIRE_INFO);
        return $value !== null ? (bool)$value : null;
    }

    /**
     * @inheritDoc
     */
    public function setDoesNotRequireInfo(?bool $doesNotRequireInfo): OfferGpsrInterface
    {
        return $this->setData(self::DOES_NOT_REQUIRE_INFO, $doesNotRequireInfo ? 1 : 0);
    }
}
