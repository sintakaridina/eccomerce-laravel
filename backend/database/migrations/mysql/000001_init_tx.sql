CREATE TABLE IF NOT EXISTS users (
    id CHAR(36) PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(32) NULL,
    role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    email_verified_at DATETIME NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_addresses (
    id CHAR(36) PRIMARY KEY,
    user_id CHAR(36) NOT NULL,
    label VARCHAR(64) NOT NULL,
    recipient_name VARCHAR(120) NOT NULL,
    phone VARCHAR(32) NULL,
    line1 VARCHAR(200) NOT NULL,
    line2 VARCHAR(200) NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NULL,
    postal_code VARCHAR(32) NOT NULL,
    country_code CHAR(2) NOT NULL,
    is_default_shipping BOOLEAN NOT NULL DEFAULT FALSE,
    is_default_billing BOOLEAN NOT NULL DEFAULT FALSE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_addresses_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_addresses_user (user_id, is_default_shipping)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS refresh_tokens (
    id CHAR(36) PRIMARY KEY,
    user_id CHAR(36) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    user_agent VARCHAR(255) NULL,
    ip_address VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_refresh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_refresh_user_exp (user_id, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory (
    variant_id CHAR(36) PRIMARY KEY,
    sku VARCHAR(64) NOT NULL UNIQUE,
    stock_available INT UNSIGNED NOT NULL DEFAULT 0,
    stock_reserved INT UNSIGNED NOT NULL DEFAULT 0,
    version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS carts (
    id CHAR(36) PRIMARY KEY,
    user_id CHAR(36) NULL,
    session_token VARCHAR(64) NULL UNIQUE,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    status ENUM('active', 'converted', 'abandoned') NOT NULL DEFAULT 'active',
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_carts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_carts_user_status (user_id, status),
    INDEX idx_carts_expiry (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cart_items (
    id CHAR(36) PRIMARY KEY,
    cart_id CHAR(36) NOT NULL,
    product_id CHAR(36) NOT NULL,
    variant_id CHAR(36) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price_cents BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cart_items_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
    UNIQUE KEY uq_cart_variant (cart_id, variant_id),
    INDEX idx_cart_items_cart (cart_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id CHAR(36) PRIMARY KEY,
    order_number VARCHAR(32) NOT NULL UNIQUE,
    user_id CHAR(36) NOT NULL,
    status ENUM('pending_payment', 'paid', 'processing', 'shipped', 'delivered', 'cancelled', 'refunded') NOT NULL DEFAULT 'pending_payment',
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    subtotal_cents BIGINT UNSIGNED NOT NULL,
    discount_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    tax_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    shipping_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_cents BIGINT UNSIGNED NOT NULL,
    shipping_address_snapshot JSON NOT NULL,
    billing_address_snapshot JSON NULL,
    idempotency_key VARCHAR(64) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_orders_user_created (user_id, created_at),
    INDEX idx_orders_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id CHAR(36) PRIMARY KEY,
    order_id CHAR(36) NOT NULL,
    product_id CHAR(36) NOT NULL,
    variant_id CHAR(36) NOT NULL,
    sku VARCHAR(64) NOT NULL,
    product_name VARCHAR(200) NOT NULL,
    variant_name VARCHAR(160) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price_cents BIGINT UNSIGNED NOT NULL,
    total_price_cents BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    INDEX idx_order_items_order (order_id),
    INDEX idx_order_items_variant (variant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id CHAR(36) PRIMARY KEY,
    order_id CHAR(36) NOT NULL,
    provider ENUM('stripe', 'adyen') NOT NULL,
    provider_payment_id VARCHAR(128) NOT NULL UNIQUE,
    status ENUM('initiated', 'requires_action', 'succeeded', 'failed', 'refunded', 'cancelled') NOT NULL DEFAULT 'initiated',
    amount_cents BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    idempotency_key VARCHAR(64) NOT NULL UNIQUE,
    raw_response JSON NULL,
    failure_reason VARCHAR(255) NULL,
    paid_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
    INDEX idx_payments_order_status (order_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_webhook_events (
    id CHAR(36) PRIMARY KEY,
    provider ENUM('stripe', 'adyen') NOT NULL,
    provider_event_id VARCHAR(128) NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    payload JSON NOT NULL,
    status ENUM('received', 'processed', 'failed') NOT NULL DEFAULT 'received',
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_webhook_provider_event (provider, provider_event_id),
    INDEX idx_webhook_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS outbox_events (
    id CHAR(36) PRIMARY KEY,
    aggregate_type VARCHAR(64) NOT NULL,
    aggregate_id CHAR(36) NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    payload JSON NOT NULL,
    status ENUM('pending', 'published', 'failed') NOT NULL DEFAULT 'pending',
    retry_count INT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_outbox_poll (status, available_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed initial inventory matching PostgreSQL product_variants
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES
  ('33333333-3333-3333-3333-333333333301', 'SL-WH-BLK', 50, 0, 1),
  ('33333333-3333-3333-3333-333333333302', 'SL-WH-SLV', 35, 0, 1),
  ('33333333-3333-3333-3333-333333333303', 'NW-HD-BLK-M', 100, 0, 1),
  ('33333333-3333-3333-3333-333333333304', 'NW-HD-BLK-L', 80, 0, 1);

-- Nuxt UI Shop (mock.shop) Inventory Seed Data
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('0abe3d67-b3f7-4d01-a705-34164f84bc35', 'HOODIE-OLD-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('735d4f9b-26a2-4074-a17c-c205af9f30df', 'HOODIE-OLD-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('d3a26184-7a09-43ac-a7df-326e08971396', 'HOODIE-OLD-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('73969fd4-d842-4dbb-ae8f-47be7c7ab158', 'HOODIE-OLD-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('d240d74b-9a79-4358-a010-2647f1b9efcc', 'HOODIE-OLD-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('789fec41-aa35-4c4f-a721-1d41973d99fc', 'HOODIE-OLD-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('9ecbd1ad-055b-4c4b-aa39-649189c54650', 'MEN-T-SHIR-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('dbb5e292-258c-4e12-a3fd-aadadd24762e', 'MEN-T-SHIR-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('2cc7673e-505c-408e-a547-c1051f333735', 'MEN-T-SHIR-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('76df9aed-fe71-413f-ac66-720be756e7f6', 'MEN-T-SHIR-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('9ab5060d-e972-4b80-a621-fa591ebe7ea9', 'MEN-T-SHIR-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('ee92356c-e885-4d14-a907-37b1d3b7a5cc', 'MEN-T-SHIR-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('958d0838-965f-4d42-a33f-45cbce3f7955', 'MEN-CREWNE-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('4b097aa9-1aec-4097-a2a7-36f0b431f241', 'MEN-CREWNE-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('3a2559b5-df50-48a6-a652-bdefc1feeee4', 'MEN-CREWNE-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7667ba47-84f7-4060-a130-68cba8b66bf0', 'MEN-CREWNE-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('9136467a-c2d8-417f-aa2e-682e241ef807', 'MEN-CREWNE-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('2f8d2e18-0a7f-4d8a-a819-5759f75357b8', 'MEN-CREWNE-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('c0b5631f-36f6-4d09-af05-57d2d8469758', 'SWEATPANTS-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('83fdba40-d8c6-4f26-ab3a-005f06465242', 'SWEATPANTS-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('0d9d0629-b1df-4e84-a9f0-36efd9566f03', 'SWEATPANTS-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('38e91c49-4c07-4512-ac07-07a9db045d7e', 'SWEATPANTS-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('fdf5d52c-efa8-4a09-a2f6-d94d6ad61cec', 'SWEATPANTS-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('c2834144-11b6-4361-a29a-96c863e44697', 'SWEATPANTS-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('41ca347b-f288-452e-a539-0553a3c7c911', 'SHORTS-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('4d276b86-9917-4581-aa69-ace31d57a23b', 'SHORTS-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('9ee239ae-8f97-4291-a9d3-ff095535b8ba', 'SHORTS-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('4701c001-7854-43dc-a337-477d853f4c0b', 'SHORTS-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('fd8258b3-d357-44bf-a249-cf84fe299448', 'SHORTS-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('051df34e-6b25-406a-a0be-ad4b3e896a53', 'SHORTS-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('5218819b-58fb-45e1-a9a1-13fdd462007a', 'HIGH-TOP-S-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('49ae8e45-8147-4db1-af50-2c60e213d6e8', 'HIGH-TOP-S-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('c5883586-083b-4039-a11e-7e740e1d9fd3', 'HIGH-TOP-S-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('ff1bc1cd-2c8f-47a9-abac-c71bb922efb6', 'HIGH-TOP-S-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('294eb9e7-2bae-4cea-a021-3840b1224b6a', 'HIGH-TOP-S-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('54eb0a55-1830-4093-a265-179559363122', 'WHITE-LEAT-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('d3ccb186-ac8c-482f-a04c-baca88fd43e7', 'WHITE-LEAT-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('8222df3e-0ecf-4b0d-ad00-132c086586fe', 'WHITE-LEAT-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('65431ed5-e596-46e8-a44f-9a658a721480', 'WHITE-LEAT-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('3c12885b-e42e-41dd-a489-22445d035b18', 'WHITE-LEAT-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('8207e497-35a9-4894-ac7d-e13e76778e91', 'GRAY-LEATH-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('0d68cc7d-abbd-491a-a350-5de256680f69', 'GRAY-LEATH-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('ee7da5e1-fee1-4a34-a3b9-533906927f15', 'GRAY-LEATH-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('aa20b347-da14-4159-abf9-3e348559a2d4', 'GRAY-LEATH-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('18cf3343-60c4-4508-a10a-8ff81a3c8b37', 'GRAY-LEATH-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7e4009c4-1cba-4b2b-a0c6-2881c880873a', 'GRAY-LEATH-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('80a1d0f5-ce62-4a66-a481-4735874a81a2', 'WOMEN-CREW-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('876762dc-36d6-4ea0-a2c7-d48c4665a8a5', 'WOMEN-CREW-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('940f2870-92da-4b73-a765-fde1eedb5856', 'WOMEN-CREW-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('18952818-7ef6-48be-ae9e-67c26d095cee', 'WOMEN-CREW-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('1d7de0a0-98fb-4853-a472-9dbc76eaa78e', 'WOMEN-CREW-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('ebb2be88-3556-4214-a9c2-2d9d2fc08295', 'WOMEN-CREW-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('83d4c43e-e9ae-4ff0-a8a1-a2d213182931', 'WOMEN-T-SH-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('07a6bd91-5ea6-4698-a60e-9582a08a28ec', 'WOMEN-T-SH-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('f30356a7-ecbc-46e6-a8ad-3783ccdee438', 'WOMEN-T-SH-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('bedf94e2-d448-4784-aa29-5342ef7c35ae', 'WOMEN-T-SH-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7358ad6f-f284-4bca-a95a-f1fe5f1fa7b5', 'WOMEN-T-SH-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('b62840a5-743a-44a0-a956-be263d11af19', 'WOMEN-T-SH-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('2d15de1e-cc7d-4ff0-abda-fe6d4958dde5', 'WORKOUT-SH-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('e0f1f8b2-7386-454b-aecc-c3268bf879cc', 'WORKOUT-SH-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('88736794-a9b1-42b2-aa46-076778c7f8e0', 'WORKOUT-SH-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('ee285cd0-9049-48d5-a46a-d1a3a67c5c9f', 'WORKOUT-SH-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('5efaae66-aa19-4734-aac8-ee7048fb6046', 'WORKOUT-SH-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('001ed99b-c5d9-477c-a629-322d7602c438', 'WORKOUT-SH-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('cba7f2b3-aa81-4de8-a654-7572833fec76', 'LEGGINGS-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('79e5396a-b0c0-42e8-aab5-2a77f18b4240', 'LEGGINGS-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('8d9207f9-b78d-41fe-a094-69733bf5c36d', 'LEGGINGS-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('1032653d-5157-4d8e-a2ab-afaa841f17f4', 'LEGGINGS-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('17870d68-c03f-40cb-a27e-e4fdaa016a65', 'LEGGINGS-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('d35b4076-6128-41fd-ac41-2f0b4bfd9dee', 'LEGGINGS-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('9bc10af4-a4d7-41ca-a199-f671ed8c4a14', 'HALF-ZIP-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('61a82548-46a4-4fcb-a58c-2f9f74cc7e9c', 'HALF-ZIP-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('059a7b2d-621c-4cfe-ad9b-98ee304d51a8', 'HALF-ZIP-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('734b19cf-3cbf-403e-a9f6-181599ae2382', 'HALF-ZIP-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('4509abe7-b289-4146-aaab-3861398a05d8', 'HALF-ZIP-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('524951fa-397d-40d0-a48f-bd57340dc893', 'HALF-ZIP-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('0d9d543e-4f7d-4111-a0e4-c15fca251f05', 'LIGHT-PUFF-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('14353976-e73b-4e25-a10d-a9bb2d063f94', 'LIGHT-PUFF-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('51e15dc2-4537-4006-a571-b7a317ff4118', 'LIGHT-PUFF-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('c2723069-e3d6-4a04-a871-5693405d26c8', 'LIGHT-PUFF-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('c6e089b9-ec12-4cc9-a8a4-00421c38f208', 'LIGHT-PUFF-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('bc13a3f9-6ef7-4f59-ac09-2d5f51fcec64', 'LIGHT-PUFF-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('5190f1f4-b3a0-4372-afa3-27b0acfcd1e1', 'PUFFER-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7225921a-e8d0-4f05-a758-93e72cb5303e', 'PUFFER-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('6f6ef9a3-beaa-4ce7-a0af-4ea77ad3d62e', 'PUFFER-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('e259950f-c3be-4e65-aabe-b8a3551b1710', 'PUFFER-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('26f6b0cd-be85-443d-ad8f-c216b5cb574a', 'PUFFER-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('a19e9c61-b435-44fd-a8d4-4a0fe4f053ce', 'PUFFER-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('59bf4561-1a80-4cbe-a9a1-1f7b58c792ab', 'PUFFER-JAC-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('45e38566-e582-4a6d-a3e0-b3475819fa53', 'PUFFER-JAC-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('271d9f98-8315-4e49-ad86-2c500b041835', 'PUFFER-JAC-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('a2272039-da61-4425-aaac-4e965a3befd0', 'PUFFER-JAC-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('1fdcdbcb-2b66-43b4-a551-ab2264b85e06', 'PUFFER-JAC-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('e1e19a80-7a4d-4d4c-a10c-cdf6296e72b2', 'PUFFER-JAC-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('3fc9b608-a584-4d66-af56-36c03e2a39cf', 'FRONTPACK-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('f4b0d0e0-34f2-43b2-a00a-51797511c408', 'FRONTPACK-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7f3cff7d-2c4c-4a18-a9d4-1d7d2586a76b', 'FRONTPACK-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('8ed9056e-fe93-4d5d-ae92-374bfd68a9d2', 'FRONTPACK-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('35a35dce-9b89-47ff-a9ca-3277d7a54196', 'FRONTPACK-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('7e1da23e-0569-46d0-af44-acc7dd4df46f', 'BLACK-SUNN-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('384a8694-b32e-4bc8-ad09-6da486b5c704', 'SOFT-COTTO-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('b3651e84-d5bf-4e89-aa7f-b0c7790134ee', 'SOFT-COTTO-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('88af26b5-1a6c-4578-ada8-bffc00e46132', 'SOFT-COTTO-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('2309bf9f-03f5-4727-ac69-177452918759', 'SOFT-COTTO-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('f07c0077-769f-4c42-a96d-5b94119d5d3f', 'CANVAS-SNE-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('06a849c9-74d1-4aa4-ad51-69d1191c17be', 'CANVAS-SNE-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('97552e3e-b844-482c-af30-ace71d0cb3a0', 'CANVAS-SNE-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('f8cf5e2a-56f0-44ab-a7e1-eef7acdc3815', 'CANVAS-SNE-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('4989e04f-3c3c-41d6-aa9b-14d4529500a8', 'CANVAS-SNE-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('97c863af-6182-49bc-a026-86dd87055a46', 'CANVAS-SNE-6', 85, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('45a213b1-0f56-443c-a3e3-ca6738a28bc5', 'SLIDES-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('a18e2a71-22d0-4d66-a9d3-28b6e1b76ca8', 'SLIDES-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('483f60e3-7b2f-48c5-aa2f-90cfaea3557d', 'SLIDES-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('47345b88-7424-42ab-ac87-d5503ea698a0', 'CLEAR-SUNN-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('57122898-4506-494f-af39-8afa9df6f818', 'GRAY-RUNNE-1', 35, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('33989763-a763-408e-aef9-862dd3f0134d', 'GRAY-RUNNE-2', 45, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('def6334a-10fd-478f-a42e-947222d0915f', 'GRAY-RUNNE-3', 55, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('28c63467-414a-4556-a8ba-c5cbd71531f7', 'GRAY-RUNNE-4', 65, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('229826dc-aa7c-4046-a1cb-c4f926ec933d', 'GRAY-RUNNE-5', 75, 0, 1);
INSERT IGNORE INTO inventory (variant_id, sku, stock_available, stock_reserved, version) VALUES ('91542cc8-fac8-47c8-a7bf-387557997ace', 'GRAY-RUNNE-6', 85, 0, 1);

