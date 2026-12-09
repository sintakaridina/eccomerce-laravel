<?php

declare(strict_types=1);

namespace App\Modules\Order\Infrastructure;

use App\Modules\Order\Domain\InventoryRepositoryInterface;
use App\Modules\Order\Domain\OrderRepositoryInterface;
use App\Modules\Order\Domain\OrderStatus;
use App\Shared\Domain\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MysqlOrderRepository implements InventoryRepositoryInterface, OrderRepositoryInterface
{
    public function getStockByVariantIds(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        return DB::connection('mysql')
            ->table('inventory')
            ->whereIn('variant_id', $variantIds)
            ->pluck('stock_available', 'variant_id')
            ->map(static fn ($v): int => (int) $v)
            ->all();
    }

    public function upsertStock(string $variantId, string $sku, int $stockAvailable): void
    {
        DB::connection('mysql')->table('inventory')->updateOrInsert(
            ['variant_id' => $variantId],
            ['sku' => $sku, 'stock_available' => $stockAvailable, 'stock_reserved' => 0, 'version' => 1]
        );
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?array
    {
        $row = DB::connection('mysql')->table('orders')->where('idempotency_key', $idempotencyKey)->first();

        return $row !== null ? $this->hydrateOrder($row) : null;
    }

    public function reserveStockAndCreateOrder(array $orderData, array $orderItems, string $cartId): void
    {
        $sortedItems = $orderItems;
        usort($sortedItems, static fn (array $a, array $b): int => strcmp((string) $a['variant_id'], (string) $b['variant_id']));

        DB::connection('mysql')->transaction(function () use ($sortedItems, $orderItems, $orderData, $cartId): void {
            foreach ($sortedItems as $it) {
                $inv = DB::connection('mysql')->selectOne(
                    'SELECT stock_available FROM inventory WHERE variant_id = ? FOR UPDATE',
                    [$it['variant_id']]
                );
                if ($inv === null || (int) $inv->stock_available < (int) $it['quantity']) {
                    throw DomainException::conflict("Insufficient inventory stock for SKU {$it['sku']}.");
                }
                DB::connection('mysql')->update(
                    'UPDATE inventory SET stock_available = stock_available - ?, stock_reserved = stock_reserved + ?, version = version + 1 WHERE variant_id = ?',
                    [$it['quantity'], $it['quantity'], $it['variant_id']]
                );
            }

            DB::connection('mysql')->table('orders')->insert($orderData);

            foreach ($orderItems as $it) {
                DB::connection('mysql')->table('order_items')->insert([
                    'id' => (string) Str::uuid(),
                    'order_id' => $orderData['id'],
                    ...$it,
                    'created_at' => now(),
                ]);
            }

            DB::connection('mysql')->table('carts')->where('id', $cartId)->update(['status' => 'converted']);

            DB::connection('mysql')->table('outbox_events')->insert([
                'id' => (string) Str::uuid(),
                'aggregate_type' => 'order',
                'aggregate_id' => $orderData['id'],
                'event_type' => 'order.created',
                'payload' => json_encode([
                    'order_id' => $orderData['id'],
                    'order_number' => $orderData['order_number'],
                    'total_cents' => $orderData['total_cents'],
                ], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
            ]);
        });
    }

    public function listByUser(string $userId): array
    {
        return DB::connection('mysql')->table('orders')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (object $o): array => $this->hydrateOrder($o))
            ->all();
    }

    public function findByOrderNumber(string $userId, string $orderNumber): ?array
    {
        $row = DB::connection('mysql')->table('orders')
            ->where('user_id', $userId)
            ->where('order_number', $orderNumber)
            ->first();

        return $row !== null ? $this->hydrateOrder($row) : null;
    }

    public function findById(string $orderId): ?array
    {
        $row = DB::connection('mysql')->table('orders')->where('id', $orderId)->first();

        return $row !== null ? $this->hydrateOrder($row) : null;
    }

    public function markPaidAndCommitStock(string $orderId, string $providerPaymentId): void
    {
        DB::connection('mysql')->transaction(function () use ($orderId, $providerPaymentId): void {
            $order = DB::connection('mysql')->selectOne('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if ($order === null || $order->status === OrderStatus::Paid->value) {
                return;
            }
            $current = OrderStatus::from((string) $order->status);
            if (! $current->canTransitionTo(OrderStatus::Paid)) {
                throw DomainException::conflict('Invalid order state transition.');
            }
            $items = DB::connection('mysql')->select('SELECT variant_id, quantity FROM order_items WHERE order_id = ? ORDER BY variant_id ASC', [$orderId]);
            foreach ($items as $it) {
                DB::connection('mysql')->update(
                    'UPDATE inventory SET stock_reserved = GREATEST(0, CAST(stock_reserved AS SIGNED) - ?), version = version + 1 WHERE variant_id = ?',
                    [(int) $it->quantity, $it->variant_id]
                );
            }
            DB::connection('mysql')->table('orders')->where('id', $orderId)->update(['status' => OrderStatus::Paid->value, 'updated_at' => now()]);
            DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->update(['status' => 'succeeded', 'paid_at' => now()]);
        });
    }

    public function cancelAndReleaseStock(string $orderId, string $reason): void
    {
        DB::connection('mysql')->transaction(function () use ($orderId, $reason): void {
            $order = DB::connection('mysql')->selectOne('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if ($order === null || $order->status === OrderStatus::Cancelled->value) {
                return;
            }
            $current = OrderStatus::from((string) $order->status);
            if (! $current->canTransitionTo(OrderStatus::Cancelled)) {
                throw DomainException::conflict('Order cannot be cancelled in current state.');
            }
            $items = DB::connection('mysql')->select('SELECT variant_id, quantity FROM order_items WHERE order_id = ? ORDER BY variant_id ASC', [$orderId]);
            foreach ($items as $it) {
                DB::connection('mysql')->update(
                    'UPDATE inventory SET stock_available = stock_available + ?, stock_reserved = GREATEST(0, CAST(stock_reserved AS SIGNED) - ?), version = version + 1 WHERE variant_id = ?',
                    [(int) $it->quantity, (int) $it->quantity, $it->variant_id]
                );
            }
            DB::connection('mysql')->table('orders')->where('id', $orderId)->update(['status' => OrderStatus::Cancelled->value, 'updated_at' => now()]);
            DB::connection('mysql')->table('outbox_events')->insert([
                'id' => (string) Str::uuid(),
                'aggregate_type' => 'order',
                'aggregate_id' => $orderId,
                'event_type' => 'order.cancelled',
                'payload' => json_encode(['order_id' => $orderId, 'reason' => $reason], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function hydrateOrder(object $o): array
    {
        $items = DB::connection('mysql')->table('order_items')->where('order_id', $o->id)->get()
            ->map(static fn (object $i): array => (array) $i)->all();

        return [
            'id' => (string) $o->id,
            'order_number' => (string) $o->order_number,
            'status' => (string) $o->status,
            'currency' => (string) $o->currency,
            'subtotal_cents' => (int) $o->subtotal_cents,
            'tax_cents' => (int) $o->tax_cents,
            'shipping_cents' => (int) $o->shipping_cents,
            'total_cents' => (int) $o->total_cents,
            'shipping_address_snapshot' => json_decode((string) $o->shipping_address_snapshot, true),
            'items' => $items,
            'created_at' => (string) $o->created_at,
        ];
    }
}
