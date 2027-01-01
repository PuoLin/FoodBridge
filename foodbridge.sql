-- ============================================================================
-- FoodBridge — Shared Database Schema & Sample Seed Data
-- SDG 2: Zero Hunger & SDG 12: Responsible Consumption
--
-- LOCAL XAMPP IMPORT:
--   Import directly in phpMyAdmin (creates and selects the `foodbridge` database).
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `foodbridge`
-- For make sure all uni char can be store correctly in local&online host. 
  CHARACTER SET utf8mb4
  -- case-insensitive ("ci") sorting and searching
  COLLATE utf8mb4_unicode_ci;

USE `foodbridge`;

-- Drop child tables first for clean re-imports during development
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `event_volunteers`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `claims`;
DROP TABLE IF EXISTS `foods`;
DROP TABLE IF EXISTS `hubs`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- User table
-- ============
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `full_name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL unique,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `role` ENUM('admin', 'user') NOT NULL DEFAULT 'user',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2. HUBS (Community food hubs and coordinates)
-- =======================================
CREATE TABLE `hubs` (
  `hub_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `hub_name` VARCHAR(150) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `state` VARCHAR(100) NOT NULL,
  `latitude` DECIMAL(10, 7) DEFAULT NULL,
  `longitude` DECIMAL(10, 7) DEFAULT NULL,
  `operating_hours` VARCHAR(120) NOT NULL,
  `contact_phone` VARCHAR(20) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `status` ENUM('Open', 'Closed') NOT NULL DEFAULT 'Open',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_hubs_city_status` (`city`, `status`),
  CONSTRAINT `fk_hubs_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 3. FOODS (Food donation listings and USDA nutrition info)
-- =======================================
CREATE TABLE `foods` (
  `food_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `donor_id` INT UNSIGNED NOT NULL,
  `hub_id` INT UNSIGNED DEFAULT NULL,
  `food_name` VARCHAR(150) NOT NULL,
  `category` ENUM('Fresh Produce', 'Cooked Meals', 'Dry Goods', 'Bakery', 'Beverages', 'Other') NOT NULL DEFAULT 'Other',
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `unit` VARCHAR(30) NOT NULL DEFAULT 'packs',
  `expiry_date` DATE NOT NULL,
  `pickup_notes` TEXT DEFAULT NULL,
  `calories_kcal` DECIMAL(8, 2) DEFAULT NULL,
  `protein_g` DECIMAL(8, 2) DEFAULT NULL,
  `carbs_g` DECIMAL(8, 2) DEFAULT NULL,
  `fat_g` DECIMAL(8, 2) DEFAULT NULL,
  `usda_fdc_id` VARCHAR(40) DEFAULT NULL,
  `status` ENUM('Available', 'Reserved', 'Claimed', 'Expired') NOT NULL DEFAULT 'Available',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_foods_status_category` (`status`, `category`),
  KEY `idx_foods_expiry` (`expiry_date`),
  CONSTRAINT `fk_foods_donor`
    FOREIGN KEY (`donor_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_foods_hub`
    FOREIGN KEY (`hub_id`) REFERENCES `hubs` (`hub_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 4. CLAIMS (Food requests, claims, and admin review)
-- =======================================
CREATE TABLE `claims` (
  `claim_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `food_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `requested_qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `pickup_date` DATE NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `status` ENUM('Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `admin_remarks` VARCHAR(255) DEFAULT NULL,
  `reviewed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_claims_user_status` (`user_id`, `status`),
  KEY `idx_claims_food_status` (`food_id`, `status`),
  CONSTRAINT `fk_claims_food`
    FOREIGN KEY (`food_id`) REFERENCES `foods` (`food_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_claims_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_claims_reviewer`
    FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 5. EVENTS (Community free-food events and map locations)
-- =======================================
CREATE TABLE `events` (
  `event_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `event_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `location_name` VARCHAR(150) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `latitude` DECIMAL(10, 7) DEFAULT NULL,
  `longitude` DECIMAL(10, 7) DEFAULT NULL,
  `max_volunteers` INT UNSIGNED NOT NULL DEFAULT 20,
  `hub_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('Open', 'Full', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Open',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_events_date_status` (`event_date`, `status`),
  KEY `idx_events_city` (`city`),
  CONSTRAINT `fk_events_hub`
    FOREIGN KEY (`hub_id`) REFERENCES `hubs` (`hub_id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_events_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 6. EVENT_VOLUNTEERS (Volunteer sign-ups with duplicate check)
-- =======================================
CREATE TABLE `event_volunteers` (
  `volunteer_id` INT UNSIGNED NOT NULL AUTO_INCREMENT primary key,
  `event_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `role_note` VARCHAR(100) DEFAULT 'General Helper',
  `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_event_volunteer` (`event_id`, `user_id`),
  CONSTRAINT `fk_ev_event`
    FOREIGN KEY (`event_id`) REFERENCES `events` (`event_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ev_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Sample data from testing
-- NOTE: Replace the placeholder password hashes below using PHP's password_hash()
--       before testing login.php (see README / setup command).
-- ============================================================================

INSERT INTO `users` (`full_name`, `email`, `password_hash`, `phone`, `role`) VALUES
('Admin1', 'admin@foodbridge.com', '$2y$10$nuRp8SIkcwTvzVMeZAjwb.lkYV/AOKyjARPcFELGE8DEPoYntGhwe', '012-3456789', 'admin'),
('yeoh1', 'yeoh1@gmail.com', '$2y$10$e90AERtzeyYrxjKUw9bYLevpezMuLv4e.LtyUNY1hIV4nt64awiGu', '013-9876543', 'user');

INSERT INTO `hubs` (`hub_name`, `address`, `city`, `state`, `latitude`, `longitude`, `operating_hours`, `contact_phone`, `description`, `status`, `created_by`) VALUES
('UMPSA Pekan Community Pantry', '26600 Pekan, Pahang', 'Pekan', 'Pahang', 3.5437000, 103.4289000, 'Mon–Sat, 9:00 AM – 6:00 PM', '09-4245000', 'Campus-linked surplus food drop-off and student pantry.', 'Open', 1),
('Kuantan Hope Food Hub', 'Jalan Haji Jaafar, Kampung Pandan Satu, 26070 Kuantan, Pahang', 'Kuantan', 'Pahang', 3.8168000, 103.3256000, 'Daily, 8:30 AM – 5:30 PM', '09-5132200', 'Community hub serving families and collecting bakery & produce surplus.', 'Open', 1);

INSERT INTO `foods` (`donor_id`, `hub_id`, `food_name`, `category`, `quantity`, `unit`, `expiry_date`, `pickup_notes`, `calories_kcal`, `protein_g`, `carbs_g`, `fat_g`, `usda_fdc_id`, `status`) VALUES
(2, 1, 'Wholemeal Bread Loaves', 'Bakery', 8, 'loaves', DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'Store in a cool dry place. Collect at Pantry Counter B.', 247.00, 13.00, 41.00, 3.40, '172688', 'Available'),
(2, 2, 'Fresh Bananas', 'Fresh Produce', 5, 'bunches', DATE_ADD(CURDATE(), INTERVAL 4 DAY), 'Slightly ripe; great for immediate consumption or smoothies.', 89.00, 1.09, 22.84, 0.33, '173944', 'Available'),
(1, 1, 'Canned Sardines in Spicy Sauce', 'Dry Goods', 12, 'cans', DATE_ADD(CURDATE(), INTERVAL 90 DAY), 'Unopened cans, shelf-stable.', 208.00, 24.62, 0.00, 11.45, '175139', 'Available');

INSERT INTO `claims` (`food_id`, `user_id`, `requested_qty`, `pickup_date`, `notes`, `status`, `admin_remarks`, `reviewed_by`) VALUES
(1, 2, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Collecting for student hostel common kitchen.', 'Pending', NULL, NULL);

INSERT INTO `events` (`title`, `description`, `event_date`, `start_time`, `end_time`, `location_name`, `address`, `city`, `latitude`, `longitude`, `max_volunteers`, `hub_id`, `status`, `created_by`) VALUES
('Weekend Community Free Food Sharing!', 'Join us to sort and distribute rescued fresh produce, bread, and warm meals to local families and students in Pekan.', DATE_ADD(CURDATE(), INTERVAL 7 DAY), '09:00:00', '13:00:00', 'Dewan Serbaguna Pekan', 'Jalan Sultan Ahmad, 26600 Pekan, Pahang', 'Pekan', 3.4922000, 103.3897000, 15, 1, 'Open', 1),
('Zero-Waste Market!', 'Evening volunteer drive collecting unsold fruits and vegetables from Kuantan vendors for next-day hub distribution.', DATE_ADD(CURDATE(), INTERVAL 14 DAY), '19:30:00', '22:00:00', 'Kuantan Hope Food Hub', 'Jalan Haji Jaafar, Kampung Pandan Satu, 26070 Kuantan, Pahang', 'Kuantan', 3.8168000, 103.3256000, 10, 2, 'Open', 1);

INSERT INTO `event_volunteers` (`event_id`, `user_id`, `role_note`) VALUES
(1, 2, 'Food Packing & Distribution');
