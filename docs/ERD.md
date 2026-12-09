# Database Schema, ERD & Indexing Guide

This platform uses a **Polyglot Dual-Database Architecture**:
- **PostgreSQL 17 (`catalog_db`)** for read-heavy catalog browsing, dynamic `JSONB` attributes, weighted Full-Text + Fuzzy Search (`tsvector` + `pg_trgm`), and append-only `audit_logs`.
- **MySQL 8.4 InnoDB (`tx_db`)** for ACID transactional core (`users`, `inventory`, `carts`, `orders`, `payments`, `outbox_events`) with deterministic row-level locking (`SELECT ... FOR UPDATE`).

## 1. Entity Relationship Diagram

```mermaid
erDiagram
    CATEGORIES ||--o{ CATEGORIES : "parent_id"
    CATEGORIES ||--o{ PRODUCTS : "has"
    PRODUCTS ||--o{ PRODUCT_VARIANTS : "has"
    PRODUCTS ||--o{ PRODUCT_IMAGES : "has"
    PRODUCT_VARIANTS ||--o{ PRODUCT_IMAGES : "optional"

    USERS ||--o{ USER_ADDRESSES : "owns"
    USERS ||--o{ REFRESH_TOKENS : "sessions"
    USERS ||--o{ CARTS : "has"
    USERS ||--o{ ORDERS : "places"
    CARTS ||--o{ CART_ITEMS : "contains"
    ORDERS ||--o{ ORDER_ITEMS : "contains"
    ORDERS ||--o{ PAYMENTS : "paid_by"

    CATEGORIES {
        uuid id PK
        uuid parent_id FK
        varchar name
        varchar slug UK
        text description
        varchar image_key
        int sort_order
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }

    PRODUCTS {
        uuid id PK
        uuid category_id FK
        varchar name
        varchar slug UK
        text description
        varchar brand
        bigint base_price_cents
        char currency
        varchar status
        jsonb attributes
        tsvector search_vector
        numeric rating_avg
        int rating_count
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at
    }

    PRODUCT_VARIANTS {
        uuid id PK
        uuid product_id FK
        varchar sku UK
        varchar name
        jsonb options
        bigint price_cents
        bigint compare_at_price_cents
        int weight_grams
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }

    PRODUCT_IMAGES {
        uuid id PK
        uuid product_id FK
        uuid variant_id FK
        varchar s3_key
        varchar url
        varchar alt_text
        int sort_order
        boolean is_primary
        timestamptz created_at
    }

    AUDIT_LOGS {
        uuid id PK
        varchar event_type
        uuid actor_id
        varchar entity_type
        uuid entity_id
        jsonb payload
        varchar trace_id
        timestamptz created_at
    }

    USERS {
        char id PK
        varchar email UK
        varchar password_hash
        varchar full_name
        varchar phone
        varchar role
        datetime email_verified_at
        boolean is_active
        datetime created_at
        datetime updated_at
    }

    USER_ADDRESSES {
        char id PK
        char user_id FK
        varchar label
        varchar recipient_name
        varchar phone
        varchar line1
        varchar line2
        varchar city
        varchar state
        varchar postal_code
        char country_code
        boolean is_default_shipping
        boolean is_default_billing
        datetime created_at
        datetime updated_at
    }

    REFRESH_TOKENS {
        char id PK
        char user_id FK
        char token_hash UK
        datetime expires_at
        datetime revoked_at
        varchar user_agent
        varchar ip_address
        datetime created_at
    }

    INVENTORY {
        char variant_id PK
        varchar sku UK
        int stock_available
        int stock_reserved
        bigint version
        datetime updated_at
    }

    CARTS {
        char id PK
        char user_id FK
        varchar session_token UK
        char currency
        varchar status
        datetime expires_at
        datetime created_at
        datetime updated_at
    }

    CART_ITEMS {
        char id PK
        char cart_id FK
        char product_id
        char variant_id
        int quantity
        bigint unit_price_cents
        datetime created_at
        datetime updated_at
    }

    ORDERS {
        char id PK
        varchar order_number UK
        char user_id FK
        varchar status
        char currency
        bigint subtotal_cents
        bigint discount_cents
        bigint tax_cents
        bigint shipping_cents
        bigint total_cents
        json shipping_address_snapshot
        json billing_address_snapshot
        varchar idempotency_key UK
        datetime created_at
        datetime updated_at
    }

    ORDER_ITEMS {
        char id PK
        char order_id FK
        char product_id
        char variant_id
        varchar sku
        varchar product_name
        varchar variant_name
        int quantity
        bigint unit_price_cents
        bigint total_price_cents
        datetime created_at
    }

    PAYMENTS {
        char id PK
        char order_id FK
        varchar provider
        varchar provider_payment_id UK
        varchar status
        bigint amount_cents
        char currency
        varchar idempotency_key UK
        json raw_response
        varchar failure_reason
        datetime paid_at
        datetime created_at
        datetime updated_at
    }

    PAYMENT_WEBHOOK_EVENTS {
        char id PK
        varchar provider
        varchar provider_event_id UK
        varchar event_type
        json payload
        varchar status
        datetime processed_at
        datetime created_at
    }

    OUTBOX_EVENTS {
        char id PK
        varchar aggregate_type
        varchar aggregate_id
        varchar event_type
        json payload
        varchar status
        int retry_count
        datetime available_at
        datetime published_at
        datetime created_at
    }
```

## 2. Index Rationale

### PostgreSQL (`catalog_db`)
| Table | Index | Type | Purpose |
| :--- | :--- | :--- | :--- |
| `products` | `idx_products_search_vector` | `GIN (search_vector)` | Weighted full-text search (`name` A, `brand` B, `description` C) in <10ms |
| `products` | `idx_products_name_trgm` | `GIN (name gin_trgm_ops)` | Typo-tolerant & prefix search fallback via `pg_trgm` |
| `products` | `idx_products_attributes_gin` | `GIN (attributes jsonb_path_ops)` | Fast containment queries (`@>`) for dynamic product facets |
| `products` | `idx_products_catalog_filter` | `BTREE (category_id, status, base_price_cents) WHERE deleted_at IS NULL` | Partial composite index covering category listing + price range filters |
| `products` | `idx_products_newest` | `BTREE (status, created_at DESC) WHERE deleted_at IS NULL` | Fast newest-first pagination without sorting deleted/draft rows |
| `product_variants` | `idx_variants_product_active` | `BTREE (product_id, is_active)` | Instant lookup of active variants on product detail page |
| `product_images` | `idx_images_product_sort` | `BTREE (product_id, is_primary DESC, sort_order ASC)` | Ordered gallery + primary thumbnail retrieval |
| `audit_logs` | `idx_audit_entity`, `idx_audit_trace` | `BTREE` | Operational debugging & compliance lookup by entity or `trace_id` |

### MySQL 8.4 InnoDB (`tx_db`)
| Table | Index | Type | Purpose |
| :--- | :--- | :--- | :--- |
| `inventory` | `PRIMARY (variant_id)`, `UNIQUE (sku)` | Clustered BTREE | Locked via `SELECT ... FOR UPDATE ORDER BY variant_id ASC` to guarantee zero deadlocks |
| `carts` | `UNIQUE (session_token)`, `idx_carts_user_status`, `idx_carts_expiry` | BTREE | Fast guest/auth cart lookup & abandoned cart cleanup |
| `cart_items` | `UNIQUE (cart_id, variant_id)` | BTREE | Atomic upsert (`INSERT ... ON DUPLICATE KEY UPDATE`) |
| `orders` | `UNIQUE (order_number)`, `UNIQUE (idempotency_key)`, `idx_orders_user_created`, `idx_orders_status_created` | BTREE | Idempotent checkout, customer order history, and unpaid order expiry scan |
| `payments` | `UNIQUE (provider_payment_id)`, `UNIQUE (idempotency_key)`, `idx_payments_order_status` | BTREE | Prevents duplicate charges and accelerates webhook lookup |
| `payment_webhook_events` | `UNIQUE (provider, provider_event_id)` | BTREE | Database-enforced webhook deduplication |
| `outbox_events` | `idx_outbox_poll (status, available_at, created_at)` | BTREE | Efficient polling of pending outbox messages |
