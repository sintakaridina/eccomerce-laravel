# ADR-004: Transactional Outbox, Deadlock-Free Inventory & Idempotent Payments

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
Checkout coordinates MySQL inventory/orders, external HTTP calls to Stripe/Adyen, webhook callbacks, and PostgreSQL audit logs. Network retries, concurrent buyers competing for the last item in stock, or duplicate webhook deliveries can cause overselling, deadlocks, or double charges.

## Decision
1. **Deterministic Lock Ordering:** Checkout sorts `variant_id` ascending before `SELECT ... FOR UPDATE` on `inventory`, mathematically eliminating circular wait deadlocks.
2. **Two-Phase Stock Accounting:** `stock_available` moves to `stock_reserved` during checkout; payment success commits (`stock_reserved -= qty`), while failure or 15-minute delayed expiry job releases stock back to `stock_available`.
3. **End-to-End Idempotency:** Required `Idempotency-Key` header enforced in Redis + MySQL `UNIQUE (idempotency_key)` on `orders` and `payments`, plus `UNIQUE (provider, provider_event_id)` on `payment_webhook_events`.
4. **Transactional Outbox:** Order and payment state changes insert into `outbox_events` in the same MySQL transaction; a background poller publishes to Redis Queue for reliable audit logging and notifications.

## Consequences
- **Positive:** Zero overselling under concurrency, zero double charges on retry, and reliable cross-DB event propagation without fragile 2PC distributed transactions.
- **Negative:** Eventual consistency (typically <1s) for PostgreSQL `audit_logs` and requires running a lightweight background worker.
