<?php

declare(strict_types=1);

namespace App\Modules\Cart\Application;

use App\Shared\Domain\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CartService
{
    /** @return array<string, mixed> */
    public function getOrCreateCart(?string $userId, ?string $sessionToken): array
    {
        $cart = $this->resolveCartRow($userId, $sessionToken);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function addItem(?string $userId, ?string $sessionToken, string $variantId, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 99) {
            throw DomainException::validation('Quantity must be between 1 and 99.');
        }
        $variant = DB::connection('pgsql')->selectOne(
            'SELECT v.id, v.product_id, v.price_cents FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND p.deleted_at IS NULL',
            [$variantId]
        );
        if ($variant === null) {
            throw DomainException::notFound('Product variant not found.');
        }

        $cart = $this->resolveCartRow($userId, $sessionToken);
        DB::connection('mysql')->statement(
            'INSERT INTO cart_items (id, cart_id, product_id, variant_id, quantity, unit_price_cents)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), unit_price_cents = VALUES(unit_price_cents)',
            [(string) Str::uuid(), $cart->id, $variant->product_id, $variant->id, $quantity, (int) $variant->price_cents]
        );

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function updateItem(?string $userId, ?string $sessionToken, string $itemId, int $quantity): array
    {
        if ($quantity < 1 || $quantity > 99) {
            throw DomainException::validation('Quantity must be between 1 and 99.');
        }
        $cart = $this->resolveCartRow($userId, $sessionToken);
        $affected = DB::connection('mysql')->table('cart_items')
            ->where('id', $itemId)->where('cart_id', $cart->id)
            ->update(['quantity' => $quantity, 'updated_at' => now()]);
        if ($affected === 0) {
            throw DomainException::notFound('Cart item not found.');
        }

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function removeItem(?string $userId, ?string $sessionToken, string $itemId): array
    {
        $cart = $this->resolveCartRow($userId, $sessionToken);
        DB::connection('mysql')->table('cart_items')->where('id', $itemId)->where('cart_id', $cart->id)->delete();

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function mergeGuestCart(string $userId, string $guestSessionToken): array
    {
        $guest = DB::connection('mysql')->table('carts')
            ->where('session_token', $guestSessionToken)->where('status', 'active')->first();
        $userCart = $this->resolveCartRow($userId, null);

        if ($guest !== null && $guest->id !== $userCart->id) {
            DB::connection('mysql')->transaction(function () use ($guest, $userCart): void {
                DB::connection('mysql')->statement(
                    'INSERT INTO cart_items (id, cart_id, product_id, variant_id, quantity, unit_price_cents)
                     SELECT UUID(), ?, product_id, variant_id, quantity, unit_price_cents
                     FROM cart_items WHERE cart_id = ?
                     ON DUPLICATE KEY UPDATE quantity = cart_items.quantity + VALUES(quantity)',
                    [$userCart->id, $guest->id]
                );
                DB::connection('mysql')->table('carts')->where('id', $guest->id)->update(['status' => 'converted']);
            });
        }

        return $this->hydrateCart($userCart);
    }

    private function resolveCartRow(?string $userId, ?string $sessionToken): object
    {
        $cart = null;
        if ($userId !== null && $userId !== '') {
            $cart = DB::connection('mysql')->table('carts')->where('user_id', $userId)->where('status', 'active')->first();
        } elseif ($sessionToken !== null && $sessionToken !== '') {
            $cart = DB::connection('mysql')->table('carts')->where('session_token', $sessionToken)->where('status', 'active')->first();
        }

        if ($cart !== null) {
            return $cart;
        }

        $id = (string) Str::uuid();
        $token = ($userId === null || $userId === '') ? (string) Str::uuid() : null;
        DB::connection('mysql')->table('carts')->insert([
            'id' => $id,
            'user_id' => $userId,
            'session_token' => $token,
            'currency' => 'USD',
            'status' => 'active',
            'expires_at' => now()->addDays(7),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (object) ['id' => $id, 'user_id' => $userId, 'session_token' => $token, 'currency' => 'USD'];
    }

    /** @return array<string, mixed> */
    private function hydrateCart(object $cart): array
    {
        $rows = DB::connection('mysql')->table('cart_items')->where('cart_id', $cart->id)->orderBy('created_at')->get();
        $items = [];
        $subtotal = 0;
        $count = 0;

        foreach ($rows as $row) {
            $meta = DB::connection('pgsql')->selectOne(
                'SELECT v.sku, v.name AS variant_name, v.price_cents, p.name AS product_name,
                        (SELECT url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC LIMIT 1) AS image_url
                 FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?',
                [$row->variant_id]
            );
            $unit = (int) ($meta->price_cents ?? $row->unit_price_cents);
            $qty = (int) $row->quantity;
            $line = $unit * $qty;
            $subtotal += $line;
            $count += $qty;
            $items[] = [
                'id' => (string) $row->id,
                'product_id' => (string) $row->product_id,
                'variant_id' => (string) $row->variant_id,
                'product_name' => (string) ($meta->product_name ?? 'Product'),
                'variant_name' => (string) ($meta->variant_name ?? ''),
                'sku' => (string) ($meta->sku ?? ''),
                'image_url' => $meta->image_url ?? null,
                'quantity' => $qty,
                'unit_price_cents' => $unit,
                'line_total_cents' => $line,
            ];
        }

        return [
            'id' => (string) $cart->id,
            'session_token' => $cart->session_token,
            'currency' => (string) $cart->currency,
            'subtotal_cents' => $subtotal,
            'item_count' => $count,
            'items' => $items,
        ];
    }
}
