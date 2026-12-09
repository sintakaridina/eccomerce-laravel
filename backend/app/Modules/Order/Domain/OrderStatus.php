<?php

declare(strict_types=1);

namespace App\Modules\Order\Domain;

enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::PendingPayment => in_array($next, [self::Paid, self::Cancelled], true),
            self::Paid => in_array($next, [self::Processing, self::Refunded], true),
            self::Processing => in_array($next, [self::Shipped, self::Refunded], true),
            self::Shipped => $next === self::Delivered,
            self::Delivered => $next === self::Refunded,
            self::Cancelled, self::Refunded => false,
        };
    }
}
