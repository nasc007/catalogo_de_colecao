-- Apply only to databases created with the original 001_initial_schema.sql.
-- The original tables must be empty; backfill ownership explicitly if they contain data.

CREATE TEMPORARY TABLE _catalogo_auth_migration_guard (
    guard_id TINYINT NOT NULL PRIMARY KEY
);
INSERT INTO _catalogo_auth_migration_guard VALUES (1);
INSERT INTO _catalogo_auth_migration_guard
    SELECT 1
    WHERE EXISTS (SELECT 1 FROM items LIMIT 1)
       OR EXISTS (SELECT 1 FROM categories LIMIT 1)
       OR EXISTS (SELECT 1 FROM locations LIMIT 1);
DROP TEMPORARY TABLE _catalogo_auth_migration_guard;

CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NULL,
    google_sub VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_google_sub (google_sub),
    CONSTRAINT chk_users_auth_method
        CHECK (password_hash IS NOT NULL OR google_sub IS NOT NULL)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE auth_rate_limits (
    bucket_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_started_at DATETIME NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (bucket_key),
    KEY idx_auth_rate_limits_window (window_started_at)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE categories
    DROP INDEX uq_categories_slug,
    ADD COLUMN user_id BIGINT UNSIGNED NOT NULL AFTER id,
    ADD UNIQUE KEY uq_categories_id_owner (id, user_id),
    ADD UNIQUE KEY uq_categories_owner_slug (user_id, slug),
    ADD UNIQUE KEY uq_categories_owner_name (user_id, name),
    ADD KEY idx_categories_owner (user_id),
    ADD CONSTRAINT fk_categories_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE;

ALTER TABLE locations
    DROP INDEX uq_locations_name,
    ADD COLUMN user_id BIGINT UNSIGNED NOT NULL AFTER id,
    ADD UNIQUE KEY uq_locations_id_owner (id, user_id),
    ADD UNIQUE KEY uq_locations_owner_name (user_id, name),
    ADD KEY idx_locations_owner (user_id),
    ADD CONSTRAINT fk_locations_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE;

ALTER TABLE items
    DROP FOREIGN KEY fk_items_category,
    DROP FOREIGN KEY fk_items_location,
    DROP INDEX uq_items_sku,
    DROP INDEX idx_items_category,
    DROP INDEX idx_items_location,
    DROP INDEX idx_items_condition,
    DROP INDEX idx_items_purchase_date,
    DROP INDEX idx_items_created_at,
    ADD COLUMN user_id BIGINT UNSIGNED NOT NULL AFTER id,
    ADD UNIQUE KEY uq_items_owner_sku (user_id, sku),
    ADD KEY idx_items_category_owner (category_id, user_id),
    ADD KEY idx_items_location_owner (location_id, user_id),
    ADD KEY idx_items_owner_condition (user_id, condition_status),
    ADD KEY idx_items_owner_purchase_date (user_id, purchase_date),
    ADD KEY idx_items_owner_created (user_id, created_at),
    ADD CONSTRAINT fk_items_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    ADD CONSTRAINT fk_items_category_owner
        FOREIGN KEY (category_id, user_id) REFERENCES categories (id, user_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT fk_items_location_owner
        FOREIGN KEY (location_id, user_id) REFERENCES locations (id, user_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;
