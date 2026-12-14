-- ============================================================
-- Shantilal & Son's - Online Vegetable Shopping, Home Delivery & Shop Pickup
-- MySQL / MariaDB Database Schema & Initial Seed Data
-- Import this file using phpMyAdmin in XAMPP
-- ============================================================

CREATE DATABASE IF NOT EXISTS `fresh_veggies`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `fresh_veggies`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `admins`;
DROP TABLE IF EXISTS `settings`;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. Admins Table
-- ------------------------------------------------------------
CREATE TABLE `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(50) NOT NULL DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Customers Table
-- ------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `address_line` VARCHAR(255) DEFAULT NULL,
  `landmark` VARCHAR(150) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `pincode` VARCHAR(10) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_email` (`email`),
  UNIQUE KEY `uq_customers_mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Categories Table
-- ------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `icon` VARCHAR(30) NOT NULL DEFAULT '🥬',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Products (Vegetables) Table
-- ------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `local_name` VARCHAR(150) DEFAULT NULL,
  `slug` VARCHAR(170) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `unit_type` ENUM('weight', 'piece', 'both') NOT NULL DEFAULT 'weight',
  `price_per_kg` DECIMAL(10,2) DEFAULT NULL,
  `price_500g` DECIMAL(10,2) DEFAULT NULL,
  `price_per_piece` DECIMAL(10,2) DEFAULT NULL,
  `piece_weight_kg` DECIMAL(6,3) NOT NULL DEFAULT 0.500,
  `stock_qty` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `low_stock_threshold` DECIMAL(10,2) NOT NULL DEFAULT 5.00,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_active_featured` (`is_active`, `is_featured`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. Orders Table
-- ------------------------------------------------------------
CREATE TABLE `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(35) NOT NULL,
  `customer_id` INT UNSIGNED NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_mobile` VARCHAR(15) NOT NULL,
  `delivery_address` TEXT NOT NULL,
  `delivery_city` VARCHAR(100) NOT NULL,
  `delivery_pincode` VARCHAR(10) NOT NULL,
  `delivery_type` VARCHAR(20) NOT NULL DEFAULT 'home_delivery',
  `area_locality` VARCHAR(120) NOT NULL DEFAULT '',
  `requested_delivery_date` DATE DEFAULT NULL,
  `requested_delivery_time` VARCHAR(20) DEFAULT NULL,
  `service_area_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `order_notes` VARCHAR(255) DEFAULT NULL,
  `subtotal` DECIMAL(10,2) NOT NULL,
  `delivery_charge` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(10,2) NOT NULL,
  `payment_method` ENUM('cod', 'online') NOT NULL,
  `payment_status` ENUM('pending', 'paid', 'failed', 'cod_pending', 'pending_verification') NOT NULL DEFAULT 'pending',
  `order_status` ENUM('Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `stock_deducted` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_number` (`order_number`),
  KEY `idx_orders_customer` (`customer_id`),
  KEY `idx_orders_status` (`order_status`),
  KEY `idx_orders_created` (`created_at`),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. Order Items Table
-- ------------------------------------------------------------
CREATE TABLE `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `product_name` VARCHAR(150) NOT NULL,
  `unit_label` VARCHAR(30) NOT NULL,
  `unit_code` ENUM('kg', '500g', 'piece') NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `stock_consumed` DECIMAL(10,2) NOT NULL,
  `line_total` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. Payments Table
-- ------------------------------------------------------------
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `gateway` VARCHAR(50) NOT NULL DEFAULT 'sandbox_upi',
  `gateway_mode` ENUM('test', 'live') NOT NULL DEFAULT 'test',
  `gateway_order_id` VARCHAR(120) DEFAULT NULL,
  `gateway_payment_id` VARCHAR(120) DEFAULT NULL,
  `gateway_signature` VARCHAR(255) DEFAULT NULL,
  `upi_reference` VARCHAR(100) DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `currency` VARCHAR(10) NOT NULL DEFAULT 'INR',
  `status` ENUM('initiated', 'verified', 'failed', 'pending_verification', 'cod_pending') NOT NULL DEFAULT 'initiated',
  `raw_response` TEXT DEFAULT NULL,
  `verified_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  KEY `idx_payments_gateway_order` (`gateway_order_id`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. Store Settings Table
-- ------------------------------------------------------------
CREATE TABLE `settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Seed Data: Store Settings
-- ------------------------------------------------------------
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('store_settings_v2', '1'),
('store_name', 'Shantilal & Son''s'),
('business_type', 'Fresh Vegetable Shop'),
('store_tagline', 'Fresh Sabzi, Fresh Life'),
('shop_description', 'Fresh Sabzi, Fresh Life — Fresh daily vegetables with Home Delivery & Shop Pickup in Vastrapur, Ahmedabad.'),
('whatsapp_number', '919898150223'),
('store_phone', '9898150223'),
('alternate_phone', ''),
('store_email', 'shantilalsveggies@gmail.com'),
('shop_number', 'Shop No. 1'),
('building_name', 'Amar Complex'),
('road_name', 'Sandesh Press Road'),
('landmark_1', 'Magson Store'),
('landmark_2', 'Seema Tailor'),
('opposite_landmark', 'Jivabhai Tower'),
('area', 'Vastrapur'),
('city', 'Ahmedabad'),
('state', 'Gujarat'),
('pincode', '380015'),
('country', 'India'),
('store_address', 'Shop No. 1, Amar Complex, Sandesh Press Road, Near Magson Store & Seema Tailor, Opposite Jivabhai Tower, Vastrapur, Ahmedabad, Gujarat – 380015, India.'),
('google_maps_url', ''),
('google_maps_embed_url', ''),
('show_phone', '1'),
('show_email', '1'),
('show_address', '1'),
('show_whatsapp', '1'),
('show_location_button', '1'),
('delivery_charge', '30.00'),
('free_delivery_above', '499.00'),
('upi_id', 'shantilalsons@upi'),
('upi_merchant_name', 'Shantilal & Son''s'),
('min_lead_hours', '2.5'),
('service_areas', 'Vastrapur, Bodakdev, Satellite, Thaltej, Gurukul, Memnagar, Navrangpura, Prahlad Nagar, Ambawadi, Paldi, Gulbai Tekra, Judges Bungalow, Drive-In Road, Sola, Science City, Ghatlodia, Naranpura, Usmanpura, Vasna, Shyamal, Jodhpur, SG Highway (Vastrapur-Thaltej)'),
('payment_gateway_mode', 'test'),
('razorpay_key_id', ''),
('razorpay_key_secret', '');

-- ------------------------------------------------------------
-- Seed Data: Categories
-- ------------------------------------------------------------
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `icon`, `sort_order`, `is_active`) VALUES
(1, 'Daily Essentials', 'daily-essentials', 'Everyday kitchen staples like tomato, potato & onion', '🍅', 1, 1),
(2, 'Leafy Greens', 'leafy-greens', 'Freshly cut spinach, methi & coriander leaves', '🥬', 2, 1),
(3, 'Roots & Tubers', 'roots-tubers', 'Crisp carrots, radish, beetroot & ginger', '🥕', 3, 1),
(4, 'Gourds & Pods', 'gourds-pods', 'Tender bhindi, lauki, green peas & brinjal', '🫛', 4, 1),
(5, 'Salad & Exotic', 'salad-exotic', 'Crunchy cucumbers, capsicum & cauliflower', '🥒', 5, 1),
(6, 'Herbs & Chillies', 'herbs-chillies', 'Aromatic dhaniya, green chillies & ginger', '🌶️', 6, 1);

-- ------------------------------------------------------------
-- Seed Data: Fresh Vegetables (Prices in INR per kg, 500g, and/or per piece)
-- ------------------------------------------------------------
INSERT INTO `products`
(`category_id`, `name`, `local_name`, `slug`, `description`, `image`, `unit_type`, `price_per_kg`, `price_500g`, `price_per_piece`, `piece_weight_kg`, `stock_qty`, `low_stock_threshold`, `is_featured`, `is_active`)
VALUES
(1, 'Desi Red Tomato', 'Tamatar', 'desi-red-tomato', 'Juicy farm-picked red tomatoes ideal for curries, rasam, and salads.', 'assets/images/tomato.jpg', 'weight', 38.00, 20.00, NULL, 0.500, 45.00, 8.00, 1, 1),
(1, 'Red Indian Onion', 'Pyaaz / Kanda', 'red-indian-onion', 'Crisp Nashik red onions with rich flavour for everyday Indian cooking.', 'assets/images/onion.jpg', 'weight', 42.00, 22.00, NULL, 0.500, 60.00, 10.00, 1, 1),
(1, 'Fresh Farm Potato', 'Aloo', 'fresh-farm-potato', 'Clean, thin-skinned new crop potatoes perfect for sabzi, parathas, and fries.', 'assets/images/potato.jpg', 'weight', 32.00, 17.00, NULL, 0.500, 75.00, 10.00, 1, 1),
(2, 'Organic Spinach', 'Palak', 'organic-spinach', 'Tender, triple-washed green spinach bunches harvested at dawn.', 'assets/images/spinach.jpg', 'both', 60.00, 32.00, 20.00, 0.250, 25.00, 5.00, 1, 1),
(5, 'Fresh Cauliflower', 'Phool Gobi', 'fresh-cauliflower', 'Tight, creamy-white florets wrapped in crisp green leaves.', 'assets/images/cauliflower.jpg', 'piece', NULL, NULL, 40.00, 1.000, 30.00, 6.00, 1, 1),
(4, 'Tender Okra', 'Bhindi', 'tender-okra', 'Young, snap-fresh green bhindi pods free from seeds.', 'assets/images/okra.svg', 'weight', 56.00, 29.00, NULL, 0.500, 28.00, 5.00, 1, 1),
(3, 'Sweet Red Carrot', 'Gajar', 'sweet-red-carrot', 'Crunchy, naturally sweet carrots rich in beta-carotene.', 'assets/images/carrot.svg', 'weight', 52.00, 28.00, NULL, 0.500, 32.00, 5.00, 1, 1),
(4, 'Purple Bharta Brinjal', 'Baingan', 'purple-bharta-brinjal', 'Glossy, tender purple brinjals ideal for baingan bharta and curries.', 'assets/images/brinjal.svg', 'both', 48.00, 25.00, 26.00, 0.500, 22.00, 5.00, 0, 1),
(6, 'Fresh Coriander Bunch', 'Hara Dhaniya', 'fresh-coriander-bunch', 'Fragrant green coriander bunches for garnishing and fresh chutneys.', 'assets/images/coriander.svg', 'piece', NULL, NULL, 15.00, 1.000, 40.00, 8.00, 1, 1),
(4, 'Tender Bottle Gourd', 'Lauki / Dudhi', 'tender-bottle-gourd', 'Soft, hydrating bottle gourd great for daily dal, sabzi, and juice.', 'assets/images/bottle-gourd.svg', 'both', 36.00, 19.00, 30.00, 0.750, 18.00, 4.00, 0, 1),
(5, 'Green Bell Pepper', 'Shimla Mirch', 'green-bell-pepper', 'Crunchy, glossy green capsicum ideal for stir-fries and paneer dishes.', 'assets/images/capsicum.svg', 'weight', 76.00, 40.00, NULL, 0.500, 16.00, 4.00, 0, 1),
(6, 'Spicy Green Chilli', 'Hari Mirch', 'spicy-green-chilli', 'Aromatic, fiery green chillies handpicked for authentic tadka.', 'assets/images/green-chilli.svg', 'weight', 90.00, 48.00, NULL, 0.500, 12.00, 3.00, 0, 1),
(3, 'Fresh Ginger', 'Adrak', 'fresh-ginger', 'Zesty, aromatic fresh ginger roots for masala chai and curries.', 'assets/images/ginger.svg', 'weight', 120.00, 65.00, NULL, 0.500, 15.00, 3.00, 0, 1),
(5, 'Crisp Green Cucumber', 'Kheera', 'crisp-green-cucumber', 'Cooling, seedless-style salad cucumbers picked fresh daily.', 'assets/images/cucumber.svg', 'weight', 44.00, 23.00, NULL, 0.500, 24.00, 5.00, 0, 1),
(4, 'Sweet Green Peas', 'Matar', 'sweet-green-peas', 'Plump green pea pods bursting with natural sweetness.', 'assets/images/green-peas.svg', 'weight', 84.00, 44.00, NULL, 0.500, 0.00, 5.00, 0, 1);
