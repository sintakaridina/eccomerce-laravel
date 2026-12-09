# System Architecture & High-Traffic Engineering Guide

## 1. High-Level Architecture

```mermaid
flowchart LR
    Client["Nuxt UI Shop Frontend"] -->|REST /api/v1| API["API Service (Go / Laravel)"]
    API --> Redis["Redis 7 (Cache, Locks, Rate Limit, Queue)"]
    API --> PG["PostgreSQL 17 (Catalog, Search, Audit)"]
    API --> MySQL["MySQL 8.4 InnoDB (Users, Cart, Inventory, Orders, Payments, Outbox)"]
    API --> MinIO["MinIO S3 Mock (Product Media)"]
    API -->|Circuit Breaker + Retry| PayMock["Payment Sandbox Mock (Stripe & Adyen)"]
    PayMock -->|Signed HMAC Webhooks| API
    Worker["Queue Worker & Outbox Poller"] <--> Redis
    Worker --> MySQL
    Worker --> PG
    API -.-> Sentry["Sentry (Errors & Traces)"]
    Worker -.-> Sentry
```

## 2. Clean / Hexagonal Layer Boundaries
- **Domain**: Pure business entities (`Product`, `Cart`, `Order`, `Payment`, `Money`), invariants, and repository/gateway interfaces. Zero framework or database dependencies.
- **Application**: Use cases orchestrating repositories, cache invalidation, idempotency, and transactions.
- **Infrastructure**: Concrete adapters (`pgx`/`PDO pgsql`, `sqlx`/`PDO mysql`, `go-redis`/`phpredis`, AWS S3 SDK for MinIO, Stripe & Adyen HTTP clients with circuit breaker, Sentry, JSON logger).
- **Delivery**: HTTP router, validation, middlewares (`RequestID`, `StructuredLogger`, `JWTAuth`, `RateLimiter`, `Idempotency`, `SentryRecover`), and RFC 7807 error formatting.

## 3. High-Traffic Caching Strategy (Redis 7)
1. **Versioned Namespace Invalidation**: Catalog keys include a monotonically increasing version (`v{ver}:prod:slug:{slug}`, `v{ver}:cat:tree`, `v{ver}:search:{sha256}`). Any write to products or categories executes `INCR catalog:version` in $O(1)$, avoiding `KEYS *` scans.
2. **Anti-Stampede**: Concurrent cache misses on hot products are coalesced via in-process `singleflight` (Go) / Redis distributed mutex lock (Laravel) so only 1 request queries PostgreSQL.
3. **Anti-Avalanche (TTL Jitter)**: All cache TTLs add ±15% random jitter so keys never expire simultaneously.
4. **Anti-Penetration (Negative Caching)**: Non-existent slugs are cached as `__NULL__` for 30 seconds.
5. **Distributed Rate Limiting**: Atomic Redis sliding-window counters guard `/auth/*` (10 req/min), `/search` (120 req/min), and `/checkout` (15 req/min).

## 4. Concurrency, Reliability & Payment Safety
- **Deadlock-Free Stock Reservation**: Checkout sorts cart `variant_id`s ascending before executing `SELECT ... FOR UPDATE` on MySQL `inventory`, ensuring uniform lock acquisition order across concurrent transactions.
- **Idempotency**: `Idempotency-Key` header is enforced both at the Redis layer (fast duplicate detection) and MySQL `UNIQUE (idempotency_key)` constraint (durability).
- **Resilient External Calls**: Stripe and Adyen clients enforce a 5s timeout, exponential backoff retries on transient 5xx/network errors (safe because idempotency keys are forwarded), and a circuit breaker (opens after 5 consecutive failures for 30s).
- **Webhook Security & Idempotency**: Every Stripe (`Stripe-Signature`) and Adyen (`hmacSignature`) webhook is verified using constant-time HMAC-SHA256 comparison and recorded in `payment_webhook_events` (`UNIQUE (provider, provider_event_id)`).
- **Unpaid Order Expiry**: Every newly created order enqueues a 15-minute delayed job in Redis that automatically releases `stock_reserved` back to `stock_available` if payment is not completed.

## 5. Observability & CI/CD
- **Logging**: Structured JSON logs with `trace_id`, `request_id`, `user_id`, `method`, `path`, `status`, `latency_ms`, and automatic redaction of credentials/tokens.
- **Monitoring**: Sentry SDK wired into API, Worker, and Nuxt frontend (active when `SENTRY_DSN` is set).
- **CI/CD**: Multi-stage Dockerfiles (non-root) + Declarative `Jenkinsfile` running lint, unit tests, ephemeral Docker integration tests, image build, and gated deployment.
