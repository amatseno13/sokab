<?php
/**
 * SOKAB — Capaian Kinerja Triwulanan API
 * Endpoint: /sokab/api/capaian_api.php
 */

session_start();
require_once __DIR__ . '/../includes/check_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ro_berlaku.php';
require_once __DIR__ . '/../includes/iku_tahun.php';
require_once __DIR__ . '/../includes/kunci.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$db  = getDBConnection();
$act = $_GET['action'] ?? $_POST['action'] ?? '';

// ── Helper ───────────────────────────────────────────────
function json_ok($data = [])  { echo json_encode(['success' => true]  + $data); exit; }
function json_err($msg)       { http_response_code(400); echo json_encode(['success' => false, 'message' => $msg]); exit; }

// Error DB yang tak tertangkap → tetap JSON (bukan body kosong yang memicu "Unexpected end of JSON input")
set_exception_handler(function (Throwable $e) {
    error_log('[SOKAB capaian_api] ' . $e->getMessage());
    $pesan = strpos($e->getMessage(), 'iku_kode') !== false
        ? 'Kolom iku_kode belum ada di tabel ck_ro_bukti_foto — jalankan sql/ck_ro_bukti_foto_iku.sql di phpMyAdmin.'
        : 'Kesalahan server: ' . $e->getMessage();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $pesan]);
});

function body(): array {
    $raw = file_get_contents('php://input');
    return $raw ? (json_decode($raw, true) ?? []) : [];
}

/** Kode IKU pemilik sebuah foto: dari iku_kode bila ada, selain itu dari RO-nya (id positif). */
function kunciKodeFoto(PDO $db, int $ro_master_id, string $iku_kode): string {
    if ($iku_kode !== '' || $ro_master_id <= 0) return $iku_kode;
    $st = $db->prepare("SELECT iku_kode FROM ck_ro_master WHERE id = ?");
    $st->execute([$ro_master_id]);
    return (string)$st->fetchColumn();
}

function user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// ── Router ───────────────────────────────────────────────
switch ($act) {

    // ── GET: daftar semua IKU + status pengisian per periode ──
    case 'list_iku':
        $periode_id = (int)($_GET['periode_id'] ?? 0);
        if (!$periode_id) json_err('periode_id required');
        $src = ikuSumber($db, tahunPeriode($db, $periode_id));

        $sql = "
            SELECT
                m.*,
                e.id        AS entry_id,
                e.kendala,
                e.solusi,
                e.rtl,
                e.pic,
                e.updated_at,
                u.nama_lengkap AS diisi_oleh,
                CASE
                    WHEN e.id IS NULL THEN 'kosong'
                    WHEN (m.jenis_satuan = '%'  AND (e.x_tw1 IS NOT NULL OR e.x_tw2 IS NOT NULL OR e.x_tw3 IS NOT NULL OR e.x_tw4 IS NOT NULL)) THEN 'isi'
                    WHEN (m.jenis_satuan = 'Non %' AND (e.realisasi_tw1 IS NOT NULL OR e.realisasi_tw2 IS NOT NULL OR e.realisasi_tw3 IS NOT NULL OR e.realisasi_tw4 IS NOT NULL)) THEN 'isi'
                    WHEN (e.kendala IS NOT NULL AND e.kendala != '') THEN 'sebagian'
                    ELSE 'kosong'
                END AS status_isi
            FROM {$src} m
            LEFT JOIN ck_entry_iku e ON e.iku_kode = m.kode AND e.periode_id = :pid
            LEFT JOIN users u ON u.id = e.updated_by
            ORDER BY m.row_order
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([':pid' => $periode_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $kp = false; $ki = [];
        try {
            $k = $db->prepare("SELECT iku_kode FROM ck_kunci WHERE periode_id = ?");
            $k->execute([$periode_id]);
            foreach ($k->fetchAll(PDO::FETCH_COLUMN) as $c) { if ($c === '') $kp = true; else $ki[$c] = true; }
        } catch (PDOException $e) { /* sql/ck_kunci.sql belum dijalankan */ }
        foreach ($rows as &$r) $r['terkunci'] = ($kp || isset($ki[$r['kode']])) ? ($kp ? 'periode' : 'iku') : null;
        unset($r);
        json_ok(['data' => $rows, 'kunci_periode' => $kp, 'admin' => isAdmin()]);

    // ── POST (admin): kunci / buka kunci satu periode (iku_kode kosong) atau satu IKU ──
    case 'kunci_set':
        if (!isAdmin()) { http_response_code(403); json_err('Hanya admin yang dapat mengunci entri.'); }
        $b = body();
        $periode_id = (int)($b['periode_id'] ?? 0);
        $kode = trim((string)($b['iku_kode'] ?? ''));
        if (!$periode_id) json_err('periode_id required');
        if ($kode !== '' && !ikuBaris($db, tahunPeriode($db, $periode_id), $kode)) json_err('IKU tidak ditemukan');
        if (!empty($b['kunci'])) {
            $db->prepare("INSERT IGNORE INTO ck_kunci (periode_id, iku_kode, dikunci_oleh) VALUES (?,?,?)")->execute([$periode_id, $kode, user_id()]);
        } else {
            $db->prepare("DELETE FROM ck_kunci WHERE periode_id = ? AND iku_kode = ?")->execute([$periode_id, $kode]);
        }
        json_ok(['message' => !empty($b['kunci']) ? 'Terkunci' : 'Kunci dibuka']);

    // ── GET: data lengkap satu IKU ──
    case 'get_iku':
        $periode_id = (int)($_GET['periode_id'] ?? 0);
        $kode       = $_GET['kode'] ?? '';
        if (!$periode_id || !$kode) json_err('periode_id + kode required');

        // IKU master
        $master = ikuBaris($db, tahunPeriode($db, $periode_id), $kode);
        if (!$master) json_err('IKU tidak ditemukan');

        // Entry data
        $stmt = $db->prepare("SELECT * FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
        $stmt->execute([$periode_id, $kode]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // RO master + entry
        $stmt = $db->prepare("
            SELECT rm.*, re.vol_ro, re.progres, re.narasi, re.updated_at AS ro_updated
            FROM ck_ro_master rm
            LEFT JOIN ck_entry_ro re ON re.ro_master_id = rm.id AND re.periode_id = ?
            WHERE rm.iku_kode = ? AND " . RO_BERLAKU . "
            ORDER BY rm.ro_order
        ");
        $kp = roKunciPeriode($db, $periode_id);
        $stmt->execute([$periode_id, $kode, $kp, $kp]);
        $ros = $stmt->fetchAll(PDO::FETCH_ASSOC);

        json_ok(['master' => $master, 'entry' => $entry, 'ros' => $ros]);

    // ── POST: simpan data IKU ──
    case 'save_iku':
        $body = body();
        $periode_id = (int)($body['periode_id'] ?? 0);
        $kode       = $body['iku_kode'] ?? '';
        if (!$periode_id || !$kode) json_err('periode_id + iku_kode required');

        // Cek master ada
        $master = ikuBaris($db, tahunPeriode($db, $periode_id), $kode);
        if (!$master) json_err('IKU tidak ditemukan');
        kunciTolak($db, $periode_id, $kode);

        $uid = user_id();

        // Build fields
        $fields = [
            'x_tw1' => $body['x_tw1'] ?? null, 'y_tw1' => $body['y_tw1'] ?? null,
            'x_tw2' => $body['x_tw2'] ?? null, 'y_tw2' => $body['y_tw2'] ?? null,
            'x_tw3' => $body['x_tw3'] ?? null, 'y_tw3' => $body['y_tw3'] ?? null,
            'x_tw4' => $body['x_tw4'] ?? null, 'y_tw4' => $body['y_tw4'] ?? null,
            'realisasi_tw1' => $body['realisasi_tw1'] ?? null,
            'realisasi_tw2' => $body['realisasi_tw2'] ?? null,
            'realisasi_tw3' => $body['realisasi_tw3'] ?? null,
            'realisasi_tw4' => $body['realisasi_tw4'] ?? null,
            'kendala'       => $body['kendala'] ?? null,
            'solusi'        => $body['solusi']  ?? null,
            'rtl'           => $body['rtl']     ?? null,
            'pic'           => $body['pic']     ?? null,
            'batas_waktu'   => $body['batas_waktu'] ?? null,
            'link_bukti'    => $body['link_bukti']  ?? null,
            'link_tl'       => $body['link_tl']     ?? null,
            'daftar_x'      => $body['daftar_x']    ?? null,
            'daftar_y'      => $body['daftar_y']    ?? null,
            'updated_by'    => $uid,
        ];

        // Upsert
        $stmt = $db->prepare("SELECT id FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
        $stmt->execute([$periode_id, $kode]);
        $existing = $stmt->fetchColumn();

        if ($existing) {
            $sets = implode(', ', array_map(fn($k) => "`$k` = :$k", array_keys($fields)));
            $stmt = $db->prepare("UPDATE ck_entry_iku SET $sets WHERE periode_id = :pid AND iku_kode = :kode");
            $stmt->execute($fields + [':pid' => $periode_id, ':kode' => $kode]);
        } else {
            $fields['periode_id'] = $periode_id;
            $fields['iku_kode']   = $kode;
            $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
            $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($fields)));
            $stmt = $db->prepare("INSERT INTO ck_entry_iku ($cols) VALUES ($vals)");
            $stmt->execute($fields);
        }

        json_ok(['message' => 'Data IKU tersimpan']);

    // ── POST: ubah Perjanjian Kinerja (dasar hitung) satu IKU ──
    // Berlaku untuk semua periode: master IKU hanya satu baris per kode.
    case 'save_master':
        $b = body();
        $kode  = $b['kode'] ?? '';
        $tahun = (int)($b['tahun'] ?? 0);
        if (!$tahun) json_err('tahun required');
        ikuSiapkanTahun($db, $tahun);            // tahun yang belum punya daftar IKU sendiri: salin dulu
        if (!ikuBaris($db, $tahun, $kode)) json_err('IKU tidak ditemukan');

        $num = function ($k) use ($b) {
            $v = trim((string)($b[$k] ?? ''));
            if ($v === '') return null;
            if (!is_numeric($v) || (float)$v < 0) json_err("Nilai $k harus angka 0 atau lebih");
            return $v;
        };
        $f = [];
        foreach (['target','alokasi_tw1','alokasi_tw2','alokasi_tw3','alokasi_tw4','x_default','y_default'] as $k) $f[$k] = $num($k);
        if ($f['target'] === null) json_err('Target tahunan wajib diisi');
        foreach (['x_label','y_label'] as $k) $f[$k] = trim((string)($b[$k] ?? '')) ?: null;

        $sets = implode(', ', array_map(fn($k) => "`$k` = :$k", array_keys($f)));
        $db->prepare("UPDATE ck_iku_tahun SET $sets WHERE tahun = :tahun AND kode = :kode")->execute($f + [':tahun' => $tahun, ':kode' => $kode]);
        json_ok(['message' => 'Perjanjian Kinerja tersimpan']);

    // ── POST: siapkan daftar IKU satu tahun (salin dari tahun lain / katalog) ──
    case 'iku_siapkan':
        $b = body();
        $tahun = (int)($b['tahun'] ?? 0);
        if (!$tahun) json_err('tahun required');
        $dari = (int)($b['dari'] ?? 0) ?: null;
        if ($dari && !ikuTahunAda($db, $dari)) json_err("Tahun $dari belum punya daftar IKU");
        $n = ikuSiapkanTahun($db, $tahun, $dari);
        json_ok(['disalin' => $n]);

    // ── POST: tambah / ubah satu IKU pada satu tahun ──
    case 'iku_simpan':
        $b = body();
        $tahun = (int)($b['tahun'] ?? 0);
        $kode  = trim((string)($b['kode'] ?? ''));
        if (!$tahun || $kode === '') json_err('tahun + kode required');
        if (!preg_match('/^[0-9A-Za-z.\-]{1,20}$/', $kode)) json_err('Kode IKU hanya huruf/angka/titik, maksimal 20 karakter');
        $nama = trim((string)($b['nama'] ?? ''));
        if ($nama === '') json_err('Nama IKU wajib diisi');
        ikuSiapkanTahun($db, $tahun);
        $ada = ikuBaris($db, $tahun, $kode);

        $teks = fn($k) => trim((string)($b[$k] ?? '')) ?: null;
        $f = [
            'nama' => $nama, 'sasaran_kode' => $teks('sasaran_kode'), 'sasaran_nama' => $teks('sasaran_nama'),
            'jenis_satuan' => ($b['jenis_satuan'] ?? '%') === 'Non %' ? 'Non %' : '%',
            'satuan' => $teks('satuan') ?? 'Persen',
        ];
        foreach (['target','alokasi_tw1','alokasi_tw2','alokasi_tw3','alokasi_tw4'] as $k) {
            if (!array_key_exists($k, $b)) continue;
            $v = trim((string)$b[$k]);
            if ($v !== '' && (!is_numeric($v) || (float)$v < 0)) json_err("Nilai $k harus angka 0 atau lebih");
            $f[$k] = $v === '' ? 0 : $v;
        }
        foreach (['x_label','y_label'] as $k) if (array_key_exists($k, $b)) $f[$k] = $teks($k);
        foreach (['definisi','metode','alasan_logis','target_renstra'] as $k) if (array_key_exists($k, $b)) $f[$k] = $teks($k);
        if ($ada) {
            $sets = implode(', ', array_map(fn($k) => "`$k` = :$k", array_keys($f)));
            $db->prepare("UPDATE ck_iku_tahun SET $sets WHERE tahun = :tahun AND kode = :kode")->execute($f + [':tahun' => $tahun, ':kode' => $kode]);
        } else {
            $maks = (int)$db->query("SELECT COALESCE(MAX(row_order),0) FROM ck_iku_tahun WHERE tahun = " . $tahun)->fetchColumn();
            $f += ['tahun' => $tahun, 'kode' => $kode, 'row_order' => $maks + 1, 'has_xy' => $f['jenis_satuan'] === '%' ? 1 : 0, 'jenis_periode' => 'Triwulanan'];
            $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($f)));
            $vals = implode(', ', array_map(fn($k) => ":$k", array_keys($f)));
            $db->prepare("INSERT INTO ck_iku_tahun ($cols) VALUES ($vals)")->execute($f);
            // IKU baru harus ada di katalog juga (data lama merujuk kode lewat katalog)
            $db->prepare("INSERT IGNORE INTO ck_iku_master (kode, nama, jenis_satuan, satuan, row_order) VALUES (?,?,?,?,?)")
               ->execute([$kode, $nama, $f['jenis_satuan'], $f['satuan'], 1000 + $maks]);
        }
        json_ok(['message' => $ada ? 'IKU diperbarui' : 'IKU ditambahkan']);

    // ── POST: keluarkan satu IKU dari daftar satu tahun (ditolak bila sudah ada data capaiannya) ──
    case 'iku_hapus':
        $b = body();
        $tahun = (int)($b['tahun'] ?? 0);
        $kode  = (string)($b['kode'] ?? '');
        if (!$tahun || $kode === '' || !ikuTahunAda($db, $tahun)) json_err('tahun + kode tidak valid');
        $st = $db->prepare("SELECT COUNT(*) FROM ck_entry_iku e JOIN ck_periode p ON p.id = e.periode_id
                            WHERE p.tahun = ? AND e.iku_kode = ?
                              AND (e.x_tw1 IS NOT NULL OR e.x_tw2 IS NOT NULL OR e.x_tw3 IS NOT NULL OR e.x_tw4 IS NOT NULL
                                OR e.realisasi_tw1 IS NOT NULL OR e.realisasi_tw2 IS NOT NULL OR e.realisasi_tw3 IS NOT NULL OR e.realisasi_tw4 IS NOT NULL
                                OR (e.kendala IS NOT NULL AND e.kendala <> ''))");
        $st->execute([$tahun, $kode]);
        if ((int)$st->fetchColumn() > 0) json_err("IKU $kode sudah punya data capaian di tahun $tahun, tidak bisa dikeluarkan.");
        $db->prepare("DELETE FROM ck_iku_tahun WHERE tahun = ? AND kode = ?")->execute([$tahun, $kode]);
        $db->prepare("DELETE FROM ck_pk_target WHERE tahun = ? AND iku_kode = ?")->execute([$tahun, $kode]);
        json_ok(['message' => 'IKU dikeluarkan dari tahun ' . $tahun]);

    // ── GET: target PK per tahun (semua IKU × 4 TW) ──
    case 'pk_list':
        $tahun = (int)($_GET['tahun'] ?? 0);
        if (!$tahun) json_err('tahun required');
        $iku = ikuDaftar($db, $tahun);
        $st = $db->prepare("SELECT iku_kode, triwulan, x, y, nilai, daftar_x, daftar_y FROM ck_pk_target WHERE tahun = ?");
        $st->execute([$tahun]);
        $pk = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $pk[$r['iku_kode']][$r['triwulan']] = $r;
        // narasi PK (kolom dari sql/ck_iku_tahun_narasi.sql) digabung bila tabel tahun ini ada
        try {
            $nr = $db->prepare("SELECT kode, definisi, metode, alasan_logis, target_renstra FROM ck_iku_tahun WHERE tahun = ?");
            $nr->execute([$tahun]);
            $peta = array_column($nr->fetchAll(PDO::FETCH_ASSOC), null, 'kode');
            foreach ($iku as &$row) $row += array_diff_key($peta[$row['kode']] ?? ['definisi'=>null,'metode'=>null,'alasan_logis'=>null,'target_renstra'=>null], ['kode'=>1]);
            unset($row);
        } catch (PDOException $e) { /* migrasi narasi belum dijalankan */ }
        json_ok(['iku' => $iku, 'pk' => $pk, 'disiapkan' => ikuTahunAda($db, $tahun)]);

    // ── POST: simpan target PK satu IKU (4 triwulan) ──
    case 'pk_save':
        $b = body();
        $tahun = (int)($b['tahun'] ?? 0);
        $kode  = $b['kode'] ?? '';
        if (!$tahun || !$kode) json_err('tahun + kode required');
        if (!ikuBaris($db, $tahun, $kode)) json_err('IKU tidak ditemukan di tahun ini');
        $num = function ($v) {
            $v = trim((string)$v);
            if ($v === '') return null;
            if (!is_numeric($v) || (float)$v < 0) json_err('Angka target harus 0 atau lebih');
            return $v;
        };
        // Tahun baru: pastikan periode TW I–IV-nya ada supaya bisa dipakai di Entry Capaian
        $ada = $db->prepare("SELECT 1 FROM ck_periode WHERE tahun = ? AND triwulan = ?");
        $buat = $db->prepare("INSERT INTO ck_periode (triwulan, tahun, status) VALUES (?, ?, 'open')");
        foreach (['I','II','III','IV'] as $tw) {
            $ada->execute([$tahun, $tw]);
            if (!$ada->fetchColumn()) $buat->execute([$tw, $tahun]);
        }
        $up = $db->prepare("INSERT INTO ck_pk_target (tahun, iku_kode, triwulan, x, y, nilai, daftar_x, daftar_y)
                            VALUES (?,?,?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE x=VALUES(x), y=VALUES(y), nilai=VALUES(nilai), daftar_x=VALUES(daftar_x), daftar_y=VALUES(daftar_y)");
        foreach (['I','II','III','IV'] as $tw) {
            $d = $b['tw'][$tw] ?? [];
            $up->execute([$tahun, $kode, $tw, $num($d['x'] ?? ''), $num($d['y'] ?? ''), $num($d['nilai'] ?? ''),
                          trim((string)($d['daftar_x'] ?? '')) ?: null, trim((string)($d['daftar_y'] ?? '')) ?: null]);
        }
        json_ok(['message' => 'Target PK tersimpan']);

    // ── POST: isi entry periode ini dari target PK, semua IKU (hanya yang masih kosong) ──
    case 'pk_isi_semua':
        $periode_id = (int)(body()['periode_id'] ?? 0);
        $st = $db->prepare("SELECT triwulan, tahun FROM ck_periode WHERE id = ?");
        $st->execute([$periode_id]);
        $per = $st->fetch(PDO::FETCH_ASSOC);
        if (!$per) json_err('Periode tidak ditemukan');
        kunciTolak($db, $periode_id);
        $n = array_search($per['triwulan'], ['I','II','III','IV'], true) + 1;

        $ambil = $db->prepare("SELECT iku_kode, x, y, nilai, daftar_x, daftar_y FROM ck_pk_target WHERE tahun = ? AND triwulan = ?");
        $ambil->execute([(int)$per['tahun'], $per['triwulan']]);
        $jenis = array_column(ikuDaftar($db, (int)$per['tahun']), 'jenis_satuan', 'kode');
        $cek = $db->prepare("SELECT x_tw$n AS x, y_tw$n AS y, realisasi_tw$n AS r, daftar_x, daftar_y FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
        $ins = $db->prepare("INSERT INTO ck_entry_iku (periode_id, iku_kode, x_tw$n, y_tw$n, realisasi_tw$n, daftar_x, daftar_y, updated_by) VALUES (?,?,?,?,?,?,?,?)");
        $upd = $db->prepare("UPDATE ck_entry_iku SET x_tw$n=?, y_tw$n=?, realisasi_tw$n=?, daftar_x=?, daftar_y=?, updated_by=? WHERE periode_id=? AND iku_kode=?");

        $terisi = 0; $tanpa = 0;
        foreach ($ambil->fetchAll(PDO::FETCH_ASSOC) as $k) {
            $kode = $k['iku_kode'];
            if (!isAdmin() && kunciPeriksa($db, $periode_id, $kode)) { $tanpa++; continue; }   // IKU terkunci dilewati
            $pct  = ($jenis[$kode] ?? '') === '%';
            $x = $pct ? $k['x'] : null; $y = $pct ? $k['y'] : null; $r = $pct ? null : $k['nilai'];
            if ($x === null && $y === null && $r === null) { $tanpa++; continue; }
            $dx = $pct ? $k['daftar_x'] : null; $dy = $pct ? $k['daftar_y'] : null;
            $cek->execute([$periode_id, $kode]);
            $e = $cek->fetch(PDO::FETCH_ASSOC);
            if (!$e) { $ins->execute([$periode_id, $kode, $x, $y, $r, $dx, $dy, user_id()]); $terisi++; continue; }
            $pakai = fn($lama, $baru) => ($lama === null || trim((string)$lama) === '') ? $baru : $lama;
            $nx = $pakai($e['x'], $x); $ny = $pakai($e['y'], $y); $nr = $pakai($e['r'], $r);
            $ndx = $pakai($e['daftar_x'], $dx); $ndy = $pakai($e['daftar_y'], $dy);
            if ([$nx, $ny, $nr, $ndx, $ndy] != [$e['x'], $e['y'], $e['r'], $e['daftar_x'], $e['daftar_y']]) {
                $upd->execute([$nx, $ny, $nr, $ndx, $ndy, user_id(), $periode_id, $kode]);
                $terisi++;
            }
        }
        json_ok(['terisi' => $terisi, 'tanpa_target' => $tanpa]);

    // ── POST: simpan data RO ──
    case 'save_ro':
        $body = body();
        $periode_id  = (int)($body['periode_id'] ?? 0);
        $ro_master_id = (int)($body['ro_master_id'] ?? 0);
        $iku_kode    = $body['iku_kode'] ?? '';
        if (!$periode_id || !$ro_master_id || !$iku_kode) json_err('periode_id + ro_master_id + iku_kode required');
        kunciTolak($db, $periode_id, $iku_kode);

        $uid = user_id();

        $fields = [
            'vol_ro'   => strlen($body['vol_ro'] ?? '') ? $body['vol_ro'] : null,
            'progres'  => strlen($body['progres'] ?? '') ? $body['progres'] : null,
            'narasi'   => $body['narasi'] ?? null,
            'updated_by' => $uid,
        ];

        $stmt = $db->prepare("SELECT id FROM ck_entry_ro WHERE periode_id = ? AND ro_master_id = ?");
        $stmt->execute([$periode_id, $ro_master_id]);
        $existing = $stmt->fetchColumn();

        if ($existing) {
            $stmt = $db->prepare("UPDATE ck_entry_ro SET vol_ro=:vol_ro, progres=:progres, narasi=:narasi, updated_by=:updated_by WHERE periode_id=:pid AND ro_master_id=:rid");
            $stmt->execute($fields + [':pid' => $periode_id, ':rid' => $ro_master_id]);
        } else {
            $stmt = $db->prepare("INSERT INTO ck_entry_ro (periode_id, ro_master_id, iku_kode, vol_ro, progres, narasi, updated_by) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$periode_id, $ro_master_id, $iku_kode, $fields['vol_ro'], $fields['progres'], $fields['narasi'], $uid]);
        }

        json_ok(['message' => 'Data RO tersimpan']);

    // ── GET: daftar periode ──
    case 'list_periode':
        $stmt = $db->query("SELECT * FROM ck_periode ORDER BY tahun DESC, FIELD(triwulan,'I','II','III','IV')");
        json_ok(['data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

    // ── GET: ringkasan progress per periode ──
    case 'summary':
        $periode_id = (int)($_GET['periode_id'] ?? 0);
        if (!$periode_id) json_err('periode_id required');

        $total = (int)count(ikuDaftar($db, tahunPeriode($db, $periode_id)));
        $stmt = $db->prepare("
            SELECT COUNT(DISTINCT iku_kode) AS isi
            FROM ck_entry_iku
            WHERE periode_id = ?
              AND (kendala IS NOT NULL AND kendala != '')
        ");
        $stmt->execute([$periode_id]);
        $isi = (int)$stmt->fetchColumn();

        json_ok(['total' => $total, 'isi' => $isi, 'kosong' => $total - $isi]);

    // ── GET: ambil tautan dari IKSS (menu Monitoring Capaian Kinerja) ──
    //
    // Kedua tautan diambil dari baris IKSS pada triwulan YANG SAMA:
    //   link_bukti  ← link_dokumen_sumber
    //   link_tl     ← link_tindak_lanjut (bukti tindak lanjut atas RTL triwulan
    //                 sebelumnya, diinput di baris triwulan berjalan)
    //
    // Kolom tahun di ikss_links dipakai bila ada; kalau belum, tahun diabaikan.
    case 'ikss_links':
        $periode_id = (int)($_GET['periode_id'] ?? 0);
        $kode       = $_GET['iku_kode'] ?? '';
        if (!$periode_id || !$kode) json_err('periode_id + iku_kode required');

        // Tabel pemetaan bersifat opsional — fitur mati mulus kalau belum dibuat
        try {
            $db->query("SELECT 1 FROM ck_iku_ikss LIMIT 1");
        } catch (PDOException $e) {
            json_ok([
                'tersedia' => false,
                'pesan'    => 'Tabel ck_iku_ikss belum dibuat. Jalankan sql/ck_iku_ikss.sql.',
            ]);
        }

        $stmt = $db->prepare("SELECT triwulan, tahun FROM ck_periode WHERE id = ?");
        $stmt->execute([$periode_id]);
        $per = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$per) json_err('Periode tidak ditemukan');
        $tw    = $per['triwulan'];
        $tahun = (int)$per['tahun'];

        $tw_label = 'TW ' . $tw;

        // Pastikan tabelnya ada
        try {
            $db->query("SELECT 1 FROM ikss_links LIMIT 1");
        } catch (PDOException $e) {
            json_ok(['tersedia' => false, 'pesan' => 'Tabel ikss_links tidak ditemukan.']);
        }

        // Kolom tahun mungkin belum ditambahkan (sql/ikss_links_tahun.sql).
        // Diprobe dengan query ringan, bukan SHOW COLUMNS, supaya tidak terikat
        // ke satu jenis database dan tidak menelan error lain sebagai "tabel hilang".
        $pakai_tahun = true;
        try {
            $db->query("SELECT tahun FROM ikss_links LIMIT 1");
        } catch (PDOException $e) {
            $pakai_tahun = false;
        }

        $stmt = $db->prepare("
            SELECT p.ikss_id, p.keterangan, s.indikator_kinerja
            FROM ck_iku_ikss p
            LEFT JOIN ikss_master s ON s.id = p.ikss_id
            WHERE p.iku_kode = ?
        ");
        $stmt->execute([$kode]);
        $map = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$map) {
            json_ok([
                'tersedia' => false,
                'pesan'    => "IKU $kode belum dipetakan ke IKSS mana pun.",
            ]);
        }

        $ambil = function ($tw_cari, $th_cari) use ($db, $map, $pakai_tahun) {
            if ($pakai_tahun) {
                $stmt = $db->prepare("
                    SELECT link_dokumen_sumber, link_tindak_lanjut, updated_at
                    FROM ikss_links
                    WHERE ikss_id = ? AND triwulan = ? AND tahun = ?
                    ORDER BY updated_at DESC LIMIT 1
                ");
                $stmt->execute([$map['ikss_id'], $tw_cari, $th_cari]);
            } else {
                $stmt = $db->prepare("
                    SELECT link_dokumen_sumber, link_tindak_lanjut, updated_at
                    FROM ikss_links
                    WHERE ikss_id = ? AND triwulan = ?
                    ORDER BY updated_at DESC LIMIT 1
                ");
                $stmt->execute([$map['ikss_id'], $tw_cari]);
            }
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        };

        $kini = $ambil($tw_label, $tahun);

        json_ok([
            'tersedia'       => true,
            'ikss_id'        => (int)$map['ikss_id'],
            'ikss_indikator' => $map['indikator_kinerja'] ?: $map['keterangan'],
            'triwulan'       => $tw_label . ' ' . $tahun,
            'triwulan_sblm'  => $tw_label . ' ' . $tahun,   // nama key lama dipertahankan agar JS tak perlu diubah
            'pakai_tahun'    => $pakai_tahun,
            'link_bukti'     => $kini['link_dokumen_sumber'] ?? '',
            'link_tl'        => $kini['link_tindak_lanjut'] ?? '',
            'ada_kini'       => (bool)$kini,
            'ada_sblm'       => (bool)$kini,
        ]);

    // ── POST: isi link bukti/TL semua IKU dari IKSS sekaligus ──
    // Hanya mengisi yang masih kosong; isian yang sudah ada tidak ditimpa.
    case 'ikss_isi_semua':
        $periode_id = (int)(body()['periode_id'] ?? 0);
        if (!$periode_id) json_err('periode_id required');
        $stmt = $db->prepare("SELECT triwulan, tahun FROM ck_periode WHERE id = ?");
        $stmt->execute([$periode_id]);
        $per = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$per) json_err('Periode tidak ditemukan');
        kunciTolak($db, $periode_id);
        try {
            $db->query("SELECT 1 FROM ck_iku_ikss LIMIT 1");
            $db->query("SELECT 1 FROM ikss_links LIMIT 1");
        } catch (PDOException $e) {
            json_err('Tabel ck_iku_ikss / ikss_links belum tersedia.');
        }
        $pakai_tahun = true;
        try { $db->query("SELECT tahun FROM ikss_links LIMIT 1"); } catch (PDOException $e) { $pakai_tahun = false; }

        $q = $db->prepare("SELECT link_dokumen_sumber, link_tindak_lanjut FROM ikss_links
                           WHERE ikss_id = ? AND triwulan = ?" . ($pakai_tahun ? " AND tahun = ?" : "") . "
                           ORDER BY updated_at DESC LIMIT 1");
        $map = $db->query("SELECT iku_kode, ikss_id FROM ck_iku_ikss")->fetchAll(PDO::FETCH_KEY_PAIR);
        $cek = $db->prepare("SELECT link_bukti, link_tl FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
        $ins = $db->prepare("INSERT INTO ck_entry_iku (periode_id, iku_kode, link_bukti, link_tl, updated_by) VALUES (?,?,?,?,?)");
        $upd = $db->prepare("UPDATE ck_entry_iku SET link_bukti = ?, link_tl = ?, updated_by = ? WHERE periode_id = ? AND iku_kode = ?");

        $terisi = 0; $tanpa_ikss = 0; $tanpa_link = 0;
        foreach (array_column(ikuDaftar($db, (int)$per['tahun']), 'kode') as $kode) {
            if (!isset($map[$kode])) { $tanpa_ikss++; continue; }
            if (!isAdmin() && kunciPeriksa($db, $periode_id, $kode)) continue;   // IKU terkunci dilewati
            $q->execute(array_merge([$map[$kode], 'TW ' . $per['triwulan']], $pakai_tahun ? [(int)$per['tahun']] : []));
            $l = $q->fetch(PDO::FETCH_ASSOC);
            $b = trim($l['link_dokumen_sumber'] ?? ''); $t = trim($l['link_tindak_lanjut'] ?? '');
            if ($b === '' && $t === '') { $tanpa_link++; continue; }
            $cek->execute([$periode_id, $kode]);
            $e = $cek->fetch(PDO::FETCH_ASSOC);
            if (!$e) { $ins->execute([$periode_id, $kode, $b ?: null, $t ?: null, user_id()]); $terisi++; continue; }
            $nb = trim((string)$e['link_bukti']) !== '' ? $e['link_bukti'] : ($b ?: null);
            $nt = trim((string)$e['link_tl'])    !== '' ? $e['link_tl']    : ($t ?: null);
            if ($nb !== $e['link_bukti'] || $nt !== $e['link_tl']) { $upd->execute([$nb, $nt, user_id(), $periode_id, $kode]); $terisi++; }
        }
        json_ok(['terisi' => $terisi, 'tanpa_ikss' => $tanpa_ikss, 'tanpa_link' => $tanpa_link, 'total' => count(ikuDaftar($db, (int)$per['tahun']))]);

    // ── GET: daftar foto bukti semua RO pada satu periode ──
    // Dipakai halaman Entry supaya galeri tiap baris RO terisi dalam satu request.
    case 'foto_list':
        $periode_id = (int)($_GET['periode_id'] ?? 0);
        if (!$periode_id) json_err('periode_id required');

        // id negatif (poin tindak lanjut / uraian tambahan) hanya milik IKU yang dibuka.
        // Kolom iku_kode mungkin belum ada (sql/ck_ro_bukti_foto_iku.sql) → hanya foto RO biasa.
        $kode = $_GET['iku_kode'] ?? '';
        $sql  = "SELECT id, ro_master_id, file_path, original_name, keterangan, urutan
                 FROM ck_ro_bukti_foto WHERE periode_id = ? AND (ro_master_id > 0 OR iku_kode = ?)
                 ORDER BY ro_master_id, urutan, id";
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute([$periode_id, $kode]);
        } catch (PDOException $e) {
            $stmt = $db->prepare("SELECT id, ro_master_id, file_path, original_name, keterangan, urutan
                FROM ck_ro_bukti_foto WHERE periode_id = ? AND ro_master_id > 0 ORDER BY ro_master_id, urutan, id");
            $stmt->execute([$periode_id]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $per_ro = [];
        foreach ($rows as $r) $per_ro[$r['ro_master_id']][] = $r;
        json_ok(['data' => $per_ro]);

    // ── POST: upload satu foto bukti untuk satu RO ──
    case 'foto_upload':
        // File lebih besar dari post_max_size → PHP mengosongkan $_POST dan $_FILES (tanpa error apa pun)
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            json_err('File terlalu besar untuk server (batas post_max_size ' . ini_get('post_max_size') . ', upload_max_filesize ' . ini_get('upload_max_filesize') . ')');
        }
        $ro_master_id = (int)($_POST['ro_master_id'] ?? 0);
        $periode_id   = (int)($_POST['periode_id'] ?? 0);
        $keterangan   = trim($_POST['keterangan'] ?? '');
        if (!$ro_master_id || !$periode_id) json_err('ro_master_id + periode_id required');
        kunciTolak($db, $periode_id, kunciKodeFoto($db, $ro_master_id, trim($_POST['iku_kode'] ?? '')));

        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $pesan = [
                UPLOAD_ERR_INI_SIZE  => 'Ukuran file melebihi batas upload_max_filesize server (' . ini_get('upload_max_filesize') . ')',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar',
                UPLOAD_ERR_PARTIAL   => 'File hanya terkirim sebagian',
                UPLOAD_ERR_NO_FILE   => 'Tidak ada file yang dipilih',
            ];
            json_err($pesan[$_FILES['file']['error'] ?? -1] ?? 'Upload gagal');
        }

        $f = $_FILES['file'];
        if ($f['size'] > 20 * 1024 * 1024) json_err('Ukuran file maksimal 20 MB');

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($f['tmp_name']);
        $ext_by_mime = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf', 'application/x-pdf' => 'pdf'];
        // PDF dari sebagian aplikasi (scan, "cetak ke PDF") bisa terbaca finfo sebagai octet-stream/text:
        // terima bila berakhiran .pdf dan memuat tanda %PDF- di 1 KB pertama.
        if (!isset($ext_by_mime[$mime]) && preg_match('/\.pdf$/i', $f['name'])
            && strpos((string)file_get_contents($f['tmp_name'], false, null, 0, 1024), '%PDF-') !== false) {
            $mime = 'application/pdf';
        }
        if (!isset($ext_by_mime[$mime])) json_err('Hanya file PNG, JPG, atau PDF yang diizinkan (terbaca sebagai ' . $mime . ')');

        // Maksimal 20 foto dan 20 PDF per butir (RO / uraian / poin) per periode
        $pdf = $ext_by_mime[$mime] === 'pdf';
        $sqlN = "SELECT COUNT(*) FROM ck_ro_bukti_foto WHERE ro_master_id = ? AND periode_id = ? AND file_path " . ($pdf ? '' : 'NOT ') . "LIKE '%.pdf'";
        $argN = [$ro_master_id, $periode_id];
        if ($ro_master_id < 0 && trim($_POST['iku_kode'] ?? '') !== '') { $sqlN .= ' AND iku_kode = ?'; $argN[] = trim($_POST['iku_kode']); }
        $stmt = $db->prepare($sqlN);
        $stmt->execute($argN);
        if ((int)$stmt->fetchColumn() >= 20) json_err('Maksimal 20 ' . ($pdf ? 'PDF' : 'foto') . ' per butir');

        // Foto non-RO (id negatif) wajib membawa iku_kode supaya tidak bercampur antar IKU
        $iku = $ro_master_id < 0 ? trim($_POST['iku_kode'] ?? '') : null;
        if ($ro_master_id < 0 && $iku === '') json_err('iku_kode required');

        // Folder: uploads/bukti_ro/{tahun}/TW{n}/{kode IKU}/{foto|pdf}/ — mudah dicari per IKU per triwulan
        $kode_folder = $iku;
        if ($ro_master_id > 0) {
            $st = $db->prepare("SELECT iku_kode FROM ck_ro_master WHERE id = ?");
            $st->execute([$ro_master_id]);
            $kode_folder = (string)$st->fetchColumn();
        }
        $st = $db->prepare("SELECT tahun, triwulan FROM ck_periode WHERE id = ?");
        $st->execute([$periode_id]);
        $per = $st->fetch(PDO::FETCH_ASSOC);
        $sub = ($per && $kode_folder !== '')
            ? (int)$per['tahun'] . '/TW' . $per['triwulan'] . '/' . preg_replace('/[^0-9A-Za-z.]+/', '_', $kode_folder) . '/'
            : '';
        if ($sub !== '') $sub .= $pdf ? 'pdf/' : 'foto/';   // foto dan PDF laporan dipisah di dalam folder IKU
        $dir = __DIR__ . '/../uploads/bukti_ro/' . $sub;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        if (!is_writable($dir)) json_err('Folder uploads/bukti_ro/' . $sub . ' tidak writable', 500);

        // Nama file memuat nama asli (disingkat) supaya terbaca di File Manager; kode acak mencegah bentrok
        $dasar = trim(preg_replace('/[^0-9A-Za-z]+/', '_', pathinfo($f['name'], PATHINFO_FILENAME)), '_');
        $filename = ($dasar !== '' ? substr($dasar, 0, 40) . '_' : '') . 'ro' . $ro_master_id . '_p' . $periode_id . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext_by_mime[$mime];
        $dest = $dir . $filename;
        if (!move_uploaded_file($f['tmp_name'], $dest)) json_err('Gagal menyimpan foto ke server', 500);

        $stmt = $db->prepare("SELECT COALESCE(MAX(urutan), -1) + 1 FROM ck_ro_bukti_foto WHERE ro_master_id = ? AND periode_id = ?");
        $stmt->execute([$ro_master_id, $periode_id]);
        $urutan = (int)$stmt->fetchColumn();

        $file_path = 'uploads/bukti_ro/' . $sub . $filename;
        $stmt = $db->prepare("
            INSERT INTO ck_ro_bukti_foto (ro_master_id, periode_id, " . ($iku ? 'iku_kode, ' : '') . "file_path, original_name, keterangan, urutan, uploaded_by)
            VALUES (?, ?, " . ($iku ? '?, ' : '') . "?, ?, ?, ?, ?)
        ");
        // Nama file asli dipotong ke 255 (kolom varchar(255)): nama PDF laporan yang panjang membuat INSERT gagal
        // dan file sudah terlanjur tersimpan di disk tanpa tercatat di database. Gagal INSERT → file dibuang lagi.
        try {
            $stmt->execute(array_merge([$ro_master_id, $periode_id], $iku ? [$iku] : [],
                [$file_path, mb_substr($f['name'], 0, 255), $keterangan ? mb_substr($keterangan, 0, 255) : null, $urutan, user_id()]));
        } catch (PDOException $e) { @unlink($dest); throw $e; }

        json_ok(['id' => (int)$db->lastInsertId(), 'file_path' => $file_path]);

    // ── POST: hapus satu foto bukti ──
    case 'foto_delete':
        $body = body() ?: $_POST;
        $id = (int)($body['id'] ?? 0);
        if (!$id) json_err('id required');

        $stmt = $db->prepare("SELECT file_path, periode_id, ro_master_id, iku_kode FROM ck_ro_bukti_foto WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_err('Foto tidak ditemukan');
        kunciTolak($db, (int)$row['periode_id'], kunciKodeFoto($db, (int)$row['ro_master_id'], (string)($row['iku_kode'] ?? '')));

        $abs = __DIR__ . '/../' . $row['file_path'];
        if (is_file($abs)) @unlink($abs);

        $db->prepare("DELETE FROM ck_ro_bukti_foto WHERE id = ?")->execute([$id]);
        json_ok(['message' => 'Foto dihapus']);

    // ── POST: tambah / ubah node uraian (kegiatan → sub kegiatan → tahapan) ──
    //   tanpa id : buat baru (periode_id, iku_kode, ro_master_id, tipe, parent_id) → kembalikan id
    //   dengan id: ubah narasi
    case 'node_save':
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if ($id) {
            $n = $db->prepare("SELECT periode_id, iku_kode FROM ck_uraian_node WHERE id = ?"); $n->execute([$id]);
            if ($r = $n->fetch(PDO::FETCH_ASSOC)) kunciTolak($db, (int)$r['periode_id'], (string)$r['iku_kode']);
            $db->prepare("UPDATE ck_uraian_node SET narasi = ?, updated_by = ? WHERE id = ?")
               ->execute([$b['narasi'] ?? null, user_id(), $id]);
            json_ok(['id' => $id]);
        }

        $periode_id   = (int)($b['periode_id'] ?? 0);
        $iku_kode     = $b['iku_kode'] ?? '';
        $ro_master_id = (int)($b['ro_master_id'] ?? 0);
        $tipe         = $b['tipe'] ?? '';
        $parent_id    = (int)($b['parent_id'] ?? 0);
        if (!$periode_id || !$iku_kode || ($ro_master_id <= 0 && $ro_master_id !== -1)) json_err('periode_id + iku_kode + ro_master_id required');   // -1 = kegiatan IKU tanpa RO
        if (!in_array($tipe, ['kegiatan', 'sub', 'tahap'], true)) json_err('tipe tidak valid');
        kunciTolak($db, $periode_id, $iku_kode);

        // Aturan susunan: kegiatan di akar; sub di bawah kegiatan; tahapan di bawah kegiatan ATAU sub
        if ($tipe === 'kegiatan') {
            if ($parent_id) json_err('Kegiatan tidak boleh punya induk');
        } else {
            $stmt = $db->prepare("SELECT tipe FROM ck_uraian_node WHERE id = ? AND periode_id = ? AND iku_kode = ? AND ro_master_id = ?");
            $stmt->execute([$parent_id, $periode_id, $iku_kode, $ro_master_id]);
            $tipe_induk = $stmt->fetchColumn();
            if (!$tipe_induk) json_err('Induk tidak ditemukan');
            $boleh = $tipe === 'sub' ? ['kegiatan'] : ['kegiatan', 'sub'];
            if (!in_array($tipe_induk, $boleh, true)) json_err("$tipe tidak boleh di bawah $tipe_induk");
        }

        $stmt = $db->prepare("SELECT COALESCE(MAX(urutan), 0) + 1 FROM ck_uraian_node
                              WHERE periode_id = ? AND iku_kode = ? AND ro_master_id = ? AND tipe = ? AND parent_id <=> ?");
        $stmt->execute([$periode_id, $iku_kode, $ro_master_id, $tipe, $parent_id ?: null]);
        $urutan = (int)$stmt->fetchColumn();

        $db->prepare("INSERT INTO ck_uraian_node (periode_id, iku_kode, ro_master_id, parent_id, tipe, urutan, updated_by)
                      VALUES (?, ?, ?, ?, ?, ?, ?)")
           ->execute([$periode_id, $iku_kode, $ro_master_id, $parent_id ?: null, $tipe, $urutan, user_id()]);
        json_ok(['id' => (int)$db->lastInsertId()]);

    // ── POST: hapus node beserta semua turunannya dan fotonya ──
    case 'node_hapus':
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_err('id required');
        $n = $db->prepare("SELECT periode_id, iku_kode FROM ck_uraian_node WHERE id = ?"); $n->execute([$id]);
        if ($r = $n->fetch(PDO::FETCH_ASSOC)) kunciTolak($db, (int)$r['periode_id'], (string)$r['iku_kode']);

        $semua = [$id]; $antri = [$id];
        while ($antri) {
            $in = implode(',', array_fill(0, count($antri), '?'));
            $stmt = $db->prepare("SELECT id FROM ck_uraian_node WHERE parent_id IN ($in)");
            $stmt->execute($antri);
            $antri = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $semua = array_merge($semua, $antri);
        }

        foreach ($semua as $nid) {
            $key = -(10000000 + (int)$nid);
            $stmt = $db->prepare("SELECT id, file_path FROM ck_ro_bukti_foto WHERE ro_master_id = ?");
            $stmt->execute([$key]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $abs = __DIR__ . '/../' . $row['file_path'];
                if (is_file($abs)) @unlink($abs);
                $db->prepare("DELETE FROM ck_ro_bukti_foto WHERE id = ?")->execute([$row['id']]);
            }
        }
        $in = implode(',', array_fill(0, count($semua), '?'));
        $db->prepare("DELETE FROM ck_uraian_node WHERE id IN ($in)")->execute($semua);
        json_ok(['terhapus' => count($semua)]);

    default:
        json_err("Action '$act' tidak dikenal");
}
