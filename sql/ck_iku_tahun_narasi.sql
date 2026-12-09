-- Narasi Perjanjian Kinerja per IKU per tahun, dipakai Notula PK (Definisi, Metode, Alasan Logis, Target Renstra).
ALTER TABLE ck_iku_tahun
  ADD COLUMN definisi TEXT NULL,
  ADD COLUMN metode TEXT NULL,
  ADD COLUMN alasan_logis TEXT NULL,
  ADD COLUMN target_renstra VARCHAR(50) NULL;
