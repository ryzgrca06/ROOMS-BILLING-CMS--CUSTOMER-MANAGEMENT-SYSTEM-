-- Room Billing System Database Schema
-- Import this file in phpMyAdmin (XAMPP) to create the required tables.

-- Note: Adjust AUTO_INCREMENT behavior if you already have tables.
-- Default statuses are included for rooms and billing/payment workflows.

CREATE DATABASE IF NOT EXISTS room_billing
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE room_billing;

-- -----------------------------
-- Table: rooms
-- -----------------------------
CREATE TABLE IF NOT EXISTS rooms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_number VARCHAR(20) NOT NULL,
  room_type VARCHAR(100) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status ENUM('available','occupied','maintenance') NOT NULL DEFAULT 'available',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_room_number (room_number)
) ENGINE=InnoDB;

-- Seed example rooms (optional but helpful)
INSERT INTO rooms (room_number, room_type, price, status) VALUES
('101','Single', 50.00,'available'),
('102','Single', 50.00,'available'),
('201','Double', 75.00,'available'),
('202','Double', 75.00,'available'),
('301','Suite', 120.00,'maintenance')
ON DUPLICATE KEY UPDATE
  room_type = VALUES(room_type),
  price = VALUES(price),
  status = VALUES(status);

-- -----------------------------
-- Table: guests
-- -----------------------------
CREATE TABLE IF NOT EXISTS guests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  contact VARCHAR(100) NOT NULL,
  address VARCHAR(255) DEFAULT NULL,
  check_in DATE NOT NULL,
  check_out DATE DEFAULT NULL,
  room_id INT UNSIGNED DEFAULT NULL,
  status ENUM('checked_in','checked_out','cancelled') NOT NULL DEFAULT 'checked_in',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_guests_room_id (room_id),
  CONSTRAINT fk_guests_room
    FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------
-- Table: billing
-- -----------------------------
CREATE TABLE IF NOT EXISTS billing (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  guest_id INT UNSIGNED NOT NULL,
  room_id INT UNSIGNED NOT NULL,
  room_charges DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  extra_charges DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  bill_status ENUM('draft','generated','finalized') NOT NULL DEFAULT 'generated',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_billing_guest_id (guest_id),
  KEY idx_billing_room_id (room_id),
  CONSTRAINT fk_billing_guest
    FOREIGN KEY (guest_id) REFERENCES guests(id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT fk_billing_room
    FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------
-- Table: payments
-- (Not explicitly required in the prompt, but needed for payment.php to work.)
-- -----------------------------
CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  billing_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  payment_method VARCHAR(50) DEFAULT NULL,
  paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reference VARCHAR(120) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_billing_id (billing_id),
  CONSTRAINT fk_payments_billing
    FOREIGN KEY (billing_id) REFERENCES billing(id)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Helper: keep billing.total consistent via application logic,
-- but we also store paid sums in payment_status update logic.
