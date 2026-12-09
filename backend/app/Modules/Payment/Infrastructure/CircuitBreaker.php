<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

use App\Shared\Domain\DomainException;

final class CircuitBreaker
{
    private int $failures = 0;

    private float $openUntil = 0.0;

    public function __construct(
        private readonly int $threshold = 5,
        private readonly int $resetSeconds = 30,
    ) {}

    public function assertAllowed(): void
    {
        if (microtime(true) < $this->openUntil) {
            throw DomainException::serviceUnavailable('Payment gateway circuit breaker is open.');
        }
    }

    public function recordSuccess(): void
    {
        $this->failures = 0;
        $this->openUntil = 0.0;
    }

    public function recordFailure(): void
    {
        $this->failures++;
        if ($this->failures >= $this->threshold) {
            $this->openUntil = microtime(true) + $this->resetSeconds;
        }
    }
}
