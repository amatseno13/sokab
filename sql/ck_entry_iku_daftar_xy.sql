-- Daftar judul publikasi/laporan di balik angka X (n) dan Y (N) tiap periode.
-- Dipakai notula bagian "Dasar Hitung dan Basis Data Realisasi IKU". Satu baris = satu judul.
-- Jalankan SEKALI di phpMyAdmin (tab SQL) pada database aplikasi. Jalan di MySQL maupun MariaDB.
ALTER TABLE ck_entry_iku
  ADD COLUMN daftar_x TEXT NULL,
  ADD COLUMN daftar_y TEXT NULL;
