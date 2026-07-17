<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Inpost\VonHalsky\Model\ResourceModel\OfferProduct\CollectionFactory as OfferProductCollectionFactory;
use Inpost\VonHalsky\Service\Offer\ProductHintService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

/**
 * Search InPost catalog hints for an existing offer (productization, Etap 2).
 *
 * Returns a list of candidate products from the /hints endpoint (matched by the
 * offer product's EAN, falling back to its name) so the merchant can pick one in
 * the modal. Read-only — applying a choice is done by ApplyProductHint.
 */
class GetProductHints extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offer';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly ProductHintService $productHintService,
        private readonly OfferProductCollectionFactory $offerProductCollectionFactory,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $offerId = (int) $this->getRequest()->getParam('offer_id');
            if ($offerId === 0) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('Offer ID is required'),
                    'hints' => [],
                ]);
            }

            // Prefer the values currently typed in the (possibly unsaved) edit form —
            // the merchant may be entering the EAN right now, before it is persisted.
            $offerProduct = $this->loadOfferProduct($offerId);
            $requestEan = trim((string) $this->getRequest()->getParam('ean', ''));
            $requestName = trim((string) $this->getRequest()->getParam('name', ''));

            $ean = $requestEan !== ''
                ? $requestEan
                : ($offerProduct && $offerProduct->getEan() ? (string) $offerProduct->getEan() : null);
            $name = $requestName !== ''
                ? $requestName
                : ($offerProduct && $offerProduct->getName() ? (string) $offerProduct->getName() : null);

            if (($ean === null || $ean === '') && ($name === null || $name === '')) {
                return $result->setData([
                    'success' => true,
                    'hints' => [],
                    'message' => (string) __('Enter an EAN (or product name) first to search the InPost catalog.'),
                ]);
            }

            $candidates = $this->productHintService->searchHints($ean, $name);
            $hints = $this->decorateWithCategoryLabel($candidates);

            return $result->setData([
                'success' => true,
                'hints' => $hints,
                'message' => sprintf((string) __('Found %d catalog matches'), count($hints)),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('[GetProductHints] Error searching hints', [
                'offer_id' => $offerId ?? null,
                'error' => $e->getMessage(),
            ]);

            return $result->setData([
                'success' => false,
                'message' => (string) __('An error occurred while searching the InPost catalog.'),
                'hints' => [],
            ]);
        }
    }

    /**
     * Load the OfferProduct row for an offer (or null when none exists yet).
     */
    private function loadOfferProduct(int $offerId): ?\Inpost\VonHalsky\Model\OfferProduct
    {
        $collection = $this->offerProductCollectionFactory->create();
        $collection->addFieldToFilter('offer_id', $offerId);
        $offerProduct = $collection->getFirstItem();

        return $offerProduct->getId() ? $offerProduct : null;
    }

    /**
     * Add a readable InPost category label to each candidate (cached per request).
     *
     * @param array $candidates
     * @return array
     */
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
                $mappingCollection = $this->categoryMappingCollectionFactory->create();
                $mappingCollection->addFieldToFilter('inpost_category_id', $categoryId);
                $mapping = $mappingCollection->getFirstItem();
                $labelCache[$categoryId] = $mapping->getId() ? (string) $mapping->getName() : null;
            }

            $candidate['category_label'] = $labelCache[$categoryId];
        }
        unset($candidate);

        return $candidates;
    }
}
