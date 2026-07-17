<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Psr\Log\LoggerInterface;

class GetData extends Action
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
     * Execute action - get product data
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('id');

            if ($productId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product ID is required'
                ]);
            }

            $productData = $this->productDataService->getProductData($productId);

            if (!$productData) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product not found'
                ]);
            }

            return $result->setData([
                'success' => true,
                'data' => $productData
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching product data', [
                'product_id' => $productId ?? null,
                'exception' => $e->getMessage()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching product data'
            ]);
        }
    }
}
