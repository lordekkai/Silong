-- =====================================================================
-- SILONG – Boarding House Tenant & Payment Management System
-- File     : database.sql   (SCHEMA ONLY + initial admin + initial settings)
-- Database : silong_db      Engine: InnoDB   Charset: utf8mb4
-- Import   : phpMyAdmin > Import > choose this file (safe to re-run)
-- Sample data lives in DatabaseSeed.sql (import it AFTER this file).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS silong_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE silong_db;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. USERS  (Security 01, 02, 03)  Roles: admin, staff, tenant (Tenant Portal)
-- password_hash holds a salted bcrypt hash made by PHP password_hash().
-- failed_attempts / locked_until implement the account lockout.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name            VARCHAR(100) NOT NULL,
  username             VARCHAR(50)  NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,
  role                 ENUM('admin','staff','tenant') NOT NULL DEFAULT 'staff',
  status               ENUM('active','inactive') NOT NULL DEFAULT 'active',
  failed_attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until         DATETIME NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  tenant_id            INT UNSIGNED NULL,                 -- only for role 'tenant' (Tenant Portal)
  last_login           DATETIME NULL,
  created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_tenant (tenant_id),                 -- one portal account per tenant
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. ROOMS
-- current occupants are NOT stored; they are counted from active tenants.
-- 'status' is kept in sync by PHP (available/occupied/full) and set by
-- hand only for 'maintenance'.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rooms (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_number   VARCHAR(10)  NOT NULL,
  room_type     ENUM('Single','Double','Shared','Other') NOT NULL DEFAULT 'Single',
  monthly_rate  DECIMAL(10,2) NOT NULL,
  capacity      TINYINT UNSIGNED NOT NULL DEFAULT 1,
  description   VARCHAR(255) NULL,
  status        ENUM('available','occupied','full','maintenance') NOT NULL DEFAULT 'available',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_number (room_number),
  KEY idx_rooms_type (room_type),
  KEY idx_rooms_status (status),
  CONSTRAINT chk_rooms_rate CHECK (monthly_rate >= 0),
  CONSTRAINT chk_rooms_capacity CHECK (capacity >= 1)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. TENANTS  (Security 06 – AES-256-GCM)
-- The emergency contact number is stored ONLY as ciphertext + iv + tag.
-- Tenants with bills/payments are never hard-deleted: is_deleted = 1.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tenants (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_code           VARCHAR(20)  NOT NULL,            -- e.g. TNT-0001
  first_name            VARCHAR(50)  NOT NULL,
  middle_name           VARCHAR(50)  NULL,
  last_name             VARCHAR(50)  NOT NULL,
  gender                ENUM('Male','Female','Other') NOT NULL,
  contact_number        VARCHAR(15)  NOT NULL,
  email                 VARCHAR(100) NULL,
  home_address          VARCHAR(255) NOT NULL,
  emergency_contact_name VARCHAR(100) NOT NULL,
  emergency_contact_enc  VARBINARY(255) NULL,             -- AES ciphertext (raw bytes)
  emergency_contact_iv   VARBINARY(16)  NULL,             -- random 12-byte IV
  emergency_contact_tag  VARBINARY(16)  NULL,             -- 16-byte GCM auth tag
  room_id               INT UNSIGNED NULL,                -- NULL when not assigned
  move_in_date          DATE NOT NULL,
  move_out_date         DATE NULL,
  monthly_rent          DECIMAL(10,2) NOT NULL,
  security_deposit      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status                ENUM('active','inactive','moved_out') NOT NULL DEFAULT 'active',
  is_deleted            TINYINT(1) NOT NULL DEFAULT 0,    -- soft delete
  created_by            INT UNSIGNED NULL,
  created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tenants_code (tenant_code),
  KEY idx_tenants_room (room_id),
  KEY idx_tenants_status (status, is_deleted),
  KEY idx_tenants_name (last_name, first_name),
  CONSTRAINT fk_tenants_room FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_tenants_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_tenants_rent CHECK (monthly_rent >= 0),
  CONSTRAINT chk_tenants_deposit CHECK (security_deposit >= 0)
) ENGINE=InnoDB;

-- users.tenant_id -> tenants.id (added here because tenants is created after users; safe to run again)
SET @fk := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = 'fk_users_tenant');
SET @sql := IF(@fk = 0, 'ALTER TABLE users ADD CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- 4. BILLS
-- One bill per tenant per month (UNIQUE key = no duplicate billing).
-- tenant_name / room_number / amount_due are SNAPSHOTS so old bills do
-- not change when a rate or room changes later.
-- balance = amount_due - amount_paid (kept by PHP inside transactions).
-- STATUS RULE (applied by PHP and used by the seed):
--   balance = 0                         -> paid
--   balance > 0 AND due_date < today    -> overdue
--   balance > 0 AND amount_paid > 0     -> partial
--   otherwise                           -> unpaid
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bills (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id     INT UNSIGNED NOT NULL,
  tenant_name   VARCHAR(150) NOT NULL,
  room_number   VARCHAR(10)  NULL,
  billing_month TINYINT UNSIGNED NOT NULL,
  billing_year  SMALLINT UNSIGNED NOT NULL,
  amount_due    DECIMAL(10,2) NOT NULL,
  amount_paid   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  balance       DECIMAL(10,2) NOT NULL,
  due_date      DATE NOT NULL,
  status        ENUM('unpaid','partial','paid','overdue') NOT NULL DEFAULT 'unpaid',
  created_by    INT UNSIGNED NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bills_tenant_period (tenant_id, billing_month, billing_year),
  KEY idx_bills_period (billing_year, billing_month),
  KEY idx_bills_status_due (status, due_date),
  CONSTRAINT fk_bills_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_bills_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_bills_month CHECK (billing_month BETWEEN 1 AND 12),
  CONSTRAINT chk_bills_amounts CHECK (amount_due >= 0 AND amount_paid >= 0
                                      AND amount_paid <= amount_due AND balance >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. PAYMENTS
-- A payment is never deleted: it is VOIDED (status='voided') so the
-- history stays intact. Only status='valid' rows count toward a bill.
-- request_token (unique) blocks duplicate form submissions.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payments (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_number   VARCHAR(25)  NOT NULL,                 -- e.g. RCT-2026-0001
  bill_id          INT UNSIGNED NOT NULL,
  tenant_id        INT UNSIGNED NOT NULL,
  payment_date     DATE NOT NULL,
  amount           DECIMAL(10,2) NOT NULL,
  payment_method   ENUM('Cash','GCash','Maya','Bank Transfer','Other') NOT NULL DEFAULT 'Cash',
  reference_number VARCHAR(50) NULL,
  received_by      INT UNSIGNED NOT NULL,
  remarks          VARCHAR(255) NULL,
  status           ENUM('valid','voided') NOT NULL DEFAULT 'valid',
  voided_by        INT UNSIGNED NULL,
  voided_at        DATETIME NULL,
  void_reason      VARCHAR(255) NULL,
  request_token    CHAR(64) NULL,                         -- duplicate-submission guard
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_receipt (receipt_number),
  UNIQUE KEY uq_payments_token (request_token),
  KEY idx_payments_bill (bill_id),
  KEY idx_payments_tenant (tenant_id),
  KEY idx_payments_date (payment_date),
  KEY idx_payments_status (status),
  CONSTRAINT fk_payments_bill FOREIGN KEY (bill_id) REFERENCES bills(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_receiver FOREIGN KEY (received_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_voider FOREIGN KEY (voided_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. AUDIT LOGS  (Security 04) – append-only from the application.
-- The app has NO edit/delete screen for this table.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           INT UNSIGNED NULL,
  username_snapshot VARCHAR(50)  NULL,
  action            VARCHAR(60)  NOT NULL,
  module            VARCHAR(40)  NOT NULL,
  description       VARCHAR(500) NOT NULL,
  ip_address        VARCHAR(45)  NULL,
  user_agent        VARCHAR(255) NULL,
  is_demo           TINYINT(1) NOT NULL DEFAULT 0,        -- 1 = seeded sample row
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_user (user_id),
  KEY idx_audit_action (action),
  KEY idx_audit_module (module),
  KEY idx_audit_created (created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. SECURITY ALERTS  (Security 05)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS security_alerts (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alert_type      VARCHAR(60) NOT NULL,
  severity        ENUM('low','medium','high','critical') NOT NULL DEFAULT 'low',
  description     VARCHAR(500) NOT NULL,
  related_user_id INT UNSIGNED NULL,
  ip_address      VARCHAR(45) NULL,
  status          ENUM('open','reviewed','resolved') NOT NULL DEFAULT 'open',
  detected_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_by     INT UNSIGNED NULL,
  resolved_at     DATETIME NULL,
  is_demo         TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_alerts_status (status, severity),
  KEY idx_alerts_detected (detected_at),
  CONSTRAINT fk_alerts_user FOREIGN KEY (related_user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_alerts_resolver FOREIGN KEY (resolved_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. LOGIN ATTEMPTS  (Security 02, 05)
-- username_attempted is stored even for unknown usernames (user_id NULL).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id            INT UNSIGNED NULL,
  username_attempted VARCHAR(50) NOT NULL,
  ip_address         VARCHAR(45) NOT NULL,
  user_agent         VARCHAR(255) NULL,
  was_successful     TINYINT(1) NOT NULL DEFAULT 0,
  is_demo            TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempts_ip_time (ip_address, attempted_at),
  KEY idx_attempts_user_time (username_attempted, attempted_at),
  CONSTRAINT fk_attempts_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. SYSTEM SETTINGS
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS system_settings (
  setting_key   VARCHAR(60) NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. BACKUPS  (Security 07) – one row per backup file
-- 'sample' = seeded demo row that has no real file behind it.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS backups (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_name  VARCHAR(120) NOT NULL,
  file_size  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  backup_type ENUM('manual','pre_restore') NOT NULL DEFAULT 'manual',
  status     ENUM('completed','failed','sample') NOT NULL DEFAULT 'completed',
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_backups_file (file_name),
  CONSTRAINT fk_backups_user FOREIGN KEY (created_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 11. NOTIFICATIONS – in-app notices for admins (Security 05)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  title      VARCHAR(100) NOT NULL,
  message    VARCHAR(255) NOT NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notif_user_read (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- INITIAL DATA (required for the app to start)
-- =====================================================================

-- Initial administrator. Password: Admin@123  (DEMO ONLY – change it!)
-- The value below is a bcrypt hash produced by PHP password_hash();
-- the plain-text password is NOT stored anywhere in the database.
INSERT IGNORE INTO users
  (id, full_name, username, password_hash, role, status, must_change_password)
VALUES
  (1, 'System Administrator', 'admin',
   '$2y$10$CcfhF0gmImchrwo5LrSL1O5zTfWJF/zHieQC5HckvuqtVfKk/kHza',
   'admin', 'active', 0);

-- Initial system settings
INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
  ('system_name',            'SILONG'),
  ('boarding_house_name',    'SILONG Boarding House'),
  ('owner_name',             'Boarding House Owner'),
  ('contact_number',         '09000000000'),
  ('address',                '123 Mabini Street, Barangay 1, Cagayan de Oro City'),
  ('currency',               'PHP'),
  ('default_due_day',        '5'),
  ('max_login_attempts',     '5'),
  ('lockout_minutes',        '15'),
  ('session_timeout_minutes','30'),
  ('demo_mode',              '0');
