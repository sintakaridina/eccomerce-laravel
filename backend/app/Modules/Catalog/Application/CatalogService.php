<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use App\Modules\Media\Domain\MediaStorageInterface;
use App\Modules\Order\Domain\InventoryRepositoryInterface;
use App\Modules\Search\Domain\SearchEngineInterface;
use App\Shared\Domain\DomainException;
use App\Shared\Infrastructure\Cache\HighTrafficCache;
use Illuminate\Support\Str;

/**
 * Application Service Layer for Catalog & Search.
 * Strictly depends on Domain interfaces (DIP) — zero direct DB or Storage calls.
 */
final class CatalogService
{
    public function __construct(
        private readonly CatalogRepositoryInterface $catalogRepo,
        private readonly InventoryRepositoryInterface $inventoryRepo,
        private readonly MediaStorageInterface $mediaStorage,
        private readonly HighTrafficCache $cache,
        private readonly ?SearchEngineInterface $searchEngine = null,
    ) {}

    /** @return list<array<string, mixed>> */
    public function listCategories(): array
    {
        $key = sprintf('v%d:cat:tree', $this->cache->catalogVersion());

        return $this->cache->remember($key, 3600, fn (): array => $this->catalogRepo->listCategories()) ?? [];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listOrSearchProducts(array $filters, bool $isSearch): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $sig = HighTrafficCache::hashKey(json_encode([$isSearch, $filters, $page, $perPage], JSON_THROW_ON_ERROR));
        $prefix = $isSearch ? 'search' : 'prod:list';
        $cacheKey = sprintf('v%d:%s:%s', $this->cache->catalogVersion(), $prefix, $sig);

        return $this->cache->remember($cacheKey, $isSearch ? 180 : 300, function () use ($filters, $isSearch): array {
            if ($isSearch && $this->searchEngine !== null && $this->searchEngine->enabled()) {
                $this->searchEngine->ensureSynced(fn (): array => $this->catalogRepo->listAllActiveDocumentsForSearch());
                $searchRes = $this->searchEngine->search($filters);
                if ($searchRes !== null) {
                    return $searchRes;
                }
            }

            return $this->catalogRepo->listOrSearchProducts($filters, $isSearch);
        }) ?? ['data' => [], 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 0]];
    }

    /** @return array<string, mixed> */
    public function getProductBySlug(string $slug): array
    {
        $key = sprintf('v%d:prod:slug:%s', $this->cache->catalogVersion(), $slug);
        $product = $this->cache->remember($key, 900, fn (): ?array => $this->catalogRepo->findProductBySlug($slug));

        if ($product === null) {
            throw DomainException::notFound("Product '{$slug}' not found.");
        }

        // Overlay real-time stock from transactional Inventory repository
        $variantIds = array_values(array_map(static fn (array $v): string => (string) $v['id'], $product['variants'] ?? []));
        if ($variantIds !== []) {
            $stocks = $this->inventoryRepo->getStockByVariantIds($variantIds);
            foreach ($product['variants'] as &$v) {
                $v['stock_available'] = $stocks[(string) $v['id']] ?? 0;
            }
            unset($v);
        }

        return $product;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createProduct(array $input): array
    {
        $productId = (string) Str::uuid();
        $createdVariants = $this->catalogRepo->createProduct($productId, $input);

        foreach ($createdVariants as $v) {
            $this->inventoryRepo->upsertStock($v['variant_id'], $v['sku'], $v['stock_available']);
        }

        $this->cache->bumpCatalogVersion();

        return $this->getProductBySlug((string) $input['slug']);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateProduct(string $id, array $input): array
    {
        if (! $this->catalogRepo->updateProduct($id, $input)) {
            throw DomainException::notFound('Product not found.');
        }

        $this->cache->bumpCatalogVersion();

        return $this->getProductBySlug((string) $input['slug']);
    }

    public function deleteProduct(string $id): void
    {
        if (! $this->catalogRepo->softDeleteProduct($id)) {
            throw DomainException::notFound('Product not found.');
        }

        $this->searchEngine?->deleteDocument($id);
        $this->cache->bumpCatalogVersion();
    }

    /** @return array{s3_key: string, url: string} */
    public function uploadMedia(string $extension, string $contents): array
    {
        return $this->mediaStorage->upload($extension, $contents);
    }
}
