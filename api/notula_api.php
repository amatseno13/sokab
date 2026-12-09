<?php
/**
 * SOKAB — Notula Monitoring Kinerja API
 * Endpoint: /sokab/api/notula_api.php
 *
 * ALUR UTAMA (upload Excel):
 *   1. POST ?action=upload             → user upload excel_FRA.xlsx, PHP simpan + parse
 *   2. POST ?action=generate           → susun .docx dari file yang tadi di-upload
 *
 * Action lain:
 *   GET  ?action=env_check             → cek python, template, izin folder
 *   GET  ?action=meta_get&periode_id=1 → ambil metadata rapat tersimpan
 *   POST ?action=meta_save             → simpan metadata rapat
 *   GET  ?action=discard&token=...     → hapus file upload
 */

session_start();
ini_set('display_errors', '0');   // notice/warning tercetak ke isi PDF/DOCX/XLSX → berkas rusak; tetap tercatat di log
require_once __DIR__ . '/../includes/check_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ro_berlaku.php';
require_once __DIR__ . '/../includes/iku_tahun.php';
require_once __DIR__ . '/../includes/docx_notula.php';
require_once __DIR__ . '/../includes/docx_notula_pk.php';
require_once __DIR__ . '/../includes/template_katalog.php';
require_once __DIR__ . '/../includes/docx_dokumen_sumber.php';
require_once __DIR__ . '/../includes/xlsx_kertas_kerja.php';

// Folder kerja (dulu didefinisikan di python_env.php)
define('SOKAB_TOOLS', realpath(__DIR__ . '/../tools/notula'));
define('SOKAB_TMP',   SOKAB_TOOLS . '/tmp');

/** Pastikan tmp siap dipakai; kembalikan pesan masalah atau null. */
function masalahTmp(): ?string {
    if (!is_dir(SOKAB_TMP)) @mkdir(SOKAB_TMP, 0755, true);
    if (!is_dir(SOKAB_TMP))      return 'Folder tools/notula/tmp tidak ada dan tidak bisa dibuat.';
    if (!is_writable(SOKAB_TMP)) return 'Folder tools/notula/tmp tidak bisa ditulis (chmod 755).';
    return null;
}

/** Buang file lama yang tertinggal. */
function bersihkanTmp(int $ttl = 3600): void {
    if (!is_dir(SOKAB_TMP)) return;
    foreach (glob(SOKAB_TMP . '/*') as $f) {
        if (is_file($f) && basename($f) !== '.gitkeep' && (time() - filemtime($f)) > $ttl) @unlink($f);
    }
}
requireLogin();

// ── Konfigurasi ──────────────────────────────────────────
define('NOTULA_DIR',      SOKAB_TOOLS);
define('NOTULA_TEMPLATE', SOKAB_TOOLS . '/template/word_FRA.docx');
define('NOTULA_TMP',      SOKAB_TMP);
define('MAX_UPLOAD_MB',   15);
define('UPLOAD_TTL',      3600);   // file upload dibuang setelah 1 jam
define('DOKSUM_TEMPLATE_KOSONG', SOKAB_TOOLS . '/template/blank_dokumen_sumber.docx');

$db  = getDBConnection();
$act = $_GET['action'] ?? $_POST['action'] ?? '';

function json_ok($data = []) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}
function json_err($msg, $code = 400) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function body(): array {
    $raw = file_get_contents('php://input');
    return $raw ? (json_decode($raw, true) ?? []) : [];
}

/** Pastikan prasyarat generate terpenuhi. */
function pastikanSiap(): void {
    if (!class_exists('ZipArchive'))   json_err('Ekstensi PHP "zip" tidak aktif. Aktifkan lewat hPanel → PHP Configuration.', 500);
    if (!class_exists('DOMDocument'))  json_err('Ekstensi PHP "xml/dom" tidak aktif.', 500);
    if (!file_exists(NOTULA_TEMPLATE)) json_err('Template word_FRA.docx tidak ditemukan di ' . NOTULA_TEMPLATE, 500);
    if ($m = masalahTmp())             json_err($m, 500);
}

/** Ambil path file upload dari token — hanya token milik sesi ini yang diterima. */
function pathDariToken(string $token): string {
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) json_err('Token upload tidak valid.');
    $daftar = $_SESSION['notula_uploads'] ?? [];
    if (!isset($daftar[$token]))                json_err('File upload tidak ditemukan. Silakan upload ulang.');
    $path = $daftar[$token];
    if (!file_exists($path))                    json_err('File upload sudah kedaluwarsa. Silakan upload ulang.');
    return $path;
}

/** Ambil daftar foto dokumentasi satu periode, siap dipakai isiNotulaDocx(). */
function ambilDokumentasi(PDO $db, int $periodeId): array {
    if (!$periodeId) return [];
    $stmt = $db->prepare("SELECT file_path, keterangan FROM ck_notula_dokumentasi
                          WHERE periode_id = ? ORDER BY urutan, id");
    $stmt->execute([$periodeId]);
    $root = realpath(__DIR__ . '/..');
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = ['path' => $root . '/' . $r['file_path'], 'keterangan' => $r['keterangan']];
    }
    return $out;
}

/** Tabel penyimpan info rapat bersifat opsional — fitur tetap jalan tanpanya. */
function tabelMetaAda(PDO $db): bool {
    static $ada = null;
    if ($ada === null) {
        try {
            $db->query("SELECT 1 FROM ck_notula_meta LIMIT 1");
            $ada = true;
        } catch (PDOException $e) {
            $ada = false;
        }
    }
    return $ada;
}

function ambilMeta(PDO $db, int $periode_id): array {
    if (tabelMetaAda($db)) {
        $stmt = $db->prepare("SELECT * FROM ck_notula_meta WHERE periode_id = ?");
        $stmt->execute([$periode_id]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($m) return $m;
    }
    return [
        'periode_id' => $periode_id, 'satker' => SATKER_NAMA,
        'nilai_sakip' => '', 'predikat' => '', 'hari_tanggal' => '', 'waktu' => '',
        'tempat' => '', 'pimpinan' => '', 'kepala_satker' => '', 'notulis' => '',
        'tempat_ttd' => SATKER_KOTA,
    ];
}

/**
 * Gabungkan data dari Excel dengan metadata rapat dari form.
 * Nilai dari form menimpa nilai dari Excel kalau diisi.
 */
function gabungMetaExcel(array $sumber, array $meta): array {
    foreach (['satker', 'nilai_sakip', 'predikat', 'triwulan'] as $k) {
        if (trim((string)($meta[$k] ?? '')) !== '') $sumber[$k] = trim((string)$meta[$k]);
    }
    if (!empty($meta['tahun'])) $sumber['tahun'] = (int)$meta['tahun'];
    $sumber['agenda'] = array_filter(($meta['agenda'] ?? []), function ($v) {
        return trim((string)$v) !== '';
    });
    return $sumber;
}

/** Susun file meta JSON sementara dari input form. */
function tulisMetaSementara(array $in): string {
    $tgl_saja = preg_replace('/^[A-Za-z]+,\s*/', '', trim($in['hari_tanggal'] ?? ''));
    $ttd = trim($in['tempat_ttd'] ?? '');
    if ($ttd !== '' && $tgl_saja !== '') $ttd .= ', ' . $tgl_saja;

    $meta = [
        'satker'      => trim($in['satker']      ?? ''),
        'nilai_sakip' => trim($in['nilai_sakip'] ?? ''),
        'predikat'    => trim($in['predikat']    ?? ''),
        'triwulan'    => trim($in['triwulan']    ?? ''),
        'tahun'       => (int)($in['tahun'] ?? 2026),
        'agenda'      => [
            'hari_tanggal'       => trim($in['hari_tanggal']  ?? ''),
            'waktu'              => trim($in['waktu']         ?? ''),
            'tempat'             => trim($in['tempat']        ?? ''),
            'pimpinan'           => trim($in['pimpinan']      ?? ''),
            'kepala_satker'      => trim($in['kepala_satker'] ?? ''),
            'notulis'            => trim($in['notulis']       ?? ''),
            'tempat_tanggal_ttd' => $ttd,
        ],
    ];
    $path = NOTULA_TMP . '/meta_' . bin2hex(random_bytes(8)) . '.json';
    file_put_contents($path, json_encode($meta, JSON_UNESCAPED_UNICODE));
    return $path;
}

// ══════════════════════════════════════════════════════════
// ROUTER
// ══════════════════════════════════════════════════════════
/**
 * Capaian (%) = realisasi ÷ pembagi × 100 (pembagi: alokasi triwulan atau target PK).
 * null (tampil "-") bila realisasi belum ada atau pembagi 0; realisasi boleh 0, capaiannya tetap "-" kalau pembagi 0.
 */
function capaianPersen(?float $realisasi, float $pembagi): ?float {
    return ($realisasi !== null && $pembagi > 0) ? $realisasi / $pembagi * 100 : null;
}

/**
 * Realisasi IKU persen dari X dan Y: X ÷ Y × 100. X = 0 dan Y = 0 (belum ada yang dihasilkan) dihitung 0%,
 * bukan "kosong". null = belum diisi atau tidak dapat dihitung (Y = 0 tetapi X > 0).
 */
function realisasiXY($x, $y): ?float {
    if ($x === null || $y === null || $x === '' || $y === '') return null;
    if ((float)$y > 0) return (float)$x / (float)$y * 100;
    return (float)$x == 0.0 ? 0.0 : null;
}

/**
 * Susun payload dokumen sumber untuk SATU IKU di SATU periode (dipakai dokumen per IKU dan dokumen gabungan).
 * $mode 'tl' = Tindak Lanjut TW sebelumnya; $jenis 'solusi' = Bukti Solusi dari Kendala.
 * @return array [payload, baris ck_periode, apakah jenis solusi]
 */
function susunPayloadDokumenSumber(PDO $db, int $pid, string $kode, string $mode = '', string $jenis = ''): array {
    $stmt = $db->prepare("SELECT * FROM ck_periode WHERE id = ?");
    $stmt->execute([$pid]);
    $periode = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$periode) json_err('Periode tidak ditemukan');

    $tw     = $periode['triwulan'];
    $tw_idx = array_search($tw, ['I', 'II', 'III', 'IV'], true) + 1;

    $src_iku = ikuSumber($db, (int)$periode['tahun']);

    $stmt = $db->prepare("
        SELECT m.*, e.x_tw{$tw_idx} AS x_val, e.y_tw{$tw_idx} AS y_val,
               e.realisasi_tw{$tw_idx} AS real_val,
               e.kendala, e.solusi, e.rtl, e.pic, e.batas_waktu
        FROM {$src_iku} m
        LEFT JOIN ck_entry_iku e ON e.iku_kode = m.kode AND e.periode_id = :pid
        WHERE m.kode = :kode
    ");
    $stmt->execute([':pid' => $pid, ':kode' => $kode]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$r) json_err('IKU tidak ditemukan');

    $fmt = function ($v) {
        if ($v === null || $v === '') return '';
        $s = number_format((float)$v, 2, '.', '');
        return rtrim(rtrim($s, '0'), '.') ?: '0';
    };

    $target  = (float)$r['target'];
    $alokasi = (float)$r["alokasi_tw{$tw_idx}"];
    $realisasi = null;
    if ($r['jenis_satuan'] === '%' && (int)$r['has_xy'] === 1) {
        $realisasi = realisasiXY($r['x_val'], $r['y_val']);
    } elseif ($r['real_val'] !== null && $r['real_val'] !== '') {
        $realisasi = (float)$r['real_val'];
    }
    $cap_tw = capaianPersen($realisasi, $alokasi);
    $cap_pk = capaianPersen($realisasi, $target);

    $batas = '';
    if (!empty($r['batas_waktu']) && $r['batas_waktu'] !== '0000-00-00') {
        $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $ts = strtotime($r['batas_waktu']);
        $batas = date('j', $ts) . ' ' . $bln[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    }

    // RO + narasi + foto milik periode ini
    $stmt = $db->prepare("
        SELECT rm.id, rm.nama_ro, re.narasi
        FROM ck_ro_master rm
        LEFT JOIN ck_entry_ro re ON re.ro_master_id = rm.id AND re.periode_id = ?
        WHERE rm.iku_kode = ? AND " . RO_BERLAKU . "
        ORDER BY rm.ro_order
    ");
    $kp = roKunciPeriode($db, $pid);
    $stmt->execute([$pid, $kode, $kp, $kp]);
    $ros = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("
        SELECT ro_master_id, file_path, keterangan
        FROM ck_ro_bukti_foto
        WHERE periode_id = ? AND file_path NOT LIKE '%.pdf' AND ro_master_id IN (
            SELECT id FROM ck_ro_master WHERE iku_kode = ?
        )
        ORDER BY ro_master_id, urutan, id
    ");
    $stmt->execute([$pid, $kode]);
    $foto_per_ro = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $foto_per_ro[$f['ro_master_id']][] = [
            'path'       => realpath(__DIR__ . '/../' . $f['file_path']) ?: (__DIR__ . '/../' . $f['file_path']),
            'keterangan' => $f['keterangan'],
        ];
    }

    $ro_list = [];
    // mode=tl: periode ini adalah TW sebelumnya → bukti dikelompokkan per poin RTL
    // (foto disimpan dengan ro_master_id = -nomor poin), bukan per RO.
    if (($mode ?? '') === 'tl') {
        $stmt = $db->prepare("SELECT file_path, keterangan, ro_master_id FROM ck_ro_bukti_foto WHERE periode_id = ? AND iku_kode = ? AND file_path NOT LIKE '%.pdf' AND ro_master_id BETWEEN -999 AND -1 ORDER BY urutan, id");
        $stmt->execute([$pid, $kode]);
        $foto_poin = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $foto_poin[-$f['ro_master_id']][] = [
                'path'       => realpath(__DIR__ . '/../' . $f['file_path']) ?: (__DIR__ . '/../' . $f['file_path']),
                'keterangan' => $f['keterangan'],
            ];
        }
        $ros = [];
        $stmt = $db->prepare("SELECT ro_master_id, narasi FROM ck_entry_ro WHERE periode_id = ? AND iku_kode = ? AND ro_master_id BETWEEN -999999 AND -1");
        $stmt->execute([$pid, $kode]);
        $narasi_poin = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        // Kunci narasi per IKU = -(row_order*1000 + poin); kunci lama (-poin) cadangan (lihat entry.php)
        $kunci_iku = (int)(ikuBaris($db, (int)$periode['tahun'], $kode)['row_order'] ?? 0) * 1000;
        // Baris RTL tanpa nomor = subjudul (kegiatan); foto/narasi terikat urutan poin bernomor (idx)
        foreach (dsParsePoin($r['rtl']) as $it) {
            if ($it['judul']) { $ro_list[] = ['nama_ro' => '', 'narasi' => $it['teks'], 'foto' => [], 'judul' => true]; continue; }
            $tambahan = trim((string)($narasi_poin[-$it['idx'] - $kunci_iku] ?? $narasi_poin[-$it['idx']] ?? ''));
            $ro_list[] = ['nama_ro' => '', 'narasi' => $it['no'] . '. ' . $it['teks'] . ($tambahan !== '' ? ': ' . $tambahan : ''), 'foto' => $foto_poin[$it['idx']] ?? []];
        }
    }
    // Uraian kegiatan per RO (manual, opsional): Kegiatan → Sub Kegiatan → Tahapan (ck_uraian_node).
    // Diratakan berurutan dengan nomor: kegiatan "1." · sub "1.1" · tahapan "1.a" / "1.1.a".
    // Tabel/kolom mungkin belum ada (sql/ck_uraian_node.sql) → bagian ini dilewati.
    $uraian_per_ro = [];
    if (($mode ?? '') !== 'tl') {
        try {
            $stmt = $db->prepare("SELECT id, ro_master_id, parent_id, tipe, narasi FROM ck_uraian_node WHERE periode_id = ? AND iku_kode = ? ORDER BY urutan, id");
            $stmt->execute([$pid, $kode]);
            $anak = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) $anak[(int)$n['ro_master_id']][(int)$n['parent_id']][] = $n;

            $stmt = $db->prepare("SELECT ro_master_id, file_path, keterangan FROM ck_ro_bukti_foto WHERE periode_id = ? AND iku_kode = ? AND file_path NOT LIKE '%.pdf' AND ro_master_id BETWEEN -19999999 AND -10000000 ORDER BY urutan, id");
            $stmt->execute([$pid, $kode]);
            $foto_node = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $foto_node[-$f['ro_master_id'] - 10000000][] = [
                    'path'       => realpath(__DIR__ . '/../' . $f['file_path']) ?: (__DIR__ . '/../' . $f['file_path']),
                    'keterangan' => $f['keterangan'],
                ];
            }

            $ratakan = function (array $peta, int $parent, string $awalan, int $level, array &$out) use (&$ratakan, $foto_node) {
                $s = 0; $t = 0;
                foreach ($peta[$parent] ?? [] as $n) {
                    if ($n['tipe'] === 'sub') $nomor = $awalan . ($awalan === '' ? '' : '.') . (++$s);
                    elseif ($n['tipe'] === 'tahap') $nomor = $awalan . ($awalan === '' ? '' : '.') . chr(97 + $t++ % 26);
                    else $nomor = $awalan . ($awalan === '' ? '' : '.') . (++$s) ; // kegiatan (akar)
                    $out[] = ['nomor' => $nomor, 'level' => $level, 'narasi' => (string)$n['narasi'], 'foto' => $foto_node[(int)$n['id']] ?? []];
                    $ratakan($peta, (int)$n['id'], $nomor, $level + 1, $out);
                }
            };
            foreach ($anak as $ro_id => $peta) {
                $out = [];
                $ratakan($peta, 0, '', 1, $out);
                $uraian_per_ro[$ro_id] = $out;
            }
        } catch (PDOException $e) { /* migrasi belum dijalankan */ }
    }

    // IKU tanpa RO: uraian kegiatan disimpan dengan ro_master_id = -1 → dijadikan "RO" tanpa nama
    if (!empty($uraian_per_ro[-1])) {
        $ro_list[] = ['nama_ro' => '', 'narasi' => '', 'foto' => [], 'uraian' => $uraian_per_ro[-1]];
    }

    foreach ($ros as $ro) {
        $nama = trim(preg_replace('/^\d+\s+[A-Z]{3}\s+\w+\.\s*/', '', $ro['nama_ro']));
        $ro_list[] = [
            'nama_ro' => $nama !== '' ? $nama : $ro['nama_ro'],
            'narasi'  => (string)($ro['narasi'] ?? ''),
            'foto'    => $foto_per_ro[$ro['id']] ?? [],
            'uraian'  => $uraian_per_ro[$ro['id']] ?? [],
        ];
    }

    $payload = [
        'satker'       => SATKER_NAMA,
        'triwulan'     => $tw,
        'tahun'        => (int)$periode['tahun'],
        'kode'         => $r['kode'],
        'nama'         => $r['nama'],
        'sasaran_nama' => (string)($r['sasaran_nama'] ?? ''),
        'target_pk'    => $fmt($target),
        'satuan'       => (string)$r['satuan'],
        'alokasi_tw'   => $fmt($alokasi),
        'real_tw'      => $realisasi === null ? '' : $fmt($realisasi),
        'capaian_tw'   => $cap_tw === null ? '-' : $fmt($cap_tw),   // realisasi/pembagi tak terhitung → strip, bukan 0
        'capaian_pk'   => $cap_pk === null ? '-' : $fmt($cap_pk),   // realisasi/pembagi tak terhitung → strip, bukan 0
        'kendala'      => (string)$r['kendala'],
        'solusi'       => (string)$r['solusi'],
        'rtl'          => (string)$r['rtl'],
        'pic'          => (string)($r['pic'] ?: $r['pic_default']),
        'batas'        => $batas,
        'ro_list'      => $ro_list,
    ];

    if (($mode ?? '') === 'tl') {
        $payload['mode_tl'] = true;
        // Dokumen ini melaporkan pelaksanaan RTL TW $pid di TW berikutnya (TW berjalan): TW/tahun pelaksanaan,
        // tautan bukti TL, dan progres (%) — progres disimpan di periode RTL dengan kunci -(900000+row_order), lihat entry.php.
        $urut = ['I', 'II', 'III', 'IV'];
        $payload['tw_laksana']    = $urut[$tw_idx % 4];
        $payload['tahun_laksana'] = (int)$periode['tahun'] + ($tw_idx === 4 ? 1 : 0);
        $stmt = $db->prepare("SELECT e.link_tl FROM ck_periode p JOIN ck_entry_iku e ON e.periode_id = p.id AND e.iku_kode = ? WHERE p.tahun = ? AND p.triwulan = ?");
        $stmt->execute([$kode, $payload['tahun_laksana'], $payload['tw_laksana']]);
        $payload['link_tl'] = (string)($stmt->fetchColumn() ?: '');
        $stmt = $db->prepare("SELECT progres FROM ck_entry_ro WHERE periode_id = ? AND ro_master_id = ?");
        $stmt->execute([$pid, -(900000 + (int)$r['row_order'])]);
        $pg = $stmt->fetchColumn();
        $payload['progres'] = ($pg === false || $pg === null) ? '' : $fmt((float)$pg * 100);
    }

    // jenis=solusi: dokumen terpisah "Bukti Dokumen Sumber Solusi Dari Kendala".
    // Foto per poin solusi disimpan dengan ro_master_id = -(20000000 + nomor poin).
    $jenis_solusi = ($jenis ?? '') === 'solusi';
    if ($jenis_solusi) {
        $payload['hanya_solusi'] = true;
        $payload['solusi_foto']  = [];
        try {
            $stmt = $db->prepare("SELECT ro_master_id, file_path, keterangan FROM ck_ro_bukti_foto WHERE periode_id = ? AND iku_kode = ? AND file_path NOT LIKE '%.pdf' AND ro_master_id <= -20000000 ORDER BY urutan, id");
            $stmt->execute([$pid, $kode]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $payload['solusi_foto'][-$f['ro_master_id'] - 20000000][] = [
                    'path'       => realpath(__DIR__ . '/../' . $f['file_path']) ?: (__DIR__ . '/../' . $f['file_path']),
                    'keterangan' => $f['keterangan'],
                ];
            }
        } catch (PDOException $e) { /* kolom iku_kode belum ada */ }
    }

    return [$payload, $periode, $jenis_solusi];
}

switch ($act) {

// ── Cek lingkungan server ────────────────────────────────
case 'env_check':
    header('Cache-Control: no-store, no-cache, must-revalidate');
    json_ok([
        'mesin'         => 'php',
        'zip_ok'        => class_exists('ZipArchive'),
        'dom_ok'        => class_exists('DOMDocument'),
        'script_ok'     => true,
        'template_ok'   => file_exists(NOTULA_TEMPLATE),
        'tmp_writable'  => masalahTmp() === null,
        'masalah_tmp'   => masalahTmp(),
        'max_upload'    => ini_get('upload_max_filesize'),
        'php'           => PHP_VERSION,
    ]);

// ── 1. UPLOAD EXCEL + PARSE ──────────────────────────────
case 'upload':
    pastikanSiap();
    bersihkanTmp();

    if (empty($_FILES['excel'])) json_err('Tidak ada file yang dikirim.');
    $f = $_FILES['excel'];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        $pesan = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi batas upload_max_filesize di php.ini.',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file terlalu besar.',
            UPLOAD_ERR_PARTIAL    => 'File hanya terkirim sebagian, coba ulangi.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang dipilih.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary PHP tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk.',
        ];
        json_err($pesan[$f['error']] ?? 'Upload gagal (kode ' . $f['error'] . ').');
    }

    if ($f['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
        json_err('Ukuran file maksimal ' . MAX_UPLOAD_MB . ' MB.');
    }

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if ($ext !== 'xlsx') {
        json_err('Format harus .xlsx. File .xls lama tidak didukung — buka di Excel lalu Save As ke .xlsx.');
    }

    // .xlsx sebenarnya arsip ZIP — verifikasi isinya, bukan hanya nama file
    $zip = new ZipArchive();
    if ($zip->open($f['tmp_name']) !== true || $zip->locateName('xl/workbook.xml') === false) {
        @$zip->close();
        json_err('File tidak dikenali sebagai workbook Excel yang valid.');
    }
    $zip->close();

    $token = bin2hex(random_bytes(16));
    $dest  = NOTULA_TMP . '/upl_' . $token . '.xlsx';
    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        json_err('Gagal menyimpan file upload ke server.', 500);
    }
    @chmod($dest, 0664);

    // Buang upload lama milik sesi ini supaya tidak menumpuk
    foreach (($_SESSION['notula_uploads'] ?? []) as $t => $p) {
        if (!is_file($p) || (time() - filemtime($p)) > UPLOAD_TTL) {
            @unlink($p);
            unset($_SESSION['notula_uploads'][$t]);
        }
    }
    $_SESSION['notula_uploads'][$token] = $dest;

    // Parse isinya untuk preview
    try {
        $hasil = bacaKertasKerjaXlsx(
            $dest,
            !empty($_POST['sheet']) ? $_POST['sheet'] : KK_SHEET,
            !empty($_POST['triwulan']) ? $_POST['triwulan'] : null
        );
    } catch (Throwable $e) {
        @unlink($dest);
        unset($_SESSION['notula_uploads'][$token]);
        json_err('Gagal membaca isi Excel: ' . $e->getMessage(), 500);
    }

    json_ok([
        'token'           => $token,
        'nama_file'       => $f['name'],
        'ukuran'          => $f['size'],
        'satker'          => $hasil['satker'],
        'nilai_sakip'     => $hasil['nilai_sakip'],
        'predikat'        => $hasil['predikat'],
        'triwulan'        => $hasil['triwulan'],
        'sheet'           => $hasil['sheet'],
        'sheets_tersedia' => $hasil['sheets_tersedia'],
        'peringatan'      => $hasil['peringatan'],
        'iku_list'        => $hasil['iku_list'],
    ]);

// ── 2. GENERATE DARI FILE YANG SUDAH DI-UPLOAD ───────────
case 'generate':
    pastikanSiap();

    $in    = $_POST + $_GET;
    $excel = pathDariToken($in['token'] ?? '');

    $meta_path = tulisMetaSementara($in);
    $out_path  = NOTULA_TMP . '/out_' . bin2hex(random_bytes(8)) . '.docx';

    try {
        $sumber  = bacaKertasKerjaXlsx(
            $excel,
            !empty($in['sheet']) ? $in['sheet'] : KK_SHEET,
            !empty($in['triwulan']) ? $in['triwulan'] : null
        );
        $meta    = json_decode((string)file_get_contents($meta_path), true) ?: [];
        $payload = gabungMetaExcel($sumber, $meta);

        // Cocokkan ke ck_periode lewat triwulan+tahun supaya foto dokumentasi ikut,
        // walau sumbernya Excel yang di-upload (bukan mode database).
        $stmtP = $db->prepare("SELECT id FROM ck_periode WHERE tahun = ? AND triwulan = ?");
        $stmtP->execute([(int)$payload['tahun'], $payload['triwulan']]);
        $payload['dokumentasi'] = ambilDokumentasi($db, (int)$stmtP->fetchColumn());

        $info    = isiNotulaDocx($payload, NOTULA_TEMPLATE, $out_path);
    } catch (Throwable $e) {
        @unlink($meta_path); @unlink($out_path);
        json_err('Gagal menyusun notula: ' . $e->getMessage(), 500);
    }
    @unlink($meta_path);

    $hasil = $info + ['satker' => $payload['satker'],
                      'triwulan' => $payload['triwulan'],
                      'tahun' => $payload['tahun']];

    $satker_bersih = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $hasil['satker']), '_');
    $filename = sprintf('Notula_Monitoring_Kinerja_%s_TW%s_%s.docx',
                        $satker_bersih ?: 'Satker', $hasil['triwulan'], $hasil['tahun']);

    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($out_path));
    header('X-Notula-Info: ' . json_encode([
        'iku_total'       => $hasil['iku_total'],
        'iku_terisi'      => $hasil['iku_terisi'],
        'iku_tanpa_tabel' => $hasil['iku_tanpa_tabel'],
        'dok_terpasang'   => $hasil['dok_terpasang'] ?? 0,
        'dok_gagal'       => $hasil['dok_gagal'] ?? [],
    ]));
    header('Access-Control-Expose-Headers: X-Notula-Info');
    header('Cache-Control: no-store');
    readfile($out_path);
    @unlink($out_path);
    exit;

// ── 3. GENERATE LANGSUNG DARI DATABASE (tanpa upload Excel) ──
//
// Sumber data: Entry Capaian Kinerja yang sudah diisi lewat aplikasi.
// Perhitungan dibuat sama persis dengan hitungCapaian() di entry.php supaya
// angka di notula konsisten dengan yang dilihat operator saat input.
case 'generate_db':
    pastikanSiap();
    bersihkanTmp();

    $pid = (int)($_GET['periode_id'] ?? $_POST['periode_id'] ?? 0);
    if (!$pid) json_err('periode_id required');

    $stmt = $db->prepare("SELECT * FROM ck_periode WHERE id = ?");
    $stmt->execute([$pid]);
    $periode = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$periode) json_err('Periode tidak ditemukan');

    $tw     = $periode['triwulan'];
    $tw_idx = array_search($tw, ['I', 'II', 'III', 'IV'], true) + 1;

    $src_iku = ikuSumber($db, (int)$periode['tahun']);

    $stmt = $db->prepare("
        SELECT m.*, e.x_tw{$tw_idx} AS x_val, e.y_tw{$tw_idx} AS y_val,
               e.realisasi_tw{$tw_idx} AS real_val,
               e.kendala, e.solusi, e.rtl, e.pic, e.batas_waktu,
               e.link_bukti, e.link_tl, e.daftar_x, e.daftar_y
        FROM {$src_iku} m
        LEFT JOIN ck_entry_iku e ON e.iku_kode = m.kode AND e.periode_id = :pid
        WHERE m.jenis_iku = 'IKU'
        ORDER BY m.row_order
    ");
    $stmt->execute([':pid' => $pid]);
    $baris = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Narasi Rincian Output, digabung per IKU
    $stmt = $db->prepare("
        SELECT rm.iku_kode, rm.nama_ro, re.progres, re.narasi
        FROM ck_ro_master rm
        JOIN ck_entry_ro re ON re.ro_master_id = rm.id AND re.periode_id = :pid
        WHERE re.narasi IS NOT NULL AND re.narasi != ''
          AND (rm.berlaku_dari IS NULL OR rm.berlaku_dari <= :kp1) AND (rm.berlaku_sampai IS NULL OR rm.berlaku_sampai >= :kp2)
        ORDER BY rm.iku_kode, rm.ro_order
    ");
    $kp = roKunciPeriode($db, $pid);
    $stmt->execute([':pid' => $pid, ':kp1' => $kp, ':kp2' => $kp]);
    $ro_map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nama = trim(preg_replace('/^\d+\s+[A-Z]{3}\s+\w+\.\s*/', '', $r['nama_ro']));
        $teks = $nama . ': ' . trim($r['narasi']);
        if ($r['progres'] !== null && $r['progres'] !== '') {
            $teks .= ' (progres ' . rtrim(rtrim(number_format((float)$r['progres'], 2, '.', ''), '0'), '.') . '%)';
        }
        $ro_map[$r['iku_kode']][] = $teks;
    }

    // Uraian kegiatan (Kegiatan/Sub/Tahapan): narasi RO boleh kosong asal kegiatannya sudah ada.
    // Narasi tingkat Kegiatan ikut ke narasi IKU (sama seperti "Aktivitas yang dilakukan" di dokumen sumber).
    // Tabel mungkin belum ada (sql/ck_uraian_node.sql) → dilewati.
    $ada_uraian = [];
    try {
        $stmt = $db->prepare("SELECT u.iku_kode, u.tipe, u.narasi FROM ck_uraian_node u LEFT JOIN ck_ro_master rm ON rm.id = u.ro_master_id
            WHERE u.periode_id = :pid AND (u.ro_master_id < 0 OR ((rm.berlaku_dari IS NULL OR rm.berlaku_dari <= :kp1) AND (rm.berlaku_sampai IS NULL OR rm.berlaku_sampai >= :kp2)))
            ORDER BY u.ro_master_id, u.urutan, u.id");
        $stmt->execute([':pid' => $pid, ':kp1' => $kp, ':kp2' => $kp]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $ada_uraian[$u['iku_kode']] = true;
            if ($u['tipe'] === 'kegiatan' && trim((string)$u['narasi']) !== '') $ro_map[$u['iku_kode']][] = trim($u['narasi']);
        }
    } catch (PDOException $e) { /* tabel belum ada */ }

    $fmt = function ($v) {
        if ($v === null || $v === '') return '';
        $s = number_format((float)$v, 2, '.', '');
        $s = rtrim(rtrim($s, '0'), '.');
        return $s === '' ? '0' : $s;
    };

    $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $iku_list = [];
    $terisi = 0;

    foreach ($baris as $r) {
        $target  = (float)$r['target'];
        $alokasi = (float)$r["alokasi_tw{$tw_idx}"];

        // Realisasi: IKU '%' dihitung X/Y*100, selain itu diambil langsung
        $realisasi = null;
        if ($r['jenis_satuan'] === '%' && (int)$r['has_xy'] === 1) {
            $realisasi = realisasiXY($r['x_val'], $r['y_val']);
        } elseif ($r['real_val'] !== null && $r['real_val'] !== '') {
            $realisasi = (float)$r['real_val'];
        }

        $cap_tw = capaianPersen($realisasi, $alokasi);
        $cap_pk = capaianPersen($realisasi, $target);

        $batas = '';
        if (!empty($r['batas_waktu']) && $r['batas_waktu'] !== '0000-00-00') {
            $ts = strtotime($r['batas_waktu']);
            $batas = date('j', $ts) . ' ' . $bln[(int)date('n', $ts)] . ' ' . date('Y', $ts);
        }

        if ($realisasi !== null || trim((string)$r['kendala'] . (string)$r['solusi'] . (string)$r['rtl']) !== '' || isset($ro_map[$r['kode']]) || isset($ada_uraian[$r['kode']])) $terisi++;

        $iku_list[] = [
            'kode'         => $r['kode'],
            'nama'         => $r['nama'],
            'sasaran_kode' => (string)$r['sasaran_kode'],
            'sasaran_nama' => (string)$r['sasaran_nama'],
            'tujuan'       => (string)$r['tujuan_nama'],
            'target_pk'    => $fmt($target),
            'satuan'       => (string)$r['satuan'],
            'alokasi_tw'   => $fmt($alokasi),
            'real_tw'      => $realisasi === null ? '' : $fmt($realisasi),
            'capaian_tw'   => $cap_tw === null ? '-' : $fmt($cap_tw),   // realisasi/pembagi tak terhitung → strip, bukan 0
            'capaian_pk'   => $cap_pk === null ? '-' : $fmt($cap_pk),   // realisasi/pembagi tak terhitung → strip, bukan 0
            'kendala'      => (string)$r['kendala'],
            'solusi'       => (string)$r['solusi'],
            'rtl'          => (string)$r['rtl'],
            'pic'          => (string)($r['pic'] ?: $r['pic_default']),
            'batas'        => $batas,
            'link_bukti'   => (string)$r['link_bukti'],
            'link_tl_sblm' => (string)$r['link_tl'],
            // Dasar hitung (y = n/N × 100%) — hanya IKU persen berbasis X/Y
            'x_val'        => ($r['jenis_satuan'] === '%' && (int)$r['has_xy'] === 1) ? $fmt($r['x_val']) : '',
            'y_val'        => ($r['jenis_satuan'] === '%' && (int)$r['has_xy'] === 1) ? $fmt($r['y_val']) : '',
            'daftar_x'     => (string)$r['daftar_x'],
            'daftar_y'     => (string)$r['daftar_y'],
            'ro_narasi'    => isset($ro_map[$r['kode']]) ? implode("\n", $ro_map[$r['kode']]) : '',   // satu RO/kegiatan = satu paragraf
            'ada_uraian'   => isset($ada_uraian[$r['kode']]),
        ];
    }

    // Mode pratinjau: kirim ringkasannya saja, tanpa membuat dokumen
    if (($_GET['preview'] ?? '') === '1') {
        header('Cache-Control: no-store');
        json_ok([
            'periode'  => $periode,
            'meta'     => ambilMeta($db, $pid),
            'total'    => count($iku_list),
            'terisi'   => $terisi,
            'iku_list' => $iku_list,
        ]);
    }

    $in   = $_POST + $_GET;
    $meta = ambilMeta($db, $pid);
    foreach (['satker','nilai_sakip','predikat','hari_tanggal','waktu','tempat',
              'pimpinan','kepala_satker','notulis','tempat_ttd'] as $k) {
        if (isset($in[$k]) && trim((string)$in[$k]) !== '') $meta[$k] = trim($in[$k]);
    }

    $tgl_saja = preg_replace('/^[A-Za-z]+,\s*/', '', trim((string)$meta['hari_tanggal']));
    $ttd = trim((string)$meta['tempat_ttd']);
    if ($ttd !== '' && $tgl_saja !== '') $ttd .= ', ' . $tgl_saja;

    $payload = [
        'satker'      => $meta['satker'] ?: SATKER_NAMA,
        'nilai_sakip' => (string)$meta['nilai_sakip'],
        'predikat'    => (string)$meta['predikat'],
        'triwulan'    => $tw,
        'tahun'       => (int)$periode['tahun'],
        'agenda'      => [
            'hari_tanggal'       => (string)$meta['hari_tanggal'],
            'waktu'              => (string)$meta['waktu'],
            'tempat'             => (string)$meta['tempat'],
            'pimpinan'           => (string)$meta['pimpinan'],
            'kepala_satker'      => (string)$meta['kepala_satker'],
            'notulis'            => (string)$meta['notulis'],
            'tempat_tanggal_ttd' => $ttd,
        ],
        'iku_list'    => $iku_list,
        'dokumentasi' => ambilDokumentasi($db, $pid),
    ];

    $f_out = NOTULA_TMP . '/db_' . bin2hex(random_bytes(8)) . '.docx';

    try {
        $hasil = isiNotulaDocx($payload, NOTULA_TEMPLATE, $f_out);
    } catch (Throwable $e) {
        @unlink($f_out);
        json_err('Gagal menyusun notula: ' . $e->getMessage(), 500);
    }

    $bersih = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $payload['satker']), '_');
    $filename = sprintf('Notula_Monitoring_Kinerja_%s_TW%s_%d.docx',
                        $bersih ?: 'Satker', $tw, $periode['tahun']);

    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($f_out));
    header('X-Notula-Info: ' . json_encode([
        'iku_total'       => $hasil['iku_total'],
        'iku_terisi'      => $hasil['iku_terisi'],
        'iku_tanpa_tabel' => $hasil['iku_tanpa_tabel'],
        'dok_terpasang'   => $hasil['dok_terpasang'] ?? 0,
        'dok_gagal'       => $hasil['dok_gagal'] ?? [],
    ]));
    header('Access-Control-Expose-Headers: X-Notula-Info');
    header('Cache-Control: no-store');
    readfile($f_out);
    @unlink($f_out);
    exit;

// ── NOTULA PERJANJIAN KINERJA — satu tahun, semua IKU (data: Target PK Triwulanan) ──
case 'generate_notula_pk':
    $tahun = (int)($_GET['tahun'] ?? $_POST['tahun'] ?? 0);
    if (!$tahun) json_err('tahun required');
    if (!class_exists('ZipArchive')) json_err('Ekstensi PHP "zip" tidak aktif.', 500);
    if (!file_exists(DOKSUM_TEMPLATE_KOSONG)) json_err('Template blank_dokumen_sumber.docx tidak ditemukan.', 500);
    if ($m = masalahTmp()) json_err($m, 500);
    bersihkanTmp();

    $in = $_POST + $_GET;
    $ikuList = ikuDaftar($db, $tahun);
    if (!$ikuList) json_err('Belum ada IKU untuk tahun ' . $tahun);

    // target PK per IKU per triwulan
    $st = $db->prepare("SELECT iku_kode, triwulan, x, y, nilai, daftar_x, daftar_y FROM ck_pk_target WHERE tahun = ?");
    $st->execute([$tahun]);
    $pk = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $pk[$r['iku_kode']][$r['triwulan']] = $r;

    // narasi (kolom opsional)
    $narasi = [];
    try {
        $st = $db->prepare("SELECT kode, definisi, metode, alasan_logis, target_renstra FROM ck_iku_tahun WHERE tahun = ?");
        $st->execute([$tahun]);
        $narasi = array_column($st->fetchAll(PDO::FETCH_ASSOC), null, 'kode');
    } catch (PDOException $e) { /* sql/ck_iku_tahun_narasi.sql belum dijalankan */ }

    // tahun lalu: target PK dan realisasi TW IV (hanya bila tahun lalu punya daftar IKU sendiri)
    $lalu = ikuTahunAda($db, $tahun - 1) ? array_column(ikuDaftar($db, $tahun - 1), null, 'kode') : [];
    $real = [];
    $st = $db->prepare("SELECT e.iku_kode, e.x_tw4, e.y_tw4, e.realisasi_tw4 FROM ck_entry_iku e JOIN ck_periode p ON p.id = e.periode_id WHERE p.tahun = ? AND p.triwulan = 'IV'");
    $st->execute([$tahun - 1]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $real[$r['iku_kode']] = $r;

    $iku = [];
    foreach ($ikuList as $m) {
        $k = $m['kode'];
        $nr = $narasi[$k] ?? [];
        $rl = $real[$k] ?? null;
        $realisasi = null;
        if ($rl) {
            if ($m['jenis_satuan'] === '%') $realisasi = realisasiXY($rl['x_tw4'], $rl['y_tw4']);
            elseif ($rl['realisasi_tw4'] !== null) $realisasi = (float)$rl['realisasi_tw4'];
        }
        $iku[] = $m + [
            'definisi' => $nr['definisi'] ?? '', 'metode' => $nr['metode'] ?? '', 'alasan_logis' => $nr['alasan_logis'] ?? '',
            'target_renstra' => $nr['target_renstra'] ?? '',
            'target_lalu' => isset($lalu[$k]) ? pkAngka($lalu[$k]['target']) : 'n/a',
            'realisasi_lalu' => $realisasi === null ? 'n/a' : pkAngka($realisasi),
            'tw' => $pk[$k] ?? [],
        ];
    }

    $f_out = NOTULA_TMP . '/pk_' . bin2hex(random_bytes(8)) . '.docx';
    try {
        buatNotulaPkDocx([
            'tahun' => $tahun, 'jenis' => ($in['jenis'] ?? '') === 'reviu' ? 'reviu' : 'penetapan',
            'satker' => SATKER_NAMA, 'penyampaian' => (string)($in['penyampaian'] ?? ''),
            'agenda' => [
                'hari_tanggal' => trim((string)($in['hari_tanggal'] ?? '')) ?: '-', 'waktu' => trim((string)($in['waktu'] ?? '')) ?: '-',
                'tempat' => trim((string)($in['tempat'] ?? '')) ?: '-', 'pimpinan' => trim((string)($in['pimpinan'] ?? '')) ?: SATKER_PIMPINAN,
                'kepala_satker' => trim((string)($in['kepala_satker'] ?? '')) ?: 'xxx', 'notulis' => trim((string)($in['notulis'] ?? '')) ?: 'xxx',
                'tempat_tanggal_ttd' => trim((string)($in['tempat_tanggal_ttd'] ?? '')) ?: 'Tempat, Tanggal',
            ],
            'iku' => $iku,
        ], DOKSUM_TEMPLATE_KOSONG, $f_out);
    } catch (Throwable $e) {
        @unlink($f_out);
        json_err('Gagal menyusun notula PK: ' . $e->getMessage(), 500);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="Notula_Perjanjian_Kinerja_' . $tahun . '.docx"');
    header('Content-Length: ' . filesize($f_out));
    header('Cache-Control: no-store');
    readfile($f_out);
    @unlink($f_out);
    exit;

// ── 4. GENERATE DOKUMEN SUMBER — satu IKU, satu triwulan ──
//
// Beda dengan notula (rekap semua IKU): ini satu dokumen bukti dukung per
// indikator, isinya narasi RO + foto yang diupload lewat menu Entry.
case 'generate_dokumen_sumber':
    $pid  = (int)($_GET['periode_id'] ?? $_POST['periode_id'] ?? 0);
    $kode = $_GET['iku_kode'] ?? $_POST['iku_kode'] ?? '';
    if (!$pid || !$kode) json_err('periode_id + iku_kode required');

    if (!class_exists('ZipArchive')) json_err('Ekstensi PHP "zip" tidak aktif.', 500);
    if (!class_exists('DOMDocument')) json_err('Ekstensi PHP "xml/dom" tidak aktif.', 500);
    if (!file_exists(DOKSUM_TEMPLATE_KOSONG)) json_err('Template blank_dokumen_sumber.docx tidak ditemukan.', 500);
    if ($m = masalahTmp()) json_err($m, 500);

    bersihkanTmp();

    [$payload, $periode, $jenis_solusi] = susunPayloadDokumenSumber($db, $pid, $kode, $_GET['mode'] ?? '', $_GET['jenis'] ?? '');
    $tw = $periode['triwulan'];

    // format=pdf: PDF disusun langsung dari data yang sama dengan Word (includes/pdf_dokumen_sumber.php)
    if (($_GET['format'] ?? '') === 'pdf') {
        require_once __DIR__ . '/../includes/pdf_dokumen_sumber.php';
        try {
            $pdf = buatDokumenSumberPdf($payload, $info_pdf);
        } catch (Throwable $e) {
            error_log('[SOKAB dokumen_sumber pdf] ' . $e->getMessage());
            json_err('Gagal menyusun PDF: ' . $e->getMessage(), 500);
        }
        $kode_bersih = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $kode), '_');
        $nama_pdf = sprintf(($jenis_solusi ? 'Bukti_Solusi_Kendala_' : 'Bukti_Dokumen_Sumber_') . '%s_TW%s_%d.pdf', $kode_bersih, $tw, $periode['tahun']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nama_pdf . '"');
        header('Content-Length: ' . strlen($pdf));
        header('X-Dokumen-Sumber-Info: ' . json_encode($info_pdf));
        header('Access-Control-Expose-Headers: X-Dokumen-Sumber-Info');
        header('Cache-Control: no-store');
        echo $pdf;
        exit;
    }

    $out_path = NOTULA_TMP . '/dsum_out_' . bin2hex(random_bytes(8)) . '.docx';

    try {
        $info = buatDokumenSumberAtauTemplate($payload, DOKSUM_TEMPLATE_KOSONG, $out_path);
    } catch (Throwable $e) {
        error_log('[SOKAB dokumen_sumber] ' . $e->getMessage());
        @unlink($out_path);
        json_err('Gagal menyusun dokumen sumber: ' . $e->getMessage(), 500);
    }

    $kode_bersih = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $kode), '_');
    $filename = sprintf(($jenis_solusi ? 'Bukti_Solusi_Kendala_' : 'Bukti_Dokumen_Sumber_') . '%s_TW%s_%d.docx', $kode_bersih, $tw, $periode['tahun']);

    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($out_path));
    header('X-Dokumen-Sumber-Info: ' . json_encode([
        'ro_terisi'      => $info['ro_terisi'] ?? 0,
        'foto_terpasang' => $info['foto_terpasang'] ?? 0,
        'foto_gagal'     => $info['foto_gagal'] ?? [],
    ]));
    header('Access-Control-Expose-Headers: X-Dokumen-Sumber-Info');
    header('Cache-Control: no-store');
    readfile($out_path);
    @unlink($out_path);
    exit;

// ── 4b. DOKUMEN SUMBER GABUNGAN — semua IKU dalam satu dokumen ──
// Memakai penyusun payload yang sama dengan dokumen per IKU (susunPayloadDokumenSumber); per IKU tidak berubah.
// mode=tl → Tindak Lanjut TW sebelumnya (hanya IKU yang punya RTL). format=pdf → PDF, selain itu Word.
case 'generate_dokumen_sumber_semua':
    $pid  = (int)($_GET['periode_id'] ?? 0);
    $mode = ($_GET['mode'] ?? '') === 'tl' ? 'tl' : '';
    if (!$pid) json_err('periode_id required');

    if (!class_exists('ZipArchive')) json_err('Ekstensi PHP "zip" tidak aktif.', 500);
    if (!class_exists('DOMDocument')) json_err('Ekstensi PHP "xml/dom" tidak aktif.', 500);
    if (!file_exists(DOKSUM_TEMPLATE_KOSONG)) json_err('Template blank_dokumen_sumber.docx tidak ditemukan.', 500);
    if ($m = masalahTmp()) json_err($m, 500);
    bersihkanTmp();
    @set_time_limit(300);
    @ini_set('memory_limit', '512M');

    $daftar = []; $periode = null;
    foreach (array_column(array_filter(ikuDaftar($db, tahunPeriode($db, $pid)), fn($m) => $m['jenis_iku'] === 'IKU'), 'kode') as $k) {
        [$pl, $periode] = susunPayloadDokumenSumber($db, $pid, $k, $mode);
        if ($mode === 'tl' && trim((string)$pl['rtl']) === '') continue;   // tak ada RTL → tak ada yang dibuktikan
        $daftar[] = $pl;
    }
    if (!$daftar) json_err($mode === 'tl' ? 'Tidak ada IKU yang punya Rencana Tindak Lanjut di triwulan ini.' : 'Tidak ada IKU.');
    foreach ($daftar as $i => &$pl) if ($i > 0) $pl['tanpa_judul'] = true;   // judul dokumen cukup di halaman pertama
    unset($pl);
    $payload = $daftar[0];
    $payload['gabungan'] = $daftar;
    $tw = $periode['triwulan'];
    $dasar = ($mode === 'tl' ? 'Bukti_Dokumen_Sumber_Tindak_Lanjut_Semua_IKU_' : 'Bukti_Dokumen_Sumber_Semua_IKU_') . "TW{$tw}_{$periode['tahun']}";

    if (($_GET['format'] ?? '') === 'pdf') {
        require_once __DIR__ . '/../includes/pdf_dokumen_sumber.php';
        try {
            $pdf = buatDokumenSumberPdf($payload, $info_pdf);
        } catch (Throwable $e) {
            error_log('[SOKAB dokumen_sumber_semua pdf] ' . $e->getMessage());
            json_err('Gagal menyusun PDF: ' . $e->getMessage(), 500);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $dasar . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        header('X-Dokumen-Sumber-Info: ' . json_encode($info_pdf + ['iku' => count($daftar)]));
        header('Access-Control-Expose-Headers: X-Dokumen-Sumber-Info');
        header('Cache-Control: no-store');
        echo $pdf;
        exit;
    }

    $out_path = NOTULA_TMP . '/dsum_all_' . bin2hex(random_bytes(8)) . '.docx';
    try {
        $info = buatDokumenSumberAtauTemplate($payload, DOKSUM_TEMPLATE_KOSONG, $out_path);
    } catch (Throwable $e) {
        error_log('[SOKAB dokumen_sumber_semua] ' . $e->getMessage());
        @unlink($out_path);
        json_err('Gagal menyusun dokumen sumber: ' . $e->getMessage(), 500);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $dasar . '.docx"');
    header('Content-Length: ' . filesize($out_path));
    header('X-Dokumen-Sumber-Info: ' . json_encode([
        'iku'            => count($daftar),
        'ro_terisi'      => $info['ro_terisi'] ?? 0,
        'foto_terpasang' => $info['foto_terpasang'] ?? 0,
        'foto_gagal'     => $info['foto_gagal'] ?? [],
    ]));
    header('Access-Control-Expose-Headers: X-Dokumen-Sumber-Info');
    header('Cache-Control: no-store');
    readfile($out_path);
    @unlink($out_path);
    exit;

// ── 4c. PAKET ZIP — semua dokumen per IKU sekaligus ──
// Struktur: {tahun}/TW{n}/{kode IKU}/ berisi Dokumen Sumber TW berjalan, Bukti Solusi dari Kendala, dan
// Dokumen Sumber Tindak Lanjut TW sebelumnya. Memakai penyusun payload yang sama dengan dokumen per IKU.
// Dokumen tanpa isi (tak ada solusi / tak ada RTL) dilewati. format=pdf → PDF, selain itu Word.
case 'unduh_paket_dokumen':
    $pid = (int)($_GET['periode_id'] ?? 0);
    if (!$pid) json_err('periode_id required');
    $pdf_fmt = ($_GET['format'] ?? '') === 'pdf';

    if (!class_exists('ZipArchive')) json_err('Ekstensi PHP "zip" tidak aktif.', 500);
    if (!class_exists('DOMDocument')) json_err('Ekstensi PHP "xml/dom" tidak aktif.', 500);
    if (!file_exists(DOKSUM_TEMPLATE_KOSONG)) json_err('Template blank_dokumen_sumber.docx tidak ditemukan.', 500);
    if ($m = masalahTmp()) json_err($m, 500);
    bersihkanTmp();
    @set_time_limit(900);
    @ini_set('memory_limit', '768M');
    if ($pdf_fmt) require_once __DIR__ . '/../includes/pdf_dokumen_sumber.php';

    // Periode sebelumnya (TW I mundur ke TW IV tahun lalu), sama seperti di halaman Entry
    $st = $db->prepare("SELECT * FROM ck_periode WHERE id = ?");
    $st->execute([$pid]);
    $per = $st->fetch(PDO::FETCH_ASSOC);
    if (!$per) json_err('Periode tidak ditemukan');
    $urut = ['I', 'II', 'III', 'IV'];
    $ix = array_search($per['triwulan'], $urut, true);
    $st = $db->prepare("SELECT id, triwulan, tahun FROM ck_periode WHERE tahun = ? AND triwulan = ?");
    $st->execute([$ix === 0 ? (int)$per['tahun'] - 1 : (int)$per['tahun'], $urut[($ix + 3) % 4]]);
    $per_sblm = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    $ext = $pdf_fmt ? 'pdf' : 'docx';
    $info_total = ['iku' => 0, 'dokumen' => 0, 'foto_terpasang' => 0, 'foto_gagal' => []];
    // payload → isi berkas (PDF atau DOCX) dan catat foto
    $bangun = function (array $payload) use ($pdf_fmt, &$info_total): string {
        if ($pdf_fmt) {
            $isi = buatDokumenSumberPdf($payload, $inf);
        } else {
            $tmp = NOTULA_TMP . '/paket_' . bin2hex(random_bytes(6)) . '.docx';
            $inf = buatDokumenSumberAtauTemplate($payload, DOKSUM_TEMPLATE_KOSONG, $tmp);
            $isi = (string)file_get_contents($tmp);
            @unlink($tmp);
        }
        $info_total['foto_terpasang'] += (int)($inf['foto_terpasang'] ?? $inf['fotoOk'] ?? 0);
        foreach (($inf['foto_gagal'] ?? []) as $g) $info_total['foto_gagal'][] = $g;
        return $isi;
    };

    $zip_path = NOTULA_TMP . '/paket_' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) json_err('Gagal membuat berkas ZIP.', 500);

    try {
        foreach (array_column(array_filter(ikuDaftar($db, (int)$per['tahun']), fn($m) => $m['jenis_iku'] === 'IKU'), 'kode') as $k) {
            $folder = (int)$per['tahun'] . '/TW' . $per['triwulan'] . '/' . preg_replace('/[^0-9A-Za-z.]+/', '_', $k) . '/';
            $n_iku = 0;

            [$pl] = susunPayloadDokumenSumber($db, $pid, $k, '', '');
            $zip->addFromString($folder . "1 Dokumen Sumber TW{$per['triwulan']}.{$ext}", $bangun($pl)); $n_iku++;

            [$pl] = susunPayloadDokumenSumber($db, $pid, $k, '', 'solusi');
            if (trim((string)$pl['solusi']) !== '' || !empty($pl['solusi_foto'])) {
                $zip->addFromString($folder . "2 Bukti Solusi dari Kendala TW{$per['triwulan']}.{$ext}", $bangun($pl)); $n_iku++;
            }

            if ($per_sblm) {
                [$pl] = susunPayloadDokumenSumber($db, (int)$per_sblm['id'], $k, 'tl', '');
                if (trim((string)$pl['rtl']) !== '') {
                    $zip->addFromString($folder . "3 Dokumen Sumber Tindak Lanjut dari TW{$per_sblm['triwulan']} {$per_sblm['tahun']}.{$ext}", $bangun($pl)); $n_iku++;
                }
            }
            $info_total['iku']++;
            $info_total['dokumen'] += $n_iku;
        }
        $zip->close();
    } catch (Throwable $e) {
        error_log('[SOKAB paket_dokumen] ' . $e->getMessage());
        @$zip->close(); @unlink($zip_path);
        json_err('Gagal menyusun paket dokumen: ' . $e->getMessage(), 500);
    }

    $nama_zip = "Paket_Dokumen_TW{$per['triwulan']}_{$per['tahun']}_" . ($pdf_fmt ? 'PDF' : 'Word') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $nama_zip . '"');
    header('Content-Length: ' . filesize($zip_path));
    header('X-Paket-Info: ' . json_encode($info_total));
    header('Access-Control-Expose-Headers: X-Paket-Info');
    header('Cache-Control: no-store');
    readfile($zip_path);
    @unlink($zip_path);
    exit;

// ── Dokumentasi rapat: daftar foto untuk satu periode ────
case 'dok_list':
    $pid = (int)($_GET['periode_id'] ?? 0);
    if (!$pid) json_err('periode_id required');
    $stmt = $db->prepare("SELECT id, file_path, original_name, keterangan, urutan
                          FROM ck_notula_dokumentasi WHERE periode_id = ? ORDER BY urutan, id");
    $stmt->execute([$pid]);
    json_ok(['data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

// ── Dokumentasi rapat: upload satu foto ──────────────────
case 'dok_upload':
    $pid = (int)($_POST['periode_id'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');
    if (!$pid) json_err('periode_id required');

    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $pesan = [
            UPLOAD_ERR_INI_SIZE  => 'Ukuran file melebihi batas upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar',
            UPLOAD_ERR_PARTIAL   => 'File hanya terkirim sebagian',
            UPLOAD_ERR_NO_FILE   => 'Tidak ada file yang dipilih',
        ];
        json_err($pesan[$_FILES['file']['error'] ?? -1] ?? 'Upload gagal');
    }

    $f = $_FILES['file'];
    if ($f['size'] > 8 * 1024 * 1024) json_err('Ukuran foto maksimal 8 MB');

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($f['tmp_name']);
    $ext_by_mime = ['image/png' => 'png', 'image/jpeg' => 'jpg'];
    if (!isset($ext_by_mime[$mime])) json_err('Hanya file PNG atau JPG yang diizinkan');

    $dir = __DIR__ . '/../uploads/notula_dok/';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_writable($dir)) json_err('Folder uploads/notula_dok tidak writable', 500);

    $filename = 'dok_p' . $pid . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext_by_mime[$mime];
    $dest = $dir . $filename;
    if (!move_uploaded_file($f['tmp_name'], $dest)) json_err('Gagal menyimpan foto ke server', 500);

    $stmt = $db->prepare("SELECT COALESCE(MAX(urutan), -1) + 1 FROM ck_notula_dokumentasi WHERE periode_id = ?");
    $stmt->execute([$pid]);
    $urutan = (int)$stmt->fetchColumn();

    $file_path = 'uploads/notula_dok/' . $filename;
    $stmt = $db->prepare("INSERT INTO ck_notula_dokumentasi
                          (periode_id, file_path, original_name, keterangan, urutan, uploaded_by)
                          VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$pid, $file_path, $f['name'], $keterangan ?: null, $urutan, $_SESSION['user_id'] ?? null]);

    json_ok(['id' => (int)$db->lastInsertId(), 'file_path' => $file_path]);

// ── Dokumentasi rapat: hapus satu foto ───────────────────
case 'dok_delete':
    $b  = body() ?: $_POST;
    $id = (int)($b['id'] ?? 0);
    if (!$id) json_err('id required');

    $stmt = $db->prepare("SELECT file_path FROM ck_notula_dokumentasi WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) json_err('Foto tidak ditemukan');

    $abs = __DIR__ . '/../' . $row['file_path'];
    if (is_file($abs)) @unlink($abs);

    $db->prepare("DELETE FROM ck_notula_dokumentasi WHERE id = ?")->execute([$id]);
    json_ok(['message' => 'Foto dihapus']);

// ── Daftar periode untuk dropdown ────────────────────────
case 'list_periode':
    header('Cache-Control: no-store');
    $rows = $db->query("SELECT id, triwulan, tahun, status FROM ck_periode
                        ORDER BY tahun DESC, FIELD(triwulan,'I','II','III','IV')")
               ->fetchAll(PDO::FETCH_ASSOC);
    json_ok(['data' => $rows]);

// ── Hapus file upload (tombol "ganti file") ──────────────
case 'discard':
    $token = $_GET['token'] ?? '';
    if (preg_match('/^[a-f0-9]{32}$/', $token) && isset($_SESSION['notula_uploads'][$token])) {
        @unlink($_SESSION['notula_uploads'][$token]);
        unset($_SESSION['notula_uploads'][$token]);
    }
    json_ok(['message' => 'File dihapus']);

// ── Metadata rapat: ambil ────────────────────────────────
case 'meta_get':
    $pid = (int)($_GET['periode_id'] ?? 0);
    if (!$pid) json_err('periode_id required');
    json_ok(['data' => ambilMeta($db, $pid)]);

// ── Metadata rapat: simpan ───────────────────────────────
case 'meta_save':
    $b   = body() ?: $_POST;
    $pid = (int)($b['periode_id'] ?? 0);
    if (!$pid) json_err('periode_id required');
    if (!tabelMetaAda($db)) {
        json_err('Tabel ck_notula_meta belum dibuat. Jalankan sql/ck_notula_meta.sql di phpMyAdmin '
               . 'kalau ingin informasi rapat tersimpan. Tanpa itu, notula tetap bisa di-generate '
               . 'dengan mengisi form setiap kali.');
    }

    $f = [
        'satker'        => trim($b['satker']        ?? SATKER_NAMA),
        'nilai_sakip'   => trim($b['nilai_sakip']   ?? ''),
        'predikat'      => trim($b['predikat']      ?? ''),
        'hari_tanggal'  => trim($b['hari_tanggal']  ?? ''),
        'waktu'         => trim($b['waktu']         ?? ''),
        'tempat'        => trim($b['tempat']        ?? ''),
        'pimpinan'      => trim($b['pimpinan']      ?? ''),
        'kepala_satker' => trim($b['kepala_satker'] ?? ''),
        'notulis'       => trim($b['notulis']       ?? ''),
        'tempat_ttd'    => trim($b['tempat_ttd']    ?? ''),
        'updated_by'    => $_SESSION['user_id'] ?? null,
    ];

    $stmt = $db->prepare("SELECT id FROM ck_notula_meta WHERE periode_id = ?");
    $stmt->execute([$pid]);
    if ($stmt->fetchColumn()) {
        $sets = implode(', ', array_map(fn($k) => "`$k` = :$k", array_keys($f)));
        $db->prepare("UPDATE ck_notula_meta SET $sets WHERE periode_id = :pid")
           ->execute($f + ['pid' => $pid]);
    } else {
        $f['periode_id'] = $pid;
        $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($f)));
        $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($f)));
        $db->prepare("INSERT INTO ck_notula_meta ($cols) VALUES ($vals)")->execute($f);
    }
    json_ok(['message' => 'Informasi rapat tersimpan']);

default:
    json_err("Action '$act' tidak dikenal");
}
