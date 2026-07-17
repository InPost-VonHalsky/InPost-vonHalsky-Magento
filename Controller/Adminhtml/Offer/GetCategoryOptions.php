<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Psr\Log\LoggerInterface;

/**
 * Get InPost Category Options for Product
 *
 * Returns available InPost categories for a given product,
 * used to populate the category selector dropdown dynamically.
 */
class GetCategoryOptions extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offer';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductDataService $productDataService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - get category options for product
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('product_id');
            $offerProductId = (int) $this->getRequest()->getParam('offer_product_id', 0);

            if ($productId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Product ID is required',
                    'categories' => []
                ]);
            }

            // Get InPost categories for the product
            $categories = $this->productDataService->getInpostCategoriesForProduct($productId);

            if ($categories === []) {
                return $result->setData([
                    'success' => true,
                    'message' => 'No InPost categories found for this product',
                    'categories' => [],
                    'auto_select' => null,
                    'has_multiple' => false
                ]);
            }

            // Format categories for dropdown
            $categoryOptions = [];
            foreach ($categories as $category) {
                $categoryOptions[] = [
                    'value' => (string) $category['mapping_id'],
                    'label' => $category['name'] . ' (' . $category['attribute_count'] . ' attributes)'
                ];
            }

            // Determine auto-select: use saved category if available, otherwise first category
            $autoSelect = null;
            if ($offerProductId !== 0) {
                // Try to load saved category from OfferProduct
                try {
                    $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
                    $offerProductFactory = $objectManager->get(
                        \Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory::class
                    );
                    
                    $collection = $offerProductFactory->create();
                    $collection->addFieldToFilter('entity_id', $offerProductId);
                    $offerProduct = $collection->getFirstItem();
                    
                    if ($offerProduct && $offerProduct->getId()) {
                        $savedCategoryId = $offerProduct->getCategoryMappingId();
                        if ($savedCategoryId) {
                            $autoSelect = (string) $savedCategoryId;
                        }
                    }
                } catch (\Exception $e) {
                    $this->logger->warning('Could not load saved category', [
                        'offer_product_id' => $offerProductId,
                        'error' => $e->getMessage()
                    ]);
                }
            }
            
            // Fallback to first category if no saved category found
            if (!$autoSelect) {
                $autoSelect = (string) $categories[0]['mapping_id'];
            }
            
            $hasMultiple = count($categories) > 1;

            $this->logger->info('GetCategoryOptions: Loaded categories for product', [
                'product_id' => $productId,
                'offer_product_id' => $offerProductId,
                'category_count' => count($categoryOptions),
                'auto_select' => $autoSelect,
                'has_multiple' => $hasMultiple
            ]);

            return $result->setData([
                'success' => true,
                'categories' => $categoryOptions,
                'auto_select' => $autoSelect,
                'has_multiple' => $hasMultiple,
                'message' => sprintf('Found %d categories', count($categoryOptions))
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching category options', [
                'product_id' => $productId ?? null,
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching category options',
                'categories' => []
            ]);
        }
    }
}