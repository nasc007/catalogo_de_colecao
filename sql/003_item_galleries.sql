-- Apply once after 002_multi_user_auth.sql.
-- Existing single-image paths are preserved as the first photo for each item.

ALTER TABLE items
    ADD UNIQUE KEY uq_items_owner_id (user_id, id);

CREATE TABLE item_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_item_images_position (user_id, item_id, position),
    KEY idx_item_images_owner_item (user_id, item_id),
    CONSTRAINT chk_item_images_position CHECK (position BETWEEN 1 AND 5),
    CONSTRAINT fk_item_images_item_owner
        FOREIGN KEY (user_id, item_id) REFERENCES items (user_id, id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET=utf8mb4
  COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO item_images (user_id, item_id, position, image_path)
SELECT user_id, id, 1, image_path
FROM items
WHERE image_path IS NOT NULL;

ALTER TABLE items
    DROP COLUMN image_path;
