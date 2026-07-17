<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Inpost\VonHalsky\Service\CategoryLinkService;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Json\EncoderInterface;
use Magento\Framework\Json\DecoderInterface;
use Magento\Framework\Data\Tree\Node;
use Magento\Framework\Data\Tree\NodeFactory;
use Magento\Framework\Data\TreeFactory;
use Magento\Framework\App\CacheInterface;

/**
 * Category mapping tree block
 */
class Tree extends Template
{
    /**
     * @var array|null Cache for all categories lookup
     */
    private $categoriesLookup = null;

    /**
     * @param Context $context
     * @param CollectionFactory $collectionFactory
     * @param NodeFactory $nodeFactory
     * @param TreeFactory $treeFactory
     * @param EncoderInterface $jsonEncoder
     * @param DecoderInterface $jsonDecoder
     * @param CategoryLinkService $categoryLinkService
     * @param CacheInterface $cache
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly CollectionFactory $collectionFactory,
        private readonly NodeFactory $nodeFactory,
        private readonly TreeFactory $treeFactory,
        private readonly EncoderInterface $jsonEncoder,
        private readonly DecoderInterface $jsonDecoder,
        private readonly CategoryLinkService $categoryLinkService,
        private readonly CacheInterface $cache,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get tree JSON
     *
     * @return string
     */
    public function getTreeJson(): string
    {
        try {
            // Create cache key based on current mapping for expanded paths
            $currentMappingId = $this->getCurrentMappingId();
            $cacheKey = 'inpost_category_tree_' . ($currentMappingId ?: 'default');

            // Try to get from cache first
            $cachedTree = $this->cache->load($cacheKey);
            if ($cachedTree !== false) {
                return $cachedTree;
            }

            $collection = $this->collectionFactory->create();
            $collection->addFieldToSelect(['entity_id', 'name', 'parent_id', 'level', 'is_active'])
                       ->addFieldToFilter('is_active', 1)
                       ->setOrder('level', 'ASC')
                       ->setOrder('sort_order', 'ASC');

            $categories = $collection->getData();

            // Get expanded paths for current mapping
            $expandedPaths = $this->getExpandedPaths();

            $treeData = $this->buildTree($categories, $expandedPaths);
            $treeJson = $this->jsonEncoder->encode($treeData);

            // Cache for 1 hour with category mapping tag
            $this->cache->save(
                $treeJson,
                $cacheKey,
                ['inpost_category_mapping'],
                3600
            );

            return $treeJson;
        } catch (\Exception) {
            return '[]';
        }
    }

    /**
     * Build tree structure from flat array (for initial JSON rendering)
     *
     * @param array $categories
     * @param array $expandedPaths
     * @return array
     */
    private function buildTree(array $categories, array $expandedPaths = []): array
    {
        $tree = [];
        $lookup = [];

        // Batch load all category links to avoid N+1 queries
        $categoryIds = array_column($categories, 'entity_id');
        $linkedCategoriesMap = $this->getAllLinkedCategories($categoryIds);

        // Normalize and prepare lookup with children arrays
        foreach ($categories as $category) {
            $categoryId = (int)$category['entity_id'];
            $node = [
                'id' => $categoryId,
                'name' => $category['name'] ?? 'Category',
                'parent_id' => $category['parent_id'] ? (int)$category['parent_id'] : null,
                'children' => [],
                'expanded' => in_array($categoryId, $expandedPaths),
                'has_linked_categories' => !empty($linkedCategoriesMap[$categoryId] ?? []),
                'css_class' => in_array($categoryId, $expandedPaths) ? 'expanded-path' : ''
            ];
            $lookup[$node['id']] = $node;
        }

        // Build hierarchy using parent_id
        foreach ($lookup as $id => $node) {
            $parentId = $node['parent_id'];
            if ($parentId && isset($lookup[$parentId])) {
                $lookup[$parentId]['children'][] = &$lookup[$id];
            } else {
                $tree[] = &$lookup[$id];
            }
        }

        return $tree;
    }

    /**
     * Get tree
     *
     * @return \Magento\Framework\Data\Tree
     */
    public function getTree()
    {
        $tree = $this->treeFactory->create();

        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['entity_id', 'name', 'parent_id', 'level', 'is_active'])
                   ->addFieldToFilter('is_active', 1)
                   ->setOrder('level', 'ASC')
                   ->setOrder('sort_order', 'ASC');

        $nodeById = [];
        $rootIds = [];

        // Create nodes
        foreach ($collection as $category) {
            $nodeId = $category->getEntityId();
            $parentId = $category->getParentId();

            $node = $this->nodeFactory->create([
                'data' => [
                    'id' => $nodeId,
                    'text' => $category->getName(),
                    'allowDrop' => false,
                    'allowDrag' => false,
                    'cls' => 'folder',
                    'expanded' => false,
                    'category_id' => $nodeId
                ],
                'idField' => 'id',
                'tree' => $tree
            ]);

            $nodeById[$nodeId] = $node;

            if (!$parentId) {
                $rootIds[] = $nodeId;
            }
        }

        // Build tree structure
        foreach ($collection as $category) {
            $nodeId = $category->getEntityId();
            $parentId = $category->getParentId();

            if ($parentId && isset($nodeById[$parentId]) && isset($nodeById[$nodeId])) {
                $nodeById[$parentId]->addChild($nodeById[$nodeId]);
            }
        }

        // Add root nodes to tree
        foreach ($rootIds as $rootId) {
            if (isset($nodeById[$rootId])) {
                $tree->addNode($nodeById[$rootId], null);
            }
        }

        return $tree;
    }

    /**
     * Get load tree URL
     *
     * @return string
     */
    public function getLoadTreeUrl(): string
    {
        return $this->getUrl('*/*/tree');
    }

    /**
     * Get move URL
     *
     * @return string
     */
    public function getMoveUrl(): string
    {
        return $this->getUrl('*/*/move');
    }

    /**
     * Get category search URL
     *
     * @return string
     */
    public function getSearchUrl(): string
    {
        return $this->getUrl('*/*/search');
    }

    /**
     * Get edit category URL
     *
     * @param int $categoryId
     * @return string
     */
    public function getEditUrl(int $categoryId): string
    {
        return $this->getUrl('*/*/edit', ['id' => $categoryId]);
    }

    /**
     * Get add category URL
     *
     * @param int|null $parentId
     * @return string
     */
    public function getAddUrl(?int $parentId = null): string
    {
        $params = [];
        if ($parentId) {
            $params['parent'] = $parentId;
        }
        return $this->getUrl('*/*/new', $params);
    }

    /**
     * Get delete category URL
     *
     * @param int $categoryId
     * @return string
     */
    public function getDeleteUrl(int $categoryId): string
    {
        return $this->getUrl('*/*/delete', ['id' => $categoryId]);
    }

    /**
     * Get expanded paths for current mapping being edited
     *
     * @return array
     */
    private function getExpandedPaths(): array
    {
        $currentMappingId = $this->getCurrentMappingId();
        if (!$currentMappingId) {
            return [];
        }

        // Expand only along the current mapping's ancestor path to the root
        return $this->getCategoryPath($currentMappingId);
    }

    /**
     * Get current mapping ID from request
     *
     * @return int|null
     */
    private function getCurrentMappingId(): ?int
    {
        $request = $this->getRequest();
        $mappingId = $request->getParam('id');

        return $mappingId ? (int)$mappingId : null;
    }

    /**
     * Get category path for a mapping (optimized version)
     *
     * @param int $mappingId
     * @return array
     */
    private function getCategoryPath(int $mappingId): array
    {
        try {
            $categoriesLookup = $this->getCategoriesLookup();

            if (!isset($categoriesLookup[$mappingId])) {
                return [];
            }

            // Build path from current mapping to root using in-memory lookup
            $path = [$mappingId];
            $currentId = $categoriesLookup[$mappingId]['parent_id'];

            while ($currentId && isset($categoriesLookup[$currentId])) {
                $path[] = $currentId;
                $currentId = $categoriesLookup[$currentId]['parent_id'];
            }

            return $path;

        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Get or build categories lookup cache
     *
     * @return array
     */
    private function getCategoriesLookup(): array
    {
        if ($this->categoriesLookup === null) {
            // Try to get from cache first
            $cacheKey = 'inpost_categories_lookup';
            $cachedLookup = $this->cache->load($cacheKey);

            if ($cachedLookup !== false) {
                $this->categoriesLookup = $this->jsonDecoder->decode($cachedLookup);
            } else {
                $this->categoriesLookup = [];

                $collection = $this->collectionFactory->create();
                $collection->addFieldToSelect(['entity_id', 'parent_id', 'name'])
                           ->addFieldToFilter('is_active', 1);

                foreach ($collection as $category) {
                    $this->categoriesLookup[$category->getEntityId()] = [
                        'parent_id' => $category->getParentId(),
                        'name' => $category->getName()
                    ];
                }

                // Cache for 1 hour with category mapping tag
                $this->cache->save(
                    $this->jsonEncoder->encode($this->categoriesLookup),
                    $cacheKey,
                    ['inpost_category_mapping'],
                    3600
                );
            }
        }

        return $this->categoriesLookup;
    }

    /**
     * Check if mapping has linked Magento categories
     *
     * @param int $mappingId
     * @return bool
     */
    private function hasLinkedCategories(int $mappingId): bool
    {
        try {
            $linkedCategories = $this->categoryLinkService->getCategoryIdsByMapping($mappingId);
            return !empty($linkedCategories);
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Batch load all linked categories for given category mapping IDs
     *
     * @param array $categoryMappingIds
     * @return array Map of category_mapping_id => [linked_category_ids]
     */
    private function getAllLinkedCategories(array $categoryMappingIds): array
    {
        try {
            return $this->categoryLinkService->getAllLinkedCategoriesByMappings($categoryMappingIds);
        } catch (\Exception) {
            return [];
        }
    }

    /**
     * Get current mapping data for frontend
     *
     * @return array
     */
    public function getCurrentMappingData(): array
    {
        $mappingId = $this->getCurrentMappingId();
        if (!$mappingId) {
            return [];
        }

        try {
            $collection = $this->collectionFactory->create();
            $mapping = $collection->addFieldToFilter('entity_id', $mappingId)->getFirstItem();

            if (!$mapping->getId()) {
                return [];
            }

            return [
                'id' => $mapping->getEntityId(),
                'name' => $mapping->getName(),
                'path' => $this->getCategoryPath($mappingId),
                'linked_categories' => $this->categoryLinkService->getCategoryIdsByMapping($mappingId)
            ];

        } catch (\Exception) {
            return [];
        }
    }
}
