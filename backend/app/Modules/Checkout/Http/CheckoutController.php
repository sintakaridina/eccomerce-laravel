<?php

declare(strict_types=1);

namespace App\Modules\Checkout\Http;

use App\Modules\Checkout\Application\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CheckoutController
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function store(Request $request): JsonResponse
    {
        $res = $this->checkout->checkout(
            (string) $request->attributes->get('auth_user_id'),
            (string) $request->input('shipping_address_id', ''),
            (string) $request->input('provider', 'stripe'),
            (string) $request->header('Idempotency-Key', ''),
        );

        return response()->json($res, 201);
    }

    public function listOrders(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->checkout->listOrders((string) $request->attributes->get('auth_user_id'))]);
    }

    public function showOrder(Request $request, string $orderNumber): JsonResponse
    {
        return response()->json($this->checkout->getOrder((string) $request->attributes->get('auth_user_id'), $orderNumber));
    }

    public function cancelOrder(Request $request, string $orderNumber): JsonResponse
    {
        return response()->json($this->checkout->cancelCustomerOrder((string) $request->attributes->get('auth_user_id'), $orderNumber));
    }

    public function stripeWebhook(Request $request): JsonResponse
    {
        $this->checkout->handleStripeWebhook($request->getContent(), (string) $request->header('Stripe-Signature', ''));

        return response()->json(['received' => true]);
    }

    public function adyenWebhook(Request $request): Response
    {
        $this->checkout->handleAdyenWebhook($request->getContent());

        return response('[accepted]', 200);
    }
}
