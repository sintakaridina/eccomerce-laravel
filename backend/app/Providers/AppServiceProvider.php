<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Checkout\Application\CheckoutService;
use App\Modules\Customer\Infrastructure\JwtTokenService;
use App\Modules\Payment\Infrastructure\PaymentGatewayClient;
use App\Modules\Search\Infrastructure\MeilisearchClient;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MeilisearchClient::class, fn () => new MeilisearchClient(
            host: (string) config('app.meilisearch_host'),
            apiKey: (string) config('app.meilisearch_key'),
        ));
        $this->app->singleton(JwtTokenService::class, fn () => new JwtTokenService(
            secret: (string) config('app.jwt_secret'),
            accessTtlSeconds: (int) config('app.access_token_ttl'),
            refreshTtlSeconds: (int) config('app.refresh_token_ttl'),
        ));

        $this->app->singleton(PaymentGatewayClient::class, fn () => new PaymentGatewayClient(
            baseUrl: (string) config('app.payment_mock_base_url'),
        ));

        $this->app->singleton(CheckoutService::class, fn ($app) => new CheckoutService(
            gateway: $app->make(PaymentGatewayClient::class),
            stripeWebhookSecret: (string) config('app.stripe_webhook_secret'),
            adyenHmacSecret: (string) config('app.adyen_hmac_secret'),
            orderExpiryMinutes: (int) config('app.order_expiry_minutes'),
        ));
    }
}
