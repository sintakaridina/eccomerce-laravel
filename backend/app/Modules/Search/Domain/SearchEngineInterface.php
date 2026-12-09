<?php

declare(strict_types=1);

namespace App\Modules\Search\Domain;

interface SearchEngineInterface
{
    public function enabled(): bool;

    /** @param callable(): list<array<string, mixed>> $loader */
    public function ensureSynced(callable $loader): void;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}|null
     */
    public function search(array $filters): ?array;

    /** @param list<array<string, mixed>> $docs */
    public function upsertDocuments(array $docs): void;

    public function deleteDocument(string $id): void;
}
