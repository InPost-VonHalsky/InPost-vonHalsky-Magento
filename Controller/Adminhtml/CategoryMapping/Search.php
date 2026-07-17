<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Json\DecoderInterface;
use Magento\Framework\Json\EncoderInterface;

/**
 * CategoryMapping search endpoint
 *
 * Returns active InPost categories whose name matches the query (partial,
 * case-insensitive) together with their breadcrumb path to the root, so the
 * merchant can jump straight to the relevant node in the Category Mapping tree.
 */
class Search extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    const ADMIN_RESOURCE = 'Inpost_VonHalsky::category_mapping';

    /**
     * Minimum number of characters required to trigger a search
     */
    private const MIN_QUERY_LENGTH = 2;

    /**
     * Maximum number of results returned in a single response
     */
    private const MAX_RESULTS = 50;

    /**
     * Cache key for the categories lookup (shared with the tree block)
     */
    private const LOOKUP_CACHE_KEY = 'inpost_categories_lookup';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly CollectionFactory $collectionFactory,
        private readonly CacheInterface $cache,
        private readonly EncoderInterface $jsonEncoder,
        private readonly DecoderInterface $jsonDecoder
    ) {
        parent::__construct($context);
    }

    /**
     * Search action
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();
        $query = trim((string)$this->getRequest()->getParam('q', ''));

        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return $result->setData([
                'success' => true,
                'results' => []
            ]);
        }

        try {
            $lookup = $this->getCategoriesLookup();
            $matches = $this->findMatches($lookup, $query);

            return $result->setData([
                'success' => true,
                'results' => $matches
            ]);
        } catch (\Exception $e) {
            return $result->setData([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * Build a lookup of all active categories keyed by entity id.
     *
     * Reuses the shared "inpost_categories_lookup" cache (also populated by the
     * tree block) so repeated searches don't re-query the full table. The cache
     * is tagged with "inpost_category_mapping" and is invalidated together with
     * the tree whenever categories are re-synced.
     *
     * @return array<int, array{name: string, parent_id: int|null}>
     */
    private function getCategoriesLookup(): array
    {
        $cached = $this->cache->load(self::LOOKUP_CACHE_KEY);
        if ($cached !== false) {
            return $this->normalizeLookup($this->jsonDecoder->decode($cached));
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['entity_id', 'parent_id', 'name'])
                   ->addFieldToFilter('is_active', 1);

        $lookup = [];
        foreach ($collection as $category) {
            $lookup[(int)$category->getEntityId()] = [
                'parent_id' => $category->getParentId(),
                'name' => (string)$category->getName(),
            ];
        }

        $this->cache->save(
            $this->jsonEncoder->encode($lookup),
            self::LOOKUP_CACHE_KEY,
            ['inpost_category_mapping'],
            3600
        );

        return $this->normalizeLookup($lookup);
    }

    /**
     * Normalize a (possibly cached/decoded) lookup to int keys and int|null parents
     *
     * @param array $lookup
     * @return array<int, array{name: string, parent_id: int|null}>
     */
    private function normalizeLookup(array $lookup): array
    {
        $normalized = [];
        foreach ($lookup as $id => $category) {
            $normalized[(int)$id] = [
                'name' => (string)($category['name'] ?? ''),
                'parent_id' => !empty($category['parent_id']) ? (int)$category['parent_id'] : null,
            ];
        }

        return $normalized;
    }

    /**
     * Find categories whose name contains the query (case-insensitive)
     *
     * @param array<int, array{name: string, parent_id: int|null}> $lookup
     * @param string $query
     * @return array<int, array{id: int, name: string, path: string}>
     */
    private function findMatches(array $lookup, string $query): array
    {
        $needle = mb_strtolower($query);
        $matches = [];

        foreach ($lookup as $id => $category) {
            if (mb_strpos(mb_strtolower($category['name']), $needle) === false) {
                continue;
            }

            $matches[] = [
                'id' => $id,
                'name' => $category['name'],
                'path' => $this->buildBreadcrumb($lookup, $id),
            ];

            if (count($matches) >= self::MAX_RESULTS) {
                break;
            }
        }

        return $matches;
    }

    /**
     * Build the breadcrumb path (parent names joined with " / ") for a category
     *
     * @param array<int, array{name: string, parent_id: int|null}> $lookup
     * @param int $categoryId
     * @return string
     */
    private function buildBreadcrumb(array $lookup, int $categoryId): string
    {
        $names = [];
        $currentId = $lookup[$categoryId]['parent_id'] ?? null;

        // Walk up the ancestor chain; guard against cycles via a visited set
        $visited = [];
        while ($currentId && isset($lookup[$currentId]) && !isset($visited[$currentId])) {
            $visited[$currentId] = true;
            array_unshift($names, $lookup[$currentId]['name']);
            $currentId = $lookup[$currentId]['parent_id'];
        }

        return implode(' / ', $names);
    }
}
