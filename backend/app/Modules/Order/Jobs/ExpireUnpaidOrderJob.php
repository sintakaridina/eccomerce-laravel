<?php

declare(strict_types=1);

namespace App\Modules\Order\Jobs;

use App\Modules\Checkout\Application\CheckoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ExpireUnpaidOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public readonly string $orderId)
    {
        $this->onQueue('orders');
    }

    public function handle(CheckoutService $checkoutService): void
    {
        $checkoutService->expireIfUnpaid($this->orderId);
    }
}
