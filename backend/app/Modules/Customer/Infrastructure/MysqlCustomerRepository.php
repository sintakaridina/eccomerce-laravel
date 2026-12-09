<?php

declare(strict_types=1);

namespace App\Modules\Customer\Infrastructure;

use App\Modules\Customer\Domain\CustomerRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class MysqlCustomerRepository implements CustomerRepositoryInterface
{
    public function emailExists(string $email): bool
    {
        return DB::connection('mysql')->table('users')->where('email', $email)->exists();
    }

    public function createUser(string $id, string $email, string $passwordHash, string $fullName, ?string $phone, string $role = 'customer'): void
    {
        DB::connection('mysql')->table('users')->insert([
            'id' => $id,
            'email' => $email,
            'password_hash' => $passwordHash,
            'full_name' => $fullName,
            'phone' => $phone,
            'role' => $role,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function findByEmail(string $email): ?array
    {
        $row = DB::connection('mysql')->table('users')->where('email', $email)->first();

        return $row !== null ? (array) $row : null;
    }

    public function findById(string $id): ?array
    {
        $row = DB::connection('mysql')->table('users')
            ->select(['id', 'email', 'full_name', 'phone', 'role', 'is_active', 'created_at'])
            ->where('id', $id)->first();

        return $row !== null ? (array) $row : null;
    }

    public function updateProfile(string $userId, string $fullName, ?string $phone): void
    {
        DB::connection('mysql')->table('users')->where('id', $userId)->update([
            'full_name' => $fullName,
            'phone' => $phone,
            'updated_at' => now(),
        ]);
    }

    public function storeRefreshToken(string $id, string $userId, string $tokenHash, \DateTimeInterface $expiresAt, string $userAgent, string $ipAddress): void
    {
        DB::connection('mysql')->table('refresh_tokens')->insert([
            'id' => $id,
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'user_agent' => substr($userAgent, 0, 255),
            'ip_address' => $ipAddress,
            'created_at' => now(),
        ]);
    }

    public function findRefreshToken(string $tokenHash): ?array
    {
        $row = DB::connection('mysql')->table('refresh_tokens')->where('token_hash', $tokenHash)->first();

        return $row !== null ? (array) $row : null;
    }

    public function revokeRefreshToken(string $tokenHash): void
    {
        DB::connection('mysql')->table('refresh_tokens')
            ->where('token_hash', $tokenHash)
            ->update(['revoked_at' => now()]);
    }

    public function listAddresses(string $userId): array
    {
        return DB::connection('mysql')->table('user_addresses')
            ->where('user_id', $userId)
            ->orderByDesc('is_default_shipping')
            ->get()
            ->map(static fn (object $r): array => (array) $r)
            ->all();
    }

    public function findAddress(string $userId, string $addressId): ?array
    {
        $row = DB::connection('mysql')->table('user_addresses')
            ->where('id', $addressId)->where('user_id', $userId)->first();

        return $row !== null ? (array) $row : null;
    }

    public function createAddress(array $row): array
    {
        DB::connection('mysql')->table('user_addresses')->insert($row);

        return $row;
    }

    public function updateAddress(string $userId, string $addressId, array $data): ?array
    {
        $affected = DB::connection('mysql')->table('user_addresses')
            ->where('id', $addressId)
            ->where('user_id', $userId)
            ->update($data);

        if ($affected === 0) {
            return null;
        }

        $row = DB::connection('mysql')->table('user_addresses')->where('id', $addressId)->first();

        return $row !== null ? (array) $row : null;
    }

    public function deleteAddress(string $userId, string $addressId): bool
    {
        return DB::connection('mysql')->table('user_addresses')
            ->where('id', $addressId)->where('user_id', $userId)->delete() > 0;
    }
}
