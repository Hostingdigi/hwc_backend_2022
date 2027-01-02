-- Undo of add-indexes.sql: removes only the indexes it added.
ALTER TABLE `products`
  DROP INDEX `idx_products_uniquekey`,
  DROP INDEX `idx_products_status_types`,
  DROP INDEX `idx_products_status_brand`,
  DROP INDEX `idx_products_status_order`,
  DROP INDEX `idx_products_promo`;
ALTER TABLE `product_options`        DROP INDEX `idx_product_options_prod`;
ALTER TABLE `prod_gallery`           DROP INDEX `idx_prod_gallery_prod`;
ALTER TABLE `product_reviews`        DROP INDEX `idx_product_reviews_prod`;
ALTER TABLE `fav_products`           DROP INDEX `idx_fav_products_cust`;
ALTER TABLE `cart_details`           DROP INDEX `idx_cart_details_user`, DROP INDEX `idx_cart_details_token`;
ALTER TABLE `order_master`           DROP INDEX `idx_order_master_user`;
ALTER TABLE `order_details`          DROP INDEX `idx_order_details_order`;
ALTER TABLE `order_payments`         DROP INDEX `idx_order_payments_order`;
ALTER TABLE `order_delivery_info`    DROP INDEX `idx_order_delivery_info_order`;
ALTER TABLE `order_delivery_details` DROP INDEX `idx_order_delivery_details_order`;
ALTER TABLE `self_collection_info`   DROP INDEX `idx_self_collection_order`;
