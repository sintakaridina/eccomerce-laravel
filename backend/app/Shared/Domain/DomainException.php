<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use RuntimeException;

final class DomainException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorType,
        public readonly string $title,
        string $detail,
    ) {
        parent::__construct($detail);
    }

    public static function validation(string $detail): self
    {
        return new self(422, 'https://ecommerce.local/errors/validation', 'Validation Error', $detail);
    }

    public static function unauthorized(string $detail = 'Unauthorized'): self
    {
        return new self(401, 'https://ecommerce.local/errors/unauthorized', 'Unauthorized', $detail);
    }

    public static function forbidden(string $detail = 'Forbidden'): self
    {
        return new self(403, 'https://ecommerce.local/errors/forbidden', 'Forbidden', $detail);
    }

    public static function notFound(string $detail = 'Resource not found'): self
    {
        return new self(404, 'https://ecommerce.local/errors/not-found', 'Not Found', $detail);
    }

    public static function conflict(string $detail): self
    {
        return new self(409, 'https://ecommerce.local/errors/conflict', 'Conflict', $detail);
    }

    public static function serviceUnavailable(string $detail): self
    {
        return new self(503, 'https://ecommerce.local/errors/service-unavailable', 'Service Unavailable', $detail);
    }
}
