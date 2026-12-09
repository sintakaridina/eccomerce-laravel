<?php

declare(strict_types=1);

namespace App\Modules\Media\Infrastructure;

use App\Modules\Media\Domain\MediaStorageInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class MinioMediaStorage implements MediaStorageInterface
{
    public function upload(string $extension, string $contents): array
    {
        $key = 'products/'.Str::uuid().($extension !== '' ? '.'.ltrim($extension, '.') : '');
        Storage::disk('s3')->put($key, $contents);
        $publicBase = rtrim((string) config('filesystems.disks.s3.url'), '/');
        $bucket = (string) config('filesystems.disks.s3.bucket');

        return [
            's3_key' => $key,
            'url' => "{$publicBase}/{$bucket}/{$key}",
        ];
    }
}
