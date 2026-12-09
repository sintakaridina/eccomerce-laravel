<?php

declare(strict_types=1);

namespace App\Modules\Cart\Application;

use App\Modules\Cart\Domain\CartRepositoryInterface;
use App\Modules\Catalog\Domain\CatalogRepositoryInterface;
use App\Shared\Domain\DomainException;

/**
 * Application Service Layer for Shopping Cart (pure DIP).
 */
final class CartService
{
    public function __construct(
        private readonly CartRepositoryInterface $carts,
        private readonly CatalogRepositoryInterface $catalog,
    ) {}

    /** @return array<string, mixed> */
    public function getOrCreateCart(?string $userId, ?string $sessionToken): array
    {
        $cart = $this->carts->resolveOrCreateActiveCart($userId, $sessionToken);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function addItem(?string $userId, ?string $sessionToken, string $variantId, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 99) {
            throw DomainException::validation('Quantity must be between 1 and 99.');
        }

        $variant = $this->catalog->findVariantWithProduct($variantId);
        if ($variant === null) {
            throw DomainException::notFound('Product variant not found.');
        }

        $cart = $this->carts->resolveOrCreateActiveCart($userId, $sessionToken);
        $this->carts->upsertItem($cart['id'], $variant['product_id'], $variant['variant_id'], $quantity, $variant['price_cents']);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function updateItem(?string $userId, ?string $sessionToken, string $itemId, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 99) {
            throw DomainException::validation('Quantity must be between 1 and 99.');
        }

        $cart = $this->carts->resolveOrCreateActiveCart($userId, $sessionToken);
        if (! $this->carts->updateItemQuantity($cart['id'], $itemId, $quantity)) {
            throw DomainException::notFound('Cart item not found.');
        }

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function removeItem(?string $userId, ?string $sessionToken, string $itemId): array
    {
        $cart = $this->carts->resolveOrCreateActiveCart($userId, $sessionToken);
        $this->carts->removeItem($cart['id'], $itemId);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function mergeGuestCart(string $userId, string $guestSessionToken): array
    {
        $guest = $this->carts->findActiveBySessionToken($guestSessionToken);
        $userCart = $this->carts->resolveOrCreateActiveCart($userId, null);

        if ($guest !== null && $guest['id'] !== $userCart['id']) {
            $this->carts->mergeGuestIntoUserCart($guest['id'], $userCart['id']);
        }

        return $this->hydrateCart($userCart);
    }

    /**
     * @param  array{id: string, user_id: ?string, session_token: ?string, currency: string}  $cart
     * @return array<string, mixed>
     */
    private function hydrateCart(array $cart): array
    {
        $rows = $this->carts->getItems($cart['id']);
        $items = [];
        $subtotal = 0;
        $count = 0;

        foreach ($rows as $row) {
            $meta = $this->catalog->findVariantWithProduct($row['variant_id']);
            $unit = $meta['price_cents'] ?? $row['unit_price_cents'];
            $qty = $row['quantity'];
            $line = $unit * $qty;
            $subtotal += $line;
            $count += $qty;
            $items[] = [
                'id' => $row['id'],
                'product_id' => $row['product_id'],
                'variant_id' => $row['variant_id'],
                'product_name' => $meta['product_name'] ?? 'Product',
                'variant_name' => $meta['variant_name'] ?? '',
                'sku' => $meta['sku'] ?? '',
                'image_url' => $meta['image_url'] ?? null,
                'quantity' => $qty,
                'unit_price_cents' => $unit,
                'line_total_cents' => $line,
            ];
        }

        return [
            'id' => $cart['id'],
            'session_token' => $cart['session_token'],
            'currency' => $cart['currency'],
            'subtotal_cents' => $subtotal,
            'item_count' => $count,
            'items' => $items,
        ];
    }
}
