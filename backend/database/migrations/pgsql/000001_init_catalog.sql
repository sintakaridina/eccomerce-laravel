CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

CREATE TABLE IF NOT EXISTS categories (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    parent_id UUID NULL REFERENCES categories(id) ON DELETE SET NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL UNIQUE,
    description TEXT NOT NULL DEFAULT '',
    image_key VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_categories_parent_sort
    ON categories (parent_id, sort_order)
    WHERE is_active = TRUE;

CREATE TABLE IF NOT EXISTS products (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    category_id UUID NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL UNIQUE,
    description TEXT NOT NULL DEFAULT '',
    brand VARCHAR(120) NOT NULL DEFAULT '',
    base_price_cents BIGINT NOT NULL CHECK (base_price_cents >= 0),
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    status VARCHAR(24) NOT NULL DEFAULT 'active' CHECK (status IN ('draft', 'active', 'archived')),
    attributes JSONB NOT NULL DEFAULT '{}'::jsonb,
    search_vector TSVECTOR GENERATED ALWAYS AS (
        setweight(to_tsvector('english', coalesce(name, '')), 'A') ||
        setweight(to_tsvector('english', coalesce(brand, '')), 'B') ||
        setweight(to_tsvector('english', coalesce(description, '')), 'C')
    ) STORED,
    rating_avg NUMERIC(3,2) NOT NULL DEFAULT 0.00,
    rating_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    deleted_at TIMESTAMPTZ NULL
);

CREATE INDEX IF NOT EXISTS idx_products_search_vector ON products USING GIN (search_vector);
CREATE INDEX IF NOT EXISTS idx_products_name_trgm ON products USING GIN (name gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_products_attributes_gin ON products USING GIN (attributes jsonb_path_ops);
CREATE INDEX IF NOT EXISTS idx_products_catalog_filter
    ON products (category_id, status, base_price_cents)
    WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_products_newest
    ON products (status, created_at DESC)
    WHERE deleted_at IS NULL;

CREATE TABLE IF NOT EXISTS product_variants (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    product_id UUID NOT NULL REFERENCES products(id) ON DELETE CASCADE,
    sku VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    options JSONB NOT NULL DEFAULT '{}'::jsonb,
    price_cents BIGINT NOT NULL CHECK (price_cents >= 0),
    compare_at_price_cents BIGINT NULL,
    weight_grams INT NOT NULL DEFAULT 0,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_variants_product_active ON product_variants (product_id, is_active);
CREATE INDEX IF NOT EXISTS idx_variants_options_gin ON product_variants USING GIN (options jsonb_path_ops);

CREATE TABLE IF NOT EXISTS product_images (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    product_id UUID NOT NULL REFERENCES products(id) ON DELETE CASCADE,
    variant_id UUID NULL REFERENCES product_variants(id) ON DELETE SET NULL,
    s3_key VARCHAR(255) NOT NULL,
    url VARCHAR(512) NOT NULL,
    alt_text VARCHAR(200) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_images_product_sort
    ON product_images (product_id, is_primary DESC, sort_order ASC);

CREATE TABLE IF NOT EXISTS audit_logs (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    event_type VARCHAR(80) NOT NULL,
    actor_id UUID NULL,
    entity_type VARCHAR(64) NOT NULL,
    entity_id UUID NOT NULL,
    payload JSONB NOT NULL DEFAULT '{}'::jsonb,
    trace_id VARCHAR(64) NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_audit_entity ON audit_logs (entity_type, entity_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_audit_trace ON audit_logs (trace_id);

-- Initial Seed Data (Idempotent)
INSERT INTO categories (id, name, slug, description, sort_order) VALUES
  ('11111111-1111-1111-1111-111111111101', 'Electronics', 'electronics', 'Modern gadgets and audio gear', 1),
  ('11111111-1111-1111-1111-111111111102', 'Apparel', 'apparel', 'Minimalist everyday clothing', 2)
ON CONFLICT (slug) DO NOTHING;

INSERT INTO products (id, category_id, name, slug, description, brand, base_price_cents, currency, status, attributes, rating_avg, rating_count) VALUES
  ('22222222-2222-2222-2222-222222222201', '11111111-1111-1111-1111-111111111101', 'Studio Wireless Headphones', 'studio-wireless-headphones', 'Active noise cancelling over-ear headphones with 40h battery life.', 'SonicLab', 24900, 'USD', 'active', '{"color":"Matte Black","wireless":true}', 4.80, 128),
  ('22222222-2222-2222-2222-222222222202', '11111111-1111-1111-1111-111111111102', 'Heavyweight Cotton Hoodie', 'heavyweight-cotton-hoodie', '450gsm organic brushed cotton hoodie crafted for daily comfort.', 'NordicWear', 8900, 'USD', 'active', '{"material":"Organic Cotton","fit":"Relaxed"}', 4.65, 64)
ON CONFLICT (slug) DO NOTHING;

INSERT INTO product_variants (id, product_id, sku, name, options, price_cents, weight_grams) VALUES
  ('33333333-3333-3333-3333-333333333301', '22222222-2222-2222-2222-222222222201', 'SL-WH-BLK', 'Matte Black', '{"color":"Black"}', 24900, 320),
  ('33333333-3333-3333-3333-333333333302', '22222222-2222-2222-2222-222222222201', 'SL-WH-SLV', 'Silver', '{"color":"Silver"}', 25900, 320),
  ('33333333-3333-3333-3333-333333333303', '22222222-2222-2222-2222-222222222202', 'NW-HD-BLK-M', 'Black / M', '{"color":"Black","size":"M"}', 8900, 580),
  ('33333333-3333-3333-3333-333333333304', '22222222-2222-2222-2222-222222222202', 'NW-HD-BLK-L', 'Black / L', '{"color":"Black","size":"L"}', 8900, 610)
ON CONFLICT (sku) DO NOTHING;
