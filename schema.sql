-- ============================================================
--  eTiket — Local Government IT Service Management
--  MySQL 8.x schema + sample data
--
--  Import through phpMyAdmin: Import tab > choose this file > Go.
--  The script creates the `eticket` database itself, so import it
--  from the server home (no database selected) or from any database.
--
--  All seeded accounts use the password:  password
--  Demo usernames: user / admin / superadmin (or their e-mail address).
-- ============================================================

CREATE DATABASE IF NOT EXISTS `eticket`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `eticket`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `audit_log`;
DROP TABLE IF EXISTS `login_codes`;      -- removed two-factor feature
DROP TABLE IF EXISTS `backup_codes`;
DROP TABLE IF EXISTS `trusted_devices`;
DROP TABLE IF EXISTS `account_requests`;   -- removed feature; dropped so old databases upgrade cleanly
DROP TABLE IF EXISTS `mail_queue`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `priority_rules`;
DROP TABLE IF EXISTS `ticket_comments`;
DROP TABLE IF EXISTS `assignment_rules`;   -- removed feature; dropped so old databases upgrade cleanly
DROP TABLE IF EXISTS `ticket_followers`;
DROP TABLE IF EXISTS `mystaff_codes`;
DROP TABLE IF EXISTS `staff_directory`;
DROP TABLE IF EXISTS `user_systems`;
DROP TABLE IF EXISTS `ticket_history`;
DROP TABLE IF EXISTS `tickets`;
DROP TABLE IF EXISTS `notification_templates`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `submodules`;
DROP TABLE IF EXISTS `modules`;
DROP TABLE IF EXISTS `systems`;
DROP TABLE IF EXISTS `vendors`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `departments`;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
--  Departments
-- ------------------------------------------------------------
CREATE TABLE `departments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `code`       VARCHAR(8)   NOT NULL,                  -- short code: a Jabatan's own (KHP), or a Bahagian's suffix after its Jabatan's (IT -> shown and numbered as KHP-IT). Proposed by the system, locked once ticket_seq > 0.
  `parent_id`  INT UNSIGNED DEFAULT NULL,              -- NULL = top level (a Jabatan, or a Bahagian under Pejabat Datuk Bandar); otherwise the Jabatan this Bahagian/Unit belongs to
  `parent_key` INT UNSIGNED AS (COALESCE(`parent_id`, 0)) STORED,   -- so a code only has to be unique among siblings (every Jabatan has a "UP" Unit Pentadbiran)
  `ticket_seq` INT UNSIGNED NOT NULL DEFAULT 0,        -- last running number issued for this department (each Bahagian counts its own)
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_departments_name` (`name`),
  UNIQUE KEY `uq_departments_code` (`parent_key`, `code`),
  KEY `idx_departments_parent` (`parent_id`),
  CONSTRAINT `fk_departments_parent` FOREIGN KEY (`parent_id`) REFERENCES `departments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `departments` (`id`, `name`, `code`, `parent_id`) VALUES
  -- Carta Organisasi MBAS, berkuatkuasa 7 Jun 2026. Top level = the 9 Jabatan and the
  -- Bahagian under Pejabat Datuk Bandar (code KHP -> tickets KHP-0001). A Bahagian / Unit under a
  -- Jabatan carries a suffix (IT -> shown as KHP-IT, tickets KHP-IT-0001).
  (1,  'Jabatan Khidmat Pengurusan',                     'KHP', NULL),
  (2,  'Jabatan Perancangan Korporat dan Strategik',     'PKS', NULL),
  (3,  'Jabatan Kewangan',                               'KEW', NULL),
  (4,  'Jabatan Penilaian dan Pengurusan Harta',         'PPH', NULL),
  (5,  'Jabatan Perancangan Pembangunan',                'PPB', NULL),
  (6,  'Jabatan Kejuruteraan',                           'KEJ', NULL),
  (7,  'Jabatan Kesihatan Persekitaran',                 'KES', NULL),
  (8,  'Jabatan Pembangunan Kemasyarakatan',             'PKM', NULL),
  (9,  'Jabatan Kawalan Bangunan',                       'KWB', NULL),
  -- Pejabat Datuk Bandar
  (10, 'Bahagian Audit Dalam',                           'AUD', NULL),
  (11, 'Bahagian Undang-Undang',                         'UUD', NULL),
  (12, 'Bahagian Pusat Setempat (OSC)',                  'OSC', NULL),
  (13, 'Bahagian Bekalan dan Kontrak',                   'BBK', NULL),
  (14, 'Bahagian Penguatkuasaan',                        'PKU', NULL),
  (15, 'Bahagian UTC Kedah',                             'UTC', NULL),
  (16, 'Bahagian Integriti',                             'INT', NULL),
  (17, 'Bahagian Landskap dan Rekreasi',                 'LSR', NULL),
  (55, 'Pejabat Datuk Bandar',                           'PDB', NULL),   -- the office itself and the Ahli Majlis (HR list "AHLI MAJLIS")
  -- Jabatan Khidmat Pengurusan (KHP). Bahagian Teknologi Maklumat is the IT helpdesk's home.
  (18, 'Bahagian Sumber Manusia',                            'SM',   1),
  (19, 'Bahagian Pentadbiran',                               'PTB',  1),
  (20, 'Bahagian Teknologi Maklumat',                    'IT',  1),   -- KHP-IT: the IT helpdesk
  (21, 'Cawangan Pokok Sena',                                'CPS',  1),
  (22, 'Unit Pentadbiran (Khidmat Pengurusan)',              'UP',   1),
  -- Jabatan Perancangan Korporat dan Strategik (PKS)
  (23, 'Bahagian Perancangan Strategik',                     'PS',   2),
  (24, 'Bahagian Kualiti dan Komunikasi Korporat',           'KKK',  2),
  (25, 'Unit Pentadbiran (Perancangan Korporat)',            'UP',   2),
  -- Jabatan Kewangan (KEW)
  (26, 'Bahagian Hasil',                                     'HSL',  3),
  (27, 'Bahagian Akaun',                                     'AKN',  3),
  (28, 'Bahagian Bayaran dan Belanjawan',                    'BB',   3),
  (29, 'Unit Pentadbiran (Kewangan)',                        'UP',   3),
  -- Jabatan Penilaian dan Pengurusan Harta (PPH)
  (30, 'Bahagian Penilaian',                                 'PNL',  4),
  (31, 'Bahagian Pengurusan Harta',                          'PH',   4),
  (32, 'Unit Pesuruhjaya Bangunan (COB)',                    'COB',  4),
  (33, 'Unit Pentadbiran (Penilaian)',                       'UP',   4),
  -- Jabatan Perancangan Pembangunan (PPB)
  (34, 'Bahagian Kawalan Perancangan',                       'KP',   5),
  (35, 'Bahagian Rancangan Pembangunan',                     'RP',   5),
  (36, 'Bahagian GIS dan Penguatkuasaan',                    'GIS',  5),
  (37, 'Unit Pentadbiran (Perancangan Pembangunan)',         'UP',   5),
  -- Jabatan Kejuruteraan (KEJ)
  (38, 'Bahagian Pembangunan dan Kerja Awam',                'PKA',  6),
  (39, 'Bahagian Jalan dan Lalulintas',                      'JL',   6),
  (40, 'Bahagian Perparitan dan Saliran',                    'PS',   6),
  (41, 'Bahagian Mekanikal dan Elektrikal',                  'ME',   6),
  (42, 'Unit Pentadbiran (Kejuruteraan)',                    'UP',   6),
  -- Jabatan Kesihatan Persekitaran (KES)
  (43, 'Bahagian Perkhidmatan Bandar',                       'PB',   7),
  (44, 'Bahagian Pelesenan',                                 'LSN',  7),
  (45, 'Bahagian Pengurusan Pasar dan Penjaja',              'PP',   7),
  (46, 'Bahagian Kawalan Penyakit, Promosi Kesihatan dan Inspektorat', 'KPK',  7),
  (47, 'Unit Gerak Cepat',                                   'UGC',  7),
  (48, 'Unit Pentadbiran (Kesihatan Persekitaran)',          'UP',   7),
  -- Jabatan Pembangunan Kemasyarakatan (PKM)
  (49, 'Bahagian Sukan, Komuniti dan LA21',                  'SKL',  8),   -- LA21 = Local Agenda 21
  (50, 'Bahagian Pelancongan dan Kebudayaan',                'PK',   8),
  (51, 'Unit Pentadbiran (Pembangunan Kemasyarakatan)',      'UP',   8),
  -- Jabatan Kawalan Bangunan (KWB)
  (52, 'Bahagian Bangunan Baru dan Penguatkuasaan',          'BBP',  9),
  (53, 'Bahagian Arkitek dan Kawalan Bangunan',              'AKB',  9),
  (54, 'Unit Pentadbiran (Kawalan Bangunan)',                'UP',   9);

-- ------------------------------------------------------------
--  Users (all roles live in one table; role decides the UI)
-- ------------------------------------------------------------
CREATE TABLE `users` (
  `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`                 VARCHAR(120) NOT NULL,
  `username`             VARCHAR(60)  NOT NULL,
  `staff_id`             VARCHAR(20)  DEFAULT NULL,                -- MBAS staff ID used to sign in (vendor logins have none)
  `email`                VARCHAR(190) NOT NULL,
  `phone`                VARCHAR(40)  DEFAULT NULL,
  `password_hash`        VARCHAR(255) NOT NULL,
  `role`                 ENUM('user','pic','ketua_unit','vendor','admin','superadmin') NOT NULL DEFAULT 'user',
  `acting_head`          TINYINT(1) NOT NULL DEFAULT 0,             -- a Ketua Unit appointed acting Ketua Bahagian: keeps the role, gains every Ketua Bahagian power   -- superadmin = Ketua Bahagian (finishes tickets, system settings); ketua_unit = Ketua Unit (assigns PIC / vendor, checks the fix)
  `vendor_id`            INT UNSIGNED DEFAULT NULL,                -- vendor accounts: which company they belong to
  `department_id`        INT UNSIGNED NOT NULL,
  `status`               ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `language`             ENUM('en','ms') NOT NULL DEFAULT 'ms',
  `last_login_at`        DATETIME DEFAULT NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_staff_id` (`staff_id`),
  KEY `idx_users_department` (`department_id`),
  KEY `idx_users_role_status` (`role`, `status`),
  CONSTRAINT `fk_users_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- password for every seeded account: "password"
SET @pw = '$2y$10$c5t4mjZkFtqBCpytYSL3B.M7r5bwNmyg0YmuHwHUh9qsYLArKZ84a';

INSERT INTO `users` (`id`, `name`, `username`, `email`, `phone`, `password_hash`, `role`, `department_id`, `status`) VALUES
  (1,  'Aiman Hakim',      'user',            'aiman.hakim@mbas.gov.my',      '012-345 6789', @pw, 'user',       31, 'active'),
  (2,  'Liliwaty binti Sulaiman',  'admin',           'ict@mbas.gov.my', NULL, @pw, 'admin',      20, 'active'),
  (3,  'Muhammad Anas bin Abd Rahim', 'superadmin',   'mdanasrahim@gmail.com',        NULL, @pw, 'superadmin', 20, 'active'),
  (4,  'Siti Nur Aisyah',  'aisyah.nur',      'aisyah.nur@mbas.gov.my',       '012-221 4455', @pw, 'user',       30, 'active'),
  (5,  'Rosli Ahmad',      'rosli.ahmad',     'rosli.ahmad@mbas.gov.my',      '012-778 3311', @pw, 'user',       30, 'inactive'),
  (6,  'Siti Aminah',      'siti.aminah',     'siti.aminah@mbas.gov.my',      '013-556 7788', @pw, 'user',       27, 'active'),
  (7,  'Kumaresan Vellu',  'kumaresan.v',     'kumaresan.v@mbas.gov.my',      '013-990 1122', @pw, 'user',       26, 'active'),
  (8,  'Mei Ling',         'mei.ling',        'mei.ling@mbas.gov.my',         '019-334 5566', @pw, 'user',       18, 'active'),
  (9,  'Hafiz Iskandar',   'hafiz.iskandar',  'hafiz.iskandar@mbas.gov.my',   '019-887 6655', @pw, 'user',       39, 'active'),
  (10, 'Halimah binti Ibrahim',    'halimah.ibrahim', 'halimahibrahim215@gmail.com',   NULL, @pw, 'admin',      20, 'active'),
  (11, 'Azizi bin Aziz',           'azizi.aziz',      'azizizizi100@gmail.com',        NULL, @pw, 'admin',      20, 'active'),
  (12, 'Zulkifli Omar',    'zulkifli.omar',   'zulkifli.omar@mbas.gov.my',    '013-667 8899', @pw, 'user',       19, 'active'),
  (13, 'Ganesh Pillai',    'ganesh.pillai',   'ganesh.pillai@mbas.gov.my',    '019-112 3344', @pw, 'user',       38, 'active'),
  (14, 'Norhayati Zainal', 'norhayati.z',     'norhayati.z@mbas.gov.my',      '019-556 7788', @pw, 'user',       40, 'active'),
  -- Bahagian Teknologi Maklumat, from Carta Organisasi BTM 2025: the Unit Pentadbiran staff run the helpdesk desk (Admin),
  -- the Penolong Pegawai Teknologi Maklumat are the PICs. E-mails and staff IDs are from the MBAS user list (SenaraiPengguna, 8 Oct 2026).
  (15, 'Ahmad Suhairi bin Abu Bakar', 'suhairi.bakar', 'suhairi@mbas.gov.my',     NULL, @pw, 'pic',        20, 'active'),
  (16, 'Noor Azizah binti Idris',  'azizah.idris',    'noorazizah@mbas.gov.my',       NULL, @pw, 'pic',        20, 'active'),
  (17, 'Mohd Shahril bin Hashim',  'shahril.hashim',  'shahril@mbas.gov.my',    NULL, @pw, 'pic',        20, 'active'),
  (21, 'Muhammad Shafiq bin Amerudin',  'syafiq.amerudin', 'shafiq@mbas.gov.my', NULL, @pw, 'pic',    20, 'active'),
  (22, 'Muhammad Syakir bin Mohd Sukor', 'pic',            'syakir@mbas.gov.my',    NULL, @pw, 'pic',    20, 'active'),
  (23, 'Mohd Danial Fitri bin Ismail',   'danial.fitri',   'danial@mbas.gov.my',    NULL, @pw, 'pic',    20, 'active'),
  (24, 'Thariq Mukhlis bin Zaid',        'thariq.mukhlis', 'thariqmukhlis93@gmail.com',  NULL, @pw, 'pic',    20, 'active'),
  -- Ketua Unit: Azani Hafizi (Unit Sistem dan Aplikasi) and Norzawani (Unit Infrastruktur dan Keselamatan ICT). The Admin refers each
  -- ticket to one of them; they assign the PIC or vendor and check the fix.
  (19, 'Azani Hafizi bin Abdul Rahim', 'ketuaunit',    'hafizi@mbas.gov.my',      NULL, @pw, 'ketua_unit', 20, 'active'),
  (20, 'Norzawani bin Jusoh',      'norzawani.jusoh', 'zawani@mbas.gov.my',   NULL, @pw, 'ketua_unit', 20, 'active'),
  -- Vendor account: signs in to see only tickets passed to Pembekal ePBT (demo).
  (18, 'Farhan Zaki',      'vendor',          'farhan@vendor-epbt.my',     '03-2222 1111', @pw, 'vendor',     20, 'active');

-- Staff IDs. Staff sign in with this ID; the username and e-mail still work. The BTM staff carry their real
-- MBAS staff numbers (from the MBAS user list), so a MySTAFF sign-in lands on the prepared account and keeps its role.
-- The demo submitters and the vendor account have none: invented numbers would collide with real MBAS staff
-- numbers (every 5-digit value belongs to someone in the HR list), and vendors are not MBAS staff.
UPDATE `users` SET staff_id = CASE id
  WHEN 3 THEN '11126' WHEN 19 THEN '10041' WHEN 20 THEN '10040'                                   -- Ketua Bahagian, Ketua Unit
  WHEN 2 THEN '10194' WHEN 10 THEN '11087' WHEN 11 THEN '10467'                                   -- Admin
  WHEN 15 THEN '10027' WHEN 16 THEN '10039' WHEN 17 THEN '10120' WHEN 21 THEN '11027'             -- PIC
  WHEN 22 THEN '10892' WHEN 23 THEN '11042' WHEN 24 THEN '11129' END
WHERE id IN (2, 3, 10, 11, 15, 16, 17, 19, 20, 21, 22, 23, 24);

-- ------------------------------------------------------------
--  Vendors: outside companies a ticket can be passed to when IT cannot
--  fix it. A system may name its default vendor.
-- ------------------------------------------------------------
CREATE TABLE `vendors` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(120) NOT NULL,
  `contact_name` VARCHAR(120) DEFAULT NULL,
  `email`        VARCHAR(190) DEFAULT NULL,
  `phone`        VARCHAR(40)  DEFAULT NULL,
  `is_active`    TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vendors_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `vendors` (`id`, `name`, `contact_name`, `email`, `phone`) VALUES
  (1, 'Pembekal ePBT Sdn Bhd (demo)',    'Encik Farhan', 'support@vendor-epbt.my',    '03-2222 1111'),
  (2, 'Pembekal eKlinik Sdn Bhd (demo)', 'Puan Lim',     'helpdesk@vendor-eklinik.my', '03-3333 2222'),
  (3, 'TM Business (network)',     'NOC',          'noc@tm.com.my',             '1-300-88-1515');

ALTER TABLE `users` ADD CONSTRAINT `fk_users_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL;
UPDATE `users` SET vendor_id = 1 WHERE id = 18;

-- ------------------------------------------------------------
--  Systems and their modules. A ticket names one system and one module of
--  it, both chosen from lists (System settings > Systems and modules).
-- ------------------------------------------------------------
CREATE TABLE `systems` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,               -- disabled systems disappear from the submit form
  `sort_order` INT NOT NULL DEFAULT 0,
  `vendor_id`  INT UNSIGNED DEFAULT NULL,                    -- default vendor pre-selected when a ticket goes With Vendor
  `kind`       ENUM('internal','vendor','external') NOT NULL DEFAULT 'internal',   -- who really owns it: BTM, an outside company, or another agency (JPA, KPKT, MAMPU)
  `note`       VARCHAR(255) DEFAULT NULL,                    -- shown to the submitter and the IT team, e.g. "Run by JPA; BTM helps with access only"
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_systems_name` (`name`),
  CONSTRAINT `fk_systems_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `systems` (`id`, `name`, `is_enabled`, `sort_order`) VALUES
  -- The systems on Webnet MBAS (Sistem tab). Modules are kept minimal; add
  -- the real menu items of each system from System settings > Systems and modules.
  (1,  'SISTEM EPBT',                    1, 1),   -- sistem induk MBAS
  (2,  'ICT CENTRE',                     1, 2),   -- pelbagai sistem dalaman (network, printers, PCs)
  (3,  'ISEDAR (ADUAN ONLINE)',          1, 3),   -- pengurusan aduan online
  (4,  'ESUBMISSION',                    1, 4),   -- pemantauan hasil bahagian kawalan
  (5,  'EPBAY',                          1, 5),   -- pemantauan bayaran
  (6,  'IHADIR',                         1, 6),   -- kehadiran MBAS
  (7,  'IREP',                           1, 7),   -- pelaporan MBAS
  (8,  'ESIM',                           1, 8),   -- maklumat kebenaran merancang elektronik
  (9,  'EKLINIK',                        1, 9),   -- tuntutan perubatan kakitangan
  (10, 'ITREE',                          1, 10),  -- inventori pokok
  (11, 'EGL',                            1, 11),  -- cetak surat pengesahan diri
  (12, 'EDEPOSIT',                       1, 12),  -- pengurusan deposit
  (13, 'SISTEM EDATALAND (OSC)',         1, 13),
  (14, 'SISTEM PEMANTAUAN KEBERSIHAN',   1, 14),
  (15, 'EBOOK BELANJAWAN',               1, 15),
  (16, 'SISTEM ISO ONLINE',              1, 16),
  (17, 'SISTEM SYNOLOGY MBAS',           1, 17),
  (18, 'REST API MBAS',                  1, 18),
  -- further down the same Webnet page
  (19, 'PBTPAY',                         1, 19),  -- PBTPay KPKT
  (20, 'HRMIS 2.0',                      1, 20),  -- pengurusan maklumat sumber manusia
  (21, 'FAST MBAS',                      1, 21),  -- aplikasi sehenti pembayaran elektronik
  (22, 'PORTAL MBAS',                    1, 22),
  (23, 'EMEL RASMI MBAS',                1, 23),
  (24, 'SISTEM EPA (ENFORCEMENT PERFORMANCE ADMINISTRATION)', 1, 24),
  (25, 'SISTEM MYMESYUARAT',             1, 25),
  (26, 'EJKT (EPROFAIL)',                1, 26);

UPDATE `systems` SET vendor_id = 1 WHERE id = 1;   -- SISTEM EPBT -> Pembekal ePBT (demo)
UPDATE `systems` SET vendor_id = 2 WHERE id = 9;   -- EKLINIK     -> Vendor eKlinik (demo)
UPDATE `systems` SET vendor_id = 3 WHERE id = 2;   -- ICT CENTRE  -> TM Business (network)

-- Who owns each system. Internal = BTM's own; vendor = an outside company maintains it for MBAS;
-- external = another agency's system, where BTM can only help with access, browser or network problems.
UPDATE `systems` SET kind = 'vendor' WHERE id IN (1, 9);
UPDATE `systems` SET kind = 'external', note = 'Sistem Jabatan Perkhidmatan Awam (JPA). BTM membantu masalah log masuk, pelayar dan rangkaian sahaja; masalah data atau fungsi dirujuk kepada JPA / Bahagian Sumber Manusia.' WHERE id = 20;
UPDATE `systems` SET kind = 'external', note = 'Sistem Kementerian Perumahan dan Kerajaan Tempatan (KPKT). BTM membantu masalah akses sahaja; masalah bayaran dirujuk kepada KPKT.' WHERE id = 19;
UPDATE `systems` SET kind = 'external', note = 'Sistem MAMPU. BTM membantu masalah akses sahaja; masalah fungsi dirujuk kepada MAMPU.' WHERE id = 25;
-- The other systems Webnet lists under "Sistem Luaran": nobody in BTM looks after them, so no PIC is ticked for them.
UPDATE `systems` SET kind = 'external', note = 'Sistem luaran (Webnet: Sistem Luaran). BTM tidak menyelenggara sistem ini; aduan dibantu untuk masalah akses, pelayar atau rangkaian sahaja, selebihnya dirujuk kepada pihak yang mengendalikan sistem.' WHERE id IN (21, 22, 23, 24, 26);

CREATE TABLE `modules` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `system_id`  INT UNSIGNED NOT NULL,
  `name`       VARCHAR(120) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_modules_system_name` (`system_id`, `name`),
  CONSTRAINT `fk_modules_system` FOREIGN KEY (`system_id`) REFERENCES `systems` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `modules` (`system_id`, `name`, `sort_order`) VALUES
  -- ePBT: the sub-systems on the ePBT main menu (ID Pelanggan, Sub-Sistem Hasil, Sub-Sistem Perakaunan, Integrasi Sistem, Penerimaan Bayaran Agensi)
  (1, 'ID Pelanggan', 1), (1, 'Sub-Sistem Hasil', 2), (1, 'Sub-Sistem Perakaunan', 3), (1, 'Integrasi Sistem', 4), (1, 'Penerimaan Bayaran Agensi', 5),
  -- ICT Centre: internal infrastructure handled by IT
  (2, 'Pemacu Kongsi / Rangkaian', 1), (2, 'Wi-Fi', 2), (2, 'VPN', 3), (2, 'Pencetak', 4), (2, 'Sidang Video', 5), (2, 'Komputer / Laptop', 6), (2, 'Umum', 7),
  (3, 'Aduan Baru', 1), (3, 'Semak Aduan', 2), (3, 'Aduan GIS', 3), (3, 'Log Masuk / Akses', 4), (3, 'Umum', 5),   -- iSedar public menu
  (4, 'Log Masuk / Akses', 1), (4, 'Umum', 2),
  (5, 'Bayaran', 1), (5, 'Log Masuk / Akses', 2), (5, 'Umum', 3),
  (6, 'Kehadiran', 1), (6, 'Alasan Kehadiran', 2), (6, 'Kakitangan', 3), (6, 'Laporan', 4), (6, 'Aduan Sistem', 5), (6, 'Log Masuk / Akses', 6), (6, 'Umum', 7),   -- iHadir notice board
  (7, 'Laporan', 1), (7, 'Log Masuk / Akses', 2), (7, 'Umum', 3),
  (8, 'Pengurusan KMTT', 1), (8, 'Penguatkuasaan & Notis', 2), (8, 'Pengurusan Bayaran', 3), (8, 'Pengurusan Taman', 4), (8, 'Laporan PDF/Excel', 5), (8, 'Paparan Awam (Peta)', 6), (8, 'Log Masuk / Akses', 7), (8, 'Umum', 8),   -- e-SIM JPP "Modul-Modul Utama"
  (9, 'Permohonan Tuntutan', 1), (9, 'Semakan Status & Baki', 2), (9, 'Laporan Tuntutan', 3), (9, 'Log Masuk / Akses', 4), (9, 'Umum', 5),   -- eKlinik login page (Bahagian Sumber Manusia)
  (10, 'Inventori Pokok', 1), (10, 'Peta', 2), (10, 'Log Masuk / Akses', 3), (10, 'Umum', 4),
  (11, 'Cetak Surat', 1), (11, 'Log Masuk / Akses', 2), (11, 'Umum', 3),
  (12, 'Deposit', 1), (12, 'Cagaran', 2), (12, 'Log Masuk / Akses', 3), (12, 'Umum', 4),   -- eDeposit login page
  (13, 'Log Masuk / Akses', 1), (13, 'Umum', 2),
  (14, 'Aduan Kebersihan Awam', 1), (14, 'Log Masuk / Akses', 2), (14, 'Umum', 3),
  (15, 'Belanjawan Terperinci', 1), (15, 'Log Masuk / Akses', 2), (15, 'Umum', 3),
  (16, 'Fail', 1), (16, 'Log Masuk / Akses', 2), (16, 'Umum', 3),   -- "Sistem Fail MBAS"
  (17, 'Storan Fail', 1), (17, 'Log Masuk / Akses', 2), (17, 'Umum', 3),
  (18, 'API', 1), (18, 'Umum', 2),
  (19, 'Bayaran', 1), (19, 'Log Masuk / Akses', 2), (19, 'Umum', 3),
  (20, 'Log Masuk / Akses', 1), (20, 'Umum', 2),
  (21, 'Cukai Taksiran', 1), (21, 'Sewaan', 2), (21, 'Kompaun', 3), (21, 'Pelesenan', 4), (21, 'Bil Pelbagai', 5), (21, 'Pengiklanan', 6), (21, 'Log Masuk / Akses', 7), (21, 'Umum', 8),   -- fast.mbas.gov.my "Ciri Aplikasi"
  (22, 'Kandungan', 1), (22, 'Log Masuk / Akses', 2), (22, 'Umum', 3),
  (23, 'E-mel', 1), (23, 'Peti Masuk Kongsi', 2), (23, 'Log Masuk / Akses', 3), (23, 'Umum', 4),   -- Emel Rasmi MBAS (Dynamail)
  (24, 'Penguatkuasaan', 1), (24, 'Flexi Parking', 2), (24, 'Log Masuk / Akses', 3), (24, 'Umum', 4),
  (25, 'Mesyuarat', 1), (25, 'Log Masuk / Akses', 2), (25, 'Umum', 3),
  (26, 'Profil', 1), (26, 'Log Masuk / Akses', 2), (26, 'Umum', 3);

-- ------------------------------------------------------------
-- Sub-modules: an optional third level under a module (System > Module > Sub-module).
-- When a module has sub-modules, the submit form asks for one.
-- ------------------------------------------------------------
CREATE TABLE `submodules` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module_id`  INT UNSIGNED NOT NULL,
  `name`       VARCHAR(120) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_submodules_name` (`module_id`, `name`),
  CONSTRAINT `fk_submodules_module` FOREIGN KEY (`module_id`) REFERENCES `modules` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `submodules` (`module_id`, `name`, `sort_order`)
  SELECT m.id, x.name, x.ord FROM `modules` m JOIN (
    SELECT 'Modul Penilaian' AS name, 1 AS ord UNION ALL SELECT 'Modul Taksiran', 2 UNION ALL SELECT 'Modul Kutipan', 3
    UNION ALL SELECT 'Modul Kompaun', 4 UNION ALL SELECT 'Modul Sewaan', 5 UNION ALL SELECT 'Modul Pelesenan', 6
    UNION ALL SELECT 'Modul Terimaan Pelbagai', 7) x
  WHERE m.system_id = 1 AND m.name = 'Sub-Sistem Hasil';

INSERT INTO `submodules` (`module_id`, `name`, `sort_order`)
  SELECT m.id, x.name, x.ord FROM `modules` m JOIN (
    SELECT 'Modul Lejar AM' AS name, 1 AS ord UNION ALL SELECT 'Modul Jernal', 2 UNION ALL SELECT 'Modul Belanjawan', 3
    UNION ALL SELECT 'Modul Pembayaran', 4 UNION ALL SELECT 'Modul Gaji', 5 UNION ALL SELECT 'Modul Pinjaman', 6
    UNION ALL SELECT 'Modul Pelaburan', 7 UNION ALL SELECT 'Modul Pengurusan Wang Tunai', 8 UNION ALL SELECT 'Modul Pengurusan Aset', 9
    UNION ALL SELECT 'Modul Pengurusan Projek', 10 UNION ALL SELECT 'Sistem Pengurusan Maklumat', 11 UNION ALL SELECT 'Modul Penutupan Hujung Tahun', 12) x
  WHERE m.system_id = 1 AND m.name = 'Sub-Sistem Perakaunan';

-- ------------------------------------------------------------
--  Which systems each PIC handles (used to list the best PICs first when
--  an Admin assigns a ticket).
-- ------------------------------------------------------------
-- ------------------------------------------------------------
--  Senarai staf (HR): staff number -> department, uploaded by the Ketua Bahagian from the
--  HR list (System settings > Senarai staf). Authoritative for where a User account
--  belongs; checked at every sign-in ahead of the MySTAFF profile.
-- ------------------------------------------------------------
CREATE TABLE `staff_directory` (
  `staff_id`      VARCHAR(20)  NOT NULL,
  `name`          VARCHAR(120) DEFAULT NULL,
  `email`         VARCHAR(190) DEFAULT NULL,     -- from the HR file, used when MySTAFF sends none
  `phone`         VARCHAR(40)  DEFAULT NULL,     -- from the HR file, fills accounts that have no phone
  `department_id` INT UNSIGNED NOT NULL,
  `source_text`   VARCHAR(190) DEFAULT NULL,     -- the Jabatan / Bahagian text as written in the HR file
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`staff_id`),
  KEY `idx_staff_directory_department` (`department_id`),
  CONSTRAINT `fk_staff_directory_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mystaff_codes` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `department_code` VARCHAR(20)  NOT NULL DEFAULT '',   -- Jabatan code as sent by REST API MBAS (MySTAFF)
  `division_code`   VARCHAR(20)  NOT NULL DEFAULT '',   -- Bahagian code as sent; '' = the row stands for the whole Jabatan
  `department_name` VARCHAR(160) DEFAULT NULL,          -- names as sent, kept for the Settings screen
  `division_name`   VARCHAR(160) DEFAULT NULL,
  `department_id`   INT UNSIGNED DEFAULT NULL,          -- where eTiket puts staff with these codes; NULL = not decided yet
  `source`          ENUM('learned','manual') NOT NULL DEFAULT 'learned',
  `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mystaff_codes` (`department_code`, `division_code`),
  CONSTRAINT `fk_mystaff_codes_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_systems` (
  `user_id`   INT UNSIGNED NOT NULL,
  `system_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`user_id`, `system_id`),
  CONSTRAINT `fk_user_systems_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_user_systems_system` FOREIGN KEY (`system_id`) REFERENCES `systems` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `user_systems` (`user_id`, `system_id`) VALUES
  -- PICs carry no system ticks: every PIC may handle any internal or vendor system, so the Ketua Unit's list is
  -- ordered by workload alone. Only the two Ketua Unit are ticked, which decides which unit a ticket is referred to:
  -- Norzawani looks after the infrastructure systems, Azani Hafizi the business systems.
  -- External-agency systems (19-26 except 2 and 17-18) have no keeper in BTM, so nobody is ticked for them.
  (20, 2), (20, 17), (20, 18),
  (19, 1), (19, 3), (19, 4), (19, 5), (19, 6), (19, 7), (19, 8), (19, 9), (19, 10), (19, 11), (19, 12), (19, 13), (19, 14), (19, 15), (19, 16);

-- ------------------------------------------------------------
--  Tickets
--  `id` is the internal key used in URLs. `reference` is the number people
--  see and quote: <department code>-<running number per department>,
--  e.g. PPH-0035. The counter lives in departments.ticket_seq and is
--  incremented inside the insert transaction (see next_ticket_reference()).
-- ------------------------------------------------------------
CREATE TABLE `tickets` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference`       VARCHAR(20)  NOT NULL,
  `system`          VARCHAR(120) NOT NULL DEFAULT '',            -- chosen from the systems list
  `module`          VARCHAR(120) NOT NULL,                       -- chosen from that system's modules
  `submodule`       VARCHAR(120) NOT NULL DEFAULT '',            -- chosen from that module's sub-modules, when it has any
  `priority`        ENUM('High','Medium','Low') DEFAULT NULL,   -- NULL = not yet triaged by an admin
  `rule_priority`   ENUM('High','Medium','Low') DEFAULT NULL,   -- suggestion from the keyword rules (never authoritative)
  `rule_reason`     VARCHAR(255) DEFAULT NULL,
  `priority_set_by` INT UNSIGNED DEFAULT NULL,
  `priority_set_at` DATETIME DEFAULT NULL,
  `status`          ENUM('Open','With Unit Head','In Progress','On Hold','With Vendor','Reopened','Resolved','Verified','Closed') NOT NULL DEFAULT 'Open',
  `unit_head_id`    INT UNSIGNED DEFAULT NULL,                   -- Ketua Unit the Admin referred the ticket to: assigns the PIC / vendor and checks the fix
  `unit_referred_at` DATETIME DEFAULT NULL,
  `verified_by`     INT UNSIGNED DEFAULT NULL,                   -- Ketua Unit who checked the fix (status Verified); the Ketua Bahagian then finishes it
  `verified_at`     DATETIME DEFAULT NULL,
  `hold_reason`     VARCHAR(255) DEFAULT NULL,                   -- why the ticket is On Hold (waiting on vendor, user, parts...)
  `on_hold_since`   DATETIME DEFAULT NULL,                       -- set while On Hold; the SLA clock is paused
  `hold_seconds`    INT UNSIGNED NOT NULL DEFAULT 0,             -- total time already spent on hold (SLA clock excludes it)
  `vendor_id`       INT UNSIGNED DEFAULT NULL,                   -- With Vendor: which vendor has it
  `vendor_ref`      VARCHAR(80)  DEFAULT NULL,                   -- the vendor's own case / ticket number
  `vendor_expected` DATE DEFAULT NULL,                           -- when the vendor said it would be back
  `vendor_since`    DATETIME DEFAULT NULL,                       -- set while status = With Vendor (SLA clock paused)
  `vendor_seconds`  INT UNSIGNED NOT NULL DEFAULT 0,             -- total time already spent with vendors
  `responded_at`    DATETIME DEFAULT NULL,                       -- first time work started (In Progress / Resolved): SLA response
  `reopen_count`    INT UNSIGNED NOT NULL DEFAULT 0,
  `merged_into`     INT UNSIGNED DEFAULT NULL,                   -- set when this ticket was closed as a duplicate of another
  `resolved_by`     INT UNSIGNED DEFAULT NULL,                   -- admin who marked it Resolved (awaiting Super Admin confirmation)
  `resolved_at`     DATETIME DEFAULT NULL,
  `closed_by`       INT UNSIGNED DEFAULT NULL,                   -- Super Admin who confirmed closure (NULL = closed automatically)
  `closed_at`       DATETIME DEFAULT NULL,
  `submitted_by`    INT UNSIGNED NOT NULL,
  `department_id`   INT UNSIGNED NOT NULL,
  `assigned_to`     INT UNSIGNED DEFAULT NULL,
  `description`     TEXT NOT NULL,
  `resolution`      TEXT DEFAULT NULL,
  `screenshot_path` VARCHAR(255) DEFAULT NULL,
  `fix_screenshot_path` VARCHAR(255) DEFAULT NULL,      -- optional picture from the PIC showing the problem is fixed
  `attachment_path` VARCHAR(255) DEFAULT NULL,                  -- optional heavier file (PDF, DOCX, ZIP...)
  `attachment_name` VARCHAR(190) DEFAULT NULL,                  -- its original file name
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tickets_reference` (`reference`),
  KEY `idx_tickets_department` (`department_id`),
  KEY `idx_tickets_submitted_by` (`submitted_by`),
  KEY `idx_tickets_assigned_to` (`assigned_to`),
  KEY `idx_tickets_status_priority` (`status`, `priority`),
  KEY `idx_tickets_created_at` (`created_at`),
  CONSTRAINT `fk_tickets_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `fk_tickets_submitter`  FOREIGN KEY (`submitted_by`)  REFERENCES `users` (`id`),
  CONSTRAINT `fk_tickets_assignee`   FOREIGN KEY (`assigned_to`)   REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_triager`    FOREIGN KEY (`priority_set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_merged`     FOREIGN KEY (`merged_into`)     REFERENCES `tickets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_resolver`   FOREIGN KEY (`resolved_by`)     REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_unit_head` FOREIGN KEY (`unit_head_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_closer`     FOREIGN KEY (`closed_by`)       REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_vendor`     FOREIGN KEY (`vendor_id`)       REFERENCES `vendors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci AUTO_INCREMENT=1003;

-- People who follow a ticket they did not submit (submitters of duplicates merged into it).
CREATE TABLE `ticket_followers` (
  `ticket_id`  INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`ticket_id`, `user_id`),
  CONSTRAINT `fk_followers_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_followers_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Ticket comments: the conversation between the submitter and the IT
--  IT team on the ticket page. audience: all / it (internal note) / vendor (IT + the vendor's account).
-- ------------------------------------------------------------
CREATE TABLE `ticket_comments` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`   INT UNSIGNED NOT NULL,
  `user_id`     INT UNSIGNED NOT NULL,
  `body`        TEXT NOT NULL,
  `audience`    ENUM('all','it','vendor') NOT NULL DEFAULT 'all',
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_comments_ticket` (`ticket_id`, `created_at`),
  CONSTRAINT `fk_comments_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comments_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dates are relative to "now" so the demo always shows live overdue /
-- escalated states and a meaningful 14-day trend.
-- Two demo tickets.
--   1001  PPH-PH-0001  Aiman (Bahagian Pengurusan Harta), ePBT · Sewaan. Just submitted, auto-triaged
--                   Medium, waiting for the Admin to refer it to a Ketua Unit. Use it to walk the
--                   whole flow live: refer -> Ketua Unit picks PIC or vendor -> fix -> check -> finish.
--   1002  KEW-AKN-0001  Siti Aminah (Bahagian Akaun), iHadir · Laporan. Referred to Ketua Unit Azlina,
--                   fixed by PIC Hafiz and marked Resolved: waiting for the Ketua Unit to check, then
--                   the Ketua Bahagian to finish and e-mail the submitter.
INSERT INTO `tickets`
  (`id`, `reference`, `system`, `module`, `priority`, `rule_priority`, `rule_reason`, `priority_set_at`, `status`,
   `unit_head_id`, `unit_referred_at`, `submitted_by`, `department_id`, `assigned_to`, `responded_at`,
   `resolved_by`, `resolved_at`, `description`, `resolution`, `created_at`) VALUES
  (1001, 'tmp-1001', 'SISTEM EPBT', 'Sewaan', 'Medium', 'Medium', 'No keyword matched', DATE_SUB(NOW(), INTERVAL 2 HOUR), 'Open',
   NULL, NULL, 1, 31, NULL, NULL,
   NULL, NULL,
   'Invois sewaan untuk kiosk #14 tidak boleh dijana. Halaman beku pada langkah pengesahan dan perlu ditutup dari Task Manager. Kiosk lain tiada masalah.',
   NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  (1002, 'tmp-1002', 'IHADIR', 'Laporan', 'Medium', 'Medium', 'No keyword matched', DATE_SUB(NOW(), INTERVAL 2 DAY), 'Resolved',
   19, DATE_SUB(NOW(), INTERVAL 46 HOUR), 6, 27, 15, DATE_SUB(NOW(), INTERVAL 44 HOUR),
   15, DATE_SUB(NOW(), INTERVAL 3 HOUR),
   'Laporan kehadiran bulanan untuk bulan Ogos tidak boleh dijana. Butang Jana Laporan berpusing lama kemudian keluar mesej ralat.',
   'Tugasan penjanaan laporan Ogos gagal secara senyap pada 1 hb. Tugasan dijalankan semula dan laporan Ogos kini boleh dijana. Disemak bersama Puan Siti Aminah.',
   DATE_SUB(NOW(), INTERVAL 2 DAY));

-- References (PPH-PH-0001, KEW-AKN-0001): the department's full code, numbered per department.
UPDATE `tickets` t
  JOIN `departments` d ON d.id = t.department_id
  LEFT JOIN `departments` p ON p.id = d.parent_id
  JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY department_id ORDER BY id) AS rn FROM `tickets`) x ON x.id = t.id
  SET t.reference = CONCAT(COALESCE(CONCAT(p.code, '-'), ''), d.code, '-', LPAD(x.rn, 4, '0'));

UPDATE `departments` d
  JOIN (SELECT department_id, COUNT(*) AS n FROM `tickets` GROUP BY department_id) x ON x.department_id = d.id
  SET d.ticket_seq = x.n;

-- ------------------------------------------------------------
--  Ticket activity timeline
-- ------------------------------------------------------------
CREATE TABLE `ticket_history` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`     INT UNSIGNED NOT NULL,
  `actor_user_id` INT UNSIGNED DEFAULT NULL,
  `actor_name`    VARCHAR(120) NOT NULL,
  `note`          VARCHAR(255) NOT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_history_ticket` (`ticket_id`, `created_at`),
  CONSTRAINT `fk_history_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_history_actor`  FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Ticket submitted." entry for every seeded ticket, stamped at its creation time.
INSERT INTO `ticket_history` (`ticket_id`, `actor_user_id`, `actor_name`, `note`, `created_at`) VALUES
  -- PPH-PH-0001: just submitted
  (1001, 1,    'Aiman Hakim',        'Ticket submitted.',                                              DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  (1001, NULL, 'System',             'Priority set automatically to Medium (No keyword matched)',      DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  -- KEW-AKN-0001: referred, assigned, fixed, waiting for the Ketua Unit to check
  (1002, 6,    'Siti Aminah',        'Ticket submitted.',                                              DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (1002, NULL, 'System',             'Priority set automatically to Medium (No keyword matched)',      DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (1002, 2,    'Nurul Izzah',        'Referred to unit head Azlina Mohd Salleh.',                      DATE_SUB(NOW(), INTERVAL 46 HOUR)),
  (1002, 2,    'Nurul Izzah',        'Status changed to With Unit Head.',                              DATE_SUB(NOW(), INTERVAL 46 HOUR)),
  (1002, 19,   'Azlina Mohd Salleh', 'Status changed to In Progress.',                                 DATE_SUB(NOW(), INTERVAL 44 HOUR)),
  (1002, 19,   'Azlina Mohd Salleh', 'Assigned to Hafiz Ismail.',                                      DATE_SUB(NOW(), INTERVAL 44 HOUR)),
  (1002, 15,   'Hafiz Ismail',       'Status changed to Resolved.',                                    DATE_SUB(NOW(), INTERVAL 3 HOUR)),
  (1002, 15,   'Hafiz Ismail',       'Resolution notes updated.',                                      DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- A short conversation on KEW-AKN-0001.
INSERT INTO `ticket_comments` (`ticket_id`, `user_id`, `body`, `audience`, `created_at`) VALUES
  (1002, 15, 'Puan Siti, tugasan laporan Ogos gagal pada 1 hb. Saya jalankan semula sekarang; sila cuba jana laporan sekali lagi dalam sejam.', 'all', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
  (1002, 6,  'Terima kasih Encik Hafiz. Sudah boleh dijana, laporan Ogos keluar dengan lengkap.', 'all', DATE_SUB(NOW(), INTERVAL 5 HOUR)),
  (1002, 15, 'Punca: cron laporan bulanan berhenti bila pelayan dimulakan semula 1 hb. Dijadualkan semula dan dipantau.', 'it', DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- ------------------------------------------------------------
--  Priority keyword rules (System settings > Priority keywords)
--  A new ticket containing one of these words (whole word, any case,
--  English or Malay) gets that priority *suggested* to the admin. The
--  highest matching priority wins; with no match the suggestion comes
--  from the submitter's impact answers. Never authoritative.
-- ------------------------------------------------------------
CREATE TABLE `priority_rules` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `keyword`    VARCHAR(80) NOT NULL,
  `priority`   ENUM('High','Medium','Low') NOT NULL,
  `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_priority_rules_keyword` (`keyword`),
  CONSTRAINT `fk_priority_rules_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `priority_rules` (`keyword`, `priority`, `created_by`) VALUES
  ('cannot login', 'High', 3), ('tidak boleh log masuk', 'High', 3), ('cannot access', 'High', 3), ('tidak dapat akses', 'High', 3),
  ('whole office', 'High', 3), ('seluruh pejabat', 'High', 3), ('entire site', 'High', 3), ('outage', 'High', 3), ('server down', 'High', 3),
  ('payroll', 'High', 3), ('gaji', 'High', 3), ('phishing', 'High', 3), ('malware', 'High', 3), ('virus', 'High', 3), ('ransomware', 'High', 3),
  ('hacked', 'High', 3), ('digodam', 'High', 3), ('unauthorised access', 'High', 3), ('data loss', 'High', 3), ('kehilangan data', 'High', 3),
  ('deadline', 'High', 3), ('relay access denied', 'High', 3),
  ('slow', 'Medium', 3), ('perlahan', 'Medium', 3), ('error', 'Medium', 3), ('ralat', 'Medium', 3), ('not reflected', 'Medium', 3),
  ('missing', 'Medium', 3), ('hilang', 'Medium', 3), ('freezes', 'Medium', 3), ('unresponsive', 'Medium', 3), ('printer', 'Medium', 3), ('pencetak', 'Medium', 3),
  ('typo', 'Low', 3), ('spelling', 'Low', 3), ('ejaan', 'Low', 3), ('logo', 'Low', 3), ('font', 'Low', 3), ('colour', 'Low', 3), ('color', 'Low', 3),
  ('warna', 'Low', 3), ('cosmetic', 'Low', 3), ('new equipment', 'Low', 3), ('peralatan baru', 'Low', 3), ('training', 'Low', 3), ('latihan', 'Low', 3),
  ('suggestion', 'Low', 3), ('cadangan', 'Low', 3);

-- ------------------------------------------------------------
--  Settings (simple key/value store)
-- ------------------------------------------------------------
CREATE TABLE `settings` (
  `setting_key`   VARCHAR(80) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
  -- Security policy fixed by the council: 12-character passwords, 15-minute sessions, no auto-close.
  ('password_min_length',     '12'),
  ('session_timeout_minutes', '15'),
  ('auto_close_days',         '0'),
  -- 'central' = one IT team supports every department (Admins see all tickets); 'departmental' = each department's Admins support their own staff.
  ('support_model',           'central'),
  ('auth_source',             'api'),       -- api (REST API MBAS / ePBT, the default) | ldap (Active Directory) | local (eTiket password); servers in config/config.php. The Ketua Bahagian can always sign in with the eTiket password.
  ('mail_compose_target',            'gmail'),   -- default | gmail | outlook: where an admin's click on a submitter's e-mail opens
  -- Service-level targets in hours, measured from the moment the priority is set (On Hold time excluded).
  ('sla_response_hours_high',   '4'),   ('sla_resolve_hours_high',   '24'),
  ('sla_response_hours_medium', '8'),   ('sla_resolve_hours_medium', '72'),
  ('sla_response_hours_low',    '24'),  ('sla_resolve_hours_low',    '120'),
  ('sla_escalate_after_hours',  '24'),  -- the Ketua Bahagian is alerted this long after the resolution target passes
  ('platform_uptime_30d',     '99.8'),
  ('last_backup_at',          DATE_FORMAT(NOW(), '%Y-%m-%d 03:00:00'));

-- ------------------------------------------------------------
--  Notification templates
-- ------------------------------------------------------------
CREATE TABLE `notification_templates` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `subject`    VARCHAR(190) NOT NULL,
  `body`       TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notification_templates` (`id`, `name`, `subject`, `body`) VALUES
  (1, 'Ticket submitted confirmation', 'We have received your ticket {ticket_id}',
   'Hello {name},\n\nYour ticket {ticket_id} about {module} has been received by the {department} IT team. We will update you as soon as it is assigned.\n\neTiket'),
  (2, 'Ticket resolved notification', 'Ticket {ticket_id} has been resolved',
   'Hello {name},\n\nYour ticket {ticket_id} has been marked as resolved.\n\nResolution notes:\n{resolution}\n\nIf the problem persists, reply to this e-mail within 3 working days.\n\neTiket'),
  (3, 'New account created', 'Your eTiket account is ready',
   'Hello {name},\n\nAn eTiket account has been created for you. Sign in with the username {username} and the temporary password given to you by your administrator. You will be asked to change it on first sign-in.\n\neTiket'),
  (4, 'Password reset request', 'eTiket password reset',
   'Hello {name},\n\nA password reset was requested for your account. If this was you, contact your department IT administrator to complete the reset. If not, you can ignore this message.\n\neTiket');

-- ------------------------------------------------------------
--  Notifications (per person, with read state)
--  `type` + JSON `params` are rendered in the reader's language at display
--  time. `dedupe_key` stops time-based ones (overdue / escalated) repeating.
-- ------------------------------------------------------------
CREATE TABLE `notifications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `type`       VARCHAR(40)  NOT NULL,
  `params`     JSON DEFAULT NULL,
  `link`       VARCHAR(255) DEFAULT NULL,
  `ticket_id`  INT UNSIGNED DEFAULT NULL,
  `dedupe_key` VARCHAR(80)  DEFAULT NULL,
  `read_at`    DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notifications_dedupe` (`dedupe_key`),
  KEY `idx_notifications_user` (`user_id`, `read_at`, `created_at`),
  CONSTRAINT `fk_notifications_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A little history for the demo accounts.
INSERT INTO `notifications` (`user_id`, `type`, `params`, `link`, `ticket_id`, `read_at`, `created_at`) VALUES
  -- PPH-PH-0001 just arrived: the helpdesk admins are told
  (2,  'ticket_submitted', '{"ticket":"PPH-PH-0001","name":"Aiman Hakim","module":"SISTEM EPBT · Sewaan","priority":"Medium"}', 'ticket.php?id=1001', 1001, NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  (10, 'ticket_submitted', '{"ticket":"PPH-PH-0001","name":"Aiman Hakim","module":"SISTEM EPBT · Sewaan","priority":"Medium"}', 'ticket.php?id=1001', 1001, NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  (11, 'ticket_submitted', '{"ticket":"PPH-PH-0001","name":"Aiman Hakim","module":"SISTEM EPBT · Sewaan","priority":"Medium"}', 'ticket.php?id=1001', 1001, NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
  -- KEW-AKN-0001: its history, ending with the Ketua Unit being asked to check the fix
  (2,  'ticket_submitted',    '{"ticket":"KEW-AKN-0001","name":"Siti Aminah","module":"IHADIR · Laporan","priority":"Medium"}', 'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 46 HOUR), DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (19, 'ticket_referred_you', '{"ticket":"KEW-AKN-0001","module":"IHADIR · Laporan"}',                    'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 44 HOUR), DATE_SUB(NOW(), INTERVAL 46 HOUR)),
  (6,  'ticket_referred',     '{"ticket":"KEW-AKN-0001","name":"Azlina Mohd Salleh"}',                    'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 40 HOUR), DATE_SUB(NOW(), INTERVAL 46 HOUR)),
  (15, 'ticket_assigned_you', '{"ticket":"KEW-AKN-0001","module":"IHADIR · Laporan"}',                    'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 43 HOUR), DATE_SUB(NOW(), INTERVAL 44 HOUR)),
  (6,  'ticket_assigned',     '{"ticket":"KEW-AKN-0001","name":"Hafiz Ismail"}',                          'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 40 HOUR), DATE_SUB(NOW(), INTERVAL 44 HOUR)),
  (6,  'ticket_comment',      '{"ticket":"KEW-AKN-0001","name":"Hafiz Ismail","excerpt":"Puan Siti, tugasan laporan Ogos gagal pada 1 hb…"}', 'ticket.php?id=1002', 1002, DATE_SUB(NOW(), INTERVAL 6 HOUR), DATE_SUB(NOW(), INTERVAL 20 HOUR)),
  (6,  'status_changed',      '{"ticket":"KEW-AKN-0001","status":"Resolved"}',                            'ticket.php?id=1002', 1002, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
  (19, 'ticket_needs_verification', '{"ticket":"KEW-AKN-0001","priority":"Medium","name":"Hafiz Ismail"}', 'ticket.php?id=1002', 1002, NULL, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
  -- Farid (Ketua Bahagian): system notice
  (3,  'system_backup', '{}', 'audit-log.php', NULL, NULL, DATE_FORMAT(NOW(), '%Y-%m-%d 03:00:00'));

-- ------------------------------------------------------------
--  Outgoing e-mail queue (see includes/mail.php and cron/send-mail.php)
-- ------------------------------------------------------------
CREATE TABLE `mail_queue` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `to_email`        VARCHAR(190) NOT NULL,
  `to_name`         VARCHAR(120) NOT NULL DEFAULT '',
  `subject`         VARCHAR(190) NOT NULL,
  `body_text`       TEXT NOT NULL,
  `body_html`       MEDIUMTEXT NOT NULL,
  `notification_id` INT UNSIGNED DEFAULT NULL,
  `status`          ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `attempts`        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error`      VARCHAR(255) DEFAULT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at`         DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mail_status` (`status`, `id`),
  CONSTRAINT `fk_mail_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  Audit log
-- ------------------------------------------------------------
CREATE TABLE `audit_log` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`         INT UNSIGNED DEFAULT NULL,
  `user_name`       VARCHAR(120) NOT NULL,
  `action`          VARCHAR(255) NOT NULL,
  `target`          VARCHAR(255) NOT NULL DEFAULT '',
  `department_id`   INT UNSIGNED DEFAULT NULL,
  `department_name` VARCHAR(120) NOT NULL DEFAULT '',
  `ip_address`      VARCHAR(45) DEFAULT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_user` (`user_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_audit_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `audit_log` (`user_id`, `user_name`, `action`, `target`, `department_id`, `department_name`, `created_at`) VALUES
  (3,    'Farid Rahman',       'Updated system settings',                 'Modules and security policy', 20, 'Bahagian Teknologi Maklumat', DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (NULL, 'System',             'Automatic database backup completed',     'Production database',         20, 'Bahagian Teknologi Maklumat', DATE_FORMAT(NOW(), '%Y-%m-%d 03:00:00')),
  (6,    'Siti Aminah',        'Submitted ticket',                        'T-1002',                      27, 'Bahagian Akaun',              DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (2,    'Nurul Izzah',        'Referred ticket to unit head Azlina Mohd Salleh', 'T-1002',              20, 'Bahagian Teknologi Maklumat', DATE_SUB(NOW(), INTERVAL 46 HOUR)),
  (19,   'Azlina Mohd Salleh', 'Assigned ticket to Hafiz Ismail',         'T-1002',                      20, 'Bahagian Teknologi Maklumat', DATE_SUB(NOW(), INTERVAL 44 HOUR)),
  (15,   'Hafiz Ismail',       'Updated ticket status to Resolved',       'T-1002',                      20, 'Bahagian Teknologi Maklumat', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
  (1,    'Aiman Hakim',        'Submitted ticket',                        'T-1001',                      31, 'Bahagian Pengurusan Harta',   DATE_SUB(NOW(), INTERVAL 2 HOUR));

-- Seeded audit targets were written as T-<id>; swap them for the real references.
UPDATE `audit_log` a JOIN `tickets` t ON a.target = CONCAT('T-', t.id) SET a.target = t.reference;
