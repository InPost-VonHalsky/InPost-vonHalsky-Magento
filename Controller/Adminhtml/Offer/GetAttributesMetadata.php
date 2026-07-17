<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Locale\ResolverInterface;
use Inpost\VonHalsky\Service\Offer\ProductDataService;
use Inpost\VonHalsky\Service\Offer\OfferAttributeService;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Psr\Log\LoggerInterface;

class GetAttributesMetadata extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offer';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductDataService $productDataService,
        private readonly OfferAttributeService $offerAttributeService,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ResolverInterface $localeResolver,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - get attributes metadata for category
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $mappingId = (int) $this->getRequest()->getParam('mapping_id');
            $offerProductId = (int) $this->getRequest()->getParam('offer_product_id', 0);
            $productId = (int) $this->getRequest()->getParam('product_id', 0);

            // Get locale from request or use admin locale
            $locale = $this->getRequest()->getParam('locale');
            if (!$locale) {
                $fullLocale = $this->localeResolver->getLocale();
                $locale = substr($fullLocale, 0, 2); // Convert pl_PL to pl
            }

            if ($mappingId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Category mapping ID is required',
                    'attributes' => []
                ]);
            }

            // Get attributes for category
            $attributes = $this->productDataService->getAttributesForCategory($mappingId, $locale);

            // Load saved values if offer_product_id provided
            $savedValues = [];
            if ($offerProductId !== 0) {
                $savedValues = $this->offerAttributeService->getOfferAttributeValues($offerProductId, (string)$mappingId);
            }

            // Load product for pre-filled values if product_id provided
            $product = null;
            if ($productId !== 0) {
                try {
                    $product = $this->productRepository->getById($productId);
                } catch (\Exception) {
                    $this->logger->warning('Product not found for pre-fill', [
                        'product_id' => $productId
                    ]);
                }
            }

            // Enhance attributes with saved values and pre-filled values
            foreach ($attributes as &$attribute) {
                $attributeId = $attribute['attribute_id'];
                $magentoCode = $attribute['magento_attribute_code'] ?? null;

                // Add saved value if exists (now returns simple values directly)
                $attribute['saved_value'] = $savedValues[$attributeId] ?? null;

                // Add pre-filled value from Magento product if mapped and no saved value
                $attribute['prefilled_value'] = null;

                if (!isset($savedValues[$attributeId]) && $product && $magentoCode) {
                    // Transform Magento value to InPost format based on attribute type
                    $transformedValue = $this->productDataService->transformMagentoValueForInpost(
                        $product,
                        $magentoCode,
                        $attribute['type'],
                        (int) $attribute['inpost_attribute_entity_id'], // Use integer FK, not UUID
                        $attribute['expected_value'] ?? 'NULL_OR_ONE',
                        $locale
                    );

                    if ($transformedValue !== null) {
                        $attribute['prefilled_value'] = $transformedValue;
                    }
                }
            }

            return $result->setData([
                'success' => true,
                'attributes' => $attributes,
                'locale' => $locale,
                'message' => sprintf('Found %d attributes', count($attributes))
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error fetching attributes metadata', [
                'mapping_id' => $mappingId ?? null,
                'offer_product_id' => $offerProductId ?? null,
                'exception' => $e->getMessage()
            ]);

            return $result->setData([
                'success' => false,
                'message' => 'An error occurred while fetching attributes metadata',
                'attributes' => []
            ]);
        }
    }

}