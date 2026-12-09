<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Cart\Domain\CartRepositoryInterface;
use App\Modules\Cart\Infrastructure\MysqlCartRepository;
use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use App\Modules\Catalog\Infrastructure\PostgresCatalogRepository;
use App\Modules\Checkout\Application\CheckoutService;
use App\Modules\Customer\Domain\CustomerRepositoryInterface;
use App\Modules\Customer\Domain\TokenServiceInterface;
use App\Modules\Customer\Infrastructure\JwtTokenService;
use App\Modules\Customer\Infrastructure\MysqlCustomerRepository;
use App\Modules\Media\Domain\MediaStorageInterface;
use App\Modules\Media\Infrastructure\MinioMediaStorage;
use App\Modules\Order\Domain\InventoryRepositoryInterface;
use App\Modules\Order\Domain\OrderRepositoryInterface;
use App\Modules\Order\Infrastructure\MysqlOrderRepository;
use App\Modules\Payment\Domain\PaymentGatewayInterface;
use App\Modules\Payment\Domain\PaymentRepositoryInterface;
use App\Modules\Payment\Infrastructure\MysqlPaymentRepository;
use App\Modules\Payment\Infrastructure\PaymentGatewayClient;
use App\Modules\Search\Domain\SearchEngineInterface;
use App\Modules\Search\Infrastructure\MeilisearchClient;
use Illuminate\Support\ServiceProvider;

/**
 * Central Dependency Inversion (DIP) Composition Root for the Modular Monolith.
 * Binds every Domain interface to its concrete Infrastructure adapter.
 */
final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Repository bindings (Polyglot PostgreSQL + MySQL)
        $this->app->singleton(CatalogRepositoryInterface::class, PostgresCatalogRepository::class);
        $this->app->singleton(CustomerRepositoryInterface::class, MysqlCustomerRepository::class);
        $this->app->singleton(CartRepositoryInterface::class, MysqlCartRepository::class);
        $this->app->singleton(OrderRepositoryInterface::class, MysqlOrderRepository::class);
        $this->app->singleton(InventoryRepositoryInterface::class, MysqlOrderRepository::class);
        $this->app->singleton(PaymentRepositoryInterface::class, MysqlPaymentRepository::class);

        // Infrastructure adapter bindings
        $this->app->singleton(MediaStorageInterface::class, MinioMediaStorage::class);

        $this->app->singleton(SearchEngineInterface::class, fn () => new MeilisearchClient(
            host: (string) config('app.meilisearch_host'),
            apiKey: (string) config('app.meilisearch_key'),
        ));

        $this->app->singleton(TokenServiceInterface::class, fn () => new JwtTokenService(
            secret: (string) config('app.jwt_secret'),
            accessTtlSeconds: (int) config('app.access_token_ttl'),
            refreshTtlSeconds: (int) config('app.refresh_token_ttl'),
        ));

        $this->app->singleton(PaymentGatewayInterface::class, fn () => new PaymentGatewayClient(
            baseUrl: (string) config('app.payment_mock_base_url'),
        ));

        // Application Service with explicit primitive config + interface injection
        $this->app->singleton(CheckoutService::class, fn ($app) => new CheckoutService(
            carts: $app->make(CartRepositoryInterface::class),
            catalog: $app->make(CatalogRepositoryInterface::class),
            customers: $app->make(CustomerRepositoryInterface::class),
            orders: $app->make(OrderRepositoryInterface::class),
            payments: $app->make(PaymentRepositoryInterface::class),
            gateway: $app->make(PaymentGatewayInterface::class),
            stripeWebhookSecret: (string) config('app.stripe_webhook_secret'),
            adyenHmacSecret: (string) config('app.adyen_hmac_secret'),
            orderExpiryMinutes: (int) config('app.order_expiry_minutes'),
        ));
    }
}
