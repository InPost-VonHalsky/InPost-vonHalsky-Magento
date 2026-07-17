<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\Product;

use Inpost\VonHalsky\Controller\Adminhtml\Product\MassListConfirm as MassListConfirmController;
use Inpost\VonHalsky\Service\Offer\ProductPreValidationService;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Session;

class MassListConfirm extends Template
{
    protected $_template = 'Inpost_VonHalsky::product/mass_list_confirm.phtml';

    public function __construct(
        Context $context,
        private readonly Session $backendSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Returns validation results array, keyed by product_id.
     *
     * Each entry: [status, warnings, blocking_reason, has_images, inpost_category_ids, product_id, name, sku]
     *
     * @return array<int, array>
     */
    public function getValidationResults(): array
    {
        return $this->backendSession->getData(MassListConfirmController::SESSION_KEY_VALIDATION) ?? [];
    }

    public function getBlockedCount(): int
    {
        return count(array_filter(
            $this->getValidationResults(),
            static fn(array $r): bool => $r['status'] === ProductPreValidationService::STATUS_BLOCKED
        ));
    }

    public function getEligibleCount(): int
    {
        return count(array_filter(
            $this->getValidationResults(),
            static fn(array $r): bool => $r['status'] !== ProductPreValidationService::STATUS_BLOCKED
        ));
    }

    public function getCommonStoreOrganizationsUrl(): string
    {
        return $this->getUrl('inpost_vonhalsky/product/getCommonStoreOrganizations');
    }

    public function getExecuteUrl(): string
    {
        return $this->getUrl('inpost_vonhalsky/product/massListExecute');
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('catalog/product/index');
    }

    public function getFormKey(): string
    {
        return (string) parent::getFormKey();
    }

    /**
     * Returns product IDs as JSON string for use in inline JavaScript.
     */
    public function getProductIdsJson(): string
    {
        $ids = array_keys($this->getValidationResults());
        return json_encode(array_map('intval', $ids), JSON_THROW_ON_ERROR);
    }
}
