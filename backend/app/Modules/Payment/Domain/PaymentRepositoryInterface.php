<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

interface PaymentRepositoryInterface
{
    /** @param array<string, mixed> $data */
    public function create(array $data): void;

    /** @return array<string, mixed>|null */
    public function findByOrderId(string $orderId): ?array;

    /** @return array<string, mixed>|null */
    public function findByProviderPaymentId(string $providerPaymentId): ?array;

    /** Returns true if webhook event was already recorded (duplicate). */
    public function recordWebhookEvent(string $provider, string $eventId, string $eventType, string $rawPayload): bool;

    public function markWebhookProcessed(string $provider, string $eventId): void;

    public function updateStatus(string $providerPaymentId, string $status, ?string $failureReason = null): void;
}
