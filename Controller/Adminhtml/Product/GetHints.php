<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Inpost\VonHalsky\Service\Offer\ProductHintService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

/**
 * Returns InPost catalog hint candidates for a Magento product (before offer creation).
 *
 * Unlike GetProductHints (which requires an existing offer_id), this controller
 * works with just a product_id so the category-mapping suggestion panel can be
 * shown on the first step of offer creation.
 */
class GetHints extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offer';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ProductHintService $productHintService,
        private readonly ProductDataService $productDataService,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('product_id');
            if ($productId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('Product ID is required'),
                    'hints' => [],
                    'has_mappings' => false,
                ]);
            }

            $product = $this->productRepository->getById($productId);

            $ean = trim((string) ($product->getData('ean') ?? ''));
            $name = trim((string) ($product->getName() ?? ''));

            if ($ean === '' && $name === '') {
                return $result->setData([
                    'success' => true,
                    'hints' => [],
                    'has_mappings' => false,
                    'message' => (string) __('Product has no EAN or name to search the InPost catalog.'),
                ]);
            }

            $hasMappings = count($this->productDataService->getInpostCategoriesForProduct($productId)) > 0;

            $candidates = $this->productHintService->searchHints(
                $ean !== '' ? $ean : null,
                $name !== '' ? $name : null
            );
            $hints = $this->decorateWithCategoryLabel($candidates);

            return $result->setData([
                'success' => true,
                'hints' => $hints,
                'has_mappings' => $hasMappings,
                'message' => sprintf((string) __('Found %d catalog matches'), count($hints)),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('[GetHints] Error searching hints for product', [
                'product_id' => $productId ?? null,
                'error' => $e->getMessage(),
            ]);

            return $result->setData([
                'success' => false,
                'message' => (string) __('An error occurred while searching the InPost catalog.'),
                'hints' => [],
                'has_mappings' => false,
            ]);
        }
    }

    private function decorateWithCategoryLabel(array $candidates): array
    {
        $labelCache = [];

        foreach ($candidates as &$candidate) {
            $categoryId = $candidate['category_id'] ?? null;
            $candidate['category_label'] = null;

            if ($categoryId === null || $categoryId === '') {
                continue;
            }

            if (!array_key_exists($categoryId, $labelCache)) {
                $collection = $this->categoryMappingCollectionFactory->create();
                $collection->addFieldToFilter('inpost_category_id', $categoryId);
                $mapping = $collection->getFirstItem();
                $labelCache[$categoryId] = $mapping->getId() ? (string) $mapping->getName() : null;
            }

            $candidate['category_label'] = $labelCache[$categoryId];
        }
        unset($candidate);

        return $candidates;
    }
}
