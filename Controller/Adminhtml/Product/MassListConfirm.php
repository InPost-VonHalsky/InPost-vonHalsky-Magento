<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Inpost\VonHalsky\Service\Offer\ProductPreValidationService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * Renders the bulk-listing confirmation page.
 *
 * Reads product IDs from the backend session (set by MassListOnInpost),
 * runs pre-validation for each product, stores results in session,
 * then renders the confirmation page (Block + template).
 */
class MassListConfirm extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::create_draft';

    public const SESSION_KEY_VALIDATION = 'inpost_mass_list_validation_results';

    public function __construct(
        Context $context,
        private readonly ProductPreValidationService $preValidationService,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly Session $backendSession
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $productIds = $this->backendSession->getData(MassListOnInpost::SESSION_KEY_PRODUCT_IDS);

        if (empty($productIds)) {
            $this->messageManager->addWarningMessage(
                __('No products were selected. Please select products from the catalog grid first.')
            );
            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('catalog/product/index');
        }

        $validationResults = [];
        foreach ($productIds as $productId) {
            $productId = (int) $productId;
            $validation = $this->preValidationService->validate($productId);

            // Enrich with product name/sku for display
            $name = 'ID: ' . $productId;
            $sku  = '';
            try {
                $product = $this->productRepository->getById($productId);
                $name = $product->getName() ?: $name;
                $sku  = $product->getSku() ?: '';
            } catch (\Exception) {
                // Leave defaults
            }

            $validationResults[$productId] = array_merge($validation, [
                'product_id' => $productId,
                'name' => $name,
                'sku' => $sku,
            ]);
        }

        $this->backendSession->setData(self::SESSION_KEY_VALIDATION, $validationResults);

        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->getConfig()->getTitle()->prepend(__('Wystaw na VonHalsky'));

        return $resultPage;
    }
}
