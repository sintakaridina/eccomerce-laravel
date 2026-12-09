<?php

declare(strict_types=1);

namespace App\Modules\Search\Infrastructure;

use App\Modules\Search\Domain\SearchEngineInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

final class MeilisearchClient implements SearchEngineInterface
{
    private const INDEX = 'products';

    private const SYNCED_CACHE_KEY = 'meili:products:synced';

    public function __construct(
        private readonly string $host,
        private readonly string $apiKey,
    ) {}

    public function enabled(): bool
    {
        return trim($this->host) !== '';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function buildPayload(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $query = trim((string) ($filters['q'] ?? ''));
        $category = trim((string) ($filters['category'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'relevance');
        $minPrice = isset($filters['min_price']) && $filters['min_price'] !== '' ? (int) $filters['min_price'] : null;
        $maxPrice = isset($filters['max_price']) && $filters['max_price'] !== '' ? (int) $filters['max_price'] : null;

        $exprs = [];
        if ($category !== '') {
            $safeCat = str_replace('"', '', $category);
            $exprs[] = "category_slug = \"{$safeCat}\"";
        }
        if ($minPrice !== null) {
            $exprs[] = "base_price_cents >= {$minPrice}";
        }
        if ($maxPrice !== null) {
            $exprs[] = "base_price_cents <= {$maxPrice}";
        }

        $payload = [
            'q' => $query,
            'page' => $page,
            'hitsPerPage' => $perPage,
        ];
        if ($exprs !== []) {
            $payload['filter'] = implode(' AND ', $exprs);
        }

        $sortMap = match ($sort) {
            'price_asc' => ['base_price_cents:asc'],
            'price_desc' => ['base_price_cents:desc'],
            'rating' => ['rating_avg:desc'],
            'newest' => ['created_at_unix:desc'],
            default => null,
        };
        if ($sortMap !== null) {
            $payload['sort'] = $sortMap;
        }

        return $payload;
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $loader
     */
    public function ensureSynced(callable $loader): void
    {
        if (! $this->enabled()) {
            return;
        }
        try {
            if (Redis::get(self::SYNCED_CACHE_KEY) === '1') {
                return;
            }
        } catch (\Throwable) {
        }

        $this->configureIndex();
        $docs = $loader();
        if ($docs !== []) {
            $this->upsertDocuments($docs);
            try {
                Redis::setex(self::SYNCED_CACHE_KEY, 600, '1');
            } catch (\Throwable) {
            }
        }
    }

    public function configureIndex(): void
    {
        $this->http()->patch($this->url('/indexes/'.self::INDEX.'/settings'), [
            'searchableAttributes' => ['name', 'brand', 'description', 'category_slug'],
            'filterableAttributes' => ['category_slug', 'base_price_cents'],
            'sortableAttributes' => ['base_price_cents', 'rating_avg', 'created_at_unix'],
        ]);
    }

    /** @param list<array<string, mixed>> $docs */
    public function upsertDocuments(array $docs): void
    {
        if (! $this->enabled() || $docs === []) {
            return;
        }
        $this->http()->post($this->url('/indexes/'.self::INDEX.'/documents?primaryKey=id'), $docs);
    }

    public function deleteDocument(string $id): void
    {
        if (! $this->enabled()) {
            return;
        }
        $this->http()->delete($this->url('/indexes/'.self::INDEX.'/documents/'.$id));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}|null
     */
    public function search(array $filters): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        try {
            $resp = $this->http()->post($this->url('/indexes/'.self::INDEX.'/search'), self::buildPayload($filters));
            if (! $resp->successful()) {
                return null;
            }
            /** @var array<string, mixed> $json */
            $json = $resp->json();
            $hits = is_array($json['hits'] ?? null) ? $json['hits'] : [];
            $total = (int) ($json['totalHits'] ?? count($hits));
            $page = max(1, (int) ($json['page'] ?? ($filters['page'] ?? 1)));
            $perPage = max(1, (int) ($json['hitsPerPage'] ?? ($filters['per_page'] ?? 20)));

            return [
                'data' => $hits,
                'meta' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => (int) ($json['totalPages'] ?? ceil($total / $perPage)),
                ],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function url(string $path): string
    {
        return rtrim($this->host, '/').$path;
    }

    private function http(): PendingRequest
    {
        $req = Http::timeout(3);
        if ($this->apiKey !== '') {
            $req = $req->withToken($this->apiKey);
        }

        return $req;
    }
}
