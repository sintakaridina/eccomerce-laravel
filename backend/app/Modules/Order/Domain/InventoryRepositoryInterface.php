<?php

declare(strict_types=1);

namespace App\Modules\Order\Domain;

interface InventoryRepositoryInterface
{
    /**
     * @param  list<string>  $variantIds
     * @return array<string, int>
     */
    public function getStockByVariantIds(array $variantIds): array;

    public function upsertStock(string $variantId, string $sku, int $stockAvailable): void;
}
