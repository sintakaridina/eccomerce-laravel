<?php

declare(strict_types=1);

namespace App\Modules\Customer\Http;

use App\Modules\Customer\Application\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CustomerController
{
    public function __construct(private readonly CustomerService $customers) {}

    public function register(Request $request): JsonResponse
    {
        $res = $this->customers->register(
            (string) $request->input('email', ''),
            (string) $request->input('password', ''),
            (string) $request->input('full_name', ''),
            $request->input('phone'),
            (string) $request->userAgent(),
            (string) $request->ip(),
        );

        return response()->json($res, 201);
    }

    public function login(Request $request): JsonResponse
    {
        return response()->json($this->customers->login(
            (string) $request->input('email', ''),
            (string) $request->input('password', ''),
            (string) $request->userAgent(),
            (string) $request->ip(),
        ));
    }

    public function refresh(Request $request): JsonResponse
    {
        return response()->json($this->customers->refresh(
            (string) $request->input('refresh_token', ''),
            (string) $request->userAgent(),
            (string) $request->ip(),
        ));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->customers->logout((string) $request->input('refresh_token', ''));

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->customers->getProfile((string) $request->attributes->get('auth_user_id')));
    }

    public function updateMe(Request $request): JsonResponse
    {
        return response()->json($this->customers->updateProfile(
            (string) $request->attributes->get('auth_user_id'),
            (string) $request->input('full_name', ''),
            $request->input('phone'),
        ));
    }

    public function listAddresses(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->customers->listAddresses((string) $request->attributes->get('auth_user_id'))]);
    }

    public function createAddress(Request $request): JsonResponse
    {
        return response()->json(
            $this->customers->createAddress((string) $request->attributes->get('auth_user_id'), $request->all()),
            201
        );
    }

    public function updateAddress(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->customers->updateAddress((string) $request->attributes->get('auth_user_id'), $id, $request->all())
        );
    }

    public function deleteAddress(Request $request, string $id): JsonResponse
    {
        $this->customers->deleteAddress((string) $request->attributes->get('auth_user_id'), $id);

        return response()->json(null, 204);
    }
}
