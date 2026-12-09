<?php

declare(strict_types=1);

namespace App\Modules\Checkout\Application;

use App\Modules\Order\Domain\OrderStatus;
use App\Modules\Order\Jobs\ExpireUnpaidOrderJob;
use App\Modules\Payment\Infrastructure\PaymentGatewayClient;
use App\Modules\Payment\Infrastructure\WebhookSignatureVerifier;
use App\Shared\Domain\DomainException;
use App\Shared\Domain\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CheckoutService
{
    public function __construct(
        private readonly PaymentGatewayClient $gateway,
        private readonly string $stripeWebhookSecret,
        private readonly string $adyenHmacSecret,
        private readonly int $orderExpiryMinutes = 15,
    ) {}

    /** @return array<string, mixed> */
    public function checkout(string $userId, string $shippingAddressId, string $provider, string $idempotencyKey): array
    {
        if (strlen($idempotencyKey) < 8) {
            throw DomainException::validation('Idempotency-Key header is required (min 8 chars).');
        }
        if (!in_array($provider, ['stripe', 'adyen'], true)) {
            throw DomainException::validation("Unsupported payment provider '{$provider}'.");
        }

        // Idempotent replay
        $existingOrder = DB::connection('mysql')->table('orders')->where('idempotency_key', $idempotencyKey)->first();
        if ($existingOrder !== null) {
            $existingPay = DB::connection('mysql')->table('payments')->where('order_id', $existingOrder->id)->first();

            return [
                'order' => $this->hydrateOrder($existingOrder),
                'payment' => $existingPay !== null ? (array) $existingPay : null,
            ];
        }

        $address = DB::connection('mysql')->table('user_addresses')
            ->where('id', $shippingAddressId)->where('user_id', $userId)->first();
        if ($address === null) {
            throw DomainException::validation('Shipping address not found.');
        }

        $cart = DB::connection('mysql')->table('carts')->where('user_id', $userId)->where('status', 'active')->first();
        if ($cart === null) {
            throw DomainException::validation('Cart is empty.');
        }
        $cartItems = DB::connection('mysql')->table('cart_items')->where('cart_id', $cart->id)->get()->all();
        if ($cartItems === []) {
            throw DomainException::validation('Cart is empty.');
        }

        $orderItems = [];
        $subtotal = new Money(0, (string) $cart->currency);
        foreach ($cartItems as $ci) {
            $meta = DB::connection('pgsql')->selectOne(
                'SELECT v.id, v.sku, v.name AS variant_name, v.price_cents, p.id AS product_id, p.name AS product_name, p.currency
                 FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?',
                [$ci->variant_id]
            );
            if ($meta === null) {
                throw DomainException::notFound('Product variant no longer available.');
            }
            $unit = new Money((int) $meta->price_cents, (string) $meta->currency);
            $line = $unit->multiply((int) $ci->quantity);
            $subtotal = $subtotal->add($line);
            $orderItems[] = [
                'product_id' => (string) $meta->product_id,
                'variant_id' => (string) $meta->id,
                'sku' => (string) $meta->sku,
                'product_name' => (string) $meta->product_name,
                'variant_name' => (string) $meta->variant_name,
                'quantity' => (int) $ci->quantity,
                'unit_price_cents' => $unit->amountCents,
                'total_price_cents' => $line->amountCents,
            ];
        }

        $tax = $subtotal->percentageBasisPoints(1000);
        $shippingCents = $subtotal->amountCents >= 10000 ? 0 : 500;
        $totalCents = $subtotal->amountCents + $tax->amountCents + $shippingCents;

        $orderId = (string) Str::uuid();
        $orderNumber = 'ORD-'.now()->format('Ymd').'-'.substr($orderId, 0, 8);

        // Deterministic variant_id ASC lock ordering prevents deadlocks under high concurrency
        $sortedItems = $orderItems;
        usort($sortedItems, static fn (array $a, array $b): int => strcmp($a['variant_id'], $b['variant_id']));

        DB::connection('mysql')->transaction(function () use (
            $sortedItems, $orderItems, $orderId, $orderNumber, $userId, $subtotal, $tax, $shippingCents, $totalCents, $address, $idempotencyKey, $cart
        ): void {
            foreach ($sortedItems as $it) {
                $inv = DB::connection('mysql')->selectOne(
                    'SELECT stock_available FROM inventory WHERE variant_id = ? FOR UPDATE',
                    [$it['variant_id']]
                );
                if ($inv === null || (int) $inv->stock_available < $it['quantity']) {
                    throw DomainException::conflict("Insufficient inventory stock for SKU {$it['sku']}.");
                }
                DB::connection('mysql')->update(
                    'UPDATE inventory SET stock_available = stock_available - ?, stock_reserved = stock_reserved + ?, version = version + 1 WHERE variant_id = ?',
                    [$it['quantity'], $it['quantity'], $it['variant_id']]
                );
            }

            DB::connection('mysql')->table('orders')->insert([
                'id' => $orderId,
                'order_number' => $orderNumber,
                'user_id' => $userId,
                'status' => OrderStatus::PendingPayment->value,
                'currency' => $subtotal->currency,
                'subtotal_cents' => $subtotal->amountCents,
                'discount_cents' => 0,
                'tax_cents' => $tax->amountCents,
                'shipping_cents' => $shippingCents,
                'total_cents' => $totalCents,
                'shipping_address_snapshot' => json_encode($address, JSON_THROW_ON_ERROR),
                'idempotency_key' => $idempotencyKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($orderItems as $it) {
                DB::connection('mysql')->table('order_items')->insert([
                    'id' => (string) Str::uuid(),
                    'order_id' => $orderId,
                    ...$it,
                    'created_at' => now(),
                ]);
            }

            DB::connection('mysql')->table('carts')->where('id', $cart->id)->update(['status' => 'converted']);

            DB::connection('mysql')->table('outbox_events')->insert([
                'id' => (string) Str::uuid(),
                'aggregate_type' => 'order',
                'aggregate_id' => $orderId,
                'event_type' => 'order.created',
                'payload' => json_encode(['order_id' => $orderId, 'order_number' => $orderNumber, 'total_cents' => $totalCents], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
            ]);
        });

        try {
            $intent = $this->gateway->createPayment($provider, $orderId, $totalCents, $subtotal->currency, $idempotencyKey);
        } catch (\Throwable $e) {
            $this->cancelOrderAndReleaseStock($orderId, 'payment_initiation_failed');
            throw $e;
        }

        $paymentId = (string) Str::uuid();
        DB::connection('mysql')->table('payments')->insert([
            'id' => $paymentId,
            'order_id' => $orderId,
            'provider' => $provider,
            'provider_payment_id' => $intent['provider_payment_id'],
            'status' => $intent['status'],
            'amount_cents' => $totalCents,
            'currency' => $subtotal->currency,
            'idempotency_key' => $idempotencyKey,
            'raw_response' => json_encode($intent['raw'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ExpireUnpaidOrderJob::dispatch($orderId)->delay(now()->addMinutes($this->orderExpiryMinutes));

        $orderRow = DB::connection('mysql')->table('orders')->where('id', $orderId)->first();

        return [
            'order' => $this->hydrateOrder($orderRow),
            'payment' => [
                'id' => $paymentId,
                'provider' => $provider,
                'provider_payment_id' => $intent['provider_payment_id'],
                'status' => $intent['status'],
                'client_secret' => $intent['client_secret'],
                'sandbox_url' => $intent['sandbox_url'],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listOrders(string $userId): array
    {
        return DB::connection('mysql')->table('orders')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (object $o): array => $this->hydrateOrder($o))
            ->all();
    }

    /** @return array<string, mixed> */
    public function getOrder(string $userId, string $orderNumber): array
    {
        $o = DB::connection('mysql')->table('orders')
            ->where('user_id', $userId)->where('order_number', $orderNumber)->first();
        if ($o === null) {
            throw DomainException::notFound('Order not found.');
        }

        return $this->hydrateOrder($o);
    }

    /** @return array<string, mixed> */
    public function cancelCustomerOrder(string $userId, string $orderNumber): array
    {
        $o = DB::connection('mysql')->table('orders')
            ->where('user_id', $userId)->where('order_number', $orderNumber)->first();
        if ($o === null) {
            throw DomainException::notFound('Order not found.');
        }
        $this->cancelOrderAndReleaseStock((string) $o->id, 'customer_cancelled');

        return $this->getOrder($userId, $orderNumber);
    }

    public function expireIfUnpaid(string $orderId): void
    {
        $o = DB::connection('mysql')->table('orders')->where('id', $orderId)->first();
        if ($o !== null && $o->status === OrderStatus::PendingPayment->value) {
            $this->cancelOrderAndReleaseStock($orderId, 'payment_timeout');
        }
    }

    public function handleStripeWebhook(string $rawBody, string $signatureHeader): void
    {
        if (!WebhookSignatureVerifier::verifyStripe($rawBody, $signatureHeader, $this->stripeWebhookSecret)) {
            throw DomainException::unauthorized('Invalid Stripe webhook signature.');
        }
        $evt = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        $eventId = (string) ($evt['id'] ?? '');
        $eventType = (string) ($evt['type'] ?? '');
        $providerPaymentId = (string) ($evt['data']['object']['id'] ?? '');

        if ($this->isDuplicateWebhook('stripe', $eventId, $eventType, $rawBody)) {
            return;
        }

        $pay = DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->first();
        if ($pay !== null) {
            if ($eventType === 'payment_intent.succeeded') {
                $this->markOrderPaidAndCommitStock((string) $pay->order_id, $providerPaymentId);
            } elseif ($eventType === 'payment_intent.payment_failed') {
                DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->update(['status' => 'failed', 'failure_reason' => 'stripe_payment_failed']);
                $this->cancelOrderAndReleaseStock((string) $pay->order_id, 'stripe_payment_failed');
            } elseif ($eventType === 'charge.refunded') {
                DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->update(['status' => 'refunded']);
            }
        }
        DB::connection('mysql')->table('payment_webhook_events')
            ->where('provider', 'stripe')->where('provider_event_id', $eventId)
            ->update(['status' => 'processed', 'processed_at' => now()]);
    }

    public function handleAdyenWebhook(string $rawBody): void
    {
        $body = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        foreach ($body['notificationItems'] ?? [] as $wrapper) {
            $item = $wrapper['NotificationRequestItem'] ?? [];
            $sig = (string) ($item['additionalData']['hmacSignature'] ?? '');
            $valid = WebhookSignatureVerifier::verifyAdyen(
                (string) ($item['pspReference'] ?? ''),
                (string) ($item['originalReference'] ?? ''),
                (string) ($item['merchantAccountCode'] ?? ''),
                (string) ($item['merchantReference'] ?? ''),
                (int) ($item['amount']['value'] ?? 0),
                (string) ($item['amount']['currency'] ?? ''),
                (string) ($item['eventCode'] ?? ''),
                (string) ($item['success'] ?? ''),
                $sig,
                $this->adyenHmacSecret,
            );
            if (!$valid) {
                throw DomainException::unauthorized('Invalid Adyen HMAC signature.');
            }

            $pspRef = (string) $item['pspReference'];
            $eventCode = (string) $item['eventCode'];
            $eventId = (string) ($item['additionalData']['eventId'] ?? "{$pspRef}:{$eventCode}");
            if ($this->isDuplicateWebhook('adyen', $eventId, $eventCode, $rawBody)) {
                continue;
            }

            $pay = DB::connection('mysql')->table('payments')->where('provider_payment_id', $pspRef)->first();
            if ($pay !== null) {
                if ($eventCode === 'AUTHORISATION' && ($item['success'] ?? '') === 'true') {
                    $this->markOrderPaidAndCommitStock((string) $pay->order_id, $pspRef);
                } elseif ($eventCode === 'AUTHORISATION' && ($item['success'] ?? '') === 'false') {
                    DB::connection('mysql')->table('payments')->where('provider_payment_id', $pspRef)->update(['status' => 'failed', 'failure_reason' => 'adyen_refused']);
                    $this->cancelOrderAndReleaseStock((string) $pay->order_id, 'adyen_refused');
                } elseif ($eventCode === 'REFUND') {
                    DB::connection('mysql')->table('payments')->where('provider_payment_id', $pspRef)->update(['status' => 'refunded']);
                }
            }
            DB::connection('mysql')->table('payment_webhook_events')
                ->where('provider', 'adyen')->where('provider_event_id', $eventId)
                ->update(['status' => 'processed', 'processed_at' => now()]);
        }
    }

    private function isDuplicateWebhook(string $provider, string $eventId, string $eventType, string $rawBody): bool
    {
        try {
            DB::connection('mysql')->table('payment_webhook_events')->insert([
                'id' => (string) Str::uuid(),
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $rawBody,
                'status' => 'received',
                'created_at' => now(),
            ]);

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    private function markOrderPaidAndCommitStock(string $orderId, string $providerPaymentId): void
    {
        DB::connection('mysql')->transaction(function () use ($orderId, $providerPaymentId): void {
            $order = DB::connection('mysql')->selectOne('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if ($order === null || $order->status === OrderStatus::Paid->value) {
                return;
            }
            $current = OrderStatus::from((string) $order->status);
            if (!$current->canTransitionTo(OrderStatus::Paid)) {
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

    private function cancelOrderAndReleaseStock(string $orderId, string $reason): void
    {
        DB::connection('mysql')->transaction(function () use ($orderId, $reason): void {
            $order = DB::connection('mysql')->selectOne('SELECT status FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            if ($order === null || $order->status === OrderStatus::Cancelled->value) {
                return;
            }
            $current = OrderStatus::from((string) $order->status);
            if (!$current->canTransitionTo(OrderStatus::Cancelled)) {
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
