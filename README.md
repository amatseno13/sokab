# SOKAB — SAKIP Online

Aplikasi pengelolaan kinerja satuan kerja: dokumen SAKIP, entry capaian IKU per triwulan, target Perjanjian Kinerja (PK),
notula, dan dokumen sumber (bukti dukung). PHP + MySQL/MariaDB + JavaScript biasa. Tanpa framework, tanpa build.

## Pasang

1. Salin folder ke web server (XAMPP: `htdocs/sokab`). Butuh PHP 8+ dengan ekstensi `pdo_mysql`, `zip`, `dom`, `gd`.
2. Buat database kosong (utf8mb4), lalu jalankan **`sql/schema.sql`** di phpMyAdmin (tab SQL).
3. Salin `config/database.example.php` menjadi `config/database.php`, isi host, nama database, user, dan sandi.
4. Atur identitas satker di **`config/satker.php`** (nama, kota, pimpinan, tempat rapat). Hanya di sini.
5. Buat akun: buka `/sokab/reset_password.php`, isi sandi admin dan user, lalu **hapus berkas itu**.
6. Pastikan folder `uploads/*` dan `tools/notula/tmp` dapat ditulis server (`chmod -R 775`).

## Menyesuaikan untuk satker Anda

| Yang disesuaikan | Caranya |
|---|---|
| Nama satker, kota, pimpinan | `config/satker.php` |
| Logo | ganti `assets/images/logo-bps.png` |
| Daftar IKU, target, alokasi TW | menu **Perencanaan → Target PK Triwulanan**: pilih tahun, **Salin dari tahun lalu** atau **Tambah IKU**. IKU dan target berbeda tiap tahun |
| Target n/N tiap triwulan + daftar judul | halaman yang sama; otomatis terisi ke Entry Capaian Kinerja |
| Format dokumen sumber, bukti solusi, bukti tindak lanjut (Word) | menu **Pengukuran → Template Dokumen**: unduh template contoh, ubah di Word memakai penanda `{{kendala}}`, `{{#ro}}…{{/ro}}`, `{{@foto}}`, lalu unggah (admin). Tanpa template kustom dipakai tata letak bawaan; PDF selalu bawaan |
| Template notula bulanan/triwulanan | ganti `tools/notula/template/word_FRA.docx` (lihat `docs/README_NOTULA.md`) |
| Kertas kerja Excel | ganti `tools/notula/template/kertas_kerja.xlsx` |
| Menu yang tampil | `config/dashboard.php` |
| Rincian Output (RO) dan pemetaan IKU ke IKSS | belum ada halaman; isi langsung di tabel `ck_ro_master` dan `ck_iku_ikss` |

Catatan: istilah IKU, RO, IKSS, dan FRA khas BPS. Satker non-BPS perlu mengganti template Word/Excel dan istilahnya.

## Peta kode

```
index.php, dashboard.php     login dan kerangka halaman (menu di includes/layout/sidebar.php)
pages/dashboard/*.php        isi tiap menu;   pages/capaian/*  halaman Entry, Target PK, Notula
api/*.php                    satu berkas per area, aksi dipilih lewat ?action=...  (switch/case)
includes/iku_tahun.php       IKU per tahun: ikuSumber(), ikuBaris(), ikuDaftar(), ikuSiapkanTahun()
includes/docx_template.php   mesin template Word berpenanda;  includes/template_katalog.php = daftar penanda
includes/docx_*.php          pembuat Word (PHP murni: ZipArchive + DOM);  xlsx_*, pdf_* untuk Excel/PDF
sql/schema.sql               skema lengkap;  sql/*.sql lainnya = migrasi bertahap (sudah termasuk di schema)
```

Tabel utama: `ck_periode` (tahun+triwulan) → `ck_entry_iku` (angka & analisis per IKU per periode) →
`ck_entry_ro` (per rincian output). `ck_iku_tahun` = IKU per tahun (jika tahun belum punya baris, dipakai `ck_iku_master`).
`ck_pk_target` = target PK per tahun/IKU/triwulan.

## Konvensi yang perlu dipahami: `ro_master_id` negatif

`ck_entry_ro` dan `ck_ro_bukti_foto` menyimpan data tambahan dengan `ro_master_id` **negatif** (RO asli selalu positif):

| Nilai | Arti |
|---|---|
| `-(900000 + urutan IKU)` | progres pelaksanaan tindak lanjut (di periode TW yang RTL-nya dilaporkan) |
| `-(urutan IKU × 1000 + nomor poin)` | narasi per poin Rencana Tindak Lanjut |
| `-nomor poin` (−1…−999) | foto bukti per poin tindak lanjut |
| `-(10000000 + id node)` | foto bukti per butir uraian kegiatan |
| `-1` di `ck_uraian_node` | uraian kegiatan untuk IKU tanpa RO |

"Urutan IKU" = `row_order` IKU pada **tahun periode yang menyimpan datanya**.

## Keamanan

- `config/database.php` tidak ikut repositori (`.gitignore`). Jangan di-commit.
- Hapus `reset_password.php` setelah akun dibuat.
- `uploads/` berisi data pengguna; jangan dibagikan atau di-commit.
