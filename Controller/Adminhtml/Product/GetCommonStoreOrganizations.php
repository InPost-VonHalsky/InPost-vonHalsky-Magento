<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Inpost\VonHalsky\Service\Product\StoreOrganizationProvider;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * AJAX endpoint — returns the intersection of valid store/org pairs for multiple products.
 *
 * Request: POST with product_ids[] array
 * Response JSON: { success: bool, options: [{value, label, store_id, organization_id, ...}] }
 */
class GetCommonStoreOrganizations extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly StoreOrganizationProvider $storeOrganizationProvider
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        $productIds = $this->getRequest()->getParam('product_ids', []);

        if (!is_array($productIds) || $productIds === []) {
            return $result->setData([
                'success' => false,
                'message' => (string) __('At least one product ID is required.'),
                'options' => [],
            ]);
        }

        $productIds = array_map('intval', $productIds);
        $productIds = array_filter($productIds, static fn(int $id): bool => $id > 0);

        if ($productIds === []) {
            return $result->setData([
                'success' => false,
                'message' => (string) __('Invalid product IDs provided.'),
                'options' => [],
            ]);
        }

        $options = $this->storeOrganizationProvider->getCommonForProducts(array_values($productIds));

        if ($options === []) {
            return $result->setData([
                'success' => false,
                'message' => (string) __(
                    'No common store/organization found for all selected products. '
                    . 'Ensure all products are enabled in the same store and that store has an InPost organization configured.'
                ),
                'options' => [],
            ]);
        }

        return $result->setData([
            'success' => true,
            'options' => $options,
        ]);
    }
}
