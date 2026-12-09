<?php

declare(strict_types=1);

namespace App\Modules\Customer\Domain;

interface CustomerRepositoryInterface
{
    public function emailExists(string $email): bool;

    public function createUser(string $id, string $email, string $passwordHash, string $fullName, ?string $phone, string $role = 'customer'): void;

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array;

    /** @return array<string, mixed>|null */
    public function findById(string $id): ?array;

    public function updateProfile(string $userId, string $fullName, ?string $phone): void;

    public function storeRefreshToken(string $id, string $userId, string $tokenHash, \DateTimeInterface $expiresAt, string $userAgent, string $ipAddress): void;

    /** @return array<string, mixed>|null */
    public function findRefreshToken(string $tokenHash): ?array;

    public function revokeRefreshToken(string $tokenHash): void;

    /** @return list<array<string, mixed>> */
    public function listAddresses(string $userId): array;

    /** @return array<string, mixed>|null */
    public function findAddress(string $userId, string $addressId): ?array;

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function createAddress(array $row): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function updateAddress(string $userId, string $addressId, array $data): ?array;

    public function deleteAddress(string $userId, string $addressId): bool;
}
