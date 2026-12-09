# ADR-006: Dedicated Meilisearch Engine with PostgreSQL Fallback

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
High-traffic e-commerce search benefits from instant, typo-tolerant, prefix-matched search with facet filtering and sub-5ms query latency under heavy read load, while keeping PostgreSQL free for structured catalog queries.

## Decision
We integrate **Meilisearch (`v1.13`)** as the primary search engine behind `/api/v1/search` in both `ecommerce-go` and `ecommerce-laravel`, fronted by Redis versioned search caching:
- **Index Configuration:** `products` index with `searchableAttributes: [name, brand, description, category_slug]`, `filterableAttributes: [category_slug, base_price_cents]`, `sortableAttributes: [base_price_cents, rating_avg, created_at_unix]`.
- **Automatic Sync:** Active PostgreSQL catalog documents are automatically indexed on startup / first search and updated on admin mutations.
- **Graceful Degradation:** If Meilisearch is unavailable or unconfigured (e.g., isolated tests), `CatalogService` transparently falls back to PostgreSQL `tsvector` + `pg_trgm` hybrid search.

## Consequences
- **Positive:** Instant typo-tolerant search with minimal operational overhead and zero downtime if Meilisearch restarts.
- **Negative:** Adds one lightweight container (`getmeili/meilisearch:v1.13`) to `docker-compose.yml`.
