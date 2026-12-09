-- SOKAB — skema database lengkap (struktur saja, tanpa data).
-- Pasang: buat database kosong (mis. sokab_db, utf8mb4), pilih di phpMyAdmin, tab Impor / SQL, jalankan berkas ini.
-- Dihasilkan dari database yang berjalan; berkas migrasi lain di folder sql/ sudah termasuk di sini.
SET FOREIGN_KEY_CHECKS = 0;
CREATE TABLE IF NOT EXISTS `ck_entry_iku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `iku_kode` varchar(20) NOT NULL,
  `x_tw1` decimal(14,4) DEFAULT NULL,
  `y_tw1` decimal(14,4) DEFAULT NULL,
  `x_tw2` decimal(14,4) DEFAULT NULL,
  `y_tw2` decimal(14,4) DEFAULT NULL,
  `x_tw3` decimal(14,4) DEFAULT NULL,
  `y_tw3` decimal(14,4) DEFAULT NULL,
  `x_tw4` decimal(14,4) DEFAULT NULL,
  `y_tw4` decimal(14,4) DEFAULT NULL,
  `realisasi_tw1` decimal(14,4) DEFAULT NULL,
  `realisasi_tw2` decimal(14,4) DEFAULT NULL,
  `realisasi_tw3` decimal(14,4) DEFAULT NULL,
  `realisasi_tw4` decimal(14,4) DEFAULT NULL,
  `kendala` longtext DEFAULT NULL,
  `solusi` longtext DEFAULT NULL,
  `rtl` longtext DEFAULT NULL,
  `pic` varchar(200) DEFAULT NULL,
  `batas_waktu` date DEFAULT NULL,
  `link_bukti` varchar(1000) DEFAULT NULL,
  `link_tl` varchar(1000) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `daftar_x` text DEFAULT NULL,
  `daftar_y` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_entry` (`periode_id`,`iku_kode`),
  KEY `periode_id` (`periode_id`),
  KEY `iku_kode` (`iku_kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_entry_ro` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `ro_master_id` int(11) NOT NULL,
  `iku_kode` varchar(20) NOT NULL,
  `vol_ro` decimal(14,4) DEFAULT NULL,
  `progres` decimal(7,4) DEFAULT NULL,
  `narasi` longtext DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ro_entry` (`periode_id`,`ro_master_id`),
  KEY `periode_id` (`periode_id`),
  KEY `iku_kode` (`iku_kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_iku_ikss` (
  `iku_kode` varchar(20) NOT NULL,
  `ikss_id` int(11) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`iku_kode`),
  KEY `idx_ikss` (`ikss_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_iku_master` (
  `kode` varchar(20) NOT NULL,
  `nama` text NOT NULL,
  `sasaran_kode` varchar(20) DEFAULT NULL,
  `sasaran_nama` text DEFAULT NULL,
  `tujuan_nama` text DEFAULT NULL,
  `jenis_iku` enum('IKU','Proksi') DEFAULT 'IKU',
  `jenis_periode` enum('Triwulanan','Tahunan') DEFAULT 'Tahunan',
  `jenis_satuan` enum('%','Non %') DEFAULT '%',
  `target` decimal(14,4) DEFAULT 0.0000,
  `satuan` varchar(50) DEFAULT 'Persen',
  `alokasi_tw1` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw2` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw3` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw4` decimal(14,4) DEFAULT 0.0000,
  `has_xy` tinyint(1) DEFAULT 1,
  `x_label` text DEFAULT NULL,
  `y_label` text DEFAULT NULL,
  `x_default` decimal(14,4) DEFAULT 0.0000,
  `y_default` decimal(14,4) DEFAULT 0.0000,
  `pic_default` varchar(100) DEFAULT NULL,
  `row_order` int(11) DEFAULT 0,
  PRIMARY KEY (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_iku_tahun` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun` smallint(6) NOT NULL,
  `kode` varchar(20) NOT NULL,
  `nama` text NOT NULL,
  `sasaran_kode` varchar(20) DEFAULT NULL,
  `sasaran_nama` text DEFAULT NULL,
  `tujuan_nama` text DEFAULT NULL,
  `jenis_iku` enum('IKU','Proksi') DEFAULT 'IKU',
  `jenis_periode` enum('Triwulanan','Tahunan') DEFAULT 'Tahunan',
  `jenis_satuan` enum('%','Non %') DEFAULT '%',
  `target` decimal(14,4) DEFAULT 0.0000,
  `satuan` varchar(50) DEFAULT 'Persen',
  `alokasi_tw1` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw2` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw3` decimal(14,4) DEFAULT 0.0000,
  `alokasi_tw4` decimal(14,4) DEFAULT 0.0000,
  `has_xy` tinyint(1) DEFAULT 1,
  `x_label` text DEFAULT NULL,
  `y_label` text DEFAULT NULL,
  `x_default` decimal(14,4) DEFAULT 0.0000,
  `y_default` decimal(14,4) DEFAULT 0.0000,
  `pic_default` varchar(100) DEFAULT NULL,
  `row_order` int(11) DEFAULT 0,
  `definisi` text DEFAULT NULL,
  `metode` text DEFAULT NULL,
  `alasan_logis` text DEFAULT NULL,
  `target_renstra` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iku_tahun` (`tahun`,`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_notula_dokumentasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_periode` (`periode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `ck_notula_meta` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `satker` varchar(255) NOT NULL DEFAULT 'BPS Kota Bima',
  `nilai_sakip` varchar(50) DEFAULT NULL,
  `predikat` varchar(50) DEFAULT NULL,
  `hari_tanggal` varchar(120) DEFAULT NULL,
  `waktu` varchar(120) DEFAULT NULL,
  `tempat` varchar(255) DEFAULT NULL,
  `pimpinan` varchar(255) DEFAULT NULL,
  `kepala_satker` varchar(255) DEFAULT NULL,
  `notulis` varchar(255) DEFAULT NULL,
  `tempat_ttd` varchar(120) DEFAULT 'Kota Bima',
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_periode` (`periode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_periode` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `triwulan` enum('I','II','III','IV') NOT NULL,
  `tahun` int(11) NOT NULL DEFAULT 2026,
  `status` enum('open','closed') DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_periode` (`triwulan`,`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_pk_target` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun` smallint(6) NOT NULL,
  `iku_kode` varchar(20) NOT NULL,
  `triwulan` enum('I','II','III','IV') NOT NULL,
  `x` decimal(14,4) DEFAULT NULL,
  `y` decimal(14,4) DEFAULT NULL,
  `nilai` decimal(14,4) DEFAULT NULL,
  `daftar_x` text DEFAULT NULL,
  `daftar_y` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pk` (`tahun`,`iku_kode`,`triwulan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `ck_ro_bukti_foto` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ro_master_id` int(11) NOT NULL,
  `periode_id` int(11) NOT NULL,
  `iku_kode` varchar(20) DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ro_periode` (`ro_master_id`,`periode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `ck_ro_master` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `iku_kode` varchar(20) NOT NULL,
  `nama_ro` text NOT NULL,
  `ro_order` int(11) DEFAULT 0,
  `berlaku_dari` int(11) DEFAULT NULL COMMENT 'tahun*10+triwulan, NULL = sejak awal',
  `berlaku_sampai` int(11) DEFAULT NULL COMMENT 'tahun*10+triwulan, NULL = tanpa batas',
  PRIMARY KEY (`id`),
  KEY `iku_kode` (`iku_kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ck_uraian_node` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `iku_kode` varchar(20) NOT NULL,
  `ro_master_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `tipe` enum('kegiatan','sub','tahap') NOT NULL,
  `narasi` longtext DEFAULT NULL,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `old_key` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_iku_periode` (`iku_kode`,`periode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `dokumen_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `menu_key` varchar(50) NOT NULL,
  `judul` varchar(255) NOT NULL,
  `tahun` int(4) DEFAULT NULL,
  `sub_kategori` varchar(100) DEFAULT NULL,
  `url_gdrive` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `filesize` bigint(20) DEFAULT NULL,
  `upload_method` enum('gdrive','file') DEFAULT 'gdrive',
  `keterangan` text DEFAULT NULL,
  `urutan` int(11) DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `menu_key` (`menu_key`),
  KEY `tahun` (`tahun`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `ikss_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ikss_id` int(11) NOT NULL,
  `triwulan` varchar(10) NOT NULL DEFAULT 'TW I',
  `tahun` int(4) NOT NULL DEFAULT 2026,
  `link_dokumen_sumber` text DEFAULT NULL,
  `link_tindak_lanjut` text DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ikss_tw_tahun` (`ikss_id`,`triwulan`,`tahun`),
  CONSTRAINT `fk_ikss_master` FOREIGN KEY (`ikss_id`) REFERENCES `ikss_master` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `ikss_master` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor` varchar(10) NOT NULL,
  `sasaran_kegiatan` text NOT NULL,
  `indikator_kinerja` text NOT NULL,
  `target` varchar(50) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `jadwal_sakip` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(255) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'belum',
  `warna` varchar(7) DEFAULT '#a0aec0',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `tanggal_mulai` (`tanggal_mulai`),
  KEY `kategori` (`kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `lakin_files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `judul` varchar(255) NOT NULL,
  `tahun` int(4) NOT NULL,
  `tipe` enum('draft','final') NOT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `filesize` bigint(20) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `upload_method` enum('file','gdrive') DEFAULT 'file',
  `gdrive_link` text DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `tahun` (`tahun`),
  KEY `tipe` (`tipe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `permindok` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor` int(11) NOT NULL,
  `tahun` int(4) NOT NULL,
  `judul` varchar(255) NOT NULL,
  `link_permindok` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `tahun` (`tahun`),
  KEY `is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `role` enum('admin','user') DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS ck_kunci (
  periode_id   INT NOT NULL,
  iku_kode     VARCHAR(20) NOT NULL DEFAULT '',
  dikunci_oleh INT NULL,
  dikunci_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (periode_id, iku_kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SET FOREIGN_KEY_CHECKS = 1;
