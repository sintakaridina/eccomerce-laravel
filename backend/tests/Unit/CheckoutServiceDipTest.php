<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Cart\Domain\CartRepositoryInterface;
use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use App\Modules\Checkout\Application\CheckoutService;
use App\Modules\Customer\Domain\CustomerRepositoryInterface;
use App\Modules\Order\Domain\OrderRepositoryInterface;
use App\Modules\Payment\Domain\PaymentGatewayInterface;
use App\Modules\Payment\Domain\PaymentRepositoryInterface;
use App\Shared\Domain\DomainException;
use PHPUnit\Framework\TestCase;

/**
 * Proves true Dependency Inversion (DIP): CheckoutService is 100% unit-tested
 * with mocked Repository & Gateway interfaces — zero database or network required.
 */
final class CheckoutServiceDipTest extends TestCase
{
    public function test_checkout_calculates_totals_reserves_stock_and_initiates_payment(): void
    {
        $carts = $this->createMock(CartRepositoryInterface::class);
        $catalog = $this->createMock(CatalogRepositoryInterface::class);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $orders = $this->createMock(OrderRepositoryInterface::class);
        $payments = $this->createMock(PaymentRepositoryInterface::class);
        $gateway = $this->createMock(PaymentGatewayInterface::class);

        $orders->method('findByIdempotencyKey')->willReturn(null);
        $customers->method('findAddress')->willReturn(['id' => 'addr-1', 'line1' => '123 Main St', 'city' => 'NYC']);
        $carts->method('findActiveByUserId')->willReturn(['id' => 'cart-1', 'user_id' => 'u-1', 'session_token' => null, 'currency' => 'USD']);
        $carts->method('getItems')->willReturn([
            ['id' => 'ci-1', 'product_id' => 'p-1', 'variant_id' => 'v-1', 'quantity' => 2, 'unit_price_cents' => 5000],
        ]);
        $catalog->method('findVariantWithProduct')->willReturn([
            'variant_id' => 'v-1',
            'product_id' => 'p-1',
            'sku' => 'SKU-1',
            'variant_name' => 'Black / L',
            'product_name' => 'Hoodie',
            'price_cents' => 5000,
            'currency' => 'USD',
            'image_url' => null,
        ]);

        // 2 * 5000 = 10000 subtotal (>= 10000 -> free shipping) + 10% tax (1000) = 11000 total
        $orders->expects($this->once())
            ->method('reserveStockAndCreateOrder')
            ->with(
                $this->callback(fn (array $o): bool => $o['total_cents'] === 11000 && $o['shipping_cents'] === 0 && $o['currency'] === 'USD'),
                $this->countOf(1),
                'cart-1',
            );

        $gateway->expects($this->once())
            ->method('createPayment')
            ->willReturn([
                'provider_payment_id' => 'pi_mock_dip_1',
                'status' => 'requires_action',
                'client_secret' => 'sec_123',
                'sandbox_url' => 'http://localhost:4001',
                'raw' => ['id' => 'pi_mock_dip_1'],
            ]);

        $payments->expects($this->once())->method('create');
        $orders->method('findById')->willReturn(null);

        $svc = new CheckoutService(
            $carts, $catalog, $customers, $orders, $payments, $gateway,
            'whsec_unit', 'adyen_unit', 15, false,
        );

        $res = $svc->checkout('u-1', 'addr-1', 'stripe', 'idem-key-dip-12345');

        $this->assertSame(11000, $res['order']['total_cents']);
        $this->assertSame('pi_mock_dip_1', $res['payment']['provider_payment_id']);
    }

    public function test_checkout_releases_stock_if_gateway_fails(): void
    {
        $carts = $this->createMock(CartRepositoryInterface::class);
        $catalog = $this->createMock(CatalogRepositoryInterface::class);
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $orders = $this->createMock(OrderRepositoryInterface::class);
        $payments = $this->createMock(PaymentRepositoryInterface::class);
        $gateway = $this->createMock(PaymentGatewayInterface::class);

        $orders->method('findByIdempotencyKey')->willReturn(null);
        $customers->method('findAddress')->willReturn(['id' => 'addr-1']);
        $carts->method('findActiveByUserId')->willReturn(['id' => 'cart-1', 'user_id' => 'u-1', 'session_token' => null, 'currency' => 'USD']);
        $carts->method('getItems')->willReturn([
            ['id' => 'ci-1', 'product_id' => 'p-1', 'variant_id' => 'v-1', 'quantity' => 1, 'unit_price_cents' => 3000],
        ]);
        $catalog->method('findVariantWithProduct')->willReturn([
            'variant_id' => 'v-1', 'product_id' => 'p-1', 'sku' => 'SKU-1',
            'variant_name' => 'Default', 'product_name' => 'Cap', 'price_cents' => 3000, 'currency' => 'USD', 'image_url' => null,
        ]);

        $gateway->method('createPayment')->willThrowException(DomainException::serviceUnavailable('Gateway down'));

        // Compensating transaction must release reserved stock!
        $orders->expects($this->once())
            ->method('cancelAndReleaseStock')
            ->with($this->isType('string'), 'payment_initiation_failed');

        $svc = new CheckoutService(
            $carts, $catalog, $customers, $orders, $payments, $gateway,
            'whsec_unit', 'adyen_unit', 15, false,
        );

        $this->expectException(DomainException::class);
        $svc->checkout('u-1', 'addr-1', 'stripe', 'idem-key-fail-12345');
    }
}
