<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure;

final class WebhookSignatureVerifier
{
    public static function verifyStripe(string $payload, string $header, string $secret): bool
    {
        if ($header === '' || $secret === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $segment) {
            $kv = explode('=', trim($segment), 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }
        if (empty($parts['t']) || empty($parts['v1'])) {
            return false;
        }
        $expected = hash_hmac('sha256', $parts['t'].'.'.$payload, $secret);

        return hash_equals($expected, $parts['v1']);
    }

    public static function verifyAdyen(
        string $pspReference,
        string $originalReference,
        string $merchantAccountCode,
        string $merchantReference,
        int $value,
        string $currency,
        string $eventCode,
        string $success,
        string $providedSignature,
        string $secret,
    ): bool {
        if ($providedSignature === '' || $secret === '') {
            return false;
        }
        $escape = static fn (string $v): string => str_replace(['\\', ':'], ['\\\\', '\\:'], $v);
        $signingStr = implode(':', array_map($escape, [
            $pspReference,
            $originalReference,
            $merchantAccountCode,
            $merchantReference,
            (string) $value,
            $currency,
            $eventCode,
            $success,
        ]));
        $expected = base64_encode(hash_hmac('sha256', $signingStr, $secret, true));

        return hash_equals($expected, $providedSignature);
    }
}
