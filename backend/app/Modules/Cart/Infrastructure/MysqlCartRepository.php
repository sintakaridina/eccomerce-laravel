<?php

declare(strict_types=1);

namespace App\Modules\Cart\Infrastructure;

use App\Modules\Cart\Domain\CartRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MysqlCartRepository implements CartRepositoryInterface
{
    public function resolveOrCreateActiveCart(?string $userId, ?string $sessionToken): array
    {
        $cart = null;
        if ($userId !== null && $userId !== '') {
            $cart = DB::connection('mysql')->table('carts')->where('user_id', $userId)->where('status', 'active')->first();
        } elseif ($sessionToken !== null && $sessionToken !== '') {
            $cart = DB::connection('mysql')->table('carts')->where('session_token', $sessionToken)->where('status', 'active')->first();
        }

        if ($cart !== null) {
            return [
                'id' => (string) $cart->id,
                'user_id' => $cart->user_id !== null ? (string) $cart->user_id : null,
                'session_token' => $cart->session_token !== null ? (string) $cart->session_token : null,
                'currency' => (string) $cart->currency,
            ];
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

        return ['id' => $id, 'user_id' => $userId, 'session_token' => $token, 'currency' => 'USD'];
    }

    public function findActiveByUserId(string $userId): ?array
    {
        $cart = DB::connection('mysql')->table('carts')->where('user_id', $userId)->where('status', 'active')->first();
        if ($cart === null) {
            return null;
        }

        return [
            'id' => (string) $cart->id,
            'user_id' => (string) $cart->user_id,
            'session_token' => $cart->session_token !== null ? (string) $cart->session_token : null,
            'currency' => (string) $cart->currency,
        ];
    }

    public function findActiveBySessionToken(string $sessionToken): ?array
    {
        $cart = DB::connection('mysql')->table('carts')->where('session_token', $sessionToken)->where('status', 'active')->first();
        if ($cart === null) {
            return null;
        }

        return [
            'id' => (string) $cart->id,
            'user_id' => $cart->user_id !== null ? (string) $cart->user_id : null,
            'session_token' => (string) $cart->session_token,
            'currency' => (string) $cart->currency,
        ];
    }

    public function getItems(string $cartId): array
    {
        return DB::connection('mysql')->table('cart_items')
            ->where('cart_id', $cartId)
            ->orderBy('created_at')
            ->get()
            ->map(static fn (object $r): array => [
                'id' => (string) $r->id,
                'product_id' => (string) $r->product_id,
                'variant_id' => (string) $r->variant_id,
                'quantity' => (int) $r->quantity,
                'unit_price_cents' => (int) $r->unit_price_cents,
            ])
            ->all();
    }

    public function upsertItem(string $cartId, string $productId, string $variantId, int $quantity, int $unitPriceCents): void
    {
        DB::connection('mysql')->statement(
            'INSERT INTO cart_items (id, cart_id, product_id, variant_id, quantity, unit_price_cents)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), unit_price_cents = VALUES(unit_price_cents)',
            [(string) Str::uuid(), $cartId, $productId, $variantId, $quantity, $unitPriceCents]
        );
    }

    public function updateItemQuantity(string $cartId, string $itemId, int $quantity): bool
    {
        return DB::connection('mysql')->table('cart_items')
            ->where('id', $itemId)
            ->where('cart_id', $cartId)
            ->update(['quantity' => $quantity, 'updated_at' => now()]) > 0;
    }

    public function removeItem(string $cartId, string $itemId): void
    {
        DB::connection('mysql')->table('cart_items')->where('id', $itemId)->where('cart_id', $cartId)->delete();
    }

    public function mergeGuestIntoUserCart(string $guestCartId, string $userCartId): void
    {
        DB::connection('mysql')->transaction(function () use ($guestCartId, $userCartId): void {
            DB::connection('mysql')->statement(
                'INSERT INTO cart_items (id, cart_id, product_id, variant_id, quantity, unit_price_cents)
                 SELECT UUID(), ?, product_id, variant_id, quantity, unit_price_cents
                 FROM cart_items WHERE cart_id = ?
                 ON DUPLICATE KEY UPDATE quantity = cart_items.quantity + VALUES(quantity)',
                [$userCartId, $guestCartId]
            );
            DB::connection('mysql')->table('carts')->where('id', $guestCartId)->update(['status' => 'converted']);
        });
    }
}
