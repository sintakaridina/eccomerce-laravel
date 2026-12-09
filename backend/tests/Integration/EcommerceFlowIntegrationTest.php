<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Cart\Application\CartService;
use App\Modules\Catalog\Application\CatalogService;
use App\Modules\Checkout\Application\CheckoutService;
use App\Modules\Customer\Application\CustomerService;
use App\Shared\Domain\DomainException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EcommerceFlowIntegrationTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_full_checkout_and_webhook_idempotency_flow(): void
    {
        if (env('RUN_INTEGRATION_TESTS') !== '1') {
            $this->markTestSkipped('Set RUN_INTEGRATION_TESTS=1 against Docker stack to run integration tests.');
        }

        // Apply idempotent dual-DB SQL migrations
        DB::connection('pgsql')->unprepared((string) file_get_contents(__DIR__.'/../../database/migrations/pgsql/000001_init_catalog.sql'));
        DB::connection('mysql')->unprepared((string) file_get_contents(__DIR__.'/../../database/migrations/mysql/000001_init_tx.sql'));

        /** @var CatalogService $catalog */
        $catalog = $this->app->make(CatalogService::class);
        /** @var CustomerService $customers */
        $customers = $this->app->make(CustomerService::class);
        /** @var CartService $carts */
        $carts = $this->app->make(CartService::class);
        /** @var CheckoutService $checkout */
        $checkout = $this->app->make(CheckoutService::class);

        // 1. PostgreSQL Full-Text Search
        $search = $catalog->listOrSearchProducts(['q' => 'Headphones'], true);
        $this->assertNotEmpty($search['data']);

        // 2. Register customer, add address, add item to cart
        $auth = $customers->register('int-'.Str::uuid().'@example.com', 'Password123!', 'Integration Buyer', null, 'phpunit', '127.0.0.1');
        $userId = (string) $auth['user']['id'];
        $addr = $customers->createAddress($userId, [
            'label' => 'Home', 'recipient_name' => 'Buyer', 'line1' => '123 St',
            'city' => 'NYC', 'postal_code' => '10001', 'country_code' => 'US',
        ]);

        $variantId = '33333333-3333-3333-3333-333333333301';
        DB::connection('mysql')->table('inventory')->where('variant_id', $variantId)->update(['stock_available' => 2, 'stock_reserved' => 0]);
        $carts->addItem($userId, null, $variantId, 2);

        // 3. Idempotent Checkout
        $idem = 'laravel-idem-'.Str::uuid();
        $res1 = $checkout->checkout($userId, (string) $addr['id'], 'stripe', $idem);
        $res2 = $checkout->checkout($userId, (string) $addr['id'], 'stripe', $idem);
        $this->assertSame($res1['order']['id'], $res2['order']['id']);

        // 4. Signed Stripe Webhook & Duplicate Protection
        $secret = (string) config('app.stripe_webhook_secret');
        $payload = json_encode([
            'id' => 'evt_lar_'.Str::uuid(),
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => $res1['payment']['provider_payment_id']]],
        ], JSON_THROW_ON_ERROR);
        $sig = 't=1700000000,v1='.hash_hmac('sha256', '1700000000.'.$payload, $secret);

        $checkout->handleStripeWebhook($payload, $sig);
        $checkout->handleStripeWebhook($payload, $sig); // duplicate is a safe no-op

        $updated = $checkout->getOrder($userId, (string) $res1['order']['order_number']);
        $this->assertSame('paid', $updated['status']);

        // 5. Invalid signature must throw 401
        $this->expectException(DomainException::class);
        $checkout->handleStripeWebhook($payload, 't=1700000000,v1=invalid');
    }
}
