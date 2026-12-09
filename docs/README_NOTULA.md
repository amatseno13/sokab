# Notula & dokumen sumber

Semua dokumen Word dibuat langsung oleh PHP (tanpa Python). Lihat `README.md` di akar proyek untuk pemasangan.

## Jenis dokumen

| Dokumen | Tombol/menu | Kode |
|---|---|---|
| Notula monitoring kinerja triwulanan | Pengukuran → Generate Notula (dari aplikasi atau unggah Excel kertas kerja) | `includes/docx_notula.php`, `api/notula_api.php` |
| Notula Perjanjian Kinerja (tahunan) | Perencanaan → Target PK Triwulanan → Notula PK | `includes/docx_notula_pk.php` |
| Dokumen sumber (bukti dukung) per IKU | Entry Capaian → Generate Dokumen Sumber | `includes/docx_dokumen_sumber.php`, `includes/pdf_dokumen_sumber.php` |

## Template

- `tools/notula/template/word_FRA.docx` — notula triwulanan. Tiap IKU punya satu tabel yang ditemukan lewat kode IKU
  (tanpa titik, mis. `1111`). Isi tabel yang sudah ada di template akan ditimpa dengan data periode. Bagian
  "Dasar Hitung dan Basis Data Realisasi IKU" diisi otomatis dari X, Y, dan daftar n/N di Entry Capaian.
- `tools/notula/template/blank_dokumen_sumber.docx` — kerangka kosong untuk dokumen sumber dan notula PK.
- `tools/notula/template/kertas_kerja.xlsx` — kertas kerja Excel yang diisi lewat Export di Entry Capaian.

Untuk satker lain: ganti template dengan milik Anda, lalu sesuaikan kode IKU di tabel template dengan IKU tahun itu.
Folder sementara `tools/notula/tmp` harus dapat ditulis server.
