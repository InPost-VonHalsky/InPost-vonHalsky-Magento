<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Inpost\VonHalsky\Api\CategoryMappingRepositoryInterface;
use Inpost\VonHalsky\Service\CategoryLinkService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;

/**
 * Creates an inpost_category_link between the product's Magento categories and
 * an InPost category suggested by the hints endpoint.
 *
 * Called from the product-chooser panel when the merchant clicks
 * "Mapuj kategorię" on a hint suggestion.
 */
class CreateMappingFromHint extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::save';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly CategoryMappingRepositoryInterface $categoryMappingRepository,
        private readonly CategoryLinkService $categoryLinkService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $productId = (int) $this->getRequest()->getParam('product_id');
            $inpostCategoryId = trim((string) $this->getRequest()->getParam('inpost_category_id'));

            if ($productId === 0 || $inpostCategoryId === '') {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('Product ID and InPost category ID are required.'),
                ]);
            }

            $product = $this->productRepository->getById($productId);
            $magentoCategories = $product->getCategoryIds();

            if (empty($magentoCategories)) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('This product is not assigned to any Magento category.'),
                ]);
            }

            try {
                $categoryMapping = $this->categoryMappingRepository->getByInpostCategoryId($inpostCategoryId, 'pl');
            } catch (NoSuchEntityException) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __(
                        'InPost category "%1" does not exist in the local database. Run category synchronization first.',
                        $inpostCategoryId
                    ),
                ]);
            }

            $mappingId = (int) $categoryMapping->getEntityId();
            $this->categoryLinkService->saveCategoryLinks($mappingId, $magentoCategories);

            $this->logger->info('[CreateMappingFromHint] Category mapping created from hint', [
                'product_id' => $productId,
                'inpost_category_id' => $inpostCategoryId,
                'mapping_entity_id' => $mappingId,
                'magento_categories' => $magentoCategories,
            ]);

            return $result->setData([
                'success' => true,
                'mapping_id' => $mappingId,
                'category_name' => (string) $categoryMapping->getName(),
                'message' => (string) __('Category mapping created: %1', $categoryMapping->getName()),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('[CreateMappingFromHint] Error creating mapping', [
                'product_id' => $productId ?? null,
                'inpost_category_id' => $inpostCategoryId ?? null,
                'error' => $e->getMessage(),
            ]);

            return $result->setData([
                'success' => false,
                'message' => (string) __('An error occurred while creating the category mapping.'),
            ]);
        }
    }
}
