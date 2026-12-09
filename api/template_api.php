<?php
/**
 * SOKAB — Template Dokumen (template Word berpenanda untuk dokumen sumber & bukti).
 * Endpoint: /sokab/api/template_api.php?action=...
 */
session_start();
require_once __DIR__ . '/../includes/check_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/docx_dokumen_sumber.php';   // dsParsePoin / dsAktivitas (data contoh)
require_once __DIR__ . '/../includes/template_katalog.php';
requireLogin();

$act = $_GET['action'] ?? $_POST['action'] ?? '';
function t_ok(array $d = []) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success' => true] + $d, JSON_UNESCAPED_UNICODE); exit; }
function t_err(string $m, int $kode = 400) { http_response_code($kode); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success' => false, 'message' => $m], JSON_UNESCAPED_UNICODE); exit; }
function t_jenis(): string { $j = $_GET['jenis'] ?? $_POST['jenis'] ?? ''; if (!isset(tplJenis()[$j])) t_err('Jenis template tidak dikenal'); return $j; }
function t_kirim(string $berkas, string $nama, bool $hapus = false): void {
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    header('Content-Length: ' . filesize($berkas)); header('Cache-Control: no-store');
    readfile($berkas);
    if ($hapus) @unlink($berkas);
    exit;
}
function t_laporan(string $berkas): array {
    $p = tmplPindai($berkas);
    $c = tplPeriksa($p);
    return ['penanda' => $c, 'masalah' => $p['masalah'], 'ok' => count(array_filter($c, fn($x) => $x['status'] === 'ok')),
            'tak_dikenal' => count(array_filter($c, fn($x) => $x['status'] !== 'ok'))];
}
function t_admin(): void { if (!isAdmin()) t_err('Hanya admin yang dapat mengubah template.', 403); }
// Folder sementara milik aplikasi (dapat ditulis server). Folder sistem /var/folders sering tidak bisa ditulis user web server.
$tmp = __DIR__ . '/../tools/notula/tmp';
if (!is_dir($tmp) || !is_writable($tmp)) t_err('Folder tools/notula/tmp tidak dapat ditulis server (chmod 775).', 500);
register_shutdown_function(function () use ($tmp) { foreach (glob($tmp . '/sokab_*_' . getmypid() . '.*') ?: [] as $f) @unlink($f); });   // berkas sementara permintaan ini
foreach (glob($tmp . '/sokab_*') ?: [] as $lama) if (filemtime($lama) < time() - 3600) @unlink($lama);   // bersihkan sisa lama

switch ($act) {
    case 'status':
        $out = [];
        foreach (tplJenis() as $j => $judul) {
            $f = tplKustomPath($j);
            $meta = $f && is_file(TPL_DIR . "/$j.json") ? (json_decode((string)file_get_contents(TPL_DIR . "/$j.json"), true) ?: []) : [];
            $out[] = ['jenis' => $j, 'judul' => $judul, 'kustom' => (bool)$f, 'diubah' => $f ? date('Y-m-d H:i', filemtime($f)) : null,
                      'ukuran' => $f ? filesize($f) : null, 'nama_asli' => $meta['nama'] ?? null, 'oleh' => $meta['oleh'] ?? null];
        }
        t_ok(['template' => $out, 'admin' => isAdmin()]);

    case 'katalog':
        t_ok(['katalog' => tplKatalog()]);

    case 'contoh':   // template contoh berpenanda — titik awal untuk diedit di Word
        $j = t_jenis(); $f = $tmp . '/sokab_contoh_' . $j . '_' . getmypid() . '.docx';
        tplBuatContoh($j, $f); t_kirim($f, "Template_Contoh_$j.docx", true);

    case 'unduh':    // template kustom yang sedang aktif
        $j = t_jenis(); $f = tplKustomPath($j);
        if (!$f) t_err('Belum ada template kustom untuk jenis ini.', 404);
        t_kirim($f, "Template_$j.docx");

    case 'periksa':  // pemeriksaan tanpa mengisi: penanda dikenal/tidak, struktur blok
        $j = t_jenis(); $f = tplKustomPath($j);
        if (!$f) { $f = $tmp . '/sokab_pc_' . $j . '_' . getmypid() . '.docx'; tplBuatContoh($j, $f); $sumber = 'contoh'; } else $sumber = 'kustom';
        try { $lap = t_laporan($f); } catch (Throwable $e) { t_err('Template tidak bisa dibaca: ' . $e->getMessage()); }
        t_ok(['sumber' => $sumber] + $lap);

    case 'pratinjau': // isi template (kustom, atau contoh bila belum ada) dengan data contoh → .docx untuk dipratinjau
        $j = t_jenis(); $f = tplKustomPath($j);
        if (!$f) { $f = $tmp . '/sokab_pt_' . $j . '_' . getmypid() . '.docx'; tplBuatContoh($j, $f); }
        $out = $tmp . '/sokab_pt_isi_' . $j . '_' . getmypid() . '.docx';
        try { $r = tmplIsi($f, tplDataContoh($j), $out); } catch (Throwable $e) { t_err('Gagal mengisi template: ' . $e->getMessage(), 500); }
        header('X-Template-Info: ' . json_encode(['tak_ada' => $r['tak_ada'], 'masalah' => $r['masalah']], JSON_UNESCAPED_UNICODE));
        header('Access-Control-Expose-Headers: X-Template-Info');
        t_kirim($out, "Pratinjau_$j.docx", true);

    case 'unggah':
        t_admin();
        $j = t_jenis();
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) t_err('Pilih berkas .docx dulu (atau berkas melebihi batas upload server).');
        if (!preg_match('/\.docx$/i', $f['name'])) t_err('Hanya berkas Word .docx.');
        if ($f['size'] > 10 * 1024 * 1024) t_err('Ukuran maksimal 10 MB.');
        $z = new ZipArchive();
        if ($z->open($f['tmp_name']) !== true || $z->locateName('word/document.xml') === false) t_err('Berkas bukan dokumen Word (.docx) yang valid.');
        $z->close();
        try { $lap = t_laporan($f['tmp_name']); } catch (Throwable $e) { t_err('Template tidak bisa dibaca: ' . $e->getMessage()); }
        if ($lap['masalah']) t_err('Template ditolak, perbaiki dulu: ' . implode(' ', $lap['masalah']));
        if (!is_dir(TPL_DIR) && !mkdir(TPL_DIR, 0775, true)) t_err('Folder uploads/template tidak bisa dibuat/ditulis.', 500);
        if (!move_uploaded_file($f['tmp_name'], TPL_DIR . "/$j.docx")) t_err('Gagal menyimpan template (periksa izin folder uploads/template).', 500);
        file_put_contents(TPL_DIR . "/$j.json", json_encode(['nama' => $f['name'], 'oleh' => $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? ''), 'waktu' => date('c')], JSON_UNESCAPED_UNICODE));
        t_ok(['message' => 'Template tersimpan dan langsung dipakai'] + $lap);

    case 'pulihkan':
        t_admin();
        $j = t_jenis();
        @unlink(TPL_DIR . "/$j.docx"); @unlink(TPL_DIR . "/$j.json");
        t_ok(['message' => 'Kembali memakai tata letak bawaan']);

    default:
        t_err('action tidak dikenal');
}
