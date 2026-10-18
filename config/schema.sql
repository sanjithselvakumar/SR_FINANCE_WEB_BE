-- SR FINANCE MySQL Database Schema & Seed Data

CREATE DATABASE IF NOT EXISTS `sr_finance` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `sr_finance`;

-- --------------------------------------------------------
-- 1. DIVISIONS TABLE
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `divisions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Divisions
INSERT IGNORE INTO `divisions` (`id`, `name`, `status`) VALUES
(1, 'Division 1', 'Active'),
(2, 'Division 2', 'Active');

-- --------------------------------------------------------
-- 2. USERS TABLE
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `employee_id` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL, -- STORED AS PLAIN TEXT AS PER PROJECT SPECIFICATION
    `role` ENUM('admin', 'employee') NOT NULL,
    `division_id` INT NULL,
    `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`division_id`) REFERENCES `divisions`(`id`) ON DELETE SET NULL,
    INDEX `idx_users_emp_id` (`employee_id`),
    INDEX `idx_users_email` (`email`),
    INDEX `idx_users_division` (`division_id`),
    INDEX `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Users (Passwords are PLAIN TEXT as specified: 'password')
INSERT IGNORE INTO `users` (`id`, `employee_id`, `name`, `email`, `password`, `role`, `division_id`, `status`) VALUES
(1, 'ADMIN001', 'SR Finance Admin', 'admin@srfinance.com', 'password', 'admin', NULL, 'Active'),
(2, 'EMP001', 'Arun Kumar', 'arun@srfinance.com', 'password', 'employee', 1, 'Active'),
(3, 'EMP002', 'Rahul Kumar', 'rahul@srfinance.com', 'password', 'employee', 1, 'Active'),
(4, 'EMP003', 'Karthik Raja', 'karthik@srfinance.com', 'password', 'employee', 2, 'Active'),
(5, 'EMP004', 'Suresh Raina', 'suresh@srfinance.com', 'password', 'employee', 2, 'Active');

-- --------------------------------------------------------
-- 3. CUSTOMERS TABLE
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` VARCHAR(50) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NOT NULL,
    `division_id` INT NOT NULL,
    `assigned_employee_id` INT NULL,
    `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`division_id`) REFERENCES `divisions`(`id`),
    FOREIGN KEY (`assigned_employee_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_customers_cust_id` (`customer_id`),
    INDEX `idx_customers_division` (`division_id`),
    INDEX `idx_customers_employee` (`assigned_employee_id`),
    INDEX `idx_customers_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Customers
INSERT IGNORE INTO `customers` (`id`, `customer_id`, `name`, `phone`, `address`, `division_id`, `assigned_employee_id`, `status`) VALUES
(1, 'CUS001', 'Ravi Kumar', '9876543210', 'Kumbakonam', 1, 2, 'Active'),
(2, 'CUS002', 'Kumar Stores', '9876543211', 'Chennai Central', 2, 4, 'Active'),
(3, 'CUS003', 'Lakshmi Textiles', '9876543212', 'Madurai Market', 1, 2, 'Active');

-- --------------------------------------------------------
-- 4. COLLECTIONS TABLE
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `collections` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `collection_id` VARCHAR(50) NOT NULL UNIQUE,
    `receipt_number` VARCHAR(50) NOT NULL UNIQUE,
    `customer_id` INT NOT NULL,
    `employee_id` INT NOT NULL,
    `division_id` INT NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_method` VARCHAR(50) NOT NULL,
    `reference_number` VARCHAR(100) NULL,
    `notes` TEXT NULL,
    `collection_date` DATE NOT NULL,
    `collection_time` TIME NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
    FOREIGN KEY (`employee_id`) REFERENCES `users`(`id`),
    FOREIGN KEY (`division_id`) REFERENCES `divisions`(`id`),
    INDEX `idx_collections_coll_id` (`collection_id`),
    INDEX `idx_collections_receipt` (`receipt_number`),
    INDEX `idx_collections_customer` (`customer_id`),
    INDEX `idx_collections_employee` (`employee_id`),
    INDEX `idx_collections_division` (`division_id`),
    INDEX `idx_collections_date` (`collection_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Collections
INSERT IGNORE INTO `collections` (`id`, `collection_id`, `receipt_number`, `customer_id`, `employee_id`, `division_id`, `amount`, `payment_method`, `reference_number`, `notes`, `collection_date`, `collection_time`) VALUES
(1, 'COL001', 'SRF-REC-0001', 1, 2, 1, 5000.00, 'UPI', 'UPI99201294', 'Daily loan installment', CURDATE(), CURTIME()),
(2, 'COL002', 'SRF-REC-0002', 3, 2, 1, 3500.00, 'Cash', '', 'Regular collection', CURDATE(), CURTIME()),
(3, 'COL003', 'SRF-REC-0003', 2, 4, 2, 12000.00, 'Cheque', 'CHQ881920', 'Weekly repayment', CURDATE(), CURTIME());

-- --------------------------------------------------------
-- 5. CHANGE REQUESTS TABLE
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `change_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `requested_by` INT NOT NULL,
    `field_name` VARCHAR(100) NOT NULL,
    `old_value` TEXT NULL,
    `new_value` TEXT NOT NULL,
    `reason` TEXT NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    `reviewed_by` INT NULL,
    `reviewed_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
    FOREIGN KEY (`requested_by`) REFERENCES `users`(`id`),
    FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`),
    INDEX `idx_cr_customer` (`customer_id`),
    INDEX `idx_cr_requested_by` (`requested_by`),
    INDEX `idx_cr_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Change Requests
INSERT IGNORE INTO `change_requests` (`id`, `customer_id`, `requested_by`, `field_name`, `old_value`, `new_value`, `reason`, `status`, `created_at`) VALUES
(1, 1, 2, 'phone', '9876543210', '9876543299', 'Customer changed primary phone number', 'pending', CURRENT_TIMESTAMP),
(2, 3, 2, 'address', 'Madurai Market', 'Madurai South Street', 'Customer relocated business premises', 'pending', CURRENT_TIMESTAMP);
