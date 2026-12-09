<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

use App\Modules\Payment\Domain\PaymentRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MysqlPaymentRepository implements PaymentRepositoryInterface
{
    public function create(array $data): void
    {
        DB::connection('mysql')->table('payments')->insert($data);
    }

    public function findByOrderId(string $orderId): ?array
    {
        $row = DB::connection('mysql')->table('payments')->where('order_id', $orderId)->orderByDesc('created_at')->first();

        return $row !== null ? (array) $row : null;
    }

    public function findByProviderPaymentId(string $providerPaymentId): ?array
    {
        $row = DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->first();

        return $row !== null ? (array) $row : null;
    }

    public function recordWebhookEvent(string $provider, string $eventId, string $eventType, string $rawPayload): bool
    {
        try {
            DB::connection('mysql')->table('payment_webhook_events')->insert([
                'id' => (string) Str::uuid(),
                'provider' => $provider,
                'provider_event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $rawPayload,
                'status' => 'received',
                'created_at' => now(),
            ]);

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    public function markWebhookProcessed(string $provider, string $eventId): void
    {
        DB::connection('mysql')->table('payment_webhook_events')
            ->where('provider', $provider)
            ->where('provider_event_id', $eventId)
            ->update(['status' => 'processed', 'processed_at' => now()]);
    }

    public function updateStatus(string $providerPaymentId, string $status, ?string $failureReason = null): void
    {
        $update = ['status' => $status, 'updated_at' => now()];
        if ($failureReason !== null) {
            $update['failure_reason'] = $failureReason;
        }
        DB::connection('mysql')->table('payments')->where('provider_payment_id', $providerPaymentId)->update($update);
    }
}
