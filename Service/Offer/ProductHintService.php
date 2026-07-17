<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Inpost\VonHalsky\Service\Api\OffersService;
use InpostApi\Model\AttributeValue;
use InpostApi\Model\Hints;
use InpostApi\Model\ProductHint;
use Magento\Framework\App\CacheInterface;
use Psr\Log\LoggerInterface;

/**
 * Productization helper (GOKINT-787).
 *
 * Looks up InPost catalog data for a product by EAN via the /hints endpoint and
 * maps it to a normalized array of offer fields. Results are cached per EAN for
 * 24h to limit API traffic; a "no match" is cached too so unknown EANs are not
 * re-queried on every draft creation.
 *
 * Designed for graceful fallback: any error, missing EAN, or no match yields
 * null so callers keep their existing behavior (Offer Defaults / attribute
 * mappings). It never throws.
 */
class ProductHintService
{
    /** Cache lifetime for a single EAN lookup: 24 hours. */
    private const CACHE_TTL = 86400;

    /** Cache tag, flushed together with the rest of the InPost data. */
    private const CACHE_TAG = 'inpost_product_hints';

    private const CACHE_KEY_PREFIX = 'inpost_product_hint_';

    /** Marker stored in cache to remember that an EAN has no catalog match. */
    private const NO_MATCH_MARKER = ['__inpost_no_hint' => true];

    /** Default number of candidates returned by the interactive search. */
    private const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly OffersService $offersService,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Resolve InPost catalog hint for the given EAN.
     *
     * @param string $ean Product EAN
     * @return array|null Normalized hint fields, or null when there is no usable match
     *
     * Returned shape (any value may be null):
     *  [
     *    'name' => ?string, 'description' => ?string, 'brand' => ?string,
     *    'model' => ?string, 'super_model' => ?string,
     *    'manufacturer_product_number' => ?string, 'category_id' => ?string,
     *    'dimension' => ['width'=>?int,'height'=>?int,'length'=>?int,'weight'=>?int],
     *  ]
     */
    public function getHintByEan(string $ean): ?array
    {
        $ean = trim($ean);
        if ($ean === '') {
            return null;
        }

        $cacheKey = self::CACHE_KEY_PREFIX . hash('sha256', $ean);

        $cached = $this->cache->load($cacheKey);
        if ($cached !== false) {
            $decoded = json_decode($cached, true);
            if (!is_array($decoded) || isset($decoded['__inpost_no_hint'])) {
                return null;
            }
            return $decoded;
        }

        try {
            $response = $this->offersService->getHintByEan($ean);

            // Transient/API errors are NOT cached so they can recover on retry.
            if (!($response['success'] ?? false)) {
                $this->logger->warning('[ProductHintService] Hint lookup failed', [
                    'ean' => $ean,
                    'error' => $response['error'] ?? 'unknown'
                ]);
                return null;
            }

            $hint = $this->extractFirstProductHint($response['data'] ?? null);

            if ($hint === null) {
                // No catalog match: remember it for 24h to avoid re-querying.
                $this->cacheValue($cacheKey, self::NO_MATCH_MARKER);
                $this->logger->info('[ProductHintService] No hint match for EAN', ['ean' => $ean]);
                return null;
            }

            $mapped = $this->mapProductHint($hint);
            $this->cacheValue($cacheKey, $mapped);

            return $mapped;
        } catch (\Throwable $e) {
            $this->logger->error('[ProductHintService] Unexpected error during hint lookup', [
                'ean' => $ean,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Pull the first product hint out of the SDK Hints response.
     */
    private function extractFirstProductHint(mixed $data): ?ProductHint
    {
        if (!$data instanceof Hints) {
            return null;
        }

        $hints = $data->getData();
        if (empty($hints)) {
            return null;
        }

        $product = $hints[0]->getProduct();

        return $product instanceof ProductHint ? $product : null;
    }

    /**
     * Search catalog hint candidates (multiple) by EAN with fallback to name.
     *
     * Backs the interactive picker (Etap 2): returns a lightweight list for the
     * modal. Each candidate carries `product_id` (the InPost catalog product UUID)
     * used later to apply the chosen hint. Graceful: returns [] on any failure.
     *
     * @return array<int, array{product_id:?string,name:?string,brand:?string,model:?string,ean:?string,category_id:?string}>
     */
    public function searchHints(?string $ean, ?string $name, int $limit = self::SEARCH_LIMIT): array
    {
        $candidates = [];
        foreach ($this->fetchHintProducts($ean, $name, $limit) as $product) {
            $candidates[] = [
                'product_id' => $product->getProductId(),
                'name' => $product->getName(),
                'brand' => $product->getBrand(),
                'model' => $product->getModel(),
                'ean' => $product->getEan(),
                'category_id' => $product->getCategoryId(),
            ];
        }

        return $candidates;
    }

    /**
     * Find a single hint candidate by its catalog product UUID (used on apply).
     *
     * Re-runs the same EAN/name search and returns the matching ProductHint so the
     * caller works with the full object (incl. attributes), not just the list view.
     */
    public function findHintProduct(?string $ean, ?string $name, string $hintProductId): ?ProductHint
    {
        foreach ($this->fetchHintProducts($ean, $name, self::SEARCH_LIMIT) as $product) {
            if ((string) $product->getProductId() === $hintProductId) {
                return $product;
            }
        }

        return null;
    }

    /**
     * Find the hint candidate whose InPost category matches the given UUID.
     *
     * Used on the first save of a new offer where the merchant mapped a category
     * from a hint (Etap 1, product chooser): we re-resolve the chosen candidate by
     * EAN/name and match it against the offer's locked InPost category, so the right
     * candidate's attributes are applied — without depending on a form-passed id.
     * Falls back to the first candidate when none matches the category exactly.
     */
    public function findHintProductByCategory(?string $ean, ?string $name, string $inpostCategoryId): ?ProductHint
    {
        $inpostCategoryId = trim($inpostCategoryId);
        $first = null;
        foreach ($this->fetchHintProducts($ean, $name, self::SEARCH_LIMIT) as $product) {
            $first ??= $product;
            if ($inpostCategoryId !== '' && (string) $product->getCategoryId() === $inpostCategoryId) {
                return $product;
            }
        }

        return $first;
    }

    /**
     * Normalize a ProductHint's category attributes into a decoupled array.
     *
     * @return array<int, array{id:string, values:array<int,string>}>
     */
    public function extractAttributes(ProductHint $product): array
    {
        $result = [];
        foreach ((array) $product->getAttributes() as $attr) {
            if (!$attr instanceof AttributeValue) {
                continue;
            }
            $id = $attr->getId();
            if ($id === null || $id === '') {
                continue;
            }
            $result[] = [
                'id' => (string) $id,
                'values' => array_values((array) ($attr->getValues() ?? [])),
            ];
        }

        return $result;
    }

    /**
     * Fetch ProductHint objects, trying EAN first then falling back to name.
     *
     * @return ProductHint[]
     */
    private function fetchHintProducts(?string $ean, ?string $name, int $limit): array
    {
        $ean = $ean !== null ? trim($ean) : null;
        $name = $name !== null ? trim($name) : null;

        $products = [];
        try {
            if ($ean !== null && $ean !== '') {
                $products = $this->extractProductHints($this->offersService->searchHints($ean, null, $limit));
            }
            if ($products === [] && $name !== null && $name !== '') {
                $products = $this->extractProductHints($this->offersService->searchHints(null, $name, $limit));
            }
        } catch (\Throwable $e) {
            $this->logger->error('[ProductHintService] Unexpected error during hint search', [
                'ean' => $ean,
                'name' => $name,
                'error' => $e->getMessage(),
            ]);
            return [];
        }

        return $products;
    }

    /**
     * Extract ProductHint objects from a standardized OffersService response.
     *
     * @return ProductHint[]
     */
    private function extractProductHints(array $response): array
    {
        if (!($response['success'] ?? false)) {
            $this->logger->warning('[ProductHintService] Hint search failed', [
                'error' => $response['error'] ?? 'unknown',
            ]);
            return [];
        }

        $data = $response['data'] ?? null;
        if (!$data instanceof Hints) {
            return [];
        }

        $products = [];
        foreach ($data->getData() as $hint) {
            $product = $hint->getProduct();
            if ($product instanceof ProductHint) {
                $products[] = $product;
            }
        }

        return $products;
    }

    /**
     * Map an SDK ProductHint to the normalized array consumed by offer builders.
     */
    public function mapProductHint(ProductHint $product): array
    {
        $description = $product->getDescription();

        $dimension = $product->getDimension();

        return [
            'name' => $product->getName(),
            'description' => $description !== null ? strip_tags($description) : null,
            'brand' => $product->getBrand(),
            'model' => $product->getModel(),
            'super_model' => $product->getSuperModel(),
            'manufacturer_product_number' => $product->getManufacturerProductNumber(),
            'category_id' => $product->getCategoryId(),
            'dimension' => [
                'width' => $dimension?->getWidth(),
                'height' => $dimension?->getHeight(),
                'length' => $dimension?->getLength(),
                'weight' => $dimension?->getWeight(),
            ],
        ];
    }

    /**
     * Store a value (or the no-match marker) in cache with the standard TTL/tag.
     */
    private function cacheValue(string $cacheKey, array $value): void
    {
        $this->cache->save(json_encode($value), $cacheKey, [self::CACHE_TAG], self::CACHE_TTL);
    }
}
