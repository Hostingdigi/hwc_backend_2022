-- HardwareCity: indexes for faster pages. Adds indexes only; no data or column is changed.
-- Works on MySQL and MariaDB (Hostinger: hPanel > Databases > phpMyAdmin).
--
-- 1. Export (back up) the database first.
-- 2. Run STEP 1. If a table already lists an index on the same column(s), delete that line in STEP 2.
-- 3. Run STEP 2 at a quiet time. "Duplicate key name" means that table's indexes are already there.

-- ---------------------------------------------------------------- STEP 1: what exists now
SELECT TABLE_NAME, INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_in_index
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('products','product_options','prod_gallery','product_reviews','fav_products','cart_details',
                     'order_master','order_details','order_payments','order_delivery_info','order_delivery_details',
                     'self_collection_info')
GROUP BY TABLE_NAME, INDEX_NAME
ORDER BY TABLE_NAME, INDEX_NAME;

-- All tables should say InnoDB here:
SELECT TABLE_NAME, ENGINE, TABLE_ROWS FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('products','product_options','prod_gallery','product_reviews','fav_products','cart_details',
                     'order_master','order_details','order_payments','order_delivery_info','order_delivery_details',
                     'self_collection_info');

-- ---------------------------------------------------------------- STEP 2: add the indexes
-- Safe while customers are on the site: LOCK=NONE makes a statement stop with an error, changing
-- nothing, if it could only run by blocking the table. Run STEP 2 in one go.
SET SESSION lock_wait_timeout = 10; -- give up after 10 seconds instead of making visitors wait

-- product page address, category / brand / promotion lists, home page counts
ALTER TABLE `products`
  ADD INDEX `idx_products_uniquekey` (`UniqueKey`),
  ADD INDEX `idx_products_status_types` (`ProdStatus`, `Types`, `Brand`),
  ADD INDEX `idx_products_status_brand` (`ProdStatus`, `Brand`),
  ADD INDEX `idx_products_status_order` (`ProdStatus`, `DisplayOrder`),
  ADD INDEX `idx_products_promo` (`IsPromotion`, `ProdStatus`),
  ALGORITHM=INPLACE, LOCK=NONE;

-- options and extra pictures of a product
ALTER TABLE `product_options` ADD INDEX `idx_product_options_prod` (`Prod`, `Status`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `prod_gallery`    ADD INDEX `idx_prod_gallery_prod` (`ProdId`, `Status`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `product_reviews` ADD INDEX `idx_product_reviews_prod` (`ProdId`),
  ALGORITHM=INPLACE, LOCK=NONE;

-- favourites and cart
ALTER TABLE `fav_products` ADD INDEX `idx_fav_products_cust` (`cust_id`, `prod_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `cart_details`
  ADD INDEX `idx_cart_details_user` (`user_id`),
  ADD INDEX `idx_cart_details_token` (`user_token`),
  ALGORITHM=INPLACE, LOCK=NONE;

-- orders
ALTER TABLE `order_master`           ADD INDEX `idx_order_master_user` (`user_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `order_details`          ADD INDEX `idx_order_details_order` (`order_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `order_payments`         ADD INDEX `idx_order_payments_order` (`order_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `order_delivery_info`    ADD INDEX `idx_order_delivery_info_order` (`order_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `order_delivery_details` ADD INDEX `idx_order_delivery_details_order` (`order_id`),
  ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE `self_collection_info`   ADD INDEX `idx_self_collection_order` (`order_id`),
  ALGORITHM=INPLACE, LOCK=NONE;

-- refresh the statistics MySQL uses to pick an index
ANALYZE TABLE `products`, `product_options`;
