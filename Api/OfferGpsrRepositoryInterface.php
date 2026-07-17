<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api;

use Inpost\VonHalsky\Api\Data\OfferGpsrInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * OfferGpsr Repository Interface
 *
 * Interface for managing GPSR data persistence
 */
interface OfferGpsrRepositoryInterface
{
    /**
     * Save GPSR data
     *
     * @param OfferGpsrInterface $gpsr
     * @return OfferGpsrInterface
     * @throws CouldNotSaveException
     */
    public function save(OfferGpsrInterface $gpsr): OfferGpsrInterface;

    /**
     * Get GPSR data by entity ID
     *
     * @param int $id
     * @return OfferGpsrInterface
     * @throws NoSuchEntityException
     */
    public function getById(int $id): OfferGpsrInterface;

    /**
     * Get GPSR data by offer ID
     *
     * Creates new GPSR entity with defaults if not found
     *
     * @param int $offerId
     * @return OfferGpsrInterface
     */
    public function getByOfferId(int $offerId): OfferGpsrInterface;

    /**
     * Delete GPSR data
     *
     * @param OfferGpsrInterface $gpsr
     * @return bool
     * @throws \Exception
     */
    public function delete(OfferGpsrInterface $gpsr): bool;

    /**
     * Delete GPSR data by entity ID
     *
     * @param int $id
     * @return bool
     * @throws NoSuchEntityException
     * @throws \Exception
     */
    public function deleteById(int $id): bool;
}
