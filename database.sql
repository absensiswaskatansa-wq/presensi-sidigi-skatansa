-- ============================================================================
-- SISTEM PRESENSI DIGITAL SEKOLAH (RFID, QR CODE, FACE RECOGNITION)
-- Terintegrasi Real-Time WhatsApp Gateway & E-Kantin
-- Database Schema & Seed Data (MySQL 8+ / MariaDB 10.4+)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `presensi_digital_sekolah`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `presensi_digital_sekolah`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `media_assets`;
DROP TABLE IF EXISTS `php_sessions`;
DROP TABLE IF EXISTS `ekantin_transaksi`;
DROP TABLE IF EXISTS `qr_tokens`;
DROP TABLE IF EXISTS `whatsapp_queue`;
DROP TABLE IF EXISTS `izin_online`;
DROP TABLE IF EXISTS `presensi`;
DROP TABLE IF EXISTS `siswa`;
DROP TABLE IF EXISTS `guru`;
DROP TABLE IF EXISTS `kelas`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `pengaturan`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. TABEL PENGATURAN
-- ----------------------------------------------------------------------------
CREATE TABLE `pengaturan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_sekolah` VARCHAR(150) NOT NULL DEFAULT 'SMK TUNAS BANGSA',
  `npsn` VARCHAR(30) DEFAULT '20260001',
  `alamat_sekolah` TEXT,
  `telepon_sekolah` VARCHAR(30) DEFAULT '(021) 8899-2026',
  `logo_sekolah` VARCHAR(255) DEFAULT NULL,
  `kuota_siswa` INT UNSIGNED NOT NULL DEFAULT 32,
  `jam_masuk` TIME NOT NULL DEFAULT '07:00:00',
  `batas_telat` TIME NOT NULL DEFAULT '07:15:00',
  `jam_pulang` TIME NOT NULL DEFAULT '15:00:00',
  `wa_provider` ENUM('fonnte','wablas','evolution','custom') NOT NULL DEFAULT 'fonnte',
  `wa_gateway_url` VARCHAR(255) NOT NULL DEFAULT 'https://api.fonnte.com/send',
  `wa_api_token` VARCHAR(255) DEFAULT '',
  `wa_evolution_name` VARCHAR(120) DEFAULT '',
  `wa_evolution_instance` VARCHAR(120) DEFAULT '',
  `wa_evolution_url` VARCHAR(255) DEFAULT '',
  `wa_evolution_key` VARCHAR(255) DEFAULT '',
  `wa_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `wa_simulasi` TINYINT(1) NOT NULL DEFAULT 1,
  `qr_secret` VARCHAR(100) NOT NULL DEFAULT 'SMKTUNASBANGSA-QR-2026',
  `tpl_wa_masuk_siswa` TEXT DEFAULT NULL,
  `tpl_wa_telat_siswa` TEXT DEFAULT NULL,
  `tpl_wa_pulang_siswa` TEXT DEFAULT NULL,
  `tpl_wa_masuk_guru` TEXT DEFAULT NULL,
  `tpl_wa_pulang_guru` TEXT DEFAULT NULL,
  `suara_mode` ENUM('tts','upload','beep') NOT NULL DEFAULT 'tts',
  `teks_suara_hadir` VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi masuk tepat waktu tercatat',
  `teks_suara_telat` VARCHAR(255) NOT NULL DEFAULT 'Perhatian {nama}, Anda tercatat terlambat',
  `teks_suara_pulang` VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi pulang tercatat',
  `teks_suara_sudah_absen` VARCHAR(255) NOT NULL DEFAULT 'Maaf {nama}, Anda sudah melakukan presensi sebelumnya',
  `audio_hadir` VARCHAR(255) DEFAULT NULL,
  `audio_telat` VARCHAR(255) DEFAULT NULL,
  `audio_pulang` VARCHAR(255) DEFAULT NULL,
  `audio_sudah_absen` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. TABEL USERS (Admin / Operator)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `nama_lengkap` VARCHAR(120) NOT NULL,
  `gelar` VARCHAR(80) DEFAULT 'S.Kom., M.Pd.',
  `role` ENUM('admin','operator','petugas_kantin','bendahara','piket') NOT NULL DEFAULT 'admin',
  `foto` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. TABEL GURU
-- ----------------------------------------------------------------------------
CREATE TABLE `guru` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nip` VARCHAR(40) NOT NULL,
  `uid_rfid` VARCHAR(64) DEFAULT NULL,
  `nama_guru` VARCHAR(120) NOT NULL,
  `jabatan` VARCHAR(80) NOT NULL DEFAULT 'GURU',
  `saldo_ekantin` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `no_wa` VARCHAR(25) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status_biometrik` TINYINT(1) NOT NULL DEFAULT 0,
  `face_descriptor` LONGTEXT DEFAULT NULL,
  `foto` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_guru_nip` (`nip`),
  UNIQUE KEY `uq_guru_rfid` (`uid_rfid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. TABEL KELAS
-- ----------------------------------------------------------------------------
CREATE TABLE `kelas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_kelas` VARCHAR(40) NOT NULL,
  `jurusan` VARCHAR(100) DEFAULT NULL,
  `tingkat` VARCHAR(10) DEFAULT '10',
  `wali_kelas_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kelas_nama` (`nama_kelas`),
  KEY `idx_kelas_wali` (`wali_kelas_id`),
  CONSTRAINT `fk_kelas_wali` FOREIGN KEY (`wali_kelas_id`) REFERENCES `guru` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. TABEL SISWA
-- ----------------------------------------------------------------------------
CREATE TABLE `siswa` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nisn` VARCHAR(30) NOT NULL,
  `uid_rfid` VARCHAR(64) DEFAULT NULL,
  `nama_siswa` VARCHAR(120) NOT NULL,
  `kelas_id` INT UNSIGNED NOT NULL,
  `jenis_kelamin` ENUM('L','P') NOT NULL DEFAULT 'L',
  `saldo_ekantin` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `no_wa_ortu` VARCHAR(25) DEFAULT NULL,
  `nama_ortu` VARCHAR(120) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status_biometrik` TINYINT(1) NOT NULL DEFAULT 0,
  `face_descriptor` LONGTEXT DEFAULT NULL,
  `foto` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_siswa_nisn` (`nisn`),
  UNIQUE KEY `uq_siswa_rfid` (`uid_rfid`),
  KEY `idx_siswa_kelas` (`kelas_id`),
  KEY `idx_siswa_active_kelas` (`is_active`, `kelas_id`),
  CONSTRAINT `fk_siswa_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. TABEL PRESENSI
-- ----------------------------------------------------------------------------
CREATE TABLE `presensi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipe` ENUM('siswa','guru') NOT NULL DEFAULT 'siswa',
  `ref_id` INT UNSIGNED NOT NULL,
  `tanggal` DATE NOT NULL,
  `jam_masuk` TIME DEFAULT NULL,
  `jam_pulang` TIME DEFAULT NULL,
  `metode_masuk` ENUM('RFID','QR','FACE','MANUAL') DEFAULT 'RFID',
  `metode_pulang` ENUM('RFID','QR','FACE','MANUAL') DEFAULT NULL,
  `status` ENUM('HADIR','TELAT','ALPHA','IZIN','SAKIT') NOT NULL DEFAULT 'HADIR',
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_presensi_harian` (`tipe`, `ref_id`, `tanggal`),
  KEY `idx_presensi_tanggal` (`tanggal`),
  KEY `idx_presensi_status` (`status`),
  KEY `idx_presensi_tipe_tgl_status` (`tipe`, `tanggal`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. TABEL IZIN ONLINE
-- ----------------------------------------------------------------------------
CREATE TABLE `izin_online` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipe` ENUM('siswa','guru') NOT NULL DEFAULT 'siswa',
  `ref_id` INT UNSIGNED NOT NULL,
  `tanggal_mulai` DATE NOT NULL,
  `tanggal_selesai` DATE NOT NULL,
  `jenis` ENUM('IZIN','SAKIT') NOT NULL DEFAULT 'IZIN',
  `alasan` TEXT NOT NULL,
  `lampiran` VARCHAR(255) DEFAULT NULL,
  `status_approval` ENUM('PENDING','DISETUJUI','DITOLAK') NOT NULL DEFAULT 'PENDING',
  `disetujui_oleh` VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_izin_ref` (`tipe`, `ref_id`),
  KEY `idx_izin_status` (`status_approval`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. TABEL WHATSAPP QUEUE
-- ----------------------------------------------------------------------------
CREATE TABLE `whatsapp_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `no_tujuan` VARCHAR(30) NOT NULL,
  `nama_penerima` VARCHAR(120) DEFAULT NULL,
  `pesan` TEXT NOT NULL,
  `tipe_pesan` ENUM('MASUK','PULANG','TELAT','IZIN','KANTIN','UMUM') NOT NULL DEFAULT 'UMUM',
  `status` ENUM('PENDING','SENT','FAILED') NOT NULL DEFAULT 'PENDING',
  `response_log` TEXT DEFAULT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_wa_status` (`status`),
  KEY `idx_wa_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. TABEL E-KANTIN TRANSAKSI
-- ----------------------------------------------------------------------------
CREATE TABLE `ekantin_transaksi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipe` ENUM('siswa','guru') NOT NULL DEFAULT 'siswa',
  `ref_id` INT UNSIGNED DEFAULT NULL,
  `siswa_id` INT UNSIGNED DEFAULT NULL,
  `jenis` ENUM('TOPUP','BELANJA') NOT NULL,
  `nominal` DECIMAL(12,2) NOT NULL,
  `saldo_sebelum` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `saldo_sesudah` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `petugas` VARCHAR(100) DEFAULT 'Admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_kantin_siswa` (`siswa_id`),
  KEY `idx_kantin_ref` (`tipe`, `ref_id`),
  KEY `idx_kantin_created` (`created_at`),
  CONSTRAINT `fk_kantin_siswa` FOREIGN KEY (`siswa_id`) REFERENCES `siswa` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. TABEL QR TOKENS (Token Presensi Dinamis)
-- ----------------------------------------------------------------------------
CREATE TABLE `qr_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token` VARCHAR(120) NOT NULL,
  `jenis` ENUM('MASUK','PULANG','UMUM') NOT NULL DEFAULT 'UMUM',
  `berlaku_mulai` DATETIME NOT NULL,
  `berlaku_sampai` DATETIME NOT NULL,
  `dibuat_oleh` VARCHAR(100) DEFAULT 'Admin',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_qr_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. TABEL PHP SESSIONS (Untuk Vercel Serverless Session Persisten)
-- ----------------------------------------------------------------------------
CREATE TABLE `php_sessions` (
  `id` VARCHAR(128) NOT NULL,
  `data` MEDIUMBLOB NOT NULL,
  `updated_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. TABEL MEDIA ASSETS (Untuk Upload Foto/Logo/Audio di Vercel Serverless)
-- ----------------------------------------------------------------------------
CREATE TABLE `media_assets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_key` VARCHAR(160) NOT NULL,
  `mime_type` VARCHAR(80) NOT NULL,
  `data` LONGBLOB NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asset_key` (`asset_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA AWAL (SIAP UJI)
-- Catatan: Prefix 'SEED:' pada password_hash akan otomatis di-hash menggunakan
-- PHP native password_hash(..., PASSWORD_DEFAULT) pada saat aplikasi diakses.
-- ============================================================================

INSERT INTO `pengaturan`
(`nama_sekolah`, `npsn`, `alamat_sekolah`, `telepon_sekolah`, `kuota_siswa`, `jam_masuk`, `batas_telat`, `jam_pulang`, `wa_provider`, `wa_gateway_url`, `wa_api_token`, `wa_enabled`, `wa_simulasi`, `qr_secret`)
VALUES
('SMK TUNAS BANGSA', '20260712', 'Jl. Pendidikan Raya No. 88, Kec. Tunas Jaya, Kota Harapan', '(021) 8899-2026', 32, '07:00:00', '07:15:00', '15:00:00', 'fonnte', 'https://api.fonnte.com/send', '', 1, 1, 'SMKTUNASBANGSA-QR-2026');

-- Users Admin, Operator, Petugas Kantin, Bendahara Sekolah, & Piket
INSERT INTO `users` (`username`, `password_hash`, `nama_lengkap`, `gelar`, `role`, `is_active`) VALUES
('admin', 'SEED:admin123', 'Ahmad Fauzi', 'S.Kom., M.Pd.', 'admin', 1),
('operator', 'SEED:operator123', 'Siti Aminah', 'S.Pd.', 'operator', 1),
('kantin', 'SEED:kantin123', 'Dewi Sartika', 'Petugas Kantin', 'petugas_kantin', 1),
('bendahara', 'SEED:bendahara123', 'Hj. Ratna Sari', 'S.E., Bendahara Sekolah', 'bendahara', 1),
('piket', 'SEED:piket123', 'Budi Santoso', 'S.Pd., Petugas Piket', 'piket', 1);

-- Data Guru (7 Guru)
INSERT INTO `guru` (`nip`, `uid_rfid`, `nama_guru`, `jabatan`, `no_wa`, `password_hash`, `status_biometrik`) VALUES
('TB-2026-0001', '3281061181', 'Drs. H. Bambang Sudjatmiko, M.M.', 'Kepala sekolah', '6281234560001', 'SEED:guru123', 1),
('TB-2026-0002', '3281061182', 'Rina Kusuma Wardani, S.Pd.', 'Waka kurikulum', '6281234560002', 'SEED:guru123', 1),
('TB-2026-0003', '3281061183', 'Hendra Wijaya, S.T.', 'Waka kesiswaan', '6281234560003', 'SEED:guru123', 1),
('TB-2026-0004', '3281061184', 'Dewi Lestari, S.Kom.', 'Waka Humas', '6281234560004', 'SEED:guru123', 0),
('TB-2026-0005', '3281061185', 'Arif Rahman Hakim, S.T.', 'Guru Produktif', '6281234560005', 'SEED:guru123', 1),
('TB-2026-0006', '3281061186', 'Nadia Putri Pratiwi, M.Pd.', 'GURU MAPEL', '6281234560006', 'SEED:guru123', 0),
('TB-2026-0007', '3281061187', 'Fajar Nugroho, S.Pd.', 'GURU', '6281234560007', 'SEED:guru123', 1);

-- Data Kelas
INSERT INTO `kelas` (`nama_kelas`, `jurusan`, `tingkat`, `wali_kelas_id`) VALUES
('10-TKR', 'Teknik Kendaraan Ringan', '10', 5),
('10-MP', 'Manajemen Perkantoran', '10', 6),
('10-TKJ', 'Teknik Komputer & Jaringan', '10', 4),
('11-TKJ', 'Teknik Komputer & Jaringan', '11', 2),
('12-TKJ', 'Teknik Komputer & Jaringan', '12', 7);

-- Data Siswa (29 Siswa -> Kuota: 29/32)
INSERT INTO `siswa` (`nisn`, `uid_rfid`, `nama_siswa`, `kelas_id`, `jenis_kelamin`, `saldo_ekantin`, `no_wa_ortu`, `nama_ortu`, `password_hash`, `status_biometrik`) VALUES
('0081234501', '1001002001', 'Aditya Pratama Putra', 1, 'L', 50000.00, '6285611110001', 'Bpk. Santoso', 'SEED:siswa123', 1),
('0081234502', '1001002002', 'Bagas Saputra', 1, 'L', 25000.00, '6285611110002', 'Ibu Yanti', 'SEED:siswa123', 1),
('0081234503', '1001002003', 'Cahya Ramadhani', 2, 'P', 75000.00, '6285611110003', 'Bpk. Ridwan', 'SEED:siswa123', 1),
('0081234504', '1001002004', 'Dinda Ayu Lestari', 2, 'P', 15000.00, '6285611110004', 'Ibu Kartini', 'SEED:siswa123', 0),
('0081234505', '1001002005', 'Eko Prasetyo', 3, 'L', 40000.00, '6285611110005', 'Bpk. Mulyono', 'SEED:siswa123', 1),
('0081234506', '1001002006', 'Farhan Maulana', 3, 'L', 0.00, '6285611110006', 'Ibu Sari', 'SEED:siswa123', 0),
('0081234507', '1001002007', 'Gita Permatasari', 2, 'P', 30000.00, '6285611110007', 'Bpk. Gunawan', 'SEED:siswa123', 1),
('0081234508', '1001002008', 'Hafizh Al-Farizi', 3, 'L', 65000.00, '6285611110008', 'Ibu Nurhayati', 'SEED:siswa123', 1),
('0081234509', '1001002009', 'Intan Nuraini', 2, 'P', 20000.00, '6285611110009', 'Bpk. Wahyudi', 'SEED:siswa123', 0),
('0081234510', '1001002010', 'Joko Susilo', 1, 'L', 10000.00, '6285611110010', 'Ibu Sri', 'SEED:siswa123', 0),
('0081234511', '1001002011', 'Keysha Amelia', 3, 'P', 55000.00, '6285611110011', 'Bpk. Darmawan', 'SEED:siswa123', 1),
('0081234512', '1001002012', 'Lukman Hakim', 1, 'L', 0.00, '6285611110012', 'Ibu Halimah', 'SEED:siswa123', 0),
('0081234513', '1001002013', 'Muhammad Rizky', 3, 'L', 45000.00, '6285611110013', 'Bpk. Zainal', 'SEED:siswa123', 1),
('0081234514', '1001002014', 'Nabila Zahra', 2, 'P', 35000.00, '6285611110014', 'Ibu Dewi', 'SEED:siswa123', 1),
('0081234515', '1001002015', 'Oki Setiawan', 1, 'L', 12000.00, '6285611110015', 'Bpk. Suharto', 'SEED:siswa123', 0),
('0081234516', '1001002016', 'Putri Maharani', 4, 'P', 80000.00, '6285611110016', 'Ibu Ratna', 'SEED:siswa123', 1),
('0081234517', '1001002017', 'Qori Aulia Rahman', 4, 'L', 25000.00, '6285611110017', 'Bpk. Hendro', 'SEED:siswa123', 0),
('0081234518', '1001002018', 'Rafi Ahmad Fauzan', 4, 'L', 18000.00, '6285611110018', 'Ibu Maya', 'SEED:siswa123', 1),
('0081234519', '1001002019', 'Salsa Bila Azzahra', 4, 'P', 60000.00, '6285611110019', 'Bpk. Irwan', 'SEED:siswa123', 1),
('0081234520', '1001002020', 'Taufik Hidayat', 4, 'L', 0.00, '6285611110020', 'Ibu Rini', 'SEED:siswa123', 0),
('0081234521', '1001002021', 'Umar Faruq', 5, 'L', 42000.00, '6285611110021', 'Bpk. Yusuf', 'SEED:siswa123', 1),
('0081234522', '1001002022', 'Vina Oktaviani', 5, 'P', 33000.00, '6285611110022', 'Ibu Tuti', 'SEED:siswa123', 1),
('0081234523', '1001002023', 'Wahyu Ramadhan', 5, 'L', 15000.00, '6285611110023', 'Bpk. Slamet', 'SEED:siswa123', 0),
('0081234524', '1001002024', 'Xena Natalia', 5, 'P', 95000.00, '6285611110024', 'Ibu Lina', 'SEED:siswa123', 1),
('0081234525', '1001002025', 'Yoga Pratama', 1, 'L', 22000.00, '6285611110025', 'Bpk. Agus', 'SEED:siswa123', 0),
('0081234526', '1001002026', 'Zahra Aulia', 2, 'P', 28000.00, '6285611110026', 'Ibu Wati', 'SEED:siswa123', 1),
('0081234527', '1001002027', 'Aldi Firmansyah', 3, 'L', 5000.00, '6285611110027', 'Bpk. Heru', 'SEED:siswa123', 0),
('0081234528', '1001002028', 'Bella Saphira', 4, 'P', 48000.00, '6285611110028', 'Ibu Ani', 'SEED:siswa123', 1),
('0081234529', '1001002029', 'Chandra Wijaya', 5, 'L', 14000.00, '6285611110029', 'Bpk. Budi', 'SEED:siswa123', 0);

-- Data Presensi Hari Ini (Sebagian Hadir, Telat, Izin, dan sisanya Belum Absen untuk demo pagination)
INSERT INTO `presensi` (`tipe`, `ref_id`, `tanggal`, `jam_masuk`, `jam_pulang`, `metode_masuk`, `metode_pulang`, `status`, `keterangan`) VALUES
('siswa', 1, CURDATE(), '06:45:12', '15:02:10', 'RFID', 'RFID', 'HADIR', 'Tepat waktu'),
('siswa', 2, CURDATE(), '06:50:05', '14:45:00', 'RFID', 'RFID', 'HADIR', 'Tepat waktu'),
('siswa', 3, CURDATE(), '06:55:21', NULL, 'QR', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 4, CURDATE(), '06:58:40', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 5, CURDATE(), '06:49:11', NULL, 'FACE', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 7, CURDATE(), '06:52:30', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 8, CURDATE(), '06:47:08', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 11, CURDATE(), '06:59:19', NULL, 'QR', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 13, CURDATE(), '06:53:44', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 14, CURDATE(), '06:56:02', NULL, 'FACE', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 16, CURDATE(), '06:48:55', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('siswa', 18, CURDATE(), '07:22:15', NULL, 'RFID', NULL, 'TELAT', 'Terlambat 7 menit'),
('siswa', 19, CURDATE(), '07:19:40', NULL, 'QR', NULL, 'TELAT', 'Terlambat 4 menit'),
('siswa', 21, CURDATE(), '07:28:03', NULL, 'RFID', NULL, 'TELAT', 'Terlambat 13 menit'),
('siswa', 22, CURDATE(), NULL, NULL, 'MANUAL', NULL, 'IZIN', 'Izin keperluan keluarga'),
('siswa', 24, CURDATE(), '06:44:29', NULL, 'RFID', NULL, 'HADIR', 'Tepat waktu'),
('guru', 1, CURDATE(), '06:35:00', NULL, 'RFID', NULL, 'HADIR', 'Hadir tepat waktu'),
('guru', 2, CURDATE(), '06:42:18', NULL, 'RFID', NULL, 'HADIR', 'Hadir tepat waktu'),
('guru', 3, CURDATE(), '06:50:11', NULL, 'FACE', NULL, 'HADIR', 'Hadir tepat waktu'),
('guru', 5, CURDATE(), '07:20:05', NULL, 'RFID', NULL, 'TELAT', 'Terlambat 5 menit');

-- Presensi Kemarin (untuk uji laporan rentang tanggal & bulanan)
INSERT INTO `presensi` (`tipe`, `ref_id`, `tanggal`, `jam_masuk`, `jam_pulang`, `metode_masuk`, `metode_pulang`, `status`, `keterangan`) VALUES
('siswa', 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '06:50:00', '15:05:00', 'RFID', 'RFID', 'HADIR', 'Tepat waktu'),
('siswa', 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '06:54:12', '15:01:30', 'RFID', 'RFID', 'HADIR', 'Tepat waktu'),
('siswa', 3, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:18:22', '15:00:10', 'QR', 'RFID', 'TELAT', 'Terlambat 3 menit'),
('siswa', 6, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL, NULL, 'MANUAL', NULL, 'SAKIT', 'Demam'),
('guru', 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '06:30:00', '15:30:00', 'RFID', 'RFID', 'HADIR', 'Tepat waktu');

-- Izin Online
INSERT INTO `izin_online` (`tipe`, `ref_id`, `tanggal_mulai`, `tanggal_selesai`, `jenis`, `alasan`, `status_approval`, `disetujui_oleh`) VALUES
('siswa', 22, CURDATE(), CURDATE(), 'IZIN', 'Menghadiri acara pernikahan kakak kandung di luar kota.', 'DISETUJUI', 'Ahmad Fauzi'),
('siswa', 6, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'SAKIT', 'Sakit demam dan flu, surat dokter menyusul.', 'PENDING', NULL);

-- WhatsApp Queue Logs
INSERT INTO `whatsapp_queue` (`no_tujuan`, `nama_penerima`, `pesan`, `tipe_pesan`, `status`, `response_log`, `attempts`, `sent_at`) VALUES
('6285611110001', 'Bpk. Santoso (Ortu Aditya Pratama Putra)', '[SMK TUNAS BANGSA] Ananda Aditya Pratama Putra (10-TKR) telah PRESENSI MASUK pukul 06:45:12 (HADIR).', 'MASUK', 'SENT', 'Simulasi Terkirim (200 OK)', 1, NOW()),
('6285611110018', 'Ibu Maya (Ortu Rafi Ahmad Fauzan)', '[SMK TUNAS BANGSA] Pemberitahuan: Ananda Rafi Ahmad Fauzan (11-TKJ) tercatat TELAT masuk pukul 07:22:15.', 'TELAT', 'SENT', 'Simulasi Terkirim (200 OK)', 1, NOW()),
('6281234560001', 'Drs. H. Bambang Sudjatmiko, M.M.', '[SMK TUNAS BANGSA] Yth. Drs. H. Bambang Sudjatmiko, M.M., presensi MASUK Anda tercatat pukul 06:35:00 (HADIR).', 'MASUK', 'SENT', 'Simulasi Terkirim (200 OK)', 1, NOW());

-- E-Kantin Transaksi
INSERT INTO `ekantin_transaksi` (`siswa_id`, `jenis`, `nominal`, `saldo_sebelum`, `saldo_sesudah`, `keterangan`, `petugas`) VALUES
(1, 'TOPUP', 60000.00, 0.00, 60000.00, 'Top-up tunai di Admin', 'Ahmad Fauzi'),
(1, 'BELANJA', 10000.00, 60000.00, 50000.00, 'Nasi Goreng + Es Teh', 'Kantin Utama'),
(3, 'TOPUP', 75000.00, 0.00, 75000.00, 'Top-up saldo awal semester', 'Ahmad Fauzi'),
(8, 'TOPUP', 80000.00, 0.00, 80000.00, 'Top-up tunai', 'Ahmad Fauzi'),
(8, 'BELANJA', 15000.00, 80000.00, 65000.00, 'Ayam Geprek + Air Mineral', 'Kantin Utama');

-- QR Token Aktif Hari Ini
INSERT INTO `qr_tokens` (`token`, `jenis`, `berlaku_mulai`, `berlaku_sampai`, `dibuat_oleh`, `is_active`) VALUES
(CONCAT('TB-QR-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-01'), 'UMUM', CONCAT(CURDATE(), ' 05:00:00'), CONCAT(CURDATE(), ' 23:59:59'), 'Ahmad Fauzi', 1);

