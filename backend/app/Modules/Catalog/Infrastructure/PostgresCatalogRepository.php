<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure;

use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PostgresCatalogRepository implements CatalogRepositoryInterface
{
    public function listCategories(): array
    {
        $rows = DB::connection('pgsql')->select(
            'SELECT id, parent_id, name, slug, description, image_key AS image_url, sort_order
             FROM categories WHERE is_active = TRUE ORDER BY sort_order ASC, name ASC'
        );

        return array_map(static fn (object $r): array => (array) $r, $rows);
    }

    public function listOrSearchProducts(array $filters, bool $isSearch): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $queryStr = trim((string) ($filters['q'] ?? ''));
        $category = trim((string) ($filters['category'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'newest');
        $minPrice = isset($filters['min_price']) && $filters['min_price'] !== '' ? (int) $filters['min_price'] : null;
        $maxPrice = isset($filters['max_price']) && $filters['max_price'] !== '' ? (int) $filters['max_price'] : null;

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
    }

    public function findProductBySlug(string $slug): ?array
    {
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
    }

    public function findVariantWithProduct(string $variantId): ?array
    {
        $meta = DB::connection('pgsql')->selectOne(
            'SELECT v.id AS variant_id, v.product_id, v.sku, v.name AS variant_name, v.price_cents,
                    p.name AS product_name, p.currency,
                    (SELECT url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image_url
             FROM product_variants v
             JOIN products p ON p.id = v.product_id
             WHERE v.id = ? AND p.deleted_at IS NULL',
            [$variantId]
        );
        if ($meta === null) {
            return null;
        }

        return [
            'variant_id' => (string) $meta->variant_id,
            'product_id' => (string) $meta->product_id,
            'sku' => (string) $meta->sku,
            'variant_name' => (string) $meta->variant_name,
            'product_name' => (string) $meta->product_name,
            'price_cents' => (int) $meta->price_cents,
            'currency' => (string) $meta->currency,
            'image_url' => $meta->image_url !== null ? (string) $meta->image_url : null,
        ];
    }

    public function createProduct(string $productId, array $input): array
    {
        $createdVariants = [];
        DB::connection('pgsql')->transaction(function () use ($productId, $input, &$createdVariants): void {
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
                $createdVariants[] = [
                    'variant_id' => $variantId,
                    'sku' => (string) $v['sku'],
                    'stock_available' => (int) ($v['stock_available'] ?? 0),
                ];
            }
        });

        return $createdVariants;
    }

    public function updateProduct(string $id, array $input): bool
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

        return $affected > 0;
    }

    public function softDeleteProduct(string $id): bool
    {
        $affected = DB::connection('pgsql')->table('products')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'status' => 'archived']);

        return $affected > 0;
    }

    public function listAllActiveDocumentsForSearch(): array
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
