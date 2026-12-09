<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final readonly class Money
{
    public string $currency;

    public function __construct(
        public int $amountCents,
        string $currency,
    ) {
        if ($amountCents < 0) {
            throw DomainException::validation('Amount cannot be negative.');
        }
        $normalized = strtoupper(trim($currency));
        if (strlen($normalized) !== 3) {
            throw DomainException::validation('Currency must be a 3-letter ISO 4217 code.');
        }
        $this->currency = $normalized;
    }

    public function add(self $other): self
    {
        if ($this->currency !== $other->currency) {
            throw DomainException::validation("Currency mismatch: {$this->currency} vs {$other->currency}.");
        }

        return new self($this->amountCents + $other->amountCents, $this->currency);
    }

    public function multiply(int $qty): self
    {
        if ($qty < 0) {
            throw DomainException::validation('Quantity cannot be negative.');
        }

        return new self($this->amountCents * $qty, $this->currency);
    }

    public function percentageBasisPoints(int $bps): self
    {
        return new self((int) intdiv($this->amountCents * $bps, 10000), $this->currency);
    }
}
