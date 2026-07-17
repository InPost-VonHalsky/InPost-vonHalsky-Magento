<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Inpost\VonHalsky\Model\Config\Source\ValidationStatus as ValidationStatusSource;
use Magento\Framework\Model\AbstractModel;

class Offer extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\Offer::class);
    }

    /**
     * Get InPost Offer ID
     *
     * @return string|null
     */
    public function getInpostOfferId(): ?string
    {
        return $this->getData('inpost_offer_id');
    }

    /**
     * Set InPost Offer ID
     *
     * @param string|null $inpostOfferId
     * @return $this
     */
    public function setInpostOfferId(?string $inpostOfferId): self
    {
        return $this->setData('inpost_offer_id', $inpostOfferId);
    }

    /**
     * Get InPost create-offer command ID
     *
     * @return string|null
     */
    public function getInpostCommandId(): ?string
    {
        return $this->getData('inpost_command_id');
    }

    /**
     * Set InPost create-offer command ID
     *
     * @param string|null $inpostCommandId
     * @return $this
     */
    public function setInpostCommandId(?string $inpostCommandId): self
    {
        return $this->setData('inpost_command_id', $inpostCommandId);
    }

    /**
     * Get last create command status (PENDING, SUCCESS, FAILURE) or null
     *
     * @return string|null
     */
    public function getCommandStatus(): ?string
    {
        return $this->getData('command_status');
    }

    /**
     * Set last create command status
     *
     * @param string|null $commandStatus
     * @return $this
     */
    public function setCommandStatus(?string $commandStatus): self
    {
        return $this->setData('command_status', $commandStatus);
    }

    /**
     * Get number of automatic create re-attempts after command FAILURE
     *
     * @return int
     */
    public function getCommandRetryCount(): int
    {
        return (int) $this->getData('command_retry_count');
    }

    /**
     * Set number of automatic create re-attempts after command FAILURE
     *
     * @param int $commandRetryCount
     * @return $this
     */
    public function setCommandRetryCount(int $commandRetryCount): self
    {
        return $this->setData('command_retry_count', $commandRetryCount);
    }

    /**
     * Get Organization ID
     *
     * @return string|null
     */
    public function getOrganizationId(): ?string
    {
        return $this->getData('organization_id');
    }

    /**
     * Set Organization ID
     *
     * @param string $organizationId
     * @return $this
     */
    public function setOrganizationId(string $organizationId): self
    {
        return $this->setData('organization_id', $organizationId);
    }

    /**
     * Get Store ID
     *
     * @return int|null
     */
    public function getStoreId(): ?int
    {
        $storeId = $this->getData('store_id');
        return $storeId !== null ? (int)$storeId : null;
    }

    /**
     * Set Store ID
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId(int $storeId): self
    {
        return $this->setData('store_id', $storeId);
    }

    /**
     * Get External Offer ID (deprecated, use getInpostOfferId instead)
     *
     * @deprecated Use getInpostOfferId() instead
     * @return string|null
     */
    public function getExternalOfferId(): ?string
    {
        return $this->getInpostOfferId();
    }

    /**
     * Set External Offer ID (deprecated, use setInpostOfferId instead)
     *
     * @deprecated Use setInpostOfferId() instead
     * @param string $externalOfferId
     * @return $this
     */
    public function setExternalOfferId(string $externalOfferId): self
    {
        return $this->setInpostOfferId($externalOfferId);
    }

    /**
     * Get validation errors as array
     *
     * @return array
     */
    public function getValidationErrors(): array
    {
        $validation = $this->getData('inpost_validation');

        if (!$validation) {
            return [];
        }

        try {
            return json_decode((string) $validation, true) ?: [];
        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Set validation errors
     *
     * @param array $errors
     * @return $this
     */
    public function setValidationErrors(array $errors): self
    {
        $this->setData('inpost_validation', json_encode($errors));
        return $this;
    }

    /**
     * Check if offer has validation errors
     *
     * @return bool
     */
    public function hasValidationErrors(): bool
    {
        return $this->getValidationErrors() !== [];
    }

    /**
     * Get rejection reasons as array of message strings
     *
     * @return string[]
     */
    public function getRejectionReasons(): array
    {
        $data = $this->getData('inpost_rejection_reasons');

        if (!$data) {
            return [];
        }

        try {
            return json_decode((string) $data, true) ?: [];
        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Set rejection reasons
     *
     * @param string[] $reasons
     * @return $this
     */
    public function setRejectionReasons(array $reasons): self
    {
        $this->setData('inpost_rejection_reasons', json_encode($reasons));
        return $this;
    }

    /**
     * Check if offer has rejection reasons
     *
     * @return bool
     */
    public function hasRejectionReasons(): bool
    {
        return $this->getRejectionReasons() !== [];
    }

    /**
     * Get validation status
     *
     * @return string
     */
    public function getValidationStatus(): string
    {
        if ($this->getInpostOfferId() === null || $this->getInpostOfferId() === '' || $this->getInpostOfferId() === '0') {
            return 'pending';
        }

        return $this->hasValidationErrors() ? 'errors' : 'passed';
    }

    /**
     * Compute validation status for DB column
     * 
     * Priority logic:
     * 1. If validation errors exist -> 'errors' (overrides all)
     * 2. If status = 'PUBLISHED' -> 'passed'
     * 3. Otherwise -> 'pending'
     *
     * @return string
     */
    public function computeValidationStatus(): string
    {
        // Priority 1: Check validation errors (overrides status)
        $validationData = $this->getData('inpost_validation');
        if ($validationData !== null && $validationData !== '' && $validationData !== '[]') {
            return ValidationStatusSource::STATUS_ERRORS;
        }

        // Priority 2: Check offer status from API
        $status = $this->getData('status');
        if ($status && strtoupper((string) $status) === 'PUBLISHED') {
            return ValidationStatusSource::STATUS_PASSED;
        }

        // Default: Pending validation
        return ValidationStatusSource::STATUS_PENDING;
    }

    public function disable() : void
    {
        $this->setData('status', 'disabled');
        $this->setData('updated_at', date('Y-m-d H:i:s'));
        $this->save();
    }

    /**
     * Get require data update flag
     *
     * @return bool
     */
    public function getRequireDataUpdate(): bool
    {
        return (bool) $this->getData('require_data_update');
    }

    /**
     * Set require data update flag
     *
     * @param bool $required
     * @return $this
     */
    public function setRequireDataUpdate(bool $required): self
    {
        return $this->setData('require_data_update', $required ? 1 : 0);
    }

    /**
     * Get require API sync flag
     *
     * @return bool
     */
    public function getRequireApiSync(): bool
    {
        return (bool) $this->getData('require_api_sync');
    }

    /**
     * Set require API sync flag
     *
     * @param bool $required
     * @return $this
     */
    public function setRequireApiSync(bool $required): self
    {
        return $this->setData('require_api_sync', $required ? 1 : 0);
    }

    /**
     * Get last data sync timestamp
     *
     * @return string|null
     */
    public function getLastDataSyncAt(): ?string
    {
        return $this->getData('last_data_sync_at');
    }

    /**
     * Set last data sync timestamp
     *
     * @param string|null $timestamp
     * @return $this
     */
    public function setLastDataSyncAt(?string $timestamp): self
    {
        return $this->setData('last_data_sync_at', $timestamp);
    }

    /**
     * Get last API sync timestamp
     *
     * @return string|null
     */
    public function getLastApiSyncAt(): ?string
    {
        return $this->getData('last_api_sync_at');
    }

    /**
     * Set last API sync timestamp
     *
     * @param string|null $timestamp
     * @return $this
     */
    public function setLastApiSyncAt(?string $timestamp): self
    {
        return $this->setData('last_api_sync_at', $timestamp);
    }

    /**
     * Get InPost Category ID (UUID)
     *
     * @return string|null
     */
    public function getInpostCategoryId(): ?string
    {
        return $this->getData('inpost_category_id');
    }

    /**
     * Set InPost Category ID (UUID)
     *
     * @param string|null $categoryId
     * @return $this
     */
    public function setInpostCategoryId(?string $categoryId): self
    {
        return $this->setData('inpost_category_id', $categoryId);
    }

    /**
     * Get magento data updated flag (deprecated, use getRequireDataUpdate instead)
     *
     * @deprecated Use getRequireDataUpdate() instead
     * @return bool
     */
    public function getMagentoDataUpdated(): bool
    {
        return $this->getRequireDataUpdate();
    }

    /**
     * Set magento data updated flag (deprecated, use setRequireDataUpdate instead)
     *
     * @deprecated Use setRequireDataUpdate() instead
     * @param bool $updated
     * @return $this
     */
    public function setMagentoDataUpdated(bool $updated): self
    {
        return $this->setRequireDataUpdate($updated);
    }
}
