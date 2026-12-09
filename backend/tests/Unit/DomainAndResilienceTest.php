<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Order\Domain\OrderStatus;
use App\Modules\Payment\Infrastructure\CircuitBreaker;
use App\Modules\Payment\Infrastructure\WebhookSignatureVerifier;
use App\Modules\Search\Infrastructure\MeilisearchClient;
use App\Shared\Domain\DomainException;
use App\Shared\Domain\Money;
use App\Shared\Http\Middleware\RequestContextMiddleware;
use App\Shared\Infrastructure\Cache\HighTrafficCache;
use PHPUnit\Framework\TestCase;

final class DomainAndResilienceTest extends TestCase
{
    public function test_money_arithmetic_and_validation(): void
    {
        $a = new Money(1999, 'usd');
        $b = new Money(501, 'USD');
        $sum = $a->add($b);

        $this->assertSame(2500, $sum->amountCents);
        $this->assertSame('USD', $sum->currency);
        $this->assertSame(250, $sum->percentageBasisPoints(1000)->amountCents);

        $this->expectException(DomainException::class);
        $a->add(new Money(100, 'EUR'));
    }

    public function test_order_status_state_machine(): void
    {
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Paid));
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Cancelled));
        $this->assertFalse(OrderStatus::Cancelled->canTransitionTo(OrderStatus::Paid));
        $this->assertFalse(OrderStatus::Delivered->canTransitionTo(OrderStatus::Cancelled));
    }

    public function test_circuit_breaker_opens_after_threshold(): void
    {
        $cb = new CircuitBreaker(threshold: 2, resetSeconds: 10);
        $cb->assertAllowed();
        $cb->recordFailure();
        $cb->assertAllowed();
        $cb->recordFailure();

        $this->expectException(DomainException::class);
        $cb->assertAllowed();
    }

    public function test_stripe_and_adyen_webhook_signature_verification(): void
    {
        $secret = 'whsec_laravel_unit';
        $payload = '{"id":"evt_1","type":"payment_intent.succeeded"}';
        $sig = hash_hmac('sha256', '1700000000.'.$payload, $secret);
        $header = "t=1700000000,v1={$sig}";

        $this->assertTrue(WebhookSignatureVerifier::verifyStripe($payload, $header, $secret));
        $this->assertFalse(WebhookSignatureVerifier::verifyStripe($payload, $header, 'wrong'));

        $signingStr = 'psp123::Merchant:ord123:4990:USD:AUTHORISATION:true';
        $adyenSig = base64_encode(hash_hmac('sha256', $signingStr, $secret, true));
        $this->assertTrue(WebhookSignatureVerifier::verifyAdyen('psp123', '', 'Merchant', 'ord123', 4990, 'USD', 'AUTHORISATION', 'true', $adyenSig, $secret));
        $this->assertFalse(WebhookSignatureVerifier::verifyAdyen('psp123', '', 'Merchant', 'ord123', 4990, 'USD', 'AUTHORISATION', 'true', 'invalid', $secret));
    }

    public function test_log_redaction_and_jitter_ttl(): void
    {
        $redacted = RequestContextMiddleware::redact(['email' => 'a@b.com', 'password' => 'secret123', 'nested' => ['token' => 'abc']]);
        $this->assertSame('a@b.com', $redacted['email']);
        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['nested']['token']);

        $ttl = HighTrafficCache::jitterTtl(100);
        $this->assertGreaterThanOrEqual(85, $ttl);
        $this->assertLessThanOrEqual(115, $ttl);
    }

    public function test_meilisearch_payload_builder(): void
    {
        $payload = MeilisearchClient::buildPayload([
            'q' => 'hoodie',
            'category' => 'tops',
            'min_price' => 2000,
            'max_price' => 10000,
            'sort' => 'price_asc',
            'page' => 2,
            'per_page' => 12,
        ]);

        $this->assertSame('hoodie', $payload['q']);
        $this->assertSame('category_slug = "tops" AND base_price_cents >= 2000 AND base_price_cents <= 10000', $payload['filter']);
        $this->assertSame(['base_price_cents:asc'], $payload['sort']);
    }
}
