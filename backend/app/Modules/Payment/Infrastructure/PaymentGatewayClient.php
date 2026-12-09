<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

use App\Modules\Payment\Domain\PaymentGatewayInterface;
use App\Shared\Domain\DomainException;
use Illuminate\Support\Facades\Http;

final class PaymentGatewayClient implements PaymentGatewayInterface
{
    private CircuitBreaker $cb;

    public function __construct(
        private readonly string $baseUrl,
        ?CircuitBreaker $cb = null,
    ) {
        $this->cb = $cb ?? new CircuitBreaker(5, 30);
    }

    /**
     * @return array{provider_payment_id: string, status: string, client_secret: ?string, sandbox_url: string, raw: array<string, mixed>}
     */
    public function createPayment(
        string $provider,
        string $orderId,
        int $amountCents,
        string $currency,
        string $idempotencyKey,
    ): array {
        $this->cb->assertAllowed();

        $isStripe = $provider === 'stripe';
        $url = $isStripe
            ? rtrim($this->baseUrl, '/').'/stripe/v1/payment_intents'
            : rtrim($this->baseUrl, '/').'/adyen/v71/payments';

        $payload = $isStripe
            ? ['amount' => $amountCents, 'currency' => strtolower($currency), 'metadata' => ['order_id' => $orderId]]
            : ['amount' => ['value' => $amountCents, 'currency' => strtoupper($currency)], 'reference' => $orderId];

        $lastError = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if ($attempt > 0) {
                usleep(100_000 * (1 << $attempt));
            }
            try {
                $response = Http::timeout(5)
                    ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                    ->post($url, $payload);

                if ($response->serverError()) {
                    $this->cb->recordFailure();
                    $lastError = "Provider returned {$response->status()}";

                    continue;
                }
                if ($response->clientError()) {
                    throw DomainException::conflict("Payment provider rejected request: {$response->body()}");
                }

                $this->cb->recordSuccess();
                /** @var array<string, mixed> $json */
                $json = $response->json();

                if ($isStripe) {
                    return [
                        'provider_payment_id' => (string) $json['id'],
                        'status' => 'requires_action',
                        'client_secret' => isset($json['client_secret']) ? (string) $json['client_secret'] : null,
                        'sandbox_url' => (string) ($json['sandbox_url'] ?? ''),
                        'raw' => $json,
                    ];
                }

                return [
                    'provider_payment_id' => (string) $json['pspReference'],
                    'status' => 'requires_action',
                    'client_secret' => null,
                    'sandbox_url' => (string) ($json['action']['url'] ?? ''),
                    'raw' => $json,
                ];
            } catch (DomainException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $this->cb->recordFailure();
                $lastError = $e->getMessage();
            }
        }

        throw DomainException::serviceUnavailable("Payment provider call failed: {$lastError}");
    }
}
