<?php

declare(strict_types=1);

namespace App\Modules\Customer\Infrastructure;

use App\Modules\Customer\Domain\TokenServiceInterface;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

final class JwtTokenService implements TokenServiceInterface
{
    public function __construct(
        private readonly string $secret,
        private readonly int $accessTtlSeconds = 900,
        private readonly int $refreshTtlSeconds = 604800,
    ) {}

    public function accessTtlSeconds(): int
    {
        return $this->accessTtlSeconds;
    }

    public function refreshTtlSeconds(): int
    {
        return $this->refreshTtlSeconds;
    }

    public function generateAccessToken(string $userId, string $email, string $role): string
    {
        $now = time();

        return JWT::encode([
            'iss' => 'ecommerce-api',
            'sub' => $userId,
            'email' => $email,
            'role' => $role,
            'iat' => $now,
            'exp' => $now + $this->accessTtlSeconds,
        ], $this->secret, 'HS256');
    }

    /**
     * @return array{sub: string, email: string, role: string}|null
     */
    public function parseAccessToken(string $token): ?array
    {
        try {
            $decoded = (array) JWT::decode($token, new Key($this->secret, 'HS256'));

            return [
                'sub' => (string) $decoded['sub'],
                'email' => (string) $decoded['email'],
                'role' => (string) $decoded['role'],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{plain: string, hash: string}
     */
    public function generateRefreshToken(): array
    {
        $plain = bin2hex(random_bytes(32));

        return [
            'plain' => $plain,
            'hash' => hash('sha256', $plain),
        ];
    }
}
