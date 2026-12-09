-- IKU per tahun (mengikuti Perjanjian Kinerja tiap tahun): nama, target, alokasi TW, label X/Y, urutan.
-- Tahun tanpa baris di sini otomatis memakai ck_iku_master (katalog lama). Data 2026 disalin dari master.
CREATE TABLE IF NOT EXISTS ck_iku_tahun (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  tahun         SMALLINT NOT NULL,
  kode          VARCHAR(20) NOT NULL,
  nama          TEXT NOT NULL,
  sasaran_kode  VARCHAR(20) DEFAULT NULL,
  sasaran_nama  TEXT DEFAULT NULL,
  tujuan_nama   TEXT DEFAULT NULL,
  jenis_iku     ENUM('IKU','Proksi') DEFAULT 'IKU',
  jenis_periode ENUM('Triwulanan','Tahunan') DEFAULT 'Tahunan',
  jenis_satuan  ENUM('%','Non %') DEFAULT '%',
  target        DECIMAL(14,4) DEFAULT 0.0000,
  satuan        VARCHAR(50) DEFAULT 'Persen',
  alokasi_tw1   DECIMAL(14,4) DEFAULT 0.0000,
  alokasi_tw2   DECIMAL(14,4) DEFAULT 0.0000,
  alokasi_tw3   DECIMAL(14,4) DEFAULT 0.0000,
  alokasi_tw4   DECIMAL(14,4) DEFAULT 0.0000,
  has_xy        TINYINT(1) DEFAULT 1,
  x_label       TEXT DEFAULT NULL,
  y_label       TEXT DEFAULT NULL,
  x_default     DECIMAL(14,4) DEFAULT 0.0000,
  y_default     DECIMAL(14,4) DEFAULT 0.0000,
  pic_default   VARCHAR(100) DEFAULT NULL,
  row_order     INT DEFAULT 0,
  UNIQUE KEY uq_iku_tahun (tahun, kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Salin IKU yang sekarang ke 2026 (aman diulang: dilewati bila sudah ada)
INSERT IGNORE INTO ck_iku_tahun
  (tahun, kode, nama, sasaran_kode, sasaran_nama, tujuan_nama, jenis_iku, jenis_periode, jenis_satuan, target, satuan,
   alokasi_tw1, alokasi_tw2, alokasi_tw3, alokasi_tw4, has_xy, x_label, y_label, x_default, y_default, pic_default, row_order)
SELECT 2026, kode, nama, sasaran_kode, sasaran_nama, tujuan_nama, jenis_iku, jenis_periode, jenis_satuan, target, satuan,
   alokasi_tw1, alokasi_tw2, alokasi_tw3, alokasi_tw4, has_xy, x_label, y_label, x_default, y_default, pic_default, row_order
FROM ck_iku_master;
