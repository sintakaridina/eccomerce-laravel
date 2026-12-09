<?php

declare(strict_types=1);

namespace App\Modules\Customer\Application;

use App\Modules\Customer\Infrastructure\JwtTokenService;
use App\Shared\Domain\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class CustomerService
{
    public function __construct(private readonly JwtTokenService $jwt) {}

    /** @return array<string, mixed> */
    public function register(string $email, string $password, string $fullName, ?string $phone, string $ua, string $ip): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || trim($fullName) === '') {
            throw DomainException::validation('Valid email, password (min 8 chars), and full_name are required.');
        }
        $exists = DB::connection('mysql')->table('users')->where('email', $email)->exists();
        if ($exists) {
            throw DomainException::conflict('Email already registered.');
        }

        $id = (string) Str::uuid();
        DB::connection('mysql')->table('users')->insert([
            'id' => $id,
            'email' => $email,
            'password_hash' => Hash::make($password),
            'full_name' => trim($fullName),
            'phone' => $phone,
            'role' => 'customer',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->issueTokens($id, $email, 'customer', $ua, $ip);
    }

    /** @return array<string, mixed> */
    public function login(string $email, string $password, string $ua, string $ip): array
    {
        $user = DB::connection('mysql')->table('users')->where('email', strtolower(trim($email)))->first();
        if ($user === null || !$user->is_active || !Hash::check($password, (string) $user->password_hash)) {
            throw DomainException::unauthorized('Invalid credentials.');
        }

        return $this->issueTokens((string) $user->id, (string) $user->email, (string) $user->role, $ua, $ip);
    }

    /** @return array<string, mixed> */
    public function refresh(string $plainRefresh, string $ua, string $ip): array
    {
        $hash = hash('sha256', $plainRefresh);
        $stored = DB::connection('mysql')->table('refresh_tokens')->where('token_hash', $hash)->first();
        if ($stored === null || $stored->revoked_at !== null || now()->greaterThan($stored->expires_at)) {
            throw DomainException::unauthorized('Invalid or expired refresh token.');
        }
        DB::connection('mysql')->table('refresh_tokens')->where('token_hash', $hash)->update(['revoked_at' => now()]);
        $user = DB::connection('mysql')->table('users')->where('id', $stored->user_id)->first();
        if ($user === null || !$user->is_active) {
            throw DomainException::unauthorized();
        }

        return $this->issueTokens((string) $user->id, (string) $user->email, (string) $user->role, $ua, $ip);
    }

    public function logout(string $plainRefresh): void
    {
        if ($plainRefresh === '') {
            return;
        }
        DB::connection('mysql')->table('refresh_tokens')
            ->where('token_hash', hash('sha256', $plainRefresh))
            ->update(['revoked_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function getProfile(string $userId): array
    {
        $u = DB::connection('mysql')->table('users')
            ->select(['id', 'email', 'full_name', 'phone', 'role', 'created_at'])
            ->where('id', $userId)->first();
        if ($u === null) {
            throw DomainException::notFound('User not found.');
        }

        return (array) $u;
    }

    /** @return array<string, mixed> */
    public function updateProfile(string $userId, string $fullName, ?string $phone): array
    {
        DB::connection('mysql')->table('users')->where('id', $userId)->update([
            'full_name' => trim($fullName),
            'phone' => $phone,
            'updated_at' => now(),
        ]);

        return $this->getProfile($userId);
    }

    /** @return list<array<string, mixed>> */
    public function listAddresses(string $userId): array
    {
        return DB::connection('mysql')->table('user_addresses')
            ->where('user_id', $userId)
            ->orderByDesc('is_default_shipping')
            ->get()
            ->map(static fn (object $r): array => (array) $r)
            ->all();
    }

    /** @param array<string, mixed> $input */
    public function createAddress(string $userId, array $input): array
    {
        $id = (string) Str::uuid();
        $row = [
            'id' => $id,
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
        ];
        DB::connection('mysql')->table('user_addresses')->insert($row);

        return $row;
    }

    /** @param array<string, mixed> $input */
    public function updateAddress(string $userId, string $addressId, array $input): array
    {
        $affected = DB::connection('mysql')->table('user_addresses')
            ->where('id', $addressId)
            ->where('user_id', $userId)
            ->update([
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
        if ($affected === 0) {
            throw DomainException::notFound('Address not found.');
        }

        return (array) DB::connection('mysql')->table('user_addresses')->where('id', $addressId)->first();
    }

    public function deleteAddress(string $userId, string $addressId): void
    {
        $deleted = DB::connection('mysql')->table('user_addresses')
            ->where('id', $addressId)->where('user_id', $userId)->delete();
        if ($deleted === 0) {
            throw DomainException::notFound('Address not found.');
        }
    }

    /** @return array<string, mixed> */
    private function issueTokens(string $userId, string $email, string $role, string $ua, string $ip): array
    {
        $access = $this->jwt->generateAccessToken($userId, $email, $role);
        $refresh = $this->jwt->generateRefreshToken();
        DB::connection('mysql')->table('refresh_tokens')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'token_hash' => $refresh['hash'],
            'expires_at' => now()->addSeconds($this->jwt->refreshTtlSeconds()),
            'user_agent' => substr($ua, 0, 255),
            'ip_address' => $ip,
            'created_at' => now(),
        ]);

        return [
            'access_token' => $access,
            'refresh_token' => $refresh['plain'],
            'token_type' => 'Bearer',
            'expires_in' => $this->jwt->accessTtlSeconds(),
            'user' => $this->getProfile($userId),
        ];
    }
}
