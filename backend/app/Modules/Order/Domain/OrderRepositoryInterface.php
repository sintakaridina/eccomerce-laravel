<?php

declare(strict_types=1);

namespace App\Modules\Order\Domain;

interface OrderRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function findByIdempotencyKey(string $idempotencyKey): ?array;

    /**
     * Atomically locks inventory rows (variant_id ASC), reserves stock, creates order + items,
     * marks cart converted, and inserts an outbox event.
     *
     * @param  array<string, mixed>  $orderData
     * @param  list<array<string, mixed>>  $orderItems
     */
    public function reserveStockAndCreateOrder(array $orderData, array $orderItems, string $cartId): void;

    /** @return list<array<string, mixed>> */
    public function listByUser(string $userId): array;

    /** @return array<string, mixed>|null */
    public function findByOrderNumber(string $userId, string $orderNumber): ?array;

    /** @return array<string, mixed>|null */
    public function findById(string $orderId): ?array;

    public function markPaidAndCommitStock(string $orderId, string $providerPaymentId): void;

    public function cancelAndReleaseStock(string $orderId, string $reason): void;
}
