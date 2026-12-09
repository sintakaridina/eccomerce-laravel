<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

interface PaymentGatewayInterface
{
    /**
     * @return array{provider_payment_id: string, status: string, client_secret: ?string, sandbox_url: string, raw: array<string, mixed>}
     */
    public function createPayment(
        string $provider,
        string $orderId,
        int $amountCents,
        string $currency,
        string $idempotencyKey,
    ): array;
}
