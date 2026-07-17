<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Psr\Log\LoggerInterface;

class GetInpostCategories extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Magento_Catalog::products';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductDataService $productDataService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - get InPost categories for product
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('product_id');

            if ($productId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product ID is required',
                    'categories' => []
                ]);
            }

            $categories = $this->productDataService->getInpostCategoriesForProduct($productId);

            return $result->setData([
                'success' => true,
                'categories' => $categories,
                'message' => $categories !== []
                    ? sprintf('Found %d categories', count($categories))
                    : 'No InPost categories found for this product'
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching InPost categories for product', [
                'product_id' => $productId ?? null,
                'exception' => $e->getMessage()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching InPost categories',
                'categories' => []
            ]);
        }
    }
}
