<?php
/**
 * SOKAB — Form Entry Capaian Kinerja per IKU
 * URL: /sokab/pages/capaian/entry.php?kode=1.1.1.1&periode_id=1
 */

session_start();
require_once __DIR__ . '/../../includes/check_session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/ro_berlaku.php';
require_once __DIR__ . '/../../includes/iku_tahun.php';
require_once __DIR__ . '/../../includes/kunci.php';
require_once __DIR__ . '/../../includes/docx_dokumen_sumber.php';   // dsParsePoin(): aturan poin/subjudul yang sama dengan dokumen
requireLogin();

$db         = getDBConnection();
$kode       = $_GET['kode'] ?? '';
$periode_id = (int)($_GET['periode_id'] ?? 0);

if (!$kode || !$periode_id) {
    header('Location: index.php');
    exit;
}

// Load periode
$stmt = $db->prepare("SELECT * FROM ck_periode WHERE id = ?");
$stmt->execute([$periode_id]);
$periode = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$periode) { header('Location: index.php'); exit; }

// Load IKU master
$master = ikuBaris($db, (int)$periode['tahun'], $kode);   // IKU mengikuti PK tahun periode ini
if (!$master) { header('Location: index.php'); exit; }

// Load entry (jika sudah ada)
$stmt = $db->prepare("SELECT * FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
$stmt->execute([$periode_id, $kode]);
$entry = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Kunci admin: 'periode' | 'iku' | null. Non-admin pada entri terkunci hanya boleh melihat dan membuat dokumen.
$kunci       = kunciPeriksa($db, $periode_id, $kode);
$admin       = isAdmin();
$kunci_penuh = $kunci && !$admin;

// Isian awal dari Target PK Triwulanan (Perencanaan): hanya mengisi yang masih kosong, belum tersimpan sampai klik Simpan.
$dari_pk = false;
try {
    $stmt = $db->prepare("SELECT * FROM ck_pk_target WHERE tahun = ? AND iku_kode = ? AND triwulan = ?");
    $stmt->execute([(int)$periode['tahun'], $kode, $periode['triwulan']]);
    if (!$kunci_penuh && ($pk = $stmt->fetch(PDO::FETCH_ASSOC))) {
        $n = array_search($periode['triwulan'], ['I','II','III','IV'], true) + 1;
        $kosong = fn($k) => !isset($entry[$k]) || trim((string)$entry[$k]) === '';
        $isi = $master['jenis_satuan'] === '%'
            ? ["x_tw$n" => $pk['x'], "y_tw$n" => $pk['y'], 'daftar_x' => $pk['daftar_x'], 'daftar_y' => $pk['daftar_y']]
            : ["realisasi_tw$n" => $pk['nilai']];
        foreach ($isi as $k => $val) {
            if ($val !== null && trim((string)$val) !== '' && $kosong($k)) { $entry[$k] = $val; $dari_pk = true; }
        }
    }
} catch (PDOException $e) { /* sql/ck_pk_target.sql belum dijalankan */ }

// Load RO master + entry
$stmt = $db->prepare("
    SELECT rm.*, re.vol_ro, re.progres, re.narasi
    FROM ck_ro_master rm
    LEFT JOIN ck_entry_ro re ON re.ro_master_id = rm.id AND re.periode_id = ?
    WHERE rm.iku_kode = ? AND " . RO_BERLAKU . "
    ORDER BY rm.ro_order
");
$kp = roKunciPeriode($db, $periode_id);
$stmt->execute([$periode_id, $kode, $kp, $kp]);
$ros = $stmt->fetchAll(PDO::FETCH_ASSOC);

$tw = $periode['triwulan'];
$tw_idx = array_search($tw, ['I','II','III','IV']) + 1;

// Nilai alokasi untuk TW aktif
$alokasi_tw = (float)($master["alokasi_tw$tw_idx"] ?? 0);
$target      = (float)($master['target'] ?? 0);

// ── Triwulan sebelumnya (untuk Bagian 4: Tindak Lanjut) ──
// TW I mundur ke TW IV tahun sebelumnya — logika sama seperti di api/ikss.php.
$urut = ['I', 'II', 'III', 'IV'];
$idx_tw = array_search($tw, $urut, true);
$tw_sblm    = $urut[($idx_tw + 3) % 4];
$tahun_sblm = ($idx_tw === 0) ? ((int)$periode['tahun'] - 1) : (int)$periode['tahun'];

$stmt = $db->prepare("SELECT * FROM ck_periode WHERE tahun = ? AND triwulan = ?");
$stmt->execute([$tahun_sblm, $tw_sblm]);
$periode_sblm = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$entry_sblm = [];
$ros_sblm   = [];
if ($periode_sblm) {
    $stmt = $db->prepare("SELECT * FROM ck_entry_iku WHERE periode_id = ? AND iku_kode = ?");
    $stmt->execute([$periode_sblm['id'], $kode]);
    $entry_sblm = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $db->prepare("
        SELECT rm.*, re.narasi
        FROM ck_ro_master rm
        LEFT JOIN ck_entry_ro re ON re.ro_master_id = rm.id AND re.periode_id = ?
        WHERE rm.iku_kode = ? AND " . RO_BERLAKU . "
        ORDER BY rm.ro_order
    ");
    $kp = roKunciPeriode($db, (int)$periode_sblm['id']);
    $stmt->execute([$periode_sblm['id'], $kode, $kp, $kp]);
    $ros_sblm = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function val($entry, $key, $default = '') {
    return htmlspecialchars($entry[$key] ?? $default);
}
function numval($entry, $key) {
    $v = $entry[$key] ?? '';
    if ($v === '' || $v === null) return '';
    // X dan Y (jumlah publikasi) adalah bilangan bulat: "3.0000" dari database ditampilkan "3"
    if (preg_match('/^[xy]_tw\d$/', $key) && (float)$v == floor((float)$v)) return (string)(int)$v;
    return $v;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/png" href="../../assets/images/logo-bps.png">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($kode) ?> — Capaian TW <?= $tw ?> — SOKAB</title>
<style>
:root{
    --ink:#1f2937; --ink-soft:#64748b; --ink-faint:#94a3b8;
    --paper:#fff; --bg:#f4f6f9; --line:#e7eaf0;
    --brand:#e67e22; --brand-dark:#c8641a; --brand-tint:#fff3e8; --brand-line:#f3cc9e;
    --ok:#1f9d5c; --ok-tint:#e9f9ef;
    --err:#e0483f; --err-tint:#fdecea;
    --info:#2563eb; --info-tint:#eef4ff; --info-line:#c9dcfb;
    --history:#8b5e34; --history-tint:#faf3ea; --history-line:#e6cda3;
    --radius:12px; --radius-sm:8px;
    --shadow:0 1px 2px rgba(15,23,42,.04), 0 6px 20px -8px rgba(15,23,42,.10);
}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter','Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased}

/* ── Header ── */
.topbar{background:var(--paper);border-bottom:1px solid var(--line);padding:.9rem 2rem;display:flex;align-items:center;gap:1rem;position:sticky;top:0;z-index:100;box-shadow:0 1px 3px rgba(15,23,42,.04)}
.back-btn{background:var(--bg);border:1px solid var(--line);color:var(--ink-soft);padding:.5rem 1rem;border-radius:99px;cursor:pointer;font-size:.83rem;font-weight:600;display:flex;align-items:center;gap:.4rem;transition:.15s}
.back-btn:hover{border-color:var(--brand);color:var(--brand-dark);background:var(--brand-tint)}
.topbar h1{font-size:1.05rem;font-weight:700;color:var(--ink);flex:1;letter-spacing:-.01em}
.tw-badge{background:var(--brand);color:#fff;font-weight:700;font-size:.82rem;padding:.4rem 1rem;border-radius:99px;box-shadow:0 2px 8px -2px rgba(230,126,34,.5)}

/* ── Layout ── */
.main{max-width:1400px;margin:0 auto;padding:1.75rem 2rem 1rem}

/* ── IKU Info Card ── */
.iku-info{background:var(--paper);border-radius:var(--radius);padding:1.4rem 1.6rem;margin-bottom:1.5rem;border-left:4px solid var(--brand);box-shadow:var(--shadow)}
.iku-kode{font-size:.76rem;font-weight:700;color:var(--brand-dark);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.35rem}
.iku-nama{font-size:1.2rem;font-weight:700;color:var(--ink);margin-bottom:.6rem;line-height:1.4;letter-spacing:-.01em}
.iku-meta{display:flex;gap:1.5rem;flex-wrap:wrap;font-size:.82rem;color:var(--ink-soft)}
.iku-meta span{display:flex;align-items:center;gap:.35rem}
.target-row{display:flex;gap:.75rem;margin-top:1rem;flex-wrap:wrap}
.target-item{background:var(--brand-tint);border:1px solid var(--brand-line);border-radius:var(--radius-sm);padding:.55rem .9rem;font-size:.82rem;color:var(--ink-soft)}
.target-item b{color:var(--brand-dark)}

/* ── Navigasi Tab (Bagian 1-4 tidak menumpuk sekaligus) ── */
.tab-nav{display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:1.5rem}
.tab-nav-btn{background:var(--paper);border:1px solid var(--line);color:var(--ink-soft);padding:.65rem 1.15rem;border-radius:99px;font-weight:600;font-size:.85rem;cursor:pointer;transition:.15s;box-shadow:var(--shadow);font-family:inherit;white-space:nowrap}
.tab-nav-btn:hover{border-color:var(--brand);color:var(--brand-dark)}
.tab-nav-btn.active{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 4px 14px -4px rgba(230,126,34,.5)}
.tab-panel{display:none}
.tab-panel.active{display:block}

/* ── Section ── */
.section{background:var(--paper);border-radius:var(--radius);padding:1.5rem 1.6rem;margin-bottom:1.5rem;box-shadow:var(--shadow)}
.section-title{font-size:.92rem;font-weight:700;color:var(--ink);margin-bottom:1.3rem;padding-bottom:.85rem;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:.55rem;letter-spacing:-.01em}
.section-title .badge-readonly{margin-left:auto;font-size:.68rem;font-weight:700;color:var(--history);background:var(--history-tint);border:1px solid var(--history-line);padding:.25rem .65rem;border-radius:99px;text-transform:none;letter-spacing:0}

/* ── Form ── */
.form-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;margin-bottom:1.1rem}
.form-group{display:flex;flex-direction:column;gap:.45rem}
.form-group label{font-size:.79rem;font-weight:700;color:var(--ink-soft)}
.form-group input,.form-group textarea,.form-group select{
    width:100%;padding:.65rem .85rem;border:1px solid var(--line);border-radius:var(--radius-sm);
    font-size:.9rem;font-family:inherit;background:var(--paper);color:var(--ink);
    transition:border-color .15s, box-shadow .15s;
}
.form-group input:focus,.form-group textarea:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--brand-tint)}
.form-group textarea{resize:vertical;min-height:90px;line-height:1.55}
.input-note{font-size:.72rem;color:var(--ink-faint);margin-top:.2rem}

/* ── TW Grid ── */
.tw-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin-bottom:1rem}
.tw-col{background:var(--bg);border:1px solid var(--line);border-radius:var(--radius-sm);padding:.85rem;transition:.15s}
.tw-col.active{background:var(--brand-tint);border-color:var(--brand-line)}
.tw-col-header{font-size:.72rem;font-weight:700;color:var(--ink-faint);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.65rem}
.tw-col.active .tw-col-header{color:var(--brand-dark)}
.tw-col input{width:100%;border:1px solid var(--line);border-radius:6px;padding:.5rem .6rem;font-size:.9rem;text-align:right;background:var(--paper)}
.tw-col input:disabled{background:#eef0f3;color:var(--ink-faint);cursor:not-allowed}
.capaian-label{font-size:.71rem;color:var(--ink-faint);margin-top:.45rem;text-align:right}
.capaian-val{font-size:.92rem;font-weight:700;color:var(--ok);text-align:right}

/* ── RO Table ── */
.ro-table{width:100%;border-collapse:collapse;font-size:.85rem}
.ro-table th{background:var(--bg);padding:.75rem .85rem;text-align:left;font-size:.74rem;font-weight:700;color:var(--ink-soft);text-transform:uppercase;letter-spacing:.03em;border-bottom:1px solid var(--line)}
.ro-table th:first-child{border-radius:var(--radius-sm) 0 0 0}
.ro-table th:last-child{border-radius:0 var(--radius-sm) 0 0}
.ro-table td{padding:.75rem .85rem;border-bottom:1px solid var(--line);vertical-align:top}
.ro-table tr:last-child td{border-bottom:none}
.ro-table tr:hover td{background:#fbfbfc}
.ro-table input,.ro-table textarea{width:100%;border:1px solid var(--line);border-radius:6px;padding:.45rem .65rem;font-size:.85rem;font-family:inherit}
.ro-table textarea{min-height:70px;resize:vertical}
.ro-table-real .ro-nama{font-size:.78rem;line-height:1.35}
.ro-table-real textarea.ro-narasi{min-height:170px}
.ro-table-real input{padding:.4rem .4rem}
.ro-table input:focus,.ro-table textarea:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--brand-tint)}
.ro-nama{font-size:.82rem;color:var(--ink);font-weight:600;line-height:1.45}
.ro-narasi-baca{font-size:.82rem;color:var(--ink-soft);line-height:1.55;font-style:italic}
.pct-suffix{display:flex;align-items:center;gap:.35rem}
.pct-suffix input{flex:1}
.pct-suffix span{color:var(--ink-faint);font-size:.8rem}

/* ── Save Bar ── */
.save-bar{position:sticky;bottom:0;background:var(--paper);border-top:1px solid var(--line);padding:1rem 2rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;z-index:50;box-shadow:0 -4px 16px -8px rgba(15,23,42,.08)}
.save-status{font-size:.85rem;color:var(--ink-faint);display:flex;align-items:center;gap:.5rem}
.save-status.saved{color:var(--ok)}
.save-status.saving{color:var(--brand-dark)}
.save-status.error{color:var(--err)}
.btn-simpan{background:var(--brand);color:#fff;border:none;padding:.75rem 1.8rem;border-radius:99px;font-weight:700;font-size:.92rem;cursor:pointer;transition:.15s;display:flex;align-items:center;gap:.5rem;box-shadow:0 4px 14px -4px rgba(230,126,34,.55)}
.btn-simpan:hover:not(:disabled){background:var(--brand-dark);transform:translateY(-1px)}
.btn-simpan:disabled{background:#dcdfe4;color:#9aa1ab;cursor:not-allowed;box-shadow:none}

.ikss-bar{display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:1.1rem;padding:.75rem 1rem;background:var(--info-tint);border:1px solid var(--info-line);border-radius:var(--radius-sm)}
.btn-ikss{background:var(--info);color:#fff;border:none;padding:.5rem 1rem;border-radius:99px;font-weight:600;font-size:.81rem;cursor:pointer;font-family:inherit;white-space:nowrap;transition:.15s}
.btn-ikss:hover:not(:disabled){background:#1d4ed8}
.btn-ikss:disabled{background:#ccc;cursor:not-allowed}
.ikss-info{font-size:.79rem;color:#4a67a3;line-height:1.5}
.ikss-hint{font-size:.73rem;color:var(--ok);margin-top:.3rem;min-height:1em;font-weight:600}
.ikss-hint.kosong{color:#a3762c}

.btn-kembali{background:var(--paper);color:var(--ink-soft);border:1px solid var(--line);padding:.75rem 1.5rem;border-radius:99px;font-weight:600;font-size:.85rem;cursor:pointer;transition:.15s}
.btn-kembali:hover{background:var(--bg);border-color:#c9cdd4}

.btn-doksum{background:var(--brand);color:#fff;border:none;padding:.6rem 1.2rem;border-radius:99px;font-weight:600;font-size:.83rem;cursor:pointer;font-family:inherit;transition:.15s;display:inline-flex;align-items:center;gap:.4rem;box-shadow:0 3px 10px -3px rgba(230,126,34,.5)}
.btn-doksum:hover:not(:disabled){background:var(--brand-dark);transform:translateY(-1px)}
.btn-doksum:disabled{background:#dcdfe4;color:#9aa1ab;cursor:not-allowed;box-shadow:none}
.btn-doksum.ghost{background:var(--paper);color:var(--history);border:1px solid var(--history-line);box-shadow:none}
.btn-doksum.ghost:hover:not(:disabled){background:var(--history-tint);color:var(--history);transform:translateY(-1px)}

/* ── Toast ── */
.toast{position:fixed;bottom:5rem;right:1.5rem;padding:.75rem 1.3rem;border-radius:var(--radius-sm);font-size:.87rem;font-weight:600;color:#fff;box-shadow:0 8px 24px -6px rgba(15,23,42,.35);z-index:9999;opacity:0;transform:translateY(20px);transition:all .3s}
.toast.show{opacity:1;transform:translateY(0)}
.toast.ok{background:var(--ok)}
.toast.err{background:var(--err)}

.no-ro{color:var(--ink-faint);font-style:italic;padding:.5rem 0;font-size:.85rem}

/* ── Bagian riwayat / read-only (Tindak Lanjut TW Sebelumnya) ── */
.section-sblm{background:var(--history-tint);border:1px solid var(--history-line)}
.section-sblm .section-title{border-bottom-color:var(--history-line);color:var(--history)}
.sblm-ringkasan{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;margin-bottom:1.3rem}
.sblm-item{background:var(--paper);border:1px solid var(--history-line);border-radius:var(--radius-sm);padding:.85rem 1rem}
.sblm-item label{display:block;font-size:.72rem;font-weight:700;color:var(--history);text-transform:uppercase;letter-spacing:.04em;margin-bottom:.4rem}
.sblm-item p{font-size:.84rem;color:var(--ink-soft);line-height:1.55;white-space:pre-line}
.sblm-item p.kosong{color:var(--ink-faint);font-style:italic}
.section-sblm .ro-table{background:var(--paper);border-radius:var(--radius-sm);overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.section-sblm .ro-table th{background:#f3ece2}

/* ── Galeri Bukti Foto RO ── */
.foto-galeri{display:flex;flex-direction:column;gap:.2rem;margin-bottom:.5rem;min-height:2px}
.foto-baris{display:flex;align-items:center;gap:.5rem;padding:.2rem .5rem;border:1px solid var(--line);border-radius:6px;background:var(--paper);font-size:.76rem}
.foto-baris a{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--ink-soft);text-decoration:none}
.foto-baris a:hover{color:var(--brand-dark);text-decoration:underline}
.foto-baris .hapus{flex:none;background:none;border:none;color:var(--ink-faint);cursor:pointer;font-size:.8rem;line-height:1;padding:.1rem .25rem}
.foto-baris .hapus:hover{color:var(--err)}
.foto-baris.uploading{opacity:.5}
.btn-foto{background:var(--paper);border:1.5px dashed #cbd0d8;border-radius:var(--radius-sm);padding:.4rem .7rem;font-size:.76rem;color:var(--ink-soft);cursor:pointer;font-family:inherit;font-weight:600;transition:.15s}
.btn-foto:hover{border-color:var(--brand);color:var(--brand-dark);background:var(--brand-tint)}

/* ── Kunci admin ── */
.kunci-bar{display:flex;align-items:center;gap:.8rem;flex-wrap:wrap;padding:.55rem 2rem;font-size:.82rem;background:var(--info-tint);color:#2b4a86;border-bottom:1px solid var(--info-line)}
.kunci-bar.aktif{background:#fff7e6;color:#8a5a12;border-bottom-color:#f3dcae}
.btn-kunci{border:0;border-radius:.5rem;padding:.4rem .85rem;font-weight:600;font-size:.8rem;background:#fff;color:#92400e;box-shadow:inset 0 0 0 1px #fcd34d;cursor:pointer;font-family:inherit}
.btn-kunci:hover{background:#fffbeb}
body.terkunci .btn-foto, body.terkunci .foto-baris .hapus, body.terkunci .btn-ikss, body.terkunci .btn-simpan,
body.terkunci [onclick*="tambahNode"], body.terkunci [onclick*="hapusNode"], body.terkunci [onclick*="pilihFoto"]{display:none !important}
body.terkunci .tab-panel input, body.terkunci .tab-panel textarea, body.terkunci .tab-panel select{background:#f3f4f6;color:#6b7280;cursor:not-allowed}
body.terkunci .save-status{color:#92400e}

/* ── Langkah bertahap ── */
.stepper{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem;margin-bottom:.8rem}
.stepper .tab-nav-btn{display:flex;align-items:center;gap:.7rem;text-align:left;border-radius:var(--radius);padding:.7rem .9rem;white-space:normal}
.step-no{flex:none;width:1.8rem;height:1.8rem;border-radius:50%;background:var(--bg);color:var(--ink-soft);display:grid;place-items:center;font-weight:700;font-size:.85rem}
.tab-nav-btn.active .step-no{background:#fff;color:var(--brand-dark)}
.step-txt{flex:1;line-height:1.25}
.step-txt small{display:block;font-weight:500;font-size:.72rem;opacity:.8;margin-top:.15rem}
.step-st{flex:none;font-size:1rem}
.step-st.ok{color:var(--ok)} .step-st.part{color:var(--brand)} .tab-nav-btn.active .step-st{color:#fff}
.step-prog{display:flex;align-items:center;gap:.8rem;margin-bottom:1.3rem;font-size:.8rem;color:var(--ink-soft)}
.step-prog .bar{flex:1;height:8px;background:var(--line);border-radius:99px;overflow:hidden}
.step-prog .bar div{height:100%;width:0;background:var(--ok);transition:width .3s}
.panduan{background:var(--info-tint);border:1px solid var(--info-line);color:#2b4a86;border-radius:var(--radius-sm);padding:.75rem 1rem;font-size:.83rem;line-height:1.55;margin-bottom:1.2rem}
.panduan b{color:#1d3f85}
.step-nav{display:flex;justify-content:space-between;gap:1rem;margin-top:1.5rem;padding-top:1.1rem;border-top:1px solid var(--line)}
.btn-lanjut{background:var(--brand);color:#fff;border:none;padding:.65rem 1.4rem;border-radius:99px;font-weight:700;font-size:.87rem;cursor:pointer;font-family:inherit}
.btn-lanjut:hover{background:var(--brand-dark)}
.btn-sebelum{background:var(--paper);color:var(--ink-soft);border:1px solid var(--line);padding:.65rem 1.4rem;border-radius:99px;font-weight:600;font-size:.87rem;cursor:pointer;font-family:inherit}

/* ── Perjanjian Kinerja (dasar hitung) ── */
.pk-box{margin-top:1rem;border:1px solid var(--brand-line);border-radius:var(--radius-sm);background:var(--paper)}
.pk-box summary{cursor:pointer;padding:.65rem .95rem;font-weight:700;font-size:.84rem;color:var(--brand-dark);list-style:none}
.pk-box summary::before{content:'▸ '} .pk-box[open] summary::before{content:'▾ '}
.pk-body{padding:.3rem 1rem 1rem}
.pk-warn{font-size:.76rem;color:#8a5a12;background:#fff7e6;border:1px solid #f3dcae;border-radius:6px;padding:.5rem .7rem;margin-bottom:.9rem;line-height:1.5}
.pk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.7rem;margin-bottom:.8rem}
.pk-body label{display:block;font-size:.74rem;font-weight:700;color:var(--ink-soft);margin-bottom:.25rem}
.pk-body input,.pk-body textarea{width:100%;padding:.5rem .65rem;border:1px solid var(--line);border-radius:6px;font-size:.86rem;font-family:inherit}
.pk-body textarea{min-height:56px;resize:vertical}
.pk-body input:focus,.pk-body textarea:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--brand-tint)}
@media(max-width:700px){.main{padding:1rem}.topbar{padding:.7rem 1rem}.tw-grid{grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body class="<?= $kunci_penuh ? 'terkunci' : '' ?>">

<div class="topbar">
    <button class="back-btn" onclick="history.back()">← Kembali</button>
    <h1>Entry Capaian Kinerja</h1>
    <span class="tw-badge">TW <?= $tw ?> / <?= $periode['tahun'] ?></span>
</div>

<?php if ($kunci || $admin): ?>
<div class="kunci-bar <?= $kunci ? 'aktif' : '' ?>">
    <?php if ($kunci): ?>
        <span>🔒 <?= $kunci === 'periode' ? 'Triwulan ini' : 'IKU ini' ?> <b>dikunci admin</b>.
        <?= $admin ? 'Sebagai admin Anda tetap bisa mengubah.' : 'Data hanya bisa dilihat; hubungi admin untuk membuka kunci.' ?></span>
        <?php if ($admin && $kunci === 'iku'): ?><button type="button" class="btn-kunci" onclick="kunciEntri(false)">🔓 Buka kunci IKU ini</button><?php endif; ?>
        <?php if ($admin && $kunci === 'periode'): ?><span style="opacity:.8">(kunci seluruh triwulan diatur dari halaman daftar IKU)</span><?php endif; ?>
    <?php else: ?>
        <span>Admin: kunci IKU ini supaya pengguna lain tidak bisa mengubahnya.</span>
        <button type="button" class="btn-kunci" onclick="kunciEntri(true)">🔒 Kunci IKU ini</button>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="main">

    <!-- IKU Info -->
    <div class="iku-info">
        <div class="iku-kode">IKU <?= htmlspecialchars($kode) ?> · <?= $master['jenis_iku'] ?> · <?= $master['jenis_periode'] ?></div>
        <div class="iku-nama"><?= htmlspecialchars($master['nama']) ?></div>
        <div class="iku-meta">
            <span>📂 <?= htmlspecialchars($master['sasaran_kode']) ?> — <?= htmlspecialchars(substr($master['sasaran_nama'] ?? '', 0, 60)) ?>...</span>
            <span>📊 <?= $master['jenis_satuan'] === '%' ? 'Persentase (X/Y)' : 'Nilai langsung' ?></span>
            <span>📅 <?= $master['jenis_periode'] ?></span>
        </div>
        <div class="target-row">
            <div class="target-item">Target Tahunan: <b><?= number_format((float)$master['target'], 2) ?> <?= htmlspecialchars($master['satuan']) ?></b></div>
            <div class="target-item">Alokasi TW <?= $tw ?>: <b><?= number_format($alokasi_tw, 2) ?> <?= htmlspecialchars($master['satuan']) ?></b></div>
        </div>
        <details class="pk-box" id="pk-box">
            <summary>Perjanjian Kinerja — dasar hitung (klik untuk lihat / ubah)</summary>
            <div class="pk-body">
                <div class="pk-warn">Perubahan di sini berlaku untuk <b>semua triwulan dan tahun</b> IKU ini. Ubah hanya jika Perjanjian Kinerja memang direvisi.</div>
                <div class="pk-grid">
                    <div><label>Target tahunan (<?= htmlspecialchars($master['satuan']) ?>)</label><input type="number" step="any" min="0" id="pk_target" value="<?= val($master,'target') ?>"></div>
                    <?php foreach (['I','II','III','IV'] as $i => $t): ?>
                    <div><label>Alokasi TW <?= $t ?></label><input type="number" step="any" min="0" id="pk_alokasi_tw<?= $i+1 ?>" value="<?= val($master,'alokasi_tw'.($i+1)) ?>"></div>
                    <?php endforeach; ?>
                </div>
                <?php if ($master['jenis_satuan'] === '%'): ?>
                <div class="pk-grid" style="grid-template-columns:1fr 1fr">
                    <div><label>X — yang dihitung berkualitas</label><textarea id="pk_x_label"><?= val($master,'x_label') ?></textarea></div>
                    <div><label>Y — seluruh yang dihasilkan</label><textarea id="pk_y_label"><?= val($master,'y_label') ?></textarea></div>
                    <div><label>Nilai awal X (opsional)</label><input type="number" step="any" min="0" id="pk_x_default" value="<?= val($master,'x_default') ?>"></div>
                    <div><label>Nilai awal Y (opsional)</label><input type="number" step="any" min="0" id="pk_y_default" value="<?= val($master,'y_default') ?>"></div>
                </div>
                <?php endif; ?>
                <button type="button" class="btn-doksum" onclick="simpanPK()">💾 Simpan Perjanjian Kinerja</button>
            </div>
        </details>
        <div style="margin-top:1.1rem">
            <button type="button" class="btn-doksum" id="btn-doksum" onclick="generateDokumenSumberAktif()">
                📄 <span id="doksum-label">Generate Dokumen Sumber TW <?= $tw ?></span>
            </button>
            <span id="doksum-status" style="font-size:.78rem;color:var(--ink-faint);margin-left:.7rem"></span>
        </div>
    </div>

    <!-- LANGKAH-LANGKAH PENGISIAN -->
    <div class="tab-nav stepper">
        <button type="button" class="tab-nav-btn active" data-tab="1" onclick="gantiTabEntry(1)">
            <span class="step-no">1</span><span class="step-txt">Isi Angka Capaian<small>Hasil triwulan ini</small></span><span class="step-st" id="st-1">○</span></button>
        <button type="button" class="tab-nav-btn" data-tab="2" onclick="gantiTabEntry(2)">
            <span class="step-no">2</span><span class="step-txt">Tulis Analisis<small>Kendala, solusi, rencana</small></span><span class="step-st" id="st-2">○</span></button>
        <button type="button" class="tab-nav-btn" data-tab="3" onclick="gantiTabEntry(3)">
            <span class="step-no">3</span><span class="step-txt">Laporkan Kegiatan<small>Rincian output &amp; foto bukti</small></span><span class="step-st" id="st-3">○</span></button>
        <?php if ($periode_sblm): ?>
        <button type="button" class="tab-nav-btn" data-tab="4" onclick="gantiTabEntry(4)">
            <span class="step-no">4</span><span class="step-txt">Tindak Lanjut TW Lalu<small>Sudah dikerjakan sampai mana</small></span><span class="step-st" id="st-4">○</span></button>
        <?php endif; ?>
    </div>
    <div class="step-prog"><div class="bar"><div id="step-bar"></div></div><span id="step-txt">0 dari 4 langkah terisi</span></div>

    <!-- BAGIAN 1: DATA CAPAIAN -->
    <div class="section tab-panel active" id="tab-panel-1">
        <div class="section-title">📊 Bagian 1 — Data Capaian IKU</div>

        <?php if ($master['jenis_satuan'] === '%'): ?>
        <!-- Input X dan Y per TW -->
        <div style="font-size:.82rem;color:#888;margin-bottom:.75rem">
            Isi X (jumlah yang berkualitas) dan Y (jumlah seluruhnya) untuk setiap triwulan yang sudah berjalan.
            Capaian TW = X ÷ Y × 100 (dihitung otomatis).
        </div>

        <div style="margin-bottom:.5rem;font-size:.8rem;font-weight:700;color:#555">
            X: <?= htmlspecialchars($master['x_label'] ?? '') ?>
        </div>
        <div class="tw-grid" id="grid-x">
            <?php foreach (['I','II','III','IV'] as $i => $t): ?>
            <div class="tw-col <?= $t === $tw ? 'active' : '' ?>">
                <div class="tw-col-header">TW <?= $t ?> <?= $t === $tw ? '← aktif' : '' ?></div>
                <input type="number" id="x_tw<?= $i+1 ?>" name="x_tw<?= $i+1 ?>"
                    value="<?= numval($entry, "x_tw".($i+1)) ?>"
                    min="0" step="1" placeholder="0"
                    onchange="hitungCapaian(<?= $i+1 ?>)">
            </div>
            <?php endforeach; ?>
        </div>

        <div style="margin-bottom:.5rem;font-size:.8rem;font-weight:700;color:#555">
            Y: <?= htmlspecialchars($master['y_label'] ?? '') ?>
        </div>
        <div class="tw-grid" id="grid-y">
            <?php foreach (['I','II','III','IV'] as $i => $t): ?>
            <div class="tw-col <?= $t === $tw ? 'active' : '' ?>">
                <div class="tw-col-header">TW <?= $t ?></div>
                <input type="number" id="y_tw<?= $i+1 ?>" name="y_tw<?= $i+1 ?>"
                    value="<?= numval($entry, "y_tw".($i+1)) ?>"
                    min="0" step="1" placeholder="0"
                    onchange="hitungCapaian(<?= $i+1 ?>)">
                <div class="capaian-label">Capaian TW <?= $t ?></div>
                <div class="capaian-val" id="cap_tw<?= $i+1 ?>">
                    <?php
                        $x = (float)($entry["x_tw".($i+1)] ?? 0);
                        $y = (float)($entry["y_tw".($i+1)] ?? 0);
                        echo $y > 0 ? number_format($x/$y*100, 2).'%' : '—';
                    ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="form-row" style="margin-top:1rem">
            <div class="form-group">
                <label>Daftar yang dihitung (n / X) — TW <?= $tw ?></label>
                <textarea id="daftar_x" rows="4" placeholder="Satu baris satu judul publikasi/laporan. Contoh:&#10;Publikasi Statistik Ketenagakerjaan 2025" oninput="markDirty()"><?= val($entry, 'daftar_x') ?></textarea>
            </div>
            <div class="form-group">
                <label>Daftar seluruhnya (N / Y) — TW <?= $tw ?></label>
                <textarea id="daftar_y" rows="4" placeholder="Satu baris satu judul publikasi/laporan" oninput="markDirty()"><?= val($entry, 'daftar_y') ?></textarea>
            </div>
        </div>
        <div class="input-note">Daftar ini tampil di notula pada bagian "Dasar Hitung dan Basis Data Realisasi IKU", bersama rumus y = n/N × 100% yang dihitung otomatis dari angka X dan Y triwulan ini.</div>

        <?php else: ?>
        <!-- Input realisasi langsung -->
        <div style="font-size:.82rem;color:#888;margin-bottom:.75rem">
            Isi nilai realisasi langsung untuk setiap triwulan yang sudah berjalan.
        </div>
        <div class="tw-grid">
            <?php foreach (['I','II','III','IV'] as $i => $t): ?>
            <div class="tw-col <?= $t === $tw ? 'active' : '' ?>">
                <div class="tw-col-header">TW <?= $t ?> <?= $t === $tw ? '← aktif' : '' ?></div>
                <input type="number" id="realisasi_tw<?= $i+1 ?>" name="realisasi_tw<?= $i+1 ?>"
                    value="<?= numval($entry, "realisasi_tw".($i+1)) ?>"
                    min="0" step="0.0001" placeholder="0"
                    oninput="markDirty()">
                <div class="capaian-label"><?= htmlspecialchars($master['satuan']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- BAGIAN 2: ANALISIS -->
    <div class="section tab-panel" id="tab-panel-2">
        <div class="section-title">📝 Bagian 2 — Analisis Pencapaian TW <?= $tw ?></div>

        <div class="form-row">
            <div class="form-group" style="grid-column:1/-1">
                <label>Kendala yang Dihadapi</label>
                <textarea id="kendala" rows="4" placeholder="Uraikan kendala yang dihadapi pada triwulan ini..."
                    oninput="markDirty()"><?= val($entry, 'kendala') ?></textarea>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" style="grid-column:1/-1">
                <label>Solusi yang Sudah Dilakukan</label>
                <textarea id="solusi" rows="4" placeholder="Uraikan solusi yang sudah dilakukan (satu baris = satu poin)..."
                    oninput="markDirty(); renderSolusiBukti()"><?= val($entry, 'solusi') ?></textarea>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" style="grid-column:1/-1">
                <label>Bukti Dokumentasi Solusi <span style="font-weight:400;color:var(--ink-faint)">(opsional — foto per poin solusi)</span></label>
                <div id="solusi-bukti"></div>
                <div style="font-size:.75rem;color:var(--ink-faint)" id="solusi-bukti-kosong">Tulis solusi di atas, tiap poin di baris sendiri, lalu tambahkan foto buktinya di sini.</div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group" style="grid-column:1/-1">
                <label>Rencana Tindak Lanjut (RTL)</label>
                <textarea id="rtl" rows="3" placeholder="Uraikan rencana tindak lanjut..."
                    oninput="markDirty()"><?= val($entry, 'rtl') ?></textarea>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>PIC Tindak Lanjut</label>
                <input type="text" id="pic" value="<?= val($entry, 'pic', $master['pic_default'] ?? '') ?>"
                    placeholder="Nama / jabatan" oninput="markDirty()">
            </div>
            <div class="form-group">
                <label>Batas Waktu TL</label>
                <input type="date" id="batas_waktu" value="<?= val($entry, 'batas_waktu') ?>"
                    oninput="markDirty()">
            </div>
        </div>
        <div class="ikss-bar">
            <button type="button" class="btn-ikss" id="btn-ikss" onclick="ambilDariIKSS()">
                &#x1F517; Ambil dari IKSS
            </button>
            <span class="ikss-info" id="ikss-info">
                Isi kedua tautan di bawah dari data Monitoring Capaian Kinerja Triwulanan.
            </span>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>Link Bukti Dukung Kinerja</label>
                <input type="url" id="link_bukti" value="<?= val($entry, 'link_bukti') ?>"
                    placeholder="https://..." oninput="markDirty()">
                <a href="#" class="btn-ikss" style="display:inline-block;margin-top:.4rem;text-decoration:none"
                   onclick="return bukaTautan('link_bukti')">&#x1F517; Buka tautan</a>
                <div class="ikss-hint" id="hint-bukti"></div>
                <span class="ikss-info" id="ikss-info">
                Pastikan foto dalam dokumen sumber memiliki timestamp, ya, Guys!
                </span>

            </div>
            <div class="form-group">
                <label>Link Bukti Dukung TL Sebelumnya</label>
                <input type="url" id="link_tl" value="<?= val($entry, 'link_tl') ?>"
                    placeholder="https://..." oninput="markDirty()">
                <a href="#" class="btn-ikss" style="display:inline-block;margin-top:.4rem;text-decoration:none"
                   onclick="return bukaTautan('link_tl')">&#x1F517; Buka tautan</a>
                <div class="ikss-hint" id="hint-tl"></div>
            </div>
        </div>

        <div style="margin-top:1.2rem;padding-top:1rem;border-top:1px dashed var(--line, #e5ded3)">
            <button type="button" class="btn-doksum" id="btn-solusi"
                onclick="generateDokumenSumber(PERIODE_ID, 'btn-solusi', 'solusi-status', 'solusi')">
                📄 Generate Bukti Solusi dari Kendala TW <?= $tw ?>
            </button>
            <span id="solusi-status" style="font-size:.78rem;color:var(--ink-faint);margin-left:.7rem"></span>
        </div>
    </div>

    <?php
    // Uraian kegiatan per RO (opsional): Kegiatan → Sub Kegiatan → Tahapan (tabel ck_uraian_node)
    try {
        $stmt = $db->prepare("SELECT id, ro_master_id AS ro, parent_id AS parent, tipe, narasi
                              FROM ck_uraian_node WHERE periode_id = ? AND iku_kode = ?
                              ORDER BY ro_master_id, urutan, id");
        $stmt->execute([$periode_id, $kode]);
        $nodes_awal = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $nodes_awal = []; }   // sql/ck_uraian_node.sql belum dijalankan
    ?>
    <!-- BAGIAN 3: RINCIAN OUTPUT -->
    <div class="section tab-panel" id="tab-panel-3">
        <div class="section-title">📋 Bagian 3 — Rincian Output (Sub-sheet <?= htmlspecialchars($kode) ?>)</div>

        <?php if (count($ros) > 0): ?>
        <table class="ro-table ro-table-real">
            <thead>
                <tr>
                    <th style="width:22%">Rincian Output</th>
                    <th style="width:8%">Realisasi Vol</th>
                    <th style="width:9%">Progres (%)</th>
                    <th>Narasi Realisasi</th>
                    <th style="width:22%">Bukti Foto</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ros as $ro): ?>
                <tr data-ro-id="<?= $ro['id'] ?>">
                    <td><div class="ro-nama"><?= htmlspecialchars($ro['nama_ro']) ?></div></td>
                    <td>
                        <input type="number" class="ro-vol" min="0" step="1"
                            value="<?= $ro['vol_ro'] !== null ? $ro['vol_ro'] : '' ?>"
                            placeholder="0" oninput="markDirty()">
                    </td>
                    <td>
                        <div class="pct-suffix">
                            <input type="number" class="ro-progres" min="0" max="100" step="0.01"
                                value="<?= $ro['progres'] !== null ? number_format((float)$ro['progres'] * 100, 2) : '' ?>"
                                placeholder="0.00" oninput="markDirty()">
                            <span>%</span>
                        </div>
                    </td>
                    <td>
                        <textarea class="ro-narasi" rows="8"
                            placeholder="Uraikan realisasi kegiatan ini..."
                            oninput="markDirty()"><?= htmlspecialchars($ro['narasi'] ?? '') ?></textarea>
                    </td>
                    <td>
                        <div class="foto-galeri" id="foto-galeri-<?= $periode_id ?>-<?= $ro['id'] ?>"></div>
                        <button type="button" class="btn-foto" onclick="pilihFoto(<?= $ro['id'] ?>, <?= $periode_id ?>)">📷 Tambah Foto</button>
                        <input type="file" class="foto-input" data-ro-id="<?= $ro['id'] ?>" data-periode-id="<?= $periode_id ?>"
                            accept="image/png,image/jpeg" multiple style="display:none"
                            onchange="unggahFoto(this)">
                        <button type="button" class="btn-foto" title="Opsional — kalau laporan sudah ada"
                            onclick="pilihFoto(<?= $ro['id'] ?>, <?= $periode_id ?>, true)">📄 Upload PDF Laporan</button>
                        <input type="file" class="foto-input" data-pdf="1" data-ro-id="<?= $ro['id'] ?>" data-periode-id="<?= $periode_id ?>"
                            accept="application/pdf" multiple style="display:none"
                            onchange="unggahFoto(this)">
                    </td>
                </tr>
                <tr class="uraian-row">
                    <td colspan="5" style="background:#faf7f2">
                        <div style="font-size:.78rem;font-weight:700;margin-bottom:.4rem">Uraian Kegiatan <span style="font-weight:400;color:var(--ink-faint)">(opsional — kegiatan, sub kegiatan, dan tahapan; foto bukti dipasang di tiap butir)</span></div>
                        <div class="node-root" id="node-root-<?= $ro['id'] ?>"></div>
                        <button type="button" class="btn-foto" onclick="tambahNode(<?= $ro['id'] ?>, 'kegiatan', 0)">➕ Tambah Kegiatan</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p class="no-ro">Tidak ada Rincian Output untuk IKU ini. Kegiatan yang dilakukan di triwulan berjalan tetap bisa diisi di bawah.</p>
        <?php /* Tanpa RO: uraian kegiatan memakai kunci ro_master_id = -1 (ck_uraian_node), dibaca generator dokumen sebagai "RO" tanpa nama */ ?>
        <div class="uraian-row" style="background:#faf7f2;padding:.8rem 1rem;border:1px solid var(--line, #e5ded3);border-radius:8px">
            <div style="font-size:.78rem;font-weight:700;margin-bottom:.4rem">Uraian Kegiatan <span style="font-weight:400;color:var(--ink-faint)">(kegiatan, sub kegiatan, dan tahapan; foto bukti dipasang di tiap butir)</span></div>
            <div class="node-root" id="node-root--1"></div>
            <button type="button" class="btn-foto" onclick="tambahNode(-1, 'kegiatan', 0)">➕ Tambah Kegiatan</button>
        </div>
        <?php endif; ?>

    </div>

    <!-- BAGIAN 4: TINDAK LANJUT TW SEBELUMNYA (riwayat, hanya foto bisa ditambah) -->
    <?php if ($periode_sblm): ?>
    <div class="section section-sblm tab-panel" id="tab-panel-4">
        <div class="section-title">
            🔁 Bagian 4 — Tindak Lanjut TW <?= htmlspecialchars($periode_sblm['triwulan']) ?> <?= htmlspecialchars($periode_sblm['tahun']) ?>
            <span class="badge-readonly">🔒 Riwayat — teks tak bisa diedit</span>
        </div>

        <div class="sblm-ringkasan">
            <div class="sblm-item">
                <label>Kendala TW lalu</label>
                <p class="<?= empty($entry_sblm['kendala']) ? 'kosong' : '' ?>"><?= htmlspecialchars($entry_sblm['kendala'] ?? '') ?: '(kosong)' ?></p>
            </div>
            <div class="sblm-item">
                <label>Solusi TW lalu</label>
                <p class="<?= empty($entry_sblm['solusi']) ? 'kosong' : '' ?>"><?= htmlspecialchars($entry_sblm['solusi'] ?? '') ?: '(kosong)' ?></p>
            </div>
            <div class="sblm-item">
                <label>Rencana Tindak Lanjut</label>
                <p class="<?= empty($entry_sblm['rtl']) ? 'kosong' : '' ?>"><?= htmlspecialchars($entry_sblm['rtl'] ?? '') ?: '(kosong)' ?></p>
            </div>
            <div class="sblm-item">
                <label>PIC &amp; Batas Waktu</label>
                <p class="<?= empty($entry_sblm['pic']) ? 'kosong' : '' ?>"><?= htmlspecialchars($entry_sblm['pic'] ?? '') ?: '(kosong)' ?><?php if (!empty($entry_sblm['batas_waktu'])): ?> — <?= htmlspecialchars($entry_sblm['batas_waktu']) ?><?php endif; ?></p>
            </div>
        </div>

        <?php
        // Poin RTL = baris bernomor; baris tanpa nomor = subjudul (kegiatan). Aturan sama dengan dokumen (dsParsePoin).
        // Foto disimpan di ck_ro_bukti_foto dengan ro_master_id = -(urutan poin) — id negatif tidak bentrok dengan id RO.
        // ponytail: mengubah urutan RTL di TW lalu menggeser foto; pindah ke tabel poin kalau perlu.
        $items_sblm = dsParsePoin($entry_sblm['rtl'] ?? '');
        $poin_sblm  = array_values(array_filter($items_sblm, fn($it) => !$it['judul']));
        // Narasi tambahan (opsional) per poin: ck_entry_ro dengan ro_master_id negatif yang sama.
        $stmt = $db->prepare("SELECT ro_master_id, narasi FROM ck_entry_ro WHERE periode_id = ? AND iku_kode = ? AND ro_master_id BETWEEN -999999 AND -1");
        $stmt->execute([$periode_sblm['id'], $kode]);
        $narasi_poin = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        // Kunci narasi harus unik per IKU: ck_entry_ro unik di (periode, ro_master_id) TANPA iku_kode, jadi
        // "-nomor poin" saja bertabrakan antar IKU (IKU lain menimpa / baris milik IKU lain tak terbaca).
        // Kunci baru = -(urutan IKU*1000 + nomor poin); kunci lama (-nomor poin) hanya dibaca sebagai cadangan.
        // Kunci memakai urutan IKU pada tahun periode yang menyimpan datanya (bisa tahun sebelumnya untuk TW I)
        $urutan_sblm = (int)(ikuBaris($db, (int)$periode_sblm['tahun'], $kode)['row_order'] ?? $master['row_order']);
        $kunci_iku = $urutan_sblm * 1000;
        // Progres pelaksanaan TL (%): satu angka per IKU, disimpan di ck_entry_ro (periode TW lalu) dengan kunci -(900000+row_order)
        // — di luar rentang kunci narasi poin (-(row_order*1000+poin)), jadi tak perlu migrasi tabel.
        $kunci_progres = -(900000 + $urutan_sblm);
        $stmt = $db->prepare("SELECT progres FROM ck_entry_ro WHERE periode_id = ? AND ro_master_id = ?");
        $stmt->execute([$periode_sblm['id'], $kunci_progres]);
        $pg = $stmt->fetchColumn();
        $progres_tl = ($pg === false || $pg === null) ? '' : rtrim(rtrim(number_format((float)$pg * 100, 2, '.', ''), '0'), '.');
        ?>
        <div class="form-row">
            <div class="form-group">
                <label>Progres Pelaksanaan Tindak Lanjut (%)</label>
                <input type="number" id="progres_tl" min="0" max="100" step="1" placeholder="0–100"
                    data-nid="<?= $kunci_progres ?>" data-awal="<?= htmlspecialchars($progres_tl) ?>"
                    value="<?= htmlspecialchars($progres_tl) ?>" oninput="markDirty()">
                <div class="ikss-hint">Seberapa jauh Rencana Tindak Lanjut TW lalu sudah dilaksanakan. Tampil di dokumen tindak lanjut.</div>
            </div>
        </div>

        <?php if (count($poin_sblm) > 0): ?>
        <table class="ro-table ro-table-sblm">
            <thead>
                <tr>
                    <th>Poin Rencana Tindak Lanjut</th>
                    <th style="width:30%">Bukti Foto Tindak Lanjut</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items_sblm as $it): ?>
                <?php if ($it['judul']): ?>
                <tr><td colspan="2" style="background:#f3ece2;font-weight:700"><?= htmlspecialchars($it['teks']) ?></td></tr>
                <?php continue; endif; $pid_poin = -$it['idx']; ?>
                <?php $nid = $pid_poin - $kunci_iku; $teks_narasi = $narasi_poin[$nid] ?? $narasi_poin[$pid_poin] ?? ''; ?>
                <tr data-ro-id="<?= $pid_poin ?>">
                    <td><div class="ro-narasi-baca"><?= $it['no'] ?>. <?= htmlspecialchars($it['teks']) ?></div>
                        <textarea class="ro-narasi ro-narasi-tl" rows="3" placeholder="Narasi tindak lanjut (opsional)..."
                            data-nid="<?= $nid ?>" data-awal="<?= htmlspecialchars($teks_narasi) ?>"
                            oninput="markDirty()"><?= htmlspecialchars($teks_narasi) ?></textarea></td>
                    <td>
                        <div class="foto-galeri" id="foto-galeri-<?= $periode_sblm['id'] ?>-<?= $pid_poin ?>"></div>
                        <button type="button" class="btn-foto" onclick="pilihFoto(<?= $pid_poin ?>, <?= $periode_sblm['id'] ?>)">📷 Tambah Foto</button>
                        <input type="file" class="foto-input" data-ro-id="<?= $pid_poin ?>" data-periode-id="<?= $periode_sblm['id'] ?>"
                            accept="image/png,image/jpeg" multiple style="display:none"
                            onchange="unggahFoto(this)">
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p class="no-ro">Belum ada Rencana Tindak Lanjut di triwulan sebelumnya.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div><!-- /main -->

<!-- Save Bar -->
<div class="save-bar">
    <button class="btn-kembali" onclick="history.back()">← Kembali ke List</button>
    <div class="save-status" id="save-status">⬜ Belum ada perubahan</div>
    <button class="btn-simpan" id="btn-simpan" onclick="simpanSemua()" disabled>
        💾 Simpan Data
    </button>
</div>

<div class="toast" id="toast"></div>

<script src="../../assets/js/pratinjau.js"></script>
<script src="../../assets/js/konfirmasi.js?v=<?= filemtime(__DIR__ . '/../../assets/js/konfirmasi.js') ?>"></script>
<script>
const API        = '../../api/capaian_api.php';
const API_NOTULA = '../../api/notula_api.php';
const PERIODE_ID      = <?= $periode_id ?>;
const PERIODE_ID_SBLM = <?= $periode_sblm ? (int)$periode_sblm['id'] : 'null' ?>;
const LABEL_DOKSUM_AKTIF = <?= json_encode("Generate Dokumen Sumber TW $tw") ?>;
const LABEL_DOKSUM_SBLM  = <?= $periode_sblm ? json_encode('Generate Dokumen Sumber Tindak Lanjut TW ' . $periode_sblm['triwulan']) : 'null' ?>;
const IKU_KODE  = <?= json_encode($kode) ?>;
const JENIS_SAT = <?= json_encode($master['jenis_satuan']) ?>;

const KUNCI_PENUH = <?= json_encode($kunci_penuh) ?>;
let isDirty = false;

function markDirty() {
    if (KUNCI_PENUH) return;
    if (!isDirty) {
        isDirty = true;
        setStatus('saving', '✏️ Ada perubahan belum tersimpan...');
        document.getElementById('btn-simpan').disabled = false;
    }
}

function setStatus(type, msg) {
    const el = document.getElementById('save-status');
    el.textContent = msg;
    el.className = 'save-status ' + type;
}

function hitungCapaian(twIdx) {
    markDirty();
    const x = parseFloat(document.getElementById(`x_tw${twIdx}`)?.value) || 0;
    const y = parseFloat(document.getElementById(`y_tw${twIdx}`)?.value) || 0;
    const cap = document.getElementById(`cap_tw${twIdx}`);
    if (cap) {
        cap.textContent = y > 0 ? (x / y * 100).toFixed(2) + '%' : '—';
    }
}

async function simpanSemua() {
    if (KUNCI_PENUH) return;
    const btn = document.getElementById('btn-simpan');
    btn.disabled = true;
    setStatus('saving', '⏳ Menyimpan...');

    try {
        // Build payload IKU
        const payload = {
            periode_id: PERIODE_ID,
            iku_kode:   IKU_KODE,
            kendala:    document.getElementById('kendala')?.value     || null,
            solusi:     document.getElementById('solusi')?.value      || null,
            rtl:        document.getElementById('rtl')?.value         || null,
            pic:        document.getElementById('pic')?.value         || null,
            batas_waktu:document.getElementById('batas_waktu')?.value || null,
            link_bukti: document.getElementById('link_bukti')?.value  || null,
            link_tl:    document.getElementById('link_tl')?.value     || null,
            daftar_x:   document.getElementById('daftar_x')?.value    || null,
            daftar_y:   document.getElementById('daftar_y')?.value    || null,
        };

        if (JENIS_SAT === '%') {
            for (let i = 1; i <= 4; i++) {
                const xEl = document.getElementById(`x_tw${i}`);
                const yEl = document.getElementById(`y_tw${i}`);
                payload[`x_tw${i}`] = xEl?.value !== '' ? xEl?.value : null;
                payload[`y_tw${i}`] = yEl?.value !== '' ? yEl?.value : null;
            }
        } else {
            for (let i = 1; i <= 4; i++) {
                const el = document.getElementById(`realisasi_tw${i}`);
                payload[`realisasi_tw${i}`] = el?.value !== '' ? el?.value : null;
            }
        }

        const r1 = await fetch(`${API}?action=save_iku`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        }).then(r => r.json());

        if (!r1.success) throw new Error(r1.message);

        // Simpan RO rows
        // ':not(.ro-table-sblm)' wajib — Bagian 4 (Tindak Lanjut) pakai ro_master_id yang
        // SAMA dengan Bagian 3 tapi read-only; tanpa ini datanya bisa tertimpa kosong.
        const roRows = document.querySelectorAll('.ro-table:not(.ro-table-sblm) tbody tr[data-ro-id]');
        for (const row of roRows) {
            const roId   = parseInt(row.dataset.roId);
            const vol    = row.querySelector('.ro-vol')?.value;
            const progPct = row.querySelector('.ro-progres')?.value;
            const narasi = row.querySelector('.ro-narasi')?.value;

            const roPay = {
                periode_id:   PERIODE_ID,
                ro_master_id: roId,
                iku_kode:     IKU_KODE,
                vol_ro:       vol !== '' ? vol : null,
                progres:      progPct !== '' ? (parseFloat(progPct) / 100).toFixed(6) : null,
                narasi:       narasi || null,
            };

            const r2 = await fetch(`${API}?action=save_ro`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(roPay)
            }).then(r => r.json());

            if (!r2.success) throw new Error('Gagal simpan RO: ' + r2.message);
        }

        // Narasi uraian kegiatan (kegiatan / sub kegiatan / tahapan) — hanya yang berubah
        for (const ta of document.querySelectorAll('.node-narasi')) {
            if (ta.value === ta.dataset.awal) continue;
            const r4 = await fetch(`${API}?action=node_save`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({id: parseInt(ta.closest('.node-item').dataset.nodeId), narasi: ta.value || null})
            }).then(r => r.json());
            if (!r4.success) throw new Error('Gagal simpan uraian kegiatan: ' + r4.message);
            ta.dataset.awal = ta.value;
        }

        // Progres pelaksanaan tindak lanjut (Bagian 4) — hanya bila berubah
        const pg = document.getElementById('progres_tl');
        if (pg && pg.value !== pg.dataset.awal) {
            const v = Math.min(100, Math.max(0, parseFloat(pg.value)));
            const r5 = await fetch(`${API}?action=save_ro`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    periode_id:   PERIODE_ID_SBLM,
                    ro_master_id: parseInt(pg.dataset.nid),
                    iku_kode:     IKU_KODE,
                    progres:      isNaN(v) ? null : (v / 100).toFixed(6),
                })
            }).then(r => r.json());
            if (!r5.success) throw new Error('Gagal simpan progres tindak lanjut: ' + r5.message);
            pg.dataset.awal = pg.value;
        }

        // Narasi tindak lanjut per poin (Bagian 4) — hanya yang berubah
        for (const ta of document.querySelectorAll('.ro-narasi-tl')) {
            if (ta.value === ta.dataset.awal) continue;
            const r3 = await fetch(`${API}?action=save_ro`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    periode_id:   PERIODE_ID_SBLM,
                    ro_master_id: parseInt(ta.dataset.nid),
                    iku_kode:     IKU_KODE,
                    narasi:       ta.value || null,
                })
            }).then(r => r.json());
            if (!r3.success) throw new Error('Gagal simpan narasi tindak lanjut: ' + r3.message);
            ta.dataset.awal = ta.value;
        }

        isDirty = false;
        btn.disabled = false;
        setStatus('saved', '✅ Tersimpan — ' + new Date().toLocaleTimeString('id-ID'));
        showToast('Data berhasil disimpan!', true);

    } catch (err) {
        btn.disabled = false;
        setStatus('error', '❌ Gagal menyimpan: ' + err.message);
        showToast('Gagal: ' + err.message, false);
    }
}

function showToast(msg, ok, ms = 3000) {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.className = 'toast show ' + (ok ? 'ok' : 'err');
    clearTimeout(showToast.timer);
    showToast.timer = setTimeout(() => t.classList.remove('show'), ms);
}

// Warn sebelum meninggalkan halaman jika ada perubahan belum disimpan
window.addEventListener('beforeunload', e => {
    if (isDirty) {
        e.preventDefault();
        e.returnValue = '';
    }
});

// ── Ambil tautan dari IKSS ─────────────────────────────
let IKSS_CACHE = null;

async function muatIKSS() {
    if (IKSS_CACHE) return IKSS_CACHE;
    const r = await fetch(
        `${API}?action=ikss_links&periode_id=${PERIODE_ID}&iku_kode=${encodeURIComponent(IKU_KODE)}`
    ).then(r => r.json());
    if (!r.success) throw new Error(r.message || 'Gagal mengambil data IKSS');
    IKSS_CACHE = r;
    return r;
}

/** Tandai di bawah field, dari mana isinya berasal. */
function tandai(idHint, teks, kosong) {
    const el = document.getElementById(idHint);
    if (!el) return;
    el.textContent = teks;
    el.classList.toggle('kosong', !!kosong);
}

function bukaTautan(id) {
    const u = document.getElementById(id).value.trim();
    if (!/^https?:\/\//i.test(u)) { showToast('Tautan kosong atau tidak valid', false); return false; }
    window.open(u, '_blank', 'noopener');
    return false;
}

async function ambilDariIKSS() {
    const btn  = document.getElementById('btn-ikss');
    const info = document.getElementById('ikss-info');
    btn.disabled = true;
    info.textContent = 'Mengambil data IKSS...';

    try {
        const r = await muatIKSS();

        if (!r.tersedia) {
            info.textContent = r.pesan || 'Data IKSS tidak tersedia untuk IKU ini.';
            return;
        }

        const fBukti = document.getElementById('link_bukti');
        const fTl    = document.getElementById('link_tl');

        // Jangan timpa isian yang sudah ada tanpa persetujuan
        const akanTertimpa = [];
        if (r.link_bukti && fBukti.value.trim() && fBukti.value.trim() !== r.link_bukti) {
            akanTertimpa.push('Link Bukti Dukung Kinerja');
        }
        if (r.link_tl && fTl.value.trim() && fTl.value.trim() !== r.link_tl) {
            akanTertimpa.push('Link Bukti Dukung TL Sebelumnya');
        }
        if (akanTertimpa.length &&
            !confirm('Isian berikut sudah terisi dan akan diganti:\n\n- ' +
                     akanTertimpa.join('\n- ') + '\n\nLanjutkan?')) {
            info.textContent = 'Dibatalkan, tidak ada yang diubah.';
            return;
        }

        let terisi = 0;

        if (r.link_bukti) {
            fBukti.value = r.link_bukti;
            tandai('hint-bukti', `✓ dari IKSS ${r.triwulan}`, false);
            terisi++;
        } else {
            tandai('hint-bukti', `Belum ada dokumen sumber di IKSS ${r.triwulan}`, true);
        }

        if (r.link_tl) {
            fTl.value = r.link_tl;
            tandai('hint-tl', `✓ dari tindak lanjut IKSS ${r.triwulan_sblm}`, false);
            terisi++;
        } else {
            tandai('hint-tl', `Belum ada tindak lanjut di IKSS ${r.triwulan_sblm}`, true);
        }

        info.textContent = 'Sumber: ' + (r.ikss_indikator || 'IKSS #' + r.ikss_id);

        if (terisi) {
            markDirty();
            showToast(`${terisi} tautan terisi dari IKSS — jangan lupa Simpan Data`);
        } else {
            showToast('Belum ada tautan di IKSS untuk triwulan ini', false);
        }
    } catch (e) {
        info.textContent = e.message;
        showToast(e.message, false);
    } finally {
        btn.disabled = false;
    }
}

// ── Navigasi Tab (Bagian 1-4) ──────────────────────────
// Tab 4 aktif → tombol "Generate Dokumen Sumber" di atas ikut berganti target
// jadi Tindak Lanjut TW sebelumnya (menggantikan, bukan menambah tombol baru di bawah).
let TAB_AKTIF = 1;

function gantiTabEntry(n) {
    TAB_AKTIF = n;
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    document.getElementById('tab-panel-' + n)?.classList.add('active');
    document.querySelectorAll('.tab-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.tab == n));
    window.scrollTo({ top: 0, behavior: 'smooth' });

    const label = document.getElementById('doksum-label');
    if (n === 4 && LABEL_DOKSUM_SBLM) {
        label.textContent = LABEL_DOKSUM_SBLM;
    } else {
        label.textContent = LABEL_DOKSUM_AKTIF;
    }
}

function generateDokumenSumberAktif() {
    if (TAB_AKTIF === 4 && PERIODE_ID_SBLM) {
        generateDokumenSumber(PERIODE_ID_SBLM, 'btn-doksum', 'doksum-status');
    } else {
        generateDokumenSumber(PERIODE_ID, 'btn-doksum', 'doksum-status');
    }
}

// ── Generate Dokumen Sumber (narasi RO + foto bukti) ──
// periodeId bisa periode aktif (Bagian 1-3) atau periode sebelumnya (Bagian 4 — Tindak Lanjut).
async function generateDokumenSumber(periodeId, btnId, statusId, jenis = '') {
    const format = typeof pilihFormat === 'function' ? await pilihFormat() : 'word';   // JS lama di cache → langsung Word
    if (!format) return;
    const btn = document.getElementById(btnId);
    const st  = document.getElementById(statusId);
    if (periodeId === PERIODE_ID && isDirty &&
        !confirm('Ada perubahan belum disimpan. Data yang belum disimpan tidak akan ikut ' +
                 'ke dokumen. Lanjutkan generate dengan data yang sudah tersimpan?')) {
        return;
    }

    const query = `action=generate_dokumen_sumber&periode_id=${periodeId}&iku_kode=${encodeURIComponent(IKU_KODE)}`
        + `${periodeId === PERIODE_ID_SBLM ? '&mode=tl' : ''}${jenis ? '&jenis=' + jenis : ''}${format === 'pdf' ? '&format=pdf' : ''}`;

    btn.disabled = true;
    st.textContent = '⏳ Menyusun dokumen...';

    try {
        const res = await fetch(`${API_NOTULA}?${query}`);
        const ct = res.headers.get('Content-Type') || '';

        await pastikanBerkas(res);

        const blob = await res.blob();
        const disp = res.headers.get('Content-Disposition') || '';
        const nama = (disp.match(/filename="(.+?)"/) || [])[1] || `Bukti_${jenis ? 'Solusi_Kendala' : 'Dokumen_Sumber'}_${IKU_KODE}.${format === 'pdf' ? 'pdf' : 'docx'}`;

        await berkasSelesai(blob, nama);   // pratinjau dulu, unduh dari jendela pratinjau

        let extra = '';
        try {
            const info = JSON.parse(res.headers.get('X-Dokumen-Sumber-Info') || '{}');
            extra = jenis ? ` (${info.foto_terpasang || 0} foto)` : ` (${info.ro_terisi || 0} RO, ${info.foto_terpasang || 0} foto)`;
        } catch (e) { /* header opsional */ }

        st.textContent = '✅ Selesai' + extra;
        showToast((jenis ? 'Bukti solusi kendala' : 'Dokumen sumber') + ' berhasil dibuat' + extra, true);
    } catch (e) {
        st.textContent = '❌ Gagal';
        showToast('Gagal generate: ' + e.message, false);
    } finally {
        btn.disabled = false;
        setTimeout(() => st.textContent = '', 6000);
    }
}

// Klik nama foto/PDF → tampil di jendela pratinjau pada halaman ini (tutup dengan Esc / klik luar), bukan tab baru
document.addEventListener('click', e => {
    const a = e.target.closest('.foto-baris a');
    if (!a || typeof lihatBerkas !== 'function') return;
    e.preventDefault();
    lihatBerkas(a.getAttribute('href'), a.textContent.trim());
});

// ── Bukti Foto RO ──────────────────────────────────────
// Galeri diberi id gabungan periode+RO supaya Bagian 3 (periode aktif) dan
// Bagian 4 (periode sebelumnya) tidak saling menimpa walau RO-nya sama.
function renderGaleriFoto(periodeId, roId, daftar) {
    const el = document.getElementById(`foto-galeri-${periodeId}-${roId}`);
    if (!el) return;
    el.innerHTML = (daftar || []).map(f => `
        <div class="foto-baris" data-foto-id="${f.id}" data-pdf="${/\.pdf$/i.test(f.file_path) ? 1 : 0}">
            <a href="../../${f.file_path}" title="${esc(f.original_name || '')}">${esc(f.original_name || f.file_path.split('/').pop())}</a>
            <button class="hapus" title="Hapus" onclick="hapusFoto(${f.id}, ${roId}, ${periodeId})">✕</button>
        </div>`).join('');
}

async function muatFotoUntukPeriode(periodeId, rowSelector) {
    if (!periodeId) return;
    try {
        const r = await fetch(`${API}?action=foto_list&periode_id=${periodeId}&iku_kode=${encodeURIComponent(IKU_KODE)}`).then(r => r.json());
        if (!r.success) return;
        document.querySelectorAll(rowSelector).forEach(row => {
            const roId = parseInt(row.dataset.roId);
            renderGaleriFoto(periodeId, roId, r.data[roId] || []);
        });
    } catch (e) { /* galeri kosong, biarkan */ }
}

// ── Uraian Kegiatan per RO (opsional) ──────────────────
// Kegiatan → Sub Kegiatan → Tahapan. Tahapan boleh langsung di bawah Kegiatan.
// Node langsung dibuat di server saat ditambah (supaya foto punya id); narasi disimpan lewat "Simpan Data".
// Foto node: ro_master_id = -(10000000 + id node).
const NODES_AWAL = <?= json_encode($nodes_awal) ?>;
const esc = t => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const fotoKey = id => -(10000000 + id);
const NAMA_NODE = {kegiatan: 'Kegiatan', sub: 'Sub Kegiatan', tahap: 'Tahapan'};

function htmlNode(n) {
    const key = fotoKey(n.id);
    const tombol = n.tipe === 'tahap' ? '' : `<div style="margin-top:.4rem">
        ${n.tipe === 'kegiatan' ? `<button type="button" class="btn-foto" onclick="tambahNode(${n.ro}, 'sub', ${n.id})">➕ Sub Kegiatan</button>` : ''}
        <button type="button" class="btn-foto" onclick="tambahNode(${n.ro}, 'tahap', ${n.id})">➕ Tahapan</button></div>`;
    return `<div class="node-item" data-node-id="${n.id}" data-ro="${n.ro}" data-tipe="${n.tipe}" data-ro-id="${key}"
            style="margin:.5rem 0 .5rem ${n.tipe === 'kegiatan' ? 0 : 1.4}rem;padding:.6rem .7rem;background:#fff;border:1px solid var(--line, #e5ded3);border-radius:8px">
        <div class="node-head" style="font-size:.76rem;font-weight:700;margin-bottom:.35rem">
            <span class="node-no"></span> ${NAMA_NODE[n.tipe]}
            <button type="button" class="hapus" title="Hapus beserta isinya" style="float:right" onclick="hapusNode(${n.id})">✕</button>
        </div>
        <div style="display:grid;grid-template-columns:1fr 240px;gap:.7rem;align-items:start">
            <textarea class="node-narasi" rows="2" placeholder="Uraikan ${NAMA_NODE[n.tipe].toLowerCase()}..."
                data-awal="${esc(n.narasi)}" oninput="markDirty()">${esc(n.narasi)}</textarea>
            <div>
                <div class="foto-galeri" id="foto-galeri-${PERIODE_ID}-${key}"></div>
                <button type="button" class="btn-foto" onclick="pilihFoto(${key}, ${PERIODE_ID})">📷 Tambah Foto</button>
                <input type="file" class="foto-input" data-ro-id="${key}" data-periode-id="${PERIODE_ID}"
                    accept="image/png,image/jpeg" multiple style="display:none" onchange="unggahFoto(this)">
            </div>
        </div>
        ${n.tipe === 'tahap' ? '' : '<div class="node-children"></div>'}
        ${tombol}
    </div>`;
}

const anakDari = el => el.querySelector(':scope > .node-children');
const setNo = (el, no) => el.querySelector(':scope > .node-head .node-no').textContent = no;

// Kegiatan "1." · Sub "1.1" · Tahapan di bawah kegiatan "1.a" · Tahapan di bawah sub "1.1.a"
function nomori(el, awalan) {
    let s = 0, t = 0;
    [...(anakDari(el)?.children || [])].forEach(c => {
        if (c.dataset.tipe === 'sub') { const no = `${awalan}.${++s}`; setNo(c, no); nomori(c, no); }
        else setNo(c, `${awalan}.${String.fromCharCode(97 + t++)}`);
    });
}
function renumber(roId) {
    [...document.getElementById(`node-root-${roId}`).children].forEach((k, i) => {
        setNo(k, `${i + 1}.`); nomori(k, `${i + 1}`);
    });
}

function pasangNode(n, wadah) {
    wadah.insertAdjacentHTML('beforeend', htmlNode(n));
    const el = wadah.lastElementChild;
    NODES_AWAL.filter(c => c.parent == n.id).forEach(c => pasangNode(c, anakDari(el)));
}

async function tambahNode(roId, tipe, parentId) {
    try {
        const r = await fetch(`${API}?action=node_save`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({periode_id: PERIODE_ID, iku_kode: IKU_KODE, ro_master_id: roId, tipe, parent_id: parentId})
        }).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        const wadah = parentId
            ? anakDari(document.querySelector(`.node-item[data-node-id="${parentId}"]`))
            : document.getElementById(`node-root-${roId}`);
        wadah.insertAdjacentHTML('beforeend', htmlNode({id: r.id, ro: roId, parent: parentId, tipe, narasi: ''}));
        renumber(roId);
    } catch (e) { showToast('Gagal menambah: ' + e.message, false); }
}

async function hapusNode(id) {
    const el = document.querySelector(`.node-item[data-node-id="${id}"]`);
    const ada = el.querySelectorAll('.node-item').length;
    if (!await konfirmasiHapus(ada ? `Hapus beserta ${ada} butir di bawahnya?` : 'Hapus butir ini?', 'Isi dan semua foto di dalamnya ikut terhapus dan tidak dapat dikembalikan.')) return;
    try {
        const r = await fetch(`${API}?action=node_hapus`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id})
        }).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        const roId = el.dataset.ro;
        el.remove();
        renumber(roId);
    } catch (e) { showToast('Gagal hapus: ' + e.message, false); }
}

NODES_AWAL.filter(n => !n.parent).forEach(n => {
    const root = document.getElementById(`node-root-${n.ro}`);
    if (root) pasangNode(n, root);
});
document.querySelectorAll('.node-root').forEach(r => renumber(r.id.replace('node-root-', '')));

// ── Bukti dokumentasi solusi (foto per poin solusi) ─────
// Poin = baris textarea solusi (nomor manual dibuang). Foto: ro_master_id = -(20000000 + nomor poin).
// ponytail: foto terikat nomor poin; mengubah urutan baris menggeser fotonya.
const poinSolusi = () => {
    // Sama dengan dsParsePoin() di PHP: ada baris bernomor → bernomor = poin, TANPA nomor = subjudul (kegiatan)
    // yang menempel di poin berikutnya; nomor tampilan mulai 1 lagi di bawah tiap subjudul, 'idx' = kunci foto.
    // Tanpa nomor sama sekali → tiap baris satu poin.
    const re = /^(?:\(?\d{1,2}\)?[.)\-:]|[-•*])\s*/;   // nomor atau strip '-' = poin
    const baris = document.getElementById('solusi').value.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
    const ada = baris.some(b => re.test(b));
    const out = []; let no = 0, idx = 0, judul = '';
    baris.forEach(b => {
        if (!ada && !b.endsWith(':')) out.push({teks: b, no: ++no, idx: ++idx, judul: ''});
        else if (re.test(b)) { out.push({teks: b.replace(re, ''), no: ++no, idx: ++idx, judul}); judul = ''; }
        else { no = 0; judul = judul ? judul + ' / ' + b : b; }
    });
    return out;
};
let siapFotoSolusi = false;

function renderSolusiBukti() {
    const wadah = document.getElementById('solusi-bukti');
    const pts = poinSolusi();
    document.getElementById('solusi-bukti-kosong').style.display = pts.length ? 'none' : '';
    pts.forEach(pt => {
        const n = pt.idx, key = -(20000000 + n);
        let el = wadah.querySelector(`.solusi-item[data-n="${n}"]`);
        if (!el) {
            wadah.insertAdjacentHTML('beforeend', `<div class="solusi-item" data-n="${n}" data-ro-id="${key}"
                    style="display:grid;grid-template-columns:1fr 260px;gap:.7rem;margin-bottom:.5rem;padding:.5rem .6rem;background:#fff;border:1px solid var(--line, #e5ded3);border-radius:8px;align-items:start">
                <div><div class="solusi-judul" style="font-weight:700;font-size:.8rem;margin-bottom:.2rem"></div>
                <div class="solusi-teks" style="font-size:.84rem"></div></div>
                <div>
                    <div class="foto-galeri" id="foto-galeri-${PERIODE_ID}-${key}"></div>
                    <button type="button" class="btn-foto" onclick="pilihFoto(${key}, ${PERIODE_ID})">📷 Tambah Foto</button>
                    <input type="file" class="foto-input" data-ro-id="${key}" data-periode-id="${PERIODE_ID}"
                        accept="image/png,image/jpeg" multiple style="display:none" onchange="unggahFoto(this)">
                </div></div>`);
            el = wadah.lastElementChild;
            if (siapFotoSolusi) muatFotoUntukPeriode(PERIODE_ID, `.solusi-item[data-n="${n}"]`);
        }
        el.querySelector('.solusi-teks').textContent = `${pt.no}. ${pt.teks}`;
        const j = el.querySelector('.solusi-judul');
        j.textContent = pt.judul; j.style.display = pt.judul ? '' : 'none';
    });
    wadah.querySelectorAll('.solusi-item').forEach(el => { if (+el.dataset.n > pts.length) el.remove(); });
}
renderSolusiBukti();

function muatSemuaFoto() {
    muatFotoUntukPeriode(PERIODE_ID, '.ro-table:not(.ro-table-sblm) tbody tr[data-ro-id], .node-item, .solusi-item');
    if (PERIODE_ID_SBLM) {
        muatFotoUntukPeriode(PERIODE_ID_SBLM, '.ro-table-sblm tbody tr[data-ro-id]');
    }
}

function pilihFoto(roId, periodeId, pdf = false) {
    document.querySelector(`.foto-input[data-ro-id="${roId}"][data-periode-id="${periodeId}"]${pdf ? '[data-pdf]' : ':not([data-pdf])'}`).click();
}

async function unggahFoto(inputEl) {
    const files = inputEl.files;
    if (!files || !files.length) return;
    const roId = inputEl.dataset.roId;
    const periodeId = inputEl.dataset.periodeId;
    const galeri = document.getElementById(`foto-galeri-${periodeId}-${roId}`);

    // Maksimal 20 foto / 20 PDF per butir (server juga memeriksa)
    const adaPdf = inputEl.hasAttribute('data-pdf');
    let tersisa = 20 - [...galeri.querySelectorAll('.foto-baris')].filter(t => (t.dataset.pdf === '1') === adaPdf).length;
    if (files.length > tersisa) showToast(`Maksimal 20 ${adaPdf ? 'PDF' : 'foto'} per butir — hanya ${Math.max(tersisa, 0)} lagi yang diunggah`, false);

    const total = Math.min(files.length, Math.max(tersisa, 0));
    let berhasil = 0;
    const gagal = [];
    for (const file of files) {
        if (tersisa-- <= 0) break;
        const pdf = inputEl.hasAttribute('data-pdf');
        if (!(pdf ? (['application/pdf', 'application/x-pdf'].includes(file.type) || (!file.type && /\.pdf$/i.test(file.name))) : ['image/png', 'image/jpeg'].includes(file.type))) {
            showToast(`${file.name}: ${pdf ? 'hanya PDF' : 'hanya PNG/JPG'} yang diterima`, false);
            continue;
        }
        const placeholder = document.createElement('div');
        placeholder.className = 'foto-baris uploading';
        placeholder.dataset.pdf = pdf ? 1 : 0;
        placeholder.innerHTML = `<a>${esc(file.name)} — mengunggah…</a>`;
        galeri.appendChild(placeholder);

        const fd = new FormData();
        fd.append('ro_master_id', roId);
        fd.append('periode_id', periodeId);
        if (roId < 0) fd.append('iku_kode', IKU_KODE);   // poin tindak lanjut / uraian tambahan
        fd.append('file', file);

        try {
            // Batas 90 dtk per file: request yang menggantung tidak boleh membuat thumbnail "mengunggah" selamanya
            const ctl = new AbortController();
            const batas = setTimeout(() => ctl.abort(), 90000);
            const res = await fetch(`${API}?action=foto_upload`, { method: 'POST', body: fd, signal: ctl.signal }).finally(() => clearTimeout(batas));
            const teks = await res.text();
            let r;
            try { r = JSON.parse(teks); } catch (_) { throw new Error(`server membalas HTTP ${res.status} (bukan JSON)`); }
            if (!r.success) throw new Error(r.message || 'Gagal upload');
            placeholder.dataset.fotoId = r.id;
            placeholder.classList.remove('uploading');
            const a = placeholder.querySelector('a');
            a.href = `../../${r.file_path}`; a.textContent = file.name;
            placeholder.insertAdjacentHTML('beforeend', `<button class="hapus" title="Hapus" onclick="hapusFoto(${r.id}, ${roId}, ${periodeId})">✕</button>`);
            berhasil++;
        } catch (e) {
            placeholder.remove();
            gagal.push(`${file.name} (${e.name === 'AbortError' ? 'waktu habis' : e.message})`);
        }
    }
    // Ringkasan di akhir, supaya kegagalan di tengah tidak tertimpa pesan berikutnya
    if (gagal.length) showToast(`Berhasil ${berhasil} dari ${total}. Gagal: ${gagal.join('; ')}`, false, 12000);
    else if (total > 1) showToast(`${berhasil} file berhasil diunggah`, true);
    inputEl.value = '';
}

async function hapusFoto(fotoId, roId, periodeId) {
    if (!await konfirmasiHapus('Hapus foto/dokumen ini?', 'File yang dihapus tidak dapat dikembalikan.')) return;
    try {
        const r = await fetch(`${API}?action=foto_delete`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: fotoId })
        }).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        document.querySelector(`#foto-galeri-${periodeId}-${roId} [data-foto-id="${fotoId}"]`)?.remove();
    } catch (e) {
        showToast('Gagal menghapus foto: ' + e.message, false);
    }
}

async function kunciEntri(kunci) {
    try {
        const r = await fetch(`${API}?action=kunci_set`, {method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({periode_id: PERIODE_ID, iku_kode: IKU_KODE, kunci})}).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        isDirty = false; location.reload();
    } catch (e) { showToast('Gagal: ' + e.message, false); }
}

// Init capaian display
document.addEventListener('DOMContentLoaded', () => {
    if (KUNCI_PENUH) {
        document.querySelectorAll('.tab-panel input, .tab-panel textarea, .tab-panel select').forEach(el => { el.readOnly = true; if (el.tagName === 'SELECT' || el.type === 'file') el.disabled = true; });
        setStatus('', '🔒 Dikunci admin — hanya bisa dilihat');
        document.getElementById('btn-simpan').disabled = true;
        // isian yang dibuat belakangan oleh JS (uraian kegiatan, dsb.) ikut dikunci
        new MutationObserver(() => document.querySelectorAll('.tab-panel input:not([readonly]), .tab-panel textarea:not([readonly])').forEach(el => { if (el.type !== 'file') el.readOnly = true; }))
            .observe(document.body, {childList: true, subtree: true});
    }
    <?php if ($dari_pk): ?>markDirty(); showToast('Terisi otomatis dari Target PK — periksa lalu klik Simpan Data', true, 6000);<?php endif; ?>
    for (let i = 1; i <= 4; i++) hitungCapaian(i);
    muatSemuaFoto();
    siapFotoSolusi = true;

    // Kedua field kosong → isi otomatis, tanpa perlu klik.
    // Kalau salah satu sudah terisi, biarkan; user bisa klik tombolnya sendiri.
    const kosong = !document.getElementById('link_bukti').value.trim()
                && !document.getElementById('link_tl').value.trim();
    if (kosong) {
        muatIKSS().then(r => {
            if (!r.tersedia) return;
            let n = 0;
            if (r.link_bukti) {
                document.getElementById('link_bukti').value = r.link_bukti;
                tandai('hint-bukti', `✓ otomatis dari IKSS ${r.triwulan}`, false);
                n++;
            }
            if (r.link_tl) {
                document.getElementById('link_tl').value = r.link_tl;
                tandai('hint-tl', `✓ otomatis dari tindak lanjut IKSS ${r.triwulan_sblm}`, false);
                n++;
            }
            if (n) {
                document.getElementById('ikss-info').textContent =
                    'Terisi otomatis dari: ' + (r.ikss_indikator || 'IKSS #' + r.ikss_id);
                markDirty();
            }
        }).catch(() => { /* diamkan — tombol manual tetap ada */ });
    }
});
// ── Langkah bertahap: panduan, tombol lanjut, status isian ──
const PANDUAN = {
    1: 'Isi <b>angka hasil kerja</b> triwulan ini. Kolom bertanda "aktif" adalah triwulan yang sedang dilaporkan. Capaian dihitung otomatis, tidak perlu dihitung sendiri.',
    2: 'Ceritakan <b>apa yang menghambat</b>, <b>apa yang sudah dilakukan</b>, dan <b>apa rencana berikutnya</b>. Tulis satu poin per baris. Tombol "Ambil dari IKSS" mengisi tautan bukti otomatis.',
    3: 'Untuk setiap rincian output (RO), isi <b>volume, progres, dan ceritanya</b>, lalu unggah foto bukti. Uraian kegiatan di bawah tiap RO bersifat opsional.',
    4: 'Bagian ini <b>riwayat triwulan lalu</b> (hanya dibaca). Isi seberapa jauh rencana tindak lanjut sudah dikerjakan, dan tambahkan foto buktinya.'
};
const TW_IDX = <?= (int)$tw_idx ?>;

function adaIsi(id) { return (document.getElementById(id)?.value ?? '').trim() !== ''; }
function statusLangkah() {
    const tingkat = a => a.every(Boolean) ? 'ok' : (a.some(Boolean) ? 'part' : '');
    const s = {};
    s[1] = JENIS_SAT === '%' ? tingkat([adaIsi('x_tw'+TW_IDX), adaIsi('y_tw'+TW_IDX)]) : tingkat([adaIsi('realisasi_tw'+TW_IDX)]);
    s[2] = tingkat(['kendala','solusi','rtl'].map(adaIsi));
    const rows = [...document.querySelectorAll('.ro-table:not(.ro-table-sblm) tbody tr[data-ro-id]')];
    s[3] = rows.length ? tingkat(rows.map(r => (r.querySelector('.ro-narasi')?.value || '').trim() !== '')) : 'ok';
    s[4] = document.getElementById('progres_tl') ? tingkat([adaIsi('progres_tl')]) : null;
    return s;
}
function perbaruiLangkah() {
    const s = statusLangkah();
    let total = 0, ok = 0;
    for (const n of [1,2,3,4]) {
        const el = document.getElementById('st-' + n);
        if (!el || s[n] === null) continue;
        total++; if (s[n] === 'ok') ok++;
        el.textContent = s[n] === 'ok' ? '✓' : (s[n] === 'part' ? '◐' : '○');
        el.className = 'step-st ' + s[n];
    }
    document.getElementById('step-bar').style.width = (total ? ok / total * 100 : 0) + '%';
    document.getElementById('step-txt').textContent = `${ok} dari ${total} langkah terisi`;
}
function pasangLangkah() {
    const panels = [...document.querySelectorAll('.tab-panel')];
    panels.forEach((p, i) => {
        const n = i + 1;
        p.querySelector('.section-title')?.insertAdjacentHTML('afterend', `<div class="panduan">💡 ${PANDUAN[n] || ''}</div>`);
        p.insertAdjacentHTML('beforeend', `<div class="step-nav">
            ${n > 1 ? `<button type="button" class="btn-sebelum" onclick="gantiTabEntry(${n-1})">← Sebelumnya</button>` : '<span></span>'}
            ${n < panels.length ? `<button type="button" class="btn-lanjut" onclick="gantiTabEntry(${n+1})">Lanjut: langkah ${n+1} →</button>` : '<span style="font-size:.8rem;color:var(--ink-faint)">Selesai? Klik <b>Simpan Data</b> di bawah.</span>'}
        </div>`);
    });
    ['input','change'].forEach(ev => document.addEventListener(ev, perbaruiLangkah));
    perbaruiLangkah();
}
document.addEventListener('DOMContentLoaded', pasangLangkah);

async function simpanPK() {
    const body = {kode: IKU_KODE, tahun: <?= (int)$periode['tahun'] ?>};
    document.querySelectorAll('#pk-box [id^="pk_"]').forEach(el => body[el.id.slice(3)] = el.value);
    try {
        const r = await fetch(`${API}?action=save_master`, {
            method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)
        }).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        showToast('Perjanjian Kinerja tersimpan' + (isDirty ? ' — simpan data lain lalu muat ulang halaman' : ''), true);
        if (!isDirty) setTimeout(() => location.reload(), 900);
    } catch (e) {
        showToast('Gagal: ' + e.message, false);
    }
}
</script>
</body>
</html>
