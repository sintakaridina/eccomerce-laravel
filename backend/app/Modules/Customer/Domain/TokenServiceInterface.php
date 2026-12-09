<?php

declare(strict_types=1);

namespace App\Modules\Customer\Domain;

interface TokenServiceInterface
{
    public function accessTtlSeconds(): int;

    public function refreshTtlSeconds(): int;

    public function generateAccessToken(string $userId, string $email, string $role): string;

    /** @return array{sub: string, email: string, role: string}|null */
    public function parseAccessToken(string $token): ?array;

    /** @return array{plain: string, hash: string} */
    public function generateRefreshToken(): array;
}
