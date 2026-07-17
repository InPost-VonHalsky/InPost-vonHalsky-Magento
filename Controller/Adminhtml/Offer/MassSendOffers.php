<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferAttribute\CollectionFactory as OfferAttributeCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryLink\CollectionFactory as CategoryLinkCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryAttribute\CollectionFactory as CategoryAttributeCollectionFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Inpost\VonHalsky\Service\Offer\SendOfferService;
use Psr\Log\LoggerInterface;

class MassSendOffers extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::send';

    public function __construct(
        Action\Context $context,
        private readonly Filter $filter,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly OfferAttributeCollectionFactory $offerAttributeCollectionFactory,
        private readonly CategoryLinkCollectionFactory $categoryLinkCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly CategoryAttributeCollectionFactory $categoryAttributeCollectionFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly SendOfferService $sendOfferService,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $collection = $this->filter->getCollection($this->offerCollectionFactory->create());

        $sentCount = 0;
        $errorCount = 0;

        foreach ($collection->getItems() as $offer) {
            try {
                $errors = $this->validateOffer($offer);
                if ($errors !== []) {
                    foreach ($errors as $msg) {
                        $this->messageManager->addErrorMessage(__('Offer #%1: %2', $offer->getId(), $msg));
                    }
                    $errorCount++;
                    continue;
                }

                $result = $this->sendOfferService->sendOffer($offer);
                if ($result['success'] ?? false) {
                    $this->messageManager->addSuccessMessage(__('Offer #%1: %2', $offer->getId(), $result['message']));
                    $sentCount++;
                } else {
                    $this->messageManager->addErrorMessage(__('Offer #%1: %2', $offer->getId(), $result['message'] ?? __('Unknown error')));
                    $errorCount++;
                }
            } catch (\Exception $e) {
                // Log detailed error information for developers (server-side only)
                $this->logger->error('Mass send error', [
                    'offer_id' => $offer->getId(),
                    'exception_class' => $e::class,
                    'exception_message' => $e->getMessage(),
                    'exception_code' => $e->getCode(),
                    'exception_file' => $e->getFile(),
                    'exception_line' => $e->getLine(),
                    'stack_trace' => $e->getTraceAsString(),
                ]);

                // Show generic, user-friendly error message (no technical details)
                $this->messageManager->addErrorMessage(__('Offer #%1: An unexpected error occurred. Please try again.', $offer->getId()));
                $errorCount++;
            }
        }

        if ($sentCount !== 0) {
            $this->messageManager->addSuccessMessage(__('A total of %1 offer(s) have been sent.', $sentCount));
        }
        if ($errorCount !== 0) {
            $this->messageManager->addErrorMessage(__('A total of %1 offer(s) failed to send. See messages above.', $errorCount));
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }

    private function validateOffer(\Inpost\VonHalsky\Model\Offer $offer): array
    {
        $errors = [];

        // Check product assignment
        $offerProductCollection = $this->offerProductCollectionFactory->create();
        $offerProductCollection->addFieldToFilter('offer_id', $offer->getId());
        $offerProduct = $offerProductCollection->getFirstItem();
        if (!$offerProduct || !$offerProduct->getId()) {
            $errors[] = __('Offer must have an assigned Magento product.');
            return $errors;
        }

        // Category mapping + capture mapped category ids
        try {
            $product = $this->productRepository->getById((int)$offerProduct->getProductId());
            $categoryIds = (array)$product->getCategoryIds();

            $hasMappedCategory = false;
            $mappedInpostCategoryIds = [];
            foreach ($categoryIds as $categoryId) {
                $linkCol = $this->categoryLinkCollectionFactory->create();
                $linkCol->addFieldToFilter('magento_category_id', $categoryId);
                if ($linkCol->getSize() > 0) {
                    $mappingCol = $this->categoryMappingCollectionFactory->create();
                    $mappingCol->addFieldToFilter('entity_id', $linkCol->getFirstItem()->getMappingId());
                    if ($mappingCol->getSize() > 0) {
                        $inpostCatId = $mappingCol->getFirstItem()->getInpostCategoryId();
                        if ($inpostCatId) {
                            $hasMappedCategory = true;
                            $mappedInpostCategoryIds[] = $inpostCatId;
                        }
                    }
                }
            }
            if (!$hasMappedCategory) {
                $errors[] = __('Product must belong to a Magento category that is mapped to an InPost category.');
                return $errors;
            }

            // Required attributes for mapped categories (use attribute UUIDs and only required ones)
            $catAttrCol = $this->categoryAttributeCollectionFactory->create();
            $catAttrCol->addFieldToFilter('category_id', ['in' => $mappedInpostCategoryIds]);
            $catAttrCol->joinAttributeData();
            $catAttrCol->getSelect()->where('attr.required = ?', 1);
            $requiredAttrIds = [];
            $attrIdToNameMap = []; // Map attribute IDs to human-readable names
            foreach ($catAttrCol as $catAttr) {
                $attrId = (string)$catAttr->getData('inpost_attribute_id'); // UUID from joined attr table
                $attrName = $catAttr->getData('name') ?? $attrId; // Get attribute name from joined data
                $requiredAttrIds[] = $attrId;
                $attrIdToNameMap[$attrId] = $attrName;
            }
            $requiredAttrIds = array_values(array_unique($requiredAttrIds));

            $offerAttrCol = $this->offerAttributeCollectionFactory->create();
            $offerAttrCol->addFieldToFilter('offer_product_id', $offerProduct->getId());
            $mappedOfferAttrIds = [];
            foreach ($offerAttrCol as $offerAttr) {
                $attrId = $offerAttr->getInpostAttributeId();
                $mappedOfferAttrIds[] = $attrId;
                // Also map this attribute ID to name if not already mapped
                if (!isset($attrIdToNameMap[$attrId])) {
                    $attrIdToNameMap[$attrId] = $offerAttr->getData('name') ?? $attrId;
                }
            }

            $missing = array_diff($requiredAttrIds, $mappedOfferAttrIds);
            if ($missing !== []) {
                // Convert IDs to human-readable names
                $missingNames = array_map(fn($id) => $attrIdToNameMap[$id] ?? $id, $missing);
                $errors[] = __('Missing InPost category attribute mappings: %1', implode(', ', $missingNames));
            }

            // Validate values
            foreach ($offerAttrCol as $offerAttr) {
                $raw = $offerAttr->getAttributeValues();
                $attrId = $offerAttr->getInpostAttributeId();
                $attrName = $attrIdToNameMap[$attrId] ?? $attrId;

                if (!$raw) {
                    $errors[] = __('Attribute "%1" must have a value.', $attrName);
                    continue;
                }
                $decoded = json_decode((string) $raw, true);
                if (!$decoded) {
                    $errors[] = __('Attribute "%1" has invalid JSON format.', $attrName);
                    continue;
                }
                if (!is_array($decoded)) {
                    $decoded = [$decoded];
                }
                $type = $decoded['type'] ?? null;
                if ($type === 'text' || $type === 'TEXT') {
                    $vals = $decoded['values'] ?? $decoded;
                    if (array_filter(array_map('trim', $vals)) === []) {
                        $errors[] = __('Text attribute "%1" must have non-empty values.', $attrName);
                    }
                } elseif ($type === 'dictionary' || $type === 'DICTIONARY') {
                    $vals = $decoded['values'] ?? $decoded;
                    if (array_filter($vals, static fn($v): bool => !empty($v) && (is_string($v) || is_numeric($v))) === []) {
                        $errors[] = __('Dictionary attribute "%1" must have mapped values.', $attrName);
                    }
                }
            }
        } catch (\Exception) {
            $errors[] = __('Unable to validate offer prerequisites.');
        }

        return $errors;
    }
}
