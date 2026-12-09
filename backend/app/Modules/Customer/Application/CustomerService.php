<?php

declare(strict_types=1);

namespace App\Modules\Customer\Application;

use App\Modules\Customer\Domain\CustomerRepositoryInterface;
use App\Modules\Customer\Domain\TokenServiceInterface;
use App\Shared\Domain\DomainException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Application Service Layer for Customer Auth, Profile & Addresses (pure DIP).
 */
final class CustomerService
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly TokenServiceInterface $tokens,
    ) {}

    /** @return array<string, mixed> */
    public function register(string $email, string $password, string $fullName, ?string $phone, string $ua, string $ip): array
    {
        $email = strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || trim($fullName) === '') {
            throw DomainException::validation('Valid email, password (min 8 chars), and full_name are required.');
        }
        if ($this->customers->emailExists($email)) {
            throw DomainException::conflict('Email already registered.');
        }

        $id = (string) Str::uuid();
        $this->customers->createUser($id, $email, Hash::make($password), trim($fullName), $phone, 'customer');

        return $this->issueTokens($id, $email, 'customer', $ua, $ip);
    }

    /** @return array<string, mixed> */
    public function login(string $email, string $password, string $ua, string $ip): array
    {
        $user = $this->customers->findByEmail(strtolower(trim($email)));
        if ($user === null || empty($user['is_active']) || ! Hash::check($password, (string) $user['password_hash'])) {
            throw DomainException::unauthorized('Invalid credentials.');
        }

        return $this->issueTokens((string) $user['id'], (string) $user['email'], (string) $user['role'], $ua, $ip);
    }

    /** @return array<string, mixed> */
    public function refresh(string $plainRefresh, string $ua, string $ip): array
    {
        $hash = hash('sha256', $plainRefresh);
        $stored = $this->customers->findRefreshToken($hash);
        if ($stored === null || $stored['revoked_at'] !== null || now()->greaterThan($stored['expires_at'])) {
            throw DomainException::unauthorized('Invalid or expired refresh token.');
        }

        $this->customers->revokeRefreshToken($hash);
        $user = $this->customers->findById((string) $stored['user_id']);
        if ($user === null || empty($user['is_active'])) {
            throw DomainException::unauthorized();
        }

        return $this->issueTokens((string) $user['id'], (string) $user['email'], (string) $user['role'], $ua, $ip);
    }

    public function logout(string $plainRefresh): void
    {
        if ($plainRefresh === '') {
            return;
        }
        $this->customers->revokeRefreshToken(hash('sha256', $plainRefresh));
    }

    /** @return array<string, mixed> */
    public function getProfile(string $userId): array
    {
        $user = $this->customers->findById($userId);
        if ($user === null) {
            throw DomainException::notFound('User not found.');
        }
        unset($user['is_active']);

        return $user;
    }

    /** @return array<string, mixed> */
    public function updateProfile(string $userId, string $fullName, ?string $phone): array
    {
        $this->customers->updateProfile($userId, trim($fullName), $phone);

        return $this->getProfile($userId);
    }

    /** @return list<array<string, mixed>> */
    public function listAddresses(string $userId): array
    {
        return $this->customers->listAddresses($userId);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function createAddress(string $userId, array $input): array
    {
        return $this->customers->createAddress([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'label' => (string) ($input['label'] ?? 'Home'),
            'recipient_name' => (string) $input['recipient_name'],
            'phone' => $input['phone'] ?? null,
            'line1' => (string) $input['line1'],
            'line2' => $input['line2'] ?? null,
            'city' => (string) $input['city'],
            'state' => $input['state'] ?? null,
            'postal_code' => (string) $input['postal_code'],
            'country_code' => strtoupper((string) ($input['country_code'] ?? 'US')),
            'is_default_shipping' => (bool) ($input['is_default_shipping'] ?? false),
            'is_default_billing' => (bool) ($input['is_default_billing'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateAddress(string $userId, string $addressId, array $input): array
    {
        $updated = $this->customers->updateAddress($userId, $addressId, [
            'label' => (string) ($input['label'] ?? 'Home'),
            'recipient_name' => (string) $input['recipient_name'],
            'phone' => $input['phone'] ?? null,
            'line1' => (string) $input['line1'],
            'line2' => $input['line2'] ?? null,
            'city' => (string) $input['city'],
            'state' => $input['state'] ?? null,
            'postal_code' => (string) $input['postal_code'],
            'country_code' => strtoupper((string) ($input['country_code'] ?? 'US')),
            'is_default_shipping' => (bool) ($input['is_default_shipping'] ?? false),
            'is_default_billing' => (bool) ($input['is_default_billing'] ?? false),
            'updated_at' => now(),
        ]);

        if ($updated === null) {
            throw DomainException::notFound('Address not found.');
        }

        return $updated;
    }

    public function deleteAddress(string $userId, string $addressId): void
    {
        if (! $this->customers->deleteAddress($userId, $addressId)) {
            throw DomainException::notFound('Address not found.');
        }
    }

    /** @return array<string, mixed> */
    private function issueTokens(string $userId, string $email, string $role, string $ua, string $ip): array
    {
        $access = $this->tokens->generateAccessToken($userId, $email, $role);
        $refresh = $this->tokens->generateRefreshToken();
        $this->customers->storeRefreshToken(
            (string) Str::uuid(),
            $userId,
            $refresh['hash'],
            now()->addSeconds($this->tokens->refreshTtlSeconds()),
            $ua,
            $ip,
        );

        return [
            'access_token' => $access,
            'refresh_token' => $refresh['plain'],
            'token_type' => 'Bearer',
            'expires_in' => $this->tokens->accessTtlSeconds(),
            'user' => $this->getProfile($userId),
        ];
    }
}
