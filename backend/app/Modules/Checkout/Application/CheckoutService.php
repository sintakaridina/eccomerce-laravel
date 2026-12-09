<?php

declare(strict_types=1);

namespace App\Modules\Checkout\Application;

use App\Modules\Cart\Domain\CartRepositoryInterface;
use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use App\Modules\Customer\Domain\CustomerRepositoryInterface;
use App\Modules\Order\Domain\OrderRepositoryInterface;
use App\Modules\Order\Domain\OrderStatus;
use App\Modules\Order\Jobs\ExpireUnpaidOrderJob;
use App\Modules\Payment\Domain\PaymentGatewayInterface;
use App\Modules\Payment\Domain\PaymentRepositoryInterface;
use App\Modules\Payment\Infrastructure\WebhookSignatureVerifier;
use App\Shared\Domain\DomainException;
use App\Shared\Domain\Money;
use Illuminate\Support\Str;

/**
 * Application Service Layer for Checkout, Orders & Payment Webhooks (pure DIP).
 * Zero direct DB calls — 100% unit-testable with mocked repository interfaces.
 */
final class CheckoutService
{
    public function __construct(
        private readonly CartRepositoryInterface $carts,
        private readonly CatalogRepositoryInterface $catalog,
        private readonly CustomerRepositoryInterface $customers,
        private readonly OrderRepositoryInterface $orders,
        private readonly PaymentRepositoryInterface $payments,
        private readonly PaymentGatewayInterface $gateway,
        private readonly string $stripeWebhookSecret,
        private readonly string $adyenHmacSecret,
        private readonly int $orderExpiryMinutes = 15,
        private readonly bool $dispatchExpiryJob = true,
    ) {}

    /** @return array<string, mixed> */
    public function checkout(string $userId, string $shippingAddressId, string $provider, string $idempotencyKey): array
    {
        if (strlen($idempotencyKey) < 8) {
            throw DomainException::validation('Idempotency-Key header is required (min 8 chars).');
        }
        if (! in_array($provider, ['stripe', 'adyen'], true)) {
            throw DomainException::validation("Unsupported payment provider '{$provider}'.");
        }

        // Idempotent replay
        $existingOrder = $this->orders->findByIdempotencyKey($idempotencyKey);
        if ($existingOrder !== null) {
            return [
                'order' => $existingOrder,
                'payment' => $this->payments->findByOrderId((string) $existingOrder['id']),
            ];
        }

        $address = $this->customers->findAddress($userId, $shippingAddressId);
        if ($address === null) {
            throw DomainException::validation('Shipping address not found.');
        }

        $cart = $this->carts->findActiveByUserId($userId);
        if ($cart === null) {
            throw DomainException::validation('Cart is empty.');
        }
        $cartItems = $this->carts->getItems($cart['id']);
        if ($cartItems === []) {
            throw DomainException::validation('Cart is empty.');
        }

        $orderItems = [];
        $subtotal = null;
        foreach ($cartItems as $ci) {
            $meta = $this->catalog->findVariantWithProduct($ci['variant_id']);
            if ($meta === null) {
                throw DomainException::notFound('Product variant no longer available.');
            }
            $unit = new Money($meta['price_cents'], $meta['currency']);
            $line = $unit->multiply($ci['quantity']);
            $subtotal = $subtotal === null ? $line : $subtotal->add($line);
            $orderItems[] = [
                'product_id' => $meta['product_id'],
                'variant_id' => $meta['variant_id'],
                'sku' => $meta['sku'],
                'product_name' => $meta['product_name'],
                'variant_name' => $meta['variant_name'],
                'quantity' => $ci['quantity'],
                'unit_price_cents' => $unit->amountCents,
                'total_price_cents' => $line->amountCents,
            ];
        }

        $tax = $subtotal->percentageBasisPoints(1000);
        $shippingCents = $subtotal->amountCents >= 10000 ? 0 : 500;
        $totalCents = $subtotal->amountCents + $tax->amountCents + $shippingCents;

        $orderId = (string) Str::uuid();
        $orderNumber = 'ORD-'.date('Ymd').'-'.substr($orderId, 0, 8);

        $this->orders->reserveStockAndCreateOrder([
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
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], $orderItems, $cart['id']);

        try {
            $intent = $this->gateway->createPayment($provider, $orderId, $totalCents, $subtotal->currency, $idempotencyKey);
        } catch (\Throwable $e) {
            $this->orders->cancelAndReleaseStock($orderId, 'payment_initiation_failed');
            throw $e;
        }

        $paymentId = (string) Str::uuid();
        $this->payments->create([
            'id' => $paymentId,
            'order_id' => $orderId,
            'provider' => $provider,
            'provider_payment_id' => $intent['provider_payment_id'],
            'status' => $intent['status'],
            'amount_cents' => $totalCents,
            'currency' => $subtotal->currency,
            'idempotency_key' => $idempotencyKey,
            'raw_response' => json_encode($intent['raw'], JSON_THROW_ON_ERROR),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if ($this->dispatchExpiryJob) {
            ExpireUnpaidOrderJob::dispatch($orderId)->delay(now()->addMinutes($this->orderExpiryMinutes));
        }

        $order = $this->orders->findById($orderId) ?? [
            'id' => $orderId,
            'order_number' => $orderNumber,
            'status' => OrderStatus::PendingPayment->value,
            'currency' => $subtotal->currency,
            'subtotal_cents' => $subtotal->amountCents,
            'tax_cents' => $tax->amountCents,
            'shipping_cents' => $shippingCents,
            'total_cents' => $totalCents,
            'items' => $orderItems,
        ];

        return [
            'order' => $order,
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
        return $this->orders->listByUser($userId);
    }

    /** @return array<string, mixed> */
    public function getOrder(string $userId, string $orderNumber): array
    {
        $order = $this->orders->findByOrderNumber($userId, $orderNumber);
        if ($order === null) {
            throw DomainException::notFound('Order not found.');
        }

        return $order;
    }

    /** @return array<string, mixed> */
    public function cancelCustomerOrder(string $userId, string $orderNumber): array
    {
        $order = $this->getOrder($userId, $orderNumber);
        $this->orders->cancelAndReleaseStock((string) $order['id'], 'customer_cancelled');

        return $this->getOrder($userId, $orderNumber);
    }

    public function expireIfUnpaid(string $orderId): void
    {
        $order = $this->orders->findById($orderId);
        if ($order !== null && ($order['status'] ?? '') === OrderStatus::PendingPayment->value) {
            $this->orders->cancelAndReleaseStock($orderId, 'payment_timeout');
        }
    }

    public function handleStripeWebhook(string $rawBody, string $signatureHeader): void
    {
        if (! WebhookSignatureVerifier::verifyStripe($rawBody, $signatureHeader, $this->stripeWebhookSecret)) {
            throw DomainException::unauthorized('Invalid Stripe webhook signature.');
        }
        $evt = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        $eventId = (string) ($evt['id'] ?? '');
        $eventType = (string) ($evt['type'] ?? '');
        $providerPaymentId = (string) ($evt['data']['object']['id'] ?? '');

        if ($this->payments->recordWebhookEvent('stripe', $eventId, $eventType, $rawBody)) {
            return;
        }

        $pay = $this->payments->findByProviderPaymentId($providerPaymentId);
        if ($pay !== null) {
            if ($eventType === 'payment_intent.succeeded') {
                $this->orders->markPaidAndCommitStock((string) $pay['order_id'], $providerPaymentId);
            } elseif ($eventType === 'payment_intent.payment_failed') {
                $this->payments->updateStatus($providerPaymentId, 'failed', 'stripe_payment_failed');
                $this->orders->cancelAndReleaseStock((string) $pay['order_id'], 'stripe_payment_failed');
            } elseif ($eventType === 'charge.refunded') {
                $this->payments->updateStatus($providerPaymentId, 'refunded');
            }
        }

        $this->payments->markWebhookProcessed('stripe', $eventId);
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
            if (! $valid) {
                throw DomainException::unauthorized('Invalid Adyen HMAC signature.');
            }

            $pspRef = (string) $item['pspReference'];
            $eventCode = (string) $item['eventCode'];
            $eventId = (string) ($item['additionalData']['eventId'] ?? "{$pspRef}:{$eventCode}");
            if ($this->payments->recordWebhookEvent('adyen', $eventId, $eventCode, $rawBody)) {
                continue;
            }

            $pay = $this->payments->findByProviderPaymentId($pspRef);
            if ($pay !== null) {
                if ($eventCode === 'AUTHORISATION' && ($item['success'] ?? '') === 'true') {
                    $this->orders->markPaidAndCommitStock((string) $pay['order_id'], $pspRef);
                } elseif ($eventCode === 'AUTHORISATION' && ($item['success'] ?? '') === 'false') {
                    $this->payments->updateStatus($pspRef, 'failed', 'adyen_refused');
                    $this->orders->cancelAndReleaseStock((string) $pay['order_id'], 'adyen_refused');
                } elseif ($eventCode === 'REFUND') {
                    $this->payments->updateStatus($pspRef, 'refunded');
                }
            }
            $this->payments->markWebhookProcessed('adyen', $eventId);
        }
    }
}
