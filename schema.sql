-- DocGreet Database Schema
CREATE DATABASE IF NOT EXISTS `docgreet` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `docgreet`;

-- Users table (receptionists/administrators)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Patients table
CREATE TABLE IF NOT EXISTS `patients` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(20) NOT NULL UNIQUE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Appointments table
CREATE TABLE IF NOT EXISTS `appointments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `patient_id` INT NOT NULL,
  `appointment_date` DATE NOT NULL,
  `appointment_time` TIME NOT NULL,
  `status` ENUM('Scheduled', 'Attended', 'Rescheduled', 'Cancelled') DEFAULT 'Scheduled',
  `reschedule_token` VARCHAR(64) NOT NULL UNIQUE,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`patient_id`) REFERENCES `patients`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Message Queue table
CREATE TABLE IF NOT EXISTS `message_queue` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `phone` VARCHAR(20) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('Pending', 'Sent', 'Failed') DEFAULT 'Pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- WhatsApp Settings table
CREATE TABLE IF NOT EXISTS `whatsapp_settings` (
  `id` INT PRIMARY KEY DEFAULT 1,
  `session_status` ENUM('Disconnected', 'Connecting', 'Connected') DEFAULT 'Disconnected',
  `qr_code_text` TEXT DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Seed default settings row
INSERT INTO `whatsapp_settings` (`id`, `session_status`, `qr_code_text`)
VALUES (1, 'Disconnected', NULL)
ON DUPLICATE KEY UPDATE `id` = `id`;

-- Seed default administrator account
-- Username: admin
-- Password: admin123 (hashed using PHP's password_hash standard blowfish/bcrypt algorithm)
INSERT INTO `users` (`username`, `password_hash`, `name`)
VALUES (
  'admin',
  '$2y$10$mC2V5LhZ1t7Zk34R9K7eQeY/x19HqQo2y224U2fUe/v9k2a9sU8Ym',
  'Clinic Receptionist'
)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
