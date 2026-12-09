<?php

declare(strict_types=1);

namespace App\Modules\Cart\Domain;

interface CartRepositoryInterface
{
    /** @return array{id: string, user_id: ?string, session_token: ?string, currency: string} */
    public function resolveOrCreateActiveCart(?string $userId, ?string $sessionToken): array;

    /** @return array{id: string, user_id: ?string, session_token: ?string, currency: string}|null */
    public function findActiveByUserId(string $userId): ?array;

    /** @return array{id: string, user_id: ?string, session_token: ?string, currency: string}|null */
    public function findActiveBySessionToken(string $sessionToken): ?array;

    /** @return list<array{id: string, product_id: string, variant_id: string, quantity: int, unit_price_cents: int}> */
    public function getItems(string $cartId): array;

    public function upsertItem(string $cartId, string $productId, string $variantId, int $quantity, int $unitPriceCents): void;

    public function updateItemQuantity(string $cartId, string $itemId, int $quantity): bool;

    public function removeItem(string $cartId, string $itemId): void;

    public function mergeGuestIntoUserCart(string $guestCartId, string $userCartId): void;
}
