-- Kunci entry capaian oleh admin. iku_kode kosong ('') = seluruh periode (triwulan); berisi = hanya IKU itu.
-- Pengguna non-admin tidak bisa mengubah entri yang dikunci; admin tetap bisa dan bisa membuka kunci.
CREATE TABLE IF NOT EXISTS ck_kunci (
  periode_id   INT NOT NULL,
  iku_kode     VARCHAR(20) NOT NULL DEFAULT '',
  dikunci_oleh INT NULL,
  dikunci_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (periode_id, iku_kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
