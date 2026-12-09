# ADR-001: Polyglot Dual-Database Persistence (PostgreSQL + MySQL)

- **Status:** Accepted
- **Date:** 2026-12-09

## Context
An e-commerce platform has two sharply contrasting data workloads:
1. **Catalog & Search** (90%+ reads): Rich semi-structured product attributes (`JSONB`), full-text weighted search (`tsvector`), fuzzy typo tolerance (`pg_trgm`), and append-only audit logs.
2. **Transactional Core** (write-heavy, high contention): Customer accounts, shopping carts, inventory reservations, orders, payments, and webhook deduplication requiring strict ACID transactions and predictable row-level locking.

## Decision
We split persistence into two purpose-built relational databases in both repositories:
- **PostgreSQL 17 (`catalog_db`)** for `categories`, `products`, `product_variants`, `product_images`, and `audit_logs`.
- **MySQL 8.4 InnoDB (`tx_db`)** for `users`, `user_addresses`, `refresh_tokens`, `inventory`, `carts`, `cart_items`, `orders`, `order_items`, `payments`, `payment_webhook_events`, and `outbox_events`.

Cross-database consistency is handled asynchronously via the Transactional Outbox Pattern (see ADR-004).

## Consequences
- **Positive:** Eliminates the need for an external search cluster (Elasticsearch) at baseline while delivering <10ms GIN full-text search; isolates hot checkout row locks from catalog reads; lets each database scale vertically/read-replica independently.
- **Negative:** No cross-DB foreign keys (enforced at application boundary via UUID references); requires managing two migration sets and connection pools.
