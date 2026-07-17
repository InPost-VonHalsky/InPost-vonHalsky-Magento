<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Api\Data\OfferGpsrInterface;
use Inpost\VonHalsky\Api\Data\OfferGpsrInterfaceFactory;
use Inpost\VonHalsky\Api\OfferGpsrRepositoryInterface;
use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Model\ResourceModel\OfferGpsr as OfferGpsrResource;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * OfferGpsr Repository
 *
 * Handles GPSR data persistence and retrieval with config defaults
 */
class OfferGpsrRepository implements OfferGpsrRepositoryInterface
{
    /**
     * @param OfferGpsrInterfaceFactory $gpsrFactory
     * @param OfferGpsrResource $resource
     * @param Config $config
     */
    public function __construct(
        private readonly OfferGpsrInterfaceFactory $gpsrFactory,
        private readonly OfferGpsrResource $resource,
        private readonly Config $config
    ) {
    }

    /**
     * @inheritDoc
     */
    public function save(OfferGpsrInterface $gpsr): OfferGpsrInterface
    {
        try {
            $this->resource->save($gpsr);
        } catch (\Exception $e) {
            throw new CouldNotSaveException(
                __('Could not save GPSR data: %1', $e->getMessage()),
                $e
            );
        }

        return $gpsr;
    }

    /**
     * @inheritDoc
     */
    public function getById(int $id): OfferGpsrInterface
    {
        /** @var OfferGpsr $gpsr */
        $gpsr = $this->gpsrFactory->create();
        $this->resource->load($gpsr, $id);

        if (!$gpsr->getId()) {
            throw new NoSuchEntityException(
                __('GPSR data with ID "%1" does not exist.', $id)
            );
        }

        return $gpsr;
    }

    /**
     * @inheritDoc
     */
    public function getByOfferId(int $offerId): OfferGpsrInterface
    {
        /** @var OfferGpsr $gpsr */
        $gpsr = $this->gpsrFactory->create();
        $this->resource->load($gpsr, $offerId, OfferGpsrInterface::OFFER_ID);

        if (!$gpsr->getId()) {
            // Create new GPSR entity with defaults from config
            $gpsr->setOfferId($offerId);
            $this->applyDefaults($gpsr);
        }

        return $gpsr;
    }

    /**
     * @inheritDoc
     */
    public function delete(OfferGpsrInterface $gpsr): bool
    {
        try {
            $this->resource->delete($gpsr);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                __('Could not delete GPSR data: %1', $e->getMessage()),
                0,
                $e
            );
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function deleteById(int $id): bool
    {
        return $this->delete($this->getById($id));
    }

    /**
     * Apply default values from config to GPSR entity
     *
     * Only applies defaults for null values
     *
     * @param OfferGpsrInterface $gpsr
     * @return void
     */
    private function applyDefaults(OfferGpsrInterface $gpsr): void
    {
        // Apply batch number default if not set
        if ($gpsr->getBatchNumber() === null) {
            $default = $this->config->getDefaultGpsrBatchNumber();
            if ($default !== null) {
                $gpsr->setBatchNumber($default);
            }
        }

        // Apply CE marking default if not set
        if ($gpsr->getCeMarking() === null) {
            $gpsr->setCeMarking($this->config->getDefaultGpsrCeMarking());
        }

        // Apply safety information default if not set
        if ($gpsr->getSafetyInformation() === null) {
            $default = $this->config->getDefaultGpsrSafetyInformation();
            if ($default !== null) {
                $gpsr->setSafetyInformation($default);
            }
        }

        // Apply does not require info default if not set
        if ($gpsr->getDoesNotRequireInfo() === null) {
            $gpsr->setDoesNotRequireInfo($this->config->getDefaultGpsrDoesNotRequireInfo());
        }
    }
}
