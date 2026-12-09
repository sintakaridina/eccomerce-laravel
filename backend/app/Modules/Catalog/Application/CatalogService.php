<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Search\Infrastructure\MeilisearchClient;
use App\Shared\Domain\DomainException;
use App\Shared\Infrastructure\Cache\HighTrafficCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CatalogService
{
    public function __construct(
        private readonly HighTrafficCache $cache,
        private readonly ?MeilisearchClient $meili = null,
    ) {}

    /** @return list<array<string, mixed>> */
    public function listCategories(): array
    {
        $key = sprintf('v%d:cat:tree', $this->cache->catalogVersion());

        return $this->cache->remember($key, 3600, function (): array {
            $rows = DB::connection('pgsql')->select(
                'SELECT id, parent_id, name, slug, description, image_key AS image_url, sort_order
                 FROM categories WHERE is_active = TRUE ORDER BY sort_order ASC, name ASC'
            );

            return array_map(static fn (object $r): array => (array) $r, $rows);
        }) ?? [];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listOrSearchProducts(array $filters, bool $isSearch): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $queryStr = trim((string) ($filters['q'] ?? ''));
        $category = trim((string) ($filters['category'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'newest');
        $minPrice = isset($filters['min_price']) && $filters['min_price'] !== '' ? (int) $filters['min_price'] : null;
        $maxPrice = isset($filters['max_price']) && $filters['max_price'] !== '' ? (int) $filters['max_price'] : null;

        $sig = HighTrafficCache::hashKey(json_encode([$isSearch, $queryStr, $category, $sort, $minPrice, $maxPrice, $page, $perPage], JSON_THROW_ON_ERROR));
        $prefix = $isSearch ? 'search' : 'prod:list';
        $cacheKey = sprintf('v%d:%s:%s', $this->cache->catalogVersion(), $prefix, $sig);

        return $this->cache->remember($cacheKey, $isSearch ? 180 : 300, function () use ($filters, $isSearch, $queryStr, $category, $sort, $minPrice, $maxPrice, $page, $perPage): array {
            if ($isSearch && $this->meili !== null && $this->meili->enabled()) {
                $this->meili->ensureSynced(fn (): array => $this->loadMeiliDocuments());
                $meiliRes = $this->meili->search($filters);
                if ($meiliRes !== null) {
                    return $meiliRes;
                }
            }

            $where = ['p.deleted_at IS NULL', "p.status = 'active'"];
            $bindings = [];

            if ($category !== '') {
                $where[] = 'c.slug = ?';
                $bindings[] = $category;
            }
            if ($minPrice !== null) {
                $where[] = 'p.base_price_cents >= ?';
                $bindings[] = $minPrice;
            }
            if ($maxPrice !== null) {
                $where[] = 'p.base_price_cents <= ?';
                $bindings[] = $maxPrice;
            }

            $orderBy = 'p.created_at DESC';
            $orderBindings = [];
            if ($isSearch && $queryStr !== '') {
                $where[] = "(p.search_vector @@ plainto_tsquery('english', ?) OR similarity(p.name, ?) > 0.15 OR p.name ILIKE ?)";
                $bindings[] = $queryStr;
                $bindings[] = $queryStr;
                $bindings[] = '%'.$queryStr.'%';
                $orderBy = "ts_rank(p.search_vector, plainto_tsquery('english', ?)) DESC, similarity(p.name, ?) DESC";
                $orderBindings = [$queryStr, $queryStr];
            }

            $orderBy = match ($sort) {
                'price_asc' => 'p.base_price_cents ASC',
                'price_desc' => 'p.base_price_cents DESC',
                'rating' => 'p.rating_avg DESC, p.rating_count DESC',
                'newest' => 'p.created_at DESC',
                default => $orderBy,
            };
            if ($sort !== 'relevance' && $sort !== '') {
                $orderBindings = [];
            }

            $whereSql = implode(' AND ', $where);
            $countRow = DB::connection('pgsql')->selectOne(
                "SELECT COUNT(*) AS cnt FROM products p JOIN categories c ON c.id = p.category_id WHERE {$whereSql}",
                $bindings
            );
            $total = (int) ($countRow->cnt ?? 0);

            $offset = ($page - 1) * $perPage;
            $rows = DB::connection('pgsql')->select(
                "SELECT p.id, p.category_id, p.name, p.slug, p.brand, p.base_price_cents, p.currency,
                        p.rating_avg, p.rating_count,
                        (SELECT url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
                 FROM products p
                 JOIN categories c ON c.id = p.category_id
                 WHERE {$whereSql}
                 ORDER BY {$orderBy}
                 LIMIT ? OFFSET ?",
                [...$bindings, ...$orderBindings, $perPage, $offset]
            );

            return [
                'data' => array_map(static fn (object $r): array => (array) $r, $rows),
                'meta' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $perPage),
                ],
            ];
        }) ?? ['data' => [], 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 0]];
    }

    /** @return array<string, mixed> */
    public function getProductBySlug(string $slug): array
    {
        $key = sprintf('v%d:prod:slug:%s', $this->cache->catalogVersion(), $slug);
        $product = $this->cache->remember($key, 900, function () use ($slug): ?array {
            $row = DB::connection('pgsql')->selectOne(
                'SELECT id, category_id, name, slug, description, brand, base_price_cents, currency, status, attributes, rating_avg, rating_count, created_at
                 FROM products WHERE slug = ? AND deleted_at IS NULL',
                [$slug]
            );
            if ($row === null) {
                return null;
            }
            $data = (array) $row;
            $data['attributes'] = json_decode((string) ($data['attributes'] ?? '{}'), true);

            $variants = DB::connection('pgsql')->select(
                'SELECT id, product_id, sku, name, options, price_cents, compare_at_price_cents, weight_grams, is_active
                 FROM product_variants WHERE product_id = ? AND is_active = TRUE ORDER BY price_cents ASC',
                [$data['id']]
            );
            $data['variants'] = array_map(static function (object $v): array {
                $arr = (array) $v;
                $arr['options'] = json_decode((string) ($arr['options'] ?? '{}'), true);

                return $arr;
            }, $variants);

            $images = DB::connection('pgsql')->select(
                'SELECT id, s3_key, url, alt_text, sort_order, is_primary
                 FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC',
                [$data['id']]
            );
            $data['images'] = array_map(static fn (object $i): array => (array) $i, $images);
            $data['primary_image'] = $data['images'][0]['url'] ?? null;

            return $data;
        });

        if ($product === null) {
            throw DomainException::notFound("Product '{$slug}' not found.");
        }

        // Overlay real-time MySQL inventory stock
        $variantIds = array_column($product['variants'] ?? [], 'id');
        if ($variantIds !== []) {
            $stocks = DB::connection('mysql')
                ->table('inventory')
                ->whereIn('variant_id', $variantIds)
                ->pluck('stock_available', 'variant_id')
                ->all();
            foreach ($product['variants'] as &$v) {
                $v['stock_available'] = (int) ($stocks[$v['id']] ?? 0);
            }
            unset($v);
        }

        return $product;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createProduct(array $input): array
    {
        $productId = (string) Str::uuid();
        DB::connection('pgsql')->transaction(function () use ($productId, $input): void {
            DB::connection('pgsql')->table('products')->insert([
                'id' => $productId,
                'category_id' => $input['category_id'],
                'name' => $input['name'],
                'slug' => $input['slug'],
                'description' => $input['description'] ?? '',
                'brand' => $input['brand'] ?? '',
                'base_price_cents' => (int) $input['base_price_cents'],
                'currency' => strtoupper((string) ($input['currency'] ?? 'USD')),
                'status' => 'active',
                'attributes' => json_encode($input['attributes'] ?? [], JSON_THROW_ON_ERROR),
            ]);

            foreach ($input['variants'] ?? [] as $v) {
                $variantId = (string) Str::uuid();
                DB::connection('pgsql')->table('product_variants')->insert([
                    'id' => $variantId,
                    'product_id' => $productId,
                    'sku' => $v['sku'],
                    'name' => $v['name'],
                    'options' => json_encode($v['options'] ?? [], JSON_THROW_ON_ERROR),
                    'price_cents' => (int) $v['price_cents'],
                    'weight_grams' => (int) ($v['weight_grams'] ?? 0),
                    'is_active' => true,
                ]);
                DB::connection('mysql')->table('inventory')->updateOrInsert(
                    ['variant_id' => $variantId],
                    ['sku' => $v['sku'], 'stock_available' => (int) ($v['stock_available'] ?? 0), 'stock_reserved' => 0, 'version' => 1]
                );
            }
        });

        $this->cache->bumpCatalogVersion();

        return $this->getProductBySlug((string) $input['slug']);
    }

    /** @param array<string, mixed> $input */
    public function updateProduct(string $id, array $input): array
    {
        $affected = DB::connection('pgsql')->table('products')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->update([
                'category_id' => $input['category_id'],
                'name' => $input['name'],
                'slug' => $input['slug'],
                'description' => $input['description'] ?? '',
                'brand' => $input['brand'] ?? '',
                'base_price_cents' => (int) $input['base_price_cents'],
                'currency' => strtoupper((string) ($input['currency'] ?? 'USD')),
                'attributes' => json_encode($input['attributes'] ?? [], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            throw DomainException::notFound('Product not found.');
        }

        $this->cache->bumpCatalogVersion();

        return $this->getProductBySlug((string) $input['slug']);
    }

    public function deleteProduct(string $id): void
    {
        $affected = DB::connection('pgsql')->table('products')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'status' => 'archived']);

        if ($affected === 0) {
            throw DomainException::notFound('Product not found.');
        }
        $this->cache->bumpCatalogVersion();
    }

    /** @return array{s3_key: string, url: string} */
    public function uploadMedia(string $extension, string $contents): array
    {
        $key = 'products/'.Str::uuid().($extension !== '' ? '.'.ltrim($extension, '.') : '');
        Storage::disk('s3')->put($key, $contents);
        $publicBase = rtrim((string) config('filesystems.disks.s3.url'), '/');
        $bucket = (string) config('filesystems.disks.s3.bucket');

        return [
            's3_key' => $key,
            'url' => "{$publicBase}/{$bucket}/{$key}",
        ];
    }

    /** @return list<array<string, mixed>> */
    private function loadMeiliDocuments(): array
    {
        $rows = DB::connection('pgsql')->select(
            "SELECT p.id, p.category_id, c.slug AS category_slug, p.name, p.slug, p.description, p.brand,
                    p.base_price_cents, p.currency, p.rating_avg, p.rating_count,
                    EXTRACT(EPOCH FROM p.created_at)::bigint AS created_at_unix,
                    (SELECT url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS primary_image
             FROM products p
             JOIN categories c ON c.id = p.category_id
             WHERE p.deleted_at IS NULL AND p.status = 'active'"
        );

        return array_map(static fn (object $r): array => (array) $r, $rows);
    }
}
