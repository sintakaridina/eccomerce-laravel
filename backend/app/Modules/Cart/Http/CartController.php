<?php

declare(strict_types=1);

namespace App\Modules\Cart\Http;

use App\Modules\Cart\Application\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CartController
{
    public function __construct(private readonly CartService $carts) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->carts->getOrCreateCart(
            $request->attributes->get('auth_user_id'),
            $request->header('X-Cart-Session'),
        ));
    }

    public function addItem(Request $request): JsonResponse
    {
        return response()->json($this->carts->addItem(
            $request->attributes->get('auth_user_id'),
            $request->header('X-Cart-Session'),
            (string) $request->input('variant_id', ''),
            (int) $request->input('quantity', 1),
        ));
    }

    public function updateItem(Request $request, string $id): JsonResponse
    {
        return response()->json($this->carts->updateItem(
            $request->attributes->get('auth_user_id'),
            $request->header('X-Cart-Session'),
            $id,
            (int) $request->input('quantity', 1),
        ));
    }

    public function removeItem(Request $request, string $id): JsonResponse
    {
        return response()->json($this->carts->removeItem(
            $request->attributes->get('auth_user_id'),
            $request->header('X-Cart-Session'),
            $id,
        ));
    }

    public function merge(Request $request): JsonResponse
    {
        return response()->json($this->carts->mergeGuestCart(
            (string) $request->attributes->get('auth_user_id'),
            (string) $request->input('session_token', ''),
        ));
    }
}
