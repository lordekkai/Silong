-- =====================================================================
-- SILONG – DatabaseSeed.sql        *** DEMONSTRATION DATA – ALL FICTIONAL ***
-- Import AFTER database.sql (phpMyAdmin > silong_db > Import).
-- Safe to run more than once: every row uses a fixed ID with INSERT IGNORE,
-- so re-importing never creates duplicates.
-- Dates are built around the demo date 2 Dec 2026 (see README).
-- Everything here is synthetic: example.com e-mails, 0900-000-xxxx numbers,
-- made-up payment references and 192.0.2.x / 198.51.100.x documentation IPs.
-- Emergency-contact numbers are NOT in this file: run
--   php setup/EncryptDemoData.php
-- once to AES-256-GCM encrypt them with YOUR key (no key is ever stored here).
-- =====================================================================
USE silong_db;
SET NAMES utf8mb4;

-- Demo accounts (DEMO ONLY): admin / Admin@123   staff / Staff@123.
-- Stored as bcrypt hashes created by PHP password_hash().

INSERT IGNORE INTO users
  (id, full_name, username, password_hash, role, status, must_change_password)
VALUES
  (1, 'System Administrator', 'admin', '$2y$10$CcfhF0gmImchrwo5LrSL1O5zTfWJF/zHieQC5HckvuqtVfKk/kHza', 'admin', 'active', 0),
  (2, 'Staff Member', 'staff', '$2y$10$l1.se8s7guDknMbwx5YgAukt9w./VmEBi2j4A7qwzmaxCDzEd6IXO', 'staff', 'active', 0);

-- Rooms (status matches the active tenants assigned below)
INSERT IGNORE INTO rooms
  (id, room_number, room_type, monthly_rate, capacity, description, status)
VALUES
  (1, '101', 'Single', '2500.00', 1, 'Ground floor, near the common kitchen', 'full'),
  (2, '102', 'Double', '3500.00', 2, 'Ground floor, two single beds', 'occupied'),
  (3, '103', 'Shared', '1800.00', 4, 'Shared room with bunk beds (rate per person)', 'occupied'),
  (4, '104', 'Single', '2500.00', 1, 'Ground floor, window facing the garden', 'full'),
  (5, '105', 'Double', '3500.00', 2, 'Ground floor, two beds and a small desk', 'full'),
  (6, '106', 'Single', '2500.00', 1, 'Ground floor, quiet corner room', 'full'),
  (7, '107', 'Double', '3500.00', 2, 'Second corridor, two beds', 'occupied'),
  (8, '108', 'Shared', '1800.00', 4, 'Shared room with bunk beds (rate per person)', 'occupied'),
  (9, '109', 'Single', '2800.00', 1, 'Single room with private bathroom', 'full'),
  (10, '110', 'Other', '3000.00', 1, 'Studio-type room with small kitchenette', 'available'),
  (11, '201', 'Single', '2500.00', 1, 'Second floor, balcony access', 'full'),
  (12, '202', 'Double', '3500.00', 2, 'Second floor, two beds', 'available'),
  (13, '203', 'Shared', '1800.00', 3, 'Shared room, three beds (rate per person)', 'available'),
  (14, '204', 'Single', '2500.00', 1, 'Under maintenance: ceiling repair', 'maintenance'),
  (15, '205', 'Double', '3600.00', 2, 'Second floor, aircon-ready double room', 'available');

-- Tenants: 12 active, 1 inactive, 1 moved out. Emergency-contact columns are filled by the setup script.
INSERT IGNORE INTO tenants
  (id, tenant_code, first_name, middle_name, last_name, gender, contact_number, email, home_address, emergency_contact_name, emergency_contact_enc, emergency_contact_iv, emergency_contact_tag, room_id, move_in_date, move_out_date, monthly_rent, security_deposit, status, is_deleted, created_by, created_at)
VALUES
  (1, 'TNT-0001', 'Juan', 'Santos', 'Dela Cruz', 'Male', '09000001001', 'juan.delacruz@example.com', '12 Rizal St., Barangay Carmen, Cagayan de Oro City', 'Rosa Dela Cruz', NULL, NULL, NULL, 1, '2026-06-01', NULL, '2500.00', '2500.00', 'active', 0, 1, '2026-06-01 09:00:00'),
  (2, 'TNT-0002', 'Maria', NULL, 'Santos', 'Female', '09000001002', 'maria.santos@example.com', '45 Mabini St., Barangay Lapasan, Cagayan de Oro City', 'Elena Santos', NULL, NULL, NULL, 2, '2026-06-01', NULL, '3500.00', '3500.00', 'active', 0, 1, '2026-06-01 09:00:00'),
  (3, 'TNT-0003', 'Pedro', NULL, 'Reyes', 'Male', '09000001003', 'pedro.reyes@example.com', '8 Bonifacio St., Barangay Macasandig, Cagayan de Oro City', 'Carmen Reyes', NULL, NULL, NULL, 3, '2026-06-15', NULL, '1800.00', '1800.00', 'active', 0, 1, '2026-06-15 09:00:00'),
  (4, 'TNT-0004', 'Ana', 'Lopez', 'Garcia', 'Female', '09000001004', 'ana.garcia@example.com', '101 Luna St., Barangay Nazareth, Cagayan de Oro City', 'Roberto Garcia', NULL, NULL, NULL, 3, '2026-07-01', NULL, '1800.00', '1800.00', 'active', 0, 1, '2026-07-01 09:00:00'),
  (5, 'TNT-0005', 'Mark', NULL, 'Villanueva', 'Male', '09000001005', 'mark.villanueva@example.com', '23 Del Pilar St., Barangay Kauswagan, Cagayan de Oro City', 'Lourdes Villanueva', NULL, NULL, NULL, 4, '2026-07-01', NULL, '2500.00', '2500.00', 'active', 0, 1, '2026-07-01 09:00:00'),
  (6, 'TNT-0006', 'Angela', NULL, 'Mendoza', 'Female', '09000001006', 'angela.mendoza@example.com', '67 Quezon Ave., Barangay Gusa, Cagayan de Oro City', 'Ramon Mendoza', NULL, NULL, NULL, 5, '2026-06-10', NULL, '3500.00', '3500.00', 'active', 0, 1, '2026-06-10 09:00:00'),
  (7, 'TNT-0007', 'Carlo', NULL, 'Bautista', 'Male', '09000001007', 'carlo.bautista@example.com', '5 Burgos St., Barangay Bulua, Cagayan de Oro City', 'Teresa Bautista', NULL, NULL, NULL, 5, '2026-06-10', NULL, '3500.00', '3500.00', 'active', 0, 1, '2026-06-10 09:00:00'),
  (8, 'TNT-0008', 'Sofia', 'Cruz', 'Ramos', 'Female', '09000001008', 'sofia.ramos@example.com', '89 Aguinaldo St., Barangay Puntod, Cagayan de Oro City', 'Gloria Ramos', NULL, NULL, NULL, 6, '2026-07-15', NULL, '2500.00', '2500.00', 'active', 0, 1, '2026-07-15 09:00:00'),
  (9, 'TNT-0009', 'Miguel', NULL, 'Torres', 'Male', '09000001009', 'miguel.torres@example.com', '34 Roxas St., Barangay Iponan, Cagayan de Oro City', 'Antonio Torres', NULL, NULL, NULL, 7, '2026-08-01', NULL, '3500.00', '3500.00', 'active', 0, 1, '2026-08-01 09:00:00'),
  (10, 'TNT-0010', 'Patricia', NULL, 'Flores', 'Female', '09000001010', 'patricia.flores@example.com', '16 Osmena St., Barangay Camaman-an, Cagayan de Oro City', 'Marites Flores', NULL, NULL, NULL, 8, '2026-08-01', NULL, '1800.00', '1800.00', 'active', 0, 1, '2026-08-01 09:00:00'),
  (11, 'TNT-0011', 'Rico', NULL, 'Aquino', 'Male', '09000001011', 'rico.aquino@example.com', '72 Magsaysay St., Barangay Bugo, Cagayan de Oro City', 'Benita Aquino', NULL, NULL, NULL, 9, '2026-10-01', NULL, '2800.00', '2800.00', 'active', 0, 1, '2026-10-01 09:00:00'),
  (12, 'TNT-0012', 'Liza', NULL, 'Navarro', 'Female', '09000001012', 'liza.navarro@example.com', '9 Laurel St., Barangay Lumbia, Cagayan de Oro City', 'Cesar Navarro', NULL, NULL, NULL, 11, '2026-11-01', NULL, '2500.00', '2500.00', 'active', 0, 1, '2026-11-01 09:00:00'),
  (13, 'TNT-0013', 'Jose', NULL, 'Castillo', 'Male', '09000001013', 'jose.castillo@example.com', '58 Jacinto St., Barangay Patag, Cagayan de Oro City', 'Mercedes Castillo', NULL, NULL, NULL, NULL, '2026-07-01', NULL, '2500.00', '2500.00', 'inactive', 0, 1, '2026-07-01 09:00:00'),
  (14, 'TNT-0014', 'Grace', NULL, 'Domingo', 'Female', '09000001014', 'grace.domingo@example.com', '27 Aglipay St., Barangay Lumbia, Cagayan de Oro City', 'Ernesto Domingo', NULL, NULL, NULL, NULL, '2026-06-01', '2026-10-31', '2500.00', '2500.00', 'moved_out', 0, 1, '2026-06-01 09:00:00');

-- Tenant Portal demo accounts (DEMO ONLY): juan (TNT-0001) and ana (TNT-0004). Password: Tenant@123
INSERT IGNORE INTO users
  (id, full_name, username, password_hash, role, status, must_change_password, tenant_id)
VALUES
  (3, 'Juan Dela Cruz', 'juan', '$2y$10$//3cWHJz9MziQE3aWjn/tuX.B6g5nNzy3iX9gu6/a1AiKad25h35O', 'tenant', 'active', 0, 1),
  (4, 'Ana Garcia', 'ana', '$2y$10$//3cWHJz9MziQE3aWjn/tuX.B6g5nNzy3iX9gu6/a1AiKad25h35O', 'tenant', 'active', 0, 4);

-- Bills: Sep–Dec 2026, due on the 5th. Status rule is documented in database.sql.
INSERT IGNORE INTO bills
  (id, tenant_id, tenant_name, room_number, billing_month, billing_year, amount_due, amount_paid, balance, due_date, status, created_by, created_at)
VALUES
  (1, 1, 'Juan Santos Dela Cruz', '101', 9, 2026, '2500.00', '2500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (2, 2, 'Maria Santos', '102', 9, 2026, '3500.00', '3500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (3, 3, 'Pedro Reyes', '103', 9, 2026, '1800.00', '1800.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (4, 4, 'Ana Lopez Garcia', '103', 9, 2026, '1800.00', '1800.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (5, 5, 'Mark Villanueva', '104', 9, 2026, '2500.00', '2500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (6, 6, 'Angela Mendoza', '105', 9, 2026, '3500.00', '3500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (7, 7, 'Carlo Bautista', '105', 9, 2026, '3500.00', '3500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (8, 8, 'Sofia Cruz Ramos', '106', 9, 2026, '2500.00', '2500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (9, 9, 'Miguel Torres', '107', 9, 2026, '3500.00', '3500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (10, 10, 'Patricia Flores', '108', 9, 2026, '1800.00', '1800.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (11, 13, 'Jose Castillo', '202', 9, 2026, '2500.00', '2500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (12, 14, 'Grace Domingo', '205', 9, 2026, '2500.00', '2500.00', '0.00', '2026-09-05', 'paid', 1, '2026-09-01 08:00:00'),
  (13, 1, 'Juan Santos Dela Cruz', '101', 10, 2026, '2500.00', '2500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (14, 2, 'Maria Santos', '102', 10, 2026, '3500.00', '3500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (15, 3, 'Pedro Reyes', '103', 10, 2026, '1800.00', '1800.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (16, 4, 'Ana Lopez Garcia', '103', 10, 2026, '1800.00', '1800.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (17, 5, 'Mark Villanueva', '104', 10, 2026, '2500.00', '1500.00', '1000.00', '2026-10-05', 'overdue', 1, '2026-10-01 08:00:00'),
  (18, 6, 'Angela Mendoza', '105', 10, 2026, '3500.00', '3500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (19, 7, 'Carlo Bautista', '105', 10, 2026, '3500.00', '3500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (20, 8, 'Sofia Cruz Ramos', '106', 10, 2026, '2500.00', '2500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (21, 9, 'Miguel Torres', '107', 10, 2026, '3500.00', '3500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (22, 10, 'Patricia Flores', '108', 10, 2026, '1800.00', '1800.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (23, 11, 'Rico Aquino', '109', 10, 2026, '2800.00', '2800.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (24, 14, 'Grace Domingo', '205', 10, 2026, '2500.00', '2500.00', '0.00', '2026-10-05', 'paid', 1, '2026-10-01 08:00:00'),
  (25, 1, 'Juan Santos Dela Cruz', '101', 11, 2026, '2500.00', '2500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (26, 2, 'Maria Santos', '102', 11, 2026, '3500.00', '3500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (27, 3, 'Pedro Reyes', '103', 11, 2026, '1800.00', '1800.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (28, 4, 'Ana Lopez Garcia', '103', 11, 2026, '1800.00', '1000.00', '800.00', '2026-11-05', 'overdue', 1, '2026-11-01 08:00:00'),
  (29, 5, 'Mark Villanueva', '104', 11, 2026, '2500.00', '0.00', '2500.00', '2026-11-05', 'overdue', 1, '2026-11-01 08:00:00'),
  (30, 6, 'Angela Mendoza', '105', 11, 2026, '3500.00', '3500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (31, 7, 'Carlo Bautista', '105', 11, 2026, '3500.00', '2000.00', '1500.00', '2026-11-05', 'overdue', 1, '2026-11-01 08:00:00'),
  (32, 8, 'Sofia Cruz Ramos', '106', 11, 2026, '2500.00', '2500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (33, 9, 'Miguel Torres', '107', 11, 2026, '3500.00', '3500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (34, 10, 'Patricia Flores', '108', 11, 2026, '1800.00', '1800.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (35, 11, 'Rico Aquino', '109', 11, 2026, '2800.00', '2800.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (36, 12, 'Liza Navarro', '201', 11, 2026, '2500.00', '2500.00', '0.00', '2026-11-05', 'paid', 1, '2026-11-01 08:00:00'),
  (37, 1, 'Juan Santos Dela Cruz', '101', 12, 2026, '2500.00', '2500.00', '0.00', '2026-12-05', 'paid', 1, '2026-12-01 08:00:00'),
  (38, 2, 'Maria Santos', '102', 12, 2026, '3500.00', '2000.00', '1500.00', '2026-12-05', 'partial', 1, '2026-12-01 08:00:00'),
  (39, 3, 'Pedro Reyes', '103', 12, 2026, '1800.00', '1800.00', '0.00', '2026-12-05', 'paid', 1, '2026-12-01 08:00:00'),
  (40, 4, 'Ana Lopez Garcia', '103', 12, 2026, '1800.00', '0.00', '1800.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00'),
  (41, 5, 'Mark Villanueva', '104', 12, 2026, '2500.00', '0.00', '2500.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00'),
  (42, 6, 'Angela Mendoza', '105', 12, 2026, '3500.00', '1500.00', '2000.00', '2026-12-05', 'partial', 1, '2026-12-01 08:00:00'),
  (43, 7, 'Carlo Bautista', '105', 12, 2026, '3500.00', '0.00', '3500.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00'),
  (44, 8, 'Sofia Cruz Ramos', '106', 12, 2026, '2500.00', '2500.00', '0.00', '2026-12-05', 'paid', 1, '2026-12-01 08:00:00'),
  (45, 9, 'Miguel Torres', '107', 12, 2026, '3500.00', '0.00', '3500.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00'),
  (46, 10, 'Patricia Flores', '108', 12, 2026, '1800.00', '0.00', '1800.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00'),
  (47, 11, 'Rico Aquino', '109', 12, 2026, '2800.00', '1000.00', '1800.00', '2026-12-05', 'partial', 1, '2026-12-01 08:00:00'),
  (48, 12, 'Liza Navarro', '201', 12, 2026, '2500.00', '0.00', '2500.00', '2026-12-05', 'unpaid', 1, '2026-12-01 08:00:00');

-- Payments: fictional, manually entered. One voided duplicate (RCT shown as voided) is kept for history.
INSERT IGNORE INTO payments
  (id, receipt_number, bill_id, tenant_id, payment_date, amount, payment_method, reference_number, received_by, remarks, status, voided_by, voided_at, void_reason, created_at)
VALUES
  (1, 'RCT-2026-0001', 3, 3, '2026-09-02', '900.00', 'GCash', 'GC-100001', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-02 10:01:00'),
  (2, 'RCT-2026-0002', 6, 6, '2026-09-02', '2000.00', 'Maya', 'MY-100002', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-02 10:02:00'),
  (3, 'RCT-2026-0003', 9, 9, '2026-09-02', '3500.00', 'Bank Transfer', 'BT-100003', 1, NULL, 'valid', NULL, NULL, NULL, '2026-09-02 10:03:00'),
  (4, 'RCT-2026-0004', 1, 1, '2026-09-03', '2500.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-03 10:04:00'),
  (5, 'RCT-2026-0005', 4, 4, '2026-09-03', '1800.00', 'GCash', 'GC-100005', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-03 10:05:00'),
  (6, 'RCT-2026-0006', 7, 7, '2026-09-03', '3500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-09-03 10:06:00'),
  (7, 'RCT-2026-0007', 10, 10, '2026-09-03', '1800.00', 'GCash', 'GC-100007', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-03 10:07:00'),
  (8, 'RCT-2026-0008', 11, 13, '2026-09-03', '2500.00', 'Maya', 'MY-100008', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-03 10:08:00'),
  (9, 'RCT-2026-0009', 2, 2, '2026-09-04', '3500.00', 'Bank Transfer', 'BT-100009', 1, NULL, 'valid', NULL, NULL, NULL, '2026-09-04 10:09:00'),
  (10, 'RCT-2026-0010', 5, 5, '2026-09-04', '2500.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-04 10:10:00'),
  (11, 'RCT-2026-0011', 8, 8, '2026-09-04', '2500.00', 'GCash', 'GC-100011', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-04 10:11:00'),
  (12, 'RCT-2026-0012', 12, 14, '2026-09-04', '2500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-09-04 10:12:00'),
  (13, 'RCT-2026-0013', 3, 3, '2026-09-06', '900.00', 'GCash', 'GC-100013', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-06 10:13:00'),
  (14, 'RCT-2026-0014', 6, 6, '2026-09-06', '1500.00', 'Maya', 'MY-100014', 2, NULL, 'valid', NULL, NULL, NULL, '2026-09-06 10:14:00'),
  (15, 'RCT-2026-0015', 15, 3, '2026-10-02', '1800.00', 'Bank Transfer', 'BT-100015', 1, NULL, 'valid', NULL, NULL, NULL, '2026-10-02 10:15:00'),
  (16, 'RCT-2026-0016', 18, 6, '2026-10-02', '3500.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-02 10:16:00'),
  (17, 'RCT-2026-0017', 21, 9, '2026-10-02', '3500.00', 'GCash', 'GC-100017', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-02 10:17:00'),
  (18, 'RCT-2026-0018', 13, 1, '2026-10-03', '2500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-10-03 10:18:00'),
  (19, 'RCT-2026-0019', 16, 4, '2026-10-03', '1800.00', 'GCash', 'GC-100019', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-03 10:19:00'),
  (20, 'RCT-2026-0020', 19, 7, '2026-10-03', '2000.00', 'Maya', 'MY-100020', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-03 10:20:00'),
  (21, 'RCT-2026-0021', 22, 10, '2026-10-03', '1800.00', 'Bank Transfer', 'BT-100021', 1, NULL, 'valid', NULL, NULL, NULL, '2026-10-03 10:21:00'),
  (22, 'RCT-2026-0022', 14, 2, '2026-10-04', '3500.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-04 10:22:00'),
  (23, 'RCT-2026-0023', 17, 5, '2026-10-04', '1500.00', 'GCash', 'GC-100023', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-04 10:23:00'),
  (24, 'RCT-2026-0024', 20, 8, '2026-10-04', '2500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-10-04 10:24:00'),
  (25, 'RCT-2026-0025', 23, 11, '2026-10-04', '2800.00', 'GCash', 'GC-100025', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-04 10:25:00'),
  (26, 'RCT-2026-0026', 24, 14, '2026-10-04', '2500.00', 'Maya', 'MY-100026', 2, NULL, 'valid', NULL, NULL, NULL, '2026-10-04 10:26:00'),
  (27, 'RCT-2026-0027', 19, 7, '2026-10-07', '1500.00', 'Bank Transfer', 'BT-100027', 1, NULL, 'valid', NULL, NULL, NULL, '2026-10-07 10:27:00'),
  (28, 'RCT-2026-0028', 27, 3, '2026-11-02', '1800.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-02 10:28:00'),
  (29, 'RCT-2026-0029', 30, 6, '2026-11-02', '3500.00', 'GCash', 'GC-100029', 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-02 10:29:00'),
  (30, 'RCT-2026-0030', 33, 9, '2026-11-02', '3500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-11-02 10:30:00'),
  (31, 'RCT-2026-0031', 36, 12, '2026-11-02', '2500.00', 'GCash', 'GC-100031', 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-02 10:31:00'),
  (32, 'RCT-2026-0032', 25, 1, '2026-11-03', '2500.00', 'Maya', 'MY-100032', 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-03 10:32:00'),
  (33, 'RCT-2026-0033', 28, 4, '2026-11-03', '1000.00', 'Bank Transfer', 'BT-100033', 1, NULL, 'valid', NULL, NULL, NULL, '2026-11-03 10:33:00'),
  (34, 'RCT-2026-0034', 31, 7, '2026-11-03', '2000.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-03 10:34:00'),
  (35, 'RCT-2026-0035', 33, 9, '2026-11-03', '3500.00', 'Cash', NULL, 2, 'Duplicate entry recorded by mistake', 'voided', 1, '2026-11-04 09:15:00', 'Duplicate entry recorded by mistake', '2026-11-03 10:35:00'),
  (36, 'RCT-2026-0036', 34, 10, '2026-11-03', '1800.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-11-03 10:36:00'),
  (37, 'RCT-2026-0037', 26, 2, '2026-11-04', '3500.00', 'GCash', 'GC-100037', 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-04 10:37:00'),
  (38, 'RCT-2026-0038', 32, 8, '2026-11-04', '2500.00', 'Maya', 'MY-100038', 2, NULL, 'valid', NULL, NULL, NULL, '2026-11-04 10:38:00'),
  (39, 'RCT-2026-0039', 35, 11, '2026-11-04', '2800.00', 'Bank Transfer', 'BT-100039', 1, NULL, 'valid', NULL, NULL, NULL, '2026-11-04 10:39:00'),
  (40, 'RCT-2026-0040', 38, 2, '2026-12-01', '2000.00', 'Cash', NULL, 2, NULL, 'valid', NULL, NULL, NULL, '2026-12-01 10:40:00'),
  (41, 'RCT-2026-0041', 42, 6, '2026-12-01', '1500.00', 'GCash', 'GC-100041', 2, NULL, 'valid', NULL, NULL, NULL, '2026-12-01 10:41:00'),
  (42, 'RCT-2026-0042', 44, 8, '2026-12-01', '2500.00', 'Cash', NULL, 1, NULL, 'valid', NULL, NULL, NULL, '2026-12-01 10:42:00'),
  (43, 'RCT-2026-0043', 37, 1, '2026-12-02', '2500.00', 'GCash', 'GC-100043', 2, NULL, 'valid', NULL, NULL, NULL, '2026-12-02 10:43:00'),
  (44, 'RCT-2026-0044', 39, 3, '2026-12-02', '1800.00', 'Maya', 'MY-100044', 2, NULL, 'valid', NULL, NULL, NULL, '2026-12-02 10:44:00'),
  (45, 'RCT-2026-0045', 47, 11, '2026-12-02', '1000.00', 'Bank Transfer', 'BT-100045', 1, NULL, 'valid', NULL, NULL, NULL, '2026-12-02 10:45:00');

-- Sample audit log entries (is_demo = 1)
INSERT IGNORE INTO audit_logs
  (id, user_id, username_snapshot, action, module, description, ip_address, user_agent, is_demo, created_at)
VALUES
  (1, 1, 'admin', 'Successful Login', 'Authentication', 'Administrator signed in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-27 08:02:11'),
  (2, 2, 'staff', 'Successful Login', 'Authentication', 'Staff member signed in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-27 08:15:40'),
  (3, 2, 'staff', 'Payment Recorded', 'Payments', 'Recorded a payment', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-27 08:31:05'),
  (4, NULL, 'staff', 'Failed Login', 'Authentication', 'Wrong password (attempt 1 of 5)', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:10:02'),
  (5, NULL, 'staff', 'Failed Login', 'Authentication', 'Wrong password (attempt 2 of 5)', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:10:20'),
  (6, NULL, 'staff', 'Failed Login', 'Authentication', 'Wrong password (attempt 3 of 5)', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:10:41'),
  (7, NULL, 'staff', 'Failed Login', 'Authentication', 'Wrong password (attempt 4 of 5)', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:11:03'),
  (8, 2, 'staff', 'Account Locked', 'Security', 'Account locked for 15 minutes after 5 failed attempts', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:11:25'),
  (9, 1, 'admin', 'Account Unlocked', 'Security', 'Administrator reviewed and unlocked the staff account', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-28 20:40:10'),
  (10, 2, 'staff', 'Unauthorized Access Attempt', 'Security', 'Staff account tried to open the Users page (admin only)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-29 09:05:33'),
  (11, 1, 'admin', 'Tenant Added', 'Tenants', 'Registered tenant Liza Navarro', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-01 09:00:00'),
  (12, 1, 'admin', 'Bill Generated', 'Billing', 'Generated bills for December 2026', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-12-01 08:00:00'),
  (13, 1, 'admin', 'Payment Voided', 'Payments', 'Voided a duplicate payment', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-11-04 09:15:00'),
  (14, 1, 'admin', 'Successful Login', 'Authentication', 'Administrator signed in', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-12-01 07:55:12'),
  (15, 2, 'staff', 'Logout', 'Authentication', 'Staff member signed out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, '2026-12-01 17:02:48');

INSERT IGNORE INTO login_attempts
  (id, user_id, username_attempted, ip_address, user_agent, was_successful, is_demo, attempted_at)
VALUES
  (1, 1, 'admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, 1, '2026-11-27 08:02:11'),
  (2, 2, 'staff', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, 1, '2026-11-27 08:15:40'),
  (3, 2, 'staff', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-28 20:10:02'),
  (4, 2, 'staff', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-28 20:10:20'),
  (5, 2, 'staff', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-28 20:10:41'),
  (6, 2, 'staff', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-28 20:11:03'),
  (7, 2, 'staff', '192.0.2.45', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-28 20:11:25'),
  (8, NULL, 'administrator', '198.51.100.23', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-30 22:01:10'),
  (9, NULL, 'root', '198.51.100.23', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-30 22:01:31'),
  (10, NULL, 'test', '198.51.100.23', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-30 22:01:52'),
  (11, NULL, 'admin1', '198.51.100.23', 'Mozilla/5.0 (Windows NT 10.0)', 0, 1, '2026-11-30 22:02:14'),
  (12, 1, 'admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0)', 1, 1, '2026-12-01 07:55:12');

-- Sample intrusion alerts (is_demo = 1)
INSERT IGNORE INTO security_alerts
  (id, alert_type, severity, description, related_user_id, ip_address, status, resolved_by, detected_at, resolved_at, is_demo)
VALUES
  (1, 'Multiple Failed Logins', 'high', '5 failed logins for one account from 192.0.2.45', 2, '192.0.2.45', 'reviewed', 1, '2026-11-28 20:11:30', '2026-11-28 20:40:00', 1),
  (2, 'Account Locked', 'medium', 'Account "staff" locked after repeated failures', 2, '192.0.2.45', 'resolved', 1, '2026-11-28 20:11:26', '2026-11-28 20:40:10', 1),
  (3, 'Unauthorized Access Attempt', 'medium', 'Staff account requested an admin-only page', 2, '127.0.0.1', 'open', NULL, '2026-11-29 09:05:34', NULL, 1),
  (4, 'Repeated Failed Logins From One IP', 'high', '4 failed logins with different usernames from 198.51.100.23', NULL, '198.51.100.23', 'open', NULL, '2026-11-30 22:02:15', NULL, 1),
  (5, 'CSRF Validation Failure', 'low', 'A form was submitted with an invalid security token', NULL, '192.0.2.77', 'open', NULL, '2026-12-01 10:20:00', NULL, 1);

INSERT IGNORE INTO notifications
  (id, user_id, title, message, is_read, created_at)
VALUES
  (1, 1, 'Security alert: Repeated Failed Logins From One IP', 'Repeated failed logins from 198.51.100.23', 0, '2026-11-30 22:02:16'),
  (2, 1, 'Security alert', 'Staff account requested an admin-only page', 0, '2026-11-29 09:05:35');
