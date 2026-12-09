<?php

declare(strict_types=1);

namespace App\Modules\Media\Domain;

interface MediaStorageInterface
{
    /** @return array{s3_key: string, url: string} */
    public function upload(string $extension, string $contents): array;
}
