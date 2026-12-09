-- Target Perjanjian Kinerja per tahun, per IKU, per triwulan (dasar hitung rencana).
-- IKU persen: x = n, y = N (+ daftar judul). IKU non-persen: nilai.
-- Dipindahkan ke Entry Capaian Kinerja sebagai isian awal (realisasi diasumsikan = target).
CREATE TABLE IF NOT EXISTS ck_pk_target (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  tahun     SMALLINT NOT NULL,
  iku_kode  VARCHAR(20) NOT NULL,
  triwulan  ENUM('I','II','III','IV') NOT NULL,
  x         DECIMAL(14,4) NULL,
  y         DECIMAL(14,4) NULL,
  nilai     DECIMAL(14,4) NULL,
  daftar_x  TEXT NULL,
  daftar_y  TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pk (tahun, iku_kode, triwulan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
