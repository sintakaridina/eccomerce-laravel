<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

interface CatalogRepositoryInterface
{
    /** @return list<array<string, mixed>> */
    public function listCategories(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listOrSearchProducts(array $filters, bool $isSearch): array;

    /** @return array<string, mixed>|null */
    public function findProductBySlug(string $slug): ?array;

    /** @return array{variant_id: string, product_id: string, sku: string, variant_name: string, product_name: string, price_cents: int, currency: string, image_url: ?string}|null */
    public function findVariantWithProduct(string $variantId): ?array;

    /**
     * @param  array<string, mixed>  $input
     * @return list<array{variant_id: string, sku: string, stock_available: int}>
     */
    public function createProduct(string $productId, array $input): array;

    /** @param array<string, mixed> $input */
    public function updateProduct(string $id, array $input): bool;

    public function softDeleteProduct(string $id): bool;

    /** @return list<array<string, mixed>> */
    public function listAllActiveDocumentsForSearch(): array;
}
