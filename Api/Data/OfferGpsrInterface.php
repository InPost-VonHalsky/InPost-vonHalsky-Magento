<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api\Data;

/**
 * OfferGpsr Interface
 *
 * Interface for GPSR (General Product Safety Regulation) data
 */
interface OfferGpsrInterface
{
    /**
     * Constants for keys of data array
     */
    public const ENTITY_ID = 'entity_id';
    public const OFFER_ID = 'offer_id';
    public const BATCH_NUMBER = 'batch_number';
    public const CE_MARKING = 'ce_marking';
    public const SAFETY_INFORMATION = 'safety_information';
    public const DOES_NOT_REQUIRE_INFO = 'does_not_require_info';

    /**
     * Get offer ID
     *
     * @return int|null
     */
    public function getOfferId(): ?int;

    /**
     * Set offer ID
     *
     * @param int $offerId
     * @return $this
     */
    public function setOfferId(int $offerId): self;

    /**
     * Get batch number
     *
     * @return string|null
     */
    public function getBatchNumber(): ?string;

    /**
     * Set batch number
     *
     * @param string|null $batchNumber
     * @return $this
     */
    public function setBatchNumber(?string $batchNumber): self;

    /**
     * Get CE marking
     *
     * @return bool|null
     */
    public function getCeMarking(): ?bool;

    /**
     * Set CE marking
     *
     * @param bool|null $ceMarking
     * @return $this
     */
    public function setCeMarking(?bool $ceMarking): self;

    /**
     * Get safety information
     *
     * @return string|null
     */
    public function getSafetyInformation(): ?string;

    /**
     * Set safety information
     *
     * @param string|null $safetyInformation
     * @return $this
     */
    public function setSafetyInformation(?string $safetyInformation): self;

    /**
     * Get does not require info flag
     *
     * @return bool|null
     */
    public function getDoesNotRequireInfo(): ?bool;

    /**
     * Set does not require info flag
     *
     * @param bool|null $doesNotRequireInfo
     * @return $this
     */
    public function setDoesNotRequireInfo(?bool $doesNotRequireInfo): self;
}
