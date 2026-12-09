<?php
/**
 * SOKAB — Target Perjanjian Kinerja per triwulan (Perencanaan)
 * Diisi sekali per tahun; otomatis jadi isian awal di Entry Capaian Kinerja (realisasi = target).
 * Juga tempat mengatur daftar IKU per tahun dan membuat Notula Perjanjian Kinerja.
 */
session_start();
require_once __DIR__ . '/../../includes/check_session.php';
requireLogin();
$tahun = (int)($_GET['tahun'] ?? date('Y'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Target PK Triwulanan — SOKAB</title>
<style>
:root{--ink:#1f2937;--soft:#64748b;--faint:#94a3b8;--line:#e7eaf0;--bg:#f4f6f9;--paper:#fff;--brand:#e67e22;--brand-d:#c8641a;--tint:#fff3e8;--ok:#1f9d5c;--ok-t:#e9f9ef;--warn:#b7791f;--warn-t:#fff7e6;--err:#e0483f;--info:#2563eb;--info-t:#eef4ff}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter','Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--ink);padding:1.2rem 1.5rem 3rem;-webkit-font-smoothing:antialiased}
button{font-family:inherit;cursor:pointer}
/* Toolbar */
.top{display:flex;align-items:center;gap:.8rem;flex-wrap:wrap;margin-bottom:1rem}
.stepper{display:flex;align-items:center;background:var(--paper);border:1px solid var(--line);border-radius:99px;padding:.2rem}
.stepper button{width:2rem;height:2rem;border:none;background:none;border-radius:50%;font-size:1.1rem;color:var(--soft)}
.stepper button:hover{background:var(--tint);color:var(--brand-d)}
.stepper input{width:4.6rem;border:none;text-align:center;font-weight:800;font-size:1.05rem;background:none;color:var(--ink);-moz-appearance:textfield}
.stepper input::-webkit-outer-spin-button,.stepper input::-webkit-inner-spin-button{-webkit-appearance:none}
.stepper input:focus{outline:none}
.spacer{flex:1}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;border:0;border-radius:.5rem;padding:.5rem .875rem;font-size:.875rem;line-height:1.25rem;font-weight:600;
  box-shadow:0 1px 2px 0 rgba(0,0,0,.05);transition:background-color .15s,box-shadow .15s,transform .05s;white-space:nowrap}
.btn svg{width:1.1rem;height:1.1rem;flex:none}
.btn:focus-visible{outline:2px solid #f97316;outline-offset:2px}
.btn:active:not(:disabled){transform:translateY(1px)}
.btn.p{background:#f97316;color:#fff} .btn.p:hover{background:#ea580c}
.btn.s{background:#fff;color:#111827;box-shadow:0 1px 2px 0 rgba(0,0,0,.05),inset 0 0 0 1px #d1d5db} .btn.s:hover{background:#f9fafb}
.btn.g{background:#fef2f2;color:#b91c1c;box-shadow:inset 0 0 0 1px #fecaca} .btn.g:hover{background:#fee2e2}
.btn:disabled{opacity:.5;cursor:not-allowed}
/* Kartu ringkasan */
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.8rem;margin-bottom:1rem}
.stat{background:var(--paper);border:1px solid var(--line);border-radius:12px;padding:.8rem 1rem}
.stat .n{font-size:1.5rem;font-weight:800;letter-spacing:-.02em} .stat .l{font-size:.74rem;color:var(--soft);font-weight:600;margin-top:.1rem}
.bar{height:6px;background:var(--line);border-radius:99px;margin-top:.5rem;overflow:hidden} .bar i{display:block;height:100%;background:var(--ok);transition:width .3s}
.banner{border-radius:12px;padding:.8rem 1rem;font-size:.84rem;line-height:1.55;margin-bottom:1rem;border:1px solid}
.banner.ok{background:var(--ok-t);border-color:#bfe6cf;color:#1b6b43} .banner.warn{background:var(--warn-t);border-color:#f3dcae;color:#8a5a12}
.banner .row{display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;margin-top:.6rem}
.banner input{width:6rem;padding:.4rem .6rem;border:1px solid var(--line);border-radius:8px}
/* Cari & filter */
.filter{display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;margin-bottom:.9rem}
.cari{flex:1;min-width:200px;padding:.55rem .9rem;border:1px solid var(--line);border-radius:10px;font-size:.88rem;background:var(--paper)}
.cari:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--tint)}
.chip{border:0;background:#fff;border-radius:9999px;padding:.35rem .85rem;font-size:.8rem;font-weight:600;color:#4b5563;box-shadow:inset 0 0 0 1px #d1d5db;transition:.15s}
.chip:hover{background:#f9fafb}
.chip.on{background:#fff7ed;color:#c2410c;box-shadow:inset 0 0 0 1px #fdba74}
/* Kartu IKU */
.iku{background:var(--paper);border:1px solid var(--line);border-radius:12px;margin-bottom:.6rem;overflow:hidden;transition:.15s}
.iku.buka{border-color:var(--brand);box-shadow:0 6px 20px -10px rgba(230,126,34,.45)}
.hd{display:flex;align-items:center;gap:.8rem;padding:.8rem 1rem;cursor:pointer;flex-wrap:wrap}
.hd:hover{background:#fcfcfd}
.kode{font-weight:800;font-size:.8rem;color:var(--brand-d);background:var(--tint);border-radius:8px;padding:.25rem .55rem;white-space:nowrap}
.nama{flex:1;min-width:220px;font-weight:600;font-size:.9rem;line-height:1.4}
.tws{display:flex;gap:.3rem}
.tw-chip{font-size:.68rem;font-weight:800;border-radius:6px;padding:.22rem .45rem;background:var(--bg);color:var(--faint);border:1px solid var(--line)}
.tw-chip.ok{background:var(--ok-t);color:var(--ok);border-color:#bfe6cf}
.lencana{font-size:.7rem;font-weight:700;border-radius:99px;padding:.2rem .6rem}
.lencana.ok{background:var(--ok-t);color:var(--ok)} .lencana.k{background:var(--warn-t);color:var(--warn)}
.panah{color:var(--faint);transition:.2s} .iku.buka .panah{transform:rotate(90deg);color:var(--brand)}
.isi{display:none;border-top:1px solid var(--line);padding:1rem}
.iku.buka .isi{display:block}
.tab{display:inline-flex;gap:.25rem;background:#f3f4f6;border-radius:.6rem;padding:.25rem;margin-bottom:1rem}
.tab button{border:0;background:none;border-radius:.45rem;padding:.4rem .9rem;font-weight:600;font-size:.84rem;color:#4b5563;transition:.15s}
.tab button:hover{color:#111827}
.tab button.on{background:#fff;color:#111827;box-shadow:0 1px 2px rgba(0,0,0,.08)}
.pane{display:none} .pane.on{display:block}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.7rem}
.kot{background:var(--bg);border:1px solid var(--line);border-radius:10px;padding:.75rem}
.kot h4{font-size:.72rem;color:var(--brand-d);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.4rem}
label{display:block;font-size:.72rem;font-weight:700;color:var(--soft);margin:.5rem 0 .2rem}
input,textarea,select{width:100%;padding:.48rem .65rem;border:1px solid var(--line);border-radius:8px;font-size:.86rem;font-family:inherit;background:#fff;color:var(--ink)}
textarea{min-height:62px;resize:vertical;line-height:1.45}
input:focus,textarea:focus,select:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--tint)}
.hasil{font-size:.8rem;font-weight:800;color:var(--ok);margin-top:.35rem;min-height:1em}
.span{grid-column:1/-1}
.aksi{display:flex;gap:.6rem;margin-top:1rem;padding-top:.9rem;border-top:1px dashed var(--line);flex-wrap:wrap}
/* Dialog */
dialog{border:none;border-radius:16px;padding:0;width:min(640px,94vw);box-shadow:0 24px 60px -12px rgba(15,23,42,.45)}
dialog::backdrop{background:rgba(15,23,42,.45)}
.dh{display:flex;align-items:center;padding:1rem 1.2rem;border-bottom:1px solid var(--line);font-weight:800}
.dh button{margin-left:auto;border:none;background:none;font-size:1.2rem;color:var(--soft)}
.db{padding:1rem 1.2rem;max-height:70vh;overflow:auto} .df{padding:.9rem 1.2rem;border-top:1px solid var(--line);display:flex;justify-content:flex-end;gap:.6rem}
.toast{position:fixed;bottom:1.2rem;right:1.2rem;padding:.7rem 1.2rem;border-radius:10px;color:#fff;font-weight:700;font-size:.88rem;opacity:0;transform:translateY(12px);transition:.3s;z-index:99}
.toast.show{opacity:1;transform:none}
.kosong{text-align:center;color:var(--faint);padding:2rem;font-size:.9rem}
@media(max-width:640px){body{padding:1rem}.tws{order:3}}
</style>
</head>
<body>

<div class="top">
    <div class="stepper" title="Tahun anggaran">
        <button onclick="geser(-1)" aria-label="Tahun sebelumnya">‹</button>
        <input type="number" id="tahun" min="2000" step="1" value="<?= $tahun ?>" onchange="muat()">
        <button onclick="geser(1)" aria-label="Tahun berikutnya">›</button>
    </div>
    <div class="spacer"></div>
    <button class="btn s" onclick="bukaDialog('dlg-tambah')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>Tambah IKU</button>
    <button class="btn p" onclick="bukaDialog('dlg-notula')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>Notula PK (Word)</button>
</div>

<div class="stats" id="stats"></div>
<div id="status-tahun"></div>

<div class="filter">
    <input class="cari" id="cari" type="search" placeholder="Cari IKU: kode atau nama…" oninput="gambar()">
    <button class="chip on" data-f="semua" onclick="filter(this)">Semua</button>
    <button class="chip" data-f="belum" onclick="filter(this)">Belum lengkap</button>
    <button class="chip" data-f="%" onclick="filter(this)">Persen</button>
    <button class="chip" data-f="Non %" onclick="filter(this)">Nilai langsung</button>
</div>

<div id="daftar"><div class="kosong">Memuat…</div></div>

<!-- Dialog: Notula PK -->
<dialog id="dlg-notula">
    <div class="dh">📄 Notula Perjanjian Kinerja<button onclick="tutupDialog('dlg-notula')" aria-label="Tutup">✕</button></div>
    <div class="db">
        <div class="banner" style="background:var(--info-t);border-color:#c9dcfb;color:#2b4a86">Dibuat dari data tahun yang dipilih. Definisi, Metode, dan Alasan Logis ikut tampil bila diisi di tab <b>Data &amp; narasi</b> tiap IKU.</div>
        <div class="grid">
            <div><label>Jenis rapat</label><select id="nj"><option value="penetapan">Penetapan Target PK</option><option value="reviu">Reviu PK</option></select></div>
            <div><label>Hari/Tanggal</label><input id="nh" placeholder="Kamis, 29 Januari 2026"></div>
            <div><label>Waktu</label><input id="nw" placeholder="08.00 - 11.00 WITA"></div>
            <div><label>Tempat</label><input id="nt" value="<?= htmlspecialchars(SATKER_TEMPAT_RAPAT) ?>"></div>
            <div><label>Pimpinan rapat</label><input id="np" value="<?= htmlspecialchars(SATKER_PIMPINAN) ?>"></div>
            <div><label>Kepala Satker (nama)</label><input id="nk2"></div>
            <div><label>Notulis (nama)</label><input id="nn"></div>
            <div><label>Tempat, tanggal (tanda tangan)</label><input id="nd" placeholder="<?= htmlspecialchars(SATKER_KOTA) ?>, 29 Januari 2026"></div>
            <div class="span"><label>Penyampaian pimpinan (satu butir per baris, opsional)</label><textarea id="ny"></textarea></div>
        </div>
    </div>
    <div class="df"><button class="btn s" onclick="tutupDialog('dlg-notula')">Batal</button><button class="btn p" id="btn-notula" onclick="unduhNotula()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 19h16"/></svg>Buat &amp; Pratinjau</button></div>
</dialog>

<!-- Dialog: Tambah IKU -->
<dialog id="dlg-tambah">
    <div class="dh">➕ Tambah IKU baru<button onclick="tutupDialog('dlg-tambah')" aria-label="Tutup">✕</button></div>
    <div class="db" id="form-tambah"></div>
    <div class="df"><button class="btn s" onclick="tutupDialog('dlg-tambah')">Batal</button><button class="btn p" onclick="simpanIku('', true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>Tambahkan</button></div>
</dialog>

<div class="toast" id="toast"></div>

<script src="../../assets/js/pratinjau.js"></script>
<script>
const API = '../../api/capaian_api.php';
const TW = ['I','II','III','IV'];
let DATA = null, FILTER = 'semua', TERBUKA = null;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const v = x => (x === null || x === undefined) ? '' : String(parseFloat(x));
const val = id => document.getElementById(id)?.value ?? '';
const tahunIni = () => +val('tahun');

function toast(m, ok = true) {
    const t = document.getElementById('toast');
    t.textContent = m; t.style.background = ok ? '#1f9d5c' : '#e0483f'; t.classList.add('show');
    clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('show'), 3500);
}
const bukaDialog = id => document.getElementById(id).showModal();
const tutupDialog = id => document.getElementById(id).close();
function geser(d) { document.getElementById('tahun').value = tahunIni() + d; TERBUKA = null; muat(); }
function filter(el) { FILTER = el.dataset.f; document.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c === el)); gambar(); }

async function api(aksi, body) {
    const r = await fetch(`${API}?action=${aksi}`, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)}).then(r => r.json());
    if (!r.success) throw new Error(r.message);
    return r;
}

async function muat() {
    const r = await fetch(`${API}?action=pk_list&tahun=${tahunIni()}`).then(r => r.json());
    if (!r.success) { document.getElementById('daftar').innerHTML = `<div class="kosong">${esc(r.message)}</div>`; return; }
    DATA = r;
    document.getElementById('form-tambah').innerHTML = `<label>Kode IKU (contoh 1.1.1.1)</label><input id="nk" style="max-width:14rem">` + dataIku({jenis_satuan: '%', satuan: 'Persen'}, 'n', true);
    gambar();
}

/* ── status tiap IKU ── */
function twTerisi(i, t) { const d = (DATA.pk[i.kode] || {})[t]; return !!d && (d.x !== null || d.y !== null || d.nilai !== null); }
const narasiLengkap = i => !!(i.definisi && i.definisi.trim() && i.alasan_logis && i.alasan_logis.trim());
const lengkap = i => TW.every(t => twTerisi(i, t));

function gambar() {
    if (!DATA) return;
    const r = DATA, th = tahunIni(), n = r.iku.length;
    const terisi = r.iku.reduce((a, i) => a + TW.filter(t => twTerisi(i, t)).length, 0);
    const narasi = r.iku.filter(narasiLengkap).length;
    const persen = n ? Math.round(terisi / (n * 4) * 100) : 0;
    document.getElementById('stats').innerHTML =
        `<div class="stat"><div class="n">${n}</div><div class="l">IKU tahun ${th}</div></div>
         <div class="stat"><div class="n">${terisi}<span style="font-size:.9rem;color:var(--faint)">/${n * 4}</span></div><div class="l">Target triwulan terisi</div><div class="bar"><i style="width:${persen}%"></i></div></div>
         <div class="stat"><div class="n">${narasi}<span style="font-size:.9rem;color:var(--faint)">/${n}</span></div><div class="l">Narasi notula lengkap</div><div class="bar"><i style="width:${n ? narasi / n * 100 : 0}%;background:var(--info)"></i></div></div>`;

    document.getElementById('status-tahun').innerHTML = r.disiapkan
        ? `<div class="banner ok">✔ Tahun ${th} punya daftar IKU sendiri. Perubahan nama, target, dan alokasi hanya berlaku untuk tahun ini.</div>`
        : `<div class="banner warn"><b>Tahun ${th} belum punya daftar IKU sendiri</b>, sementara memakai daftar standar. Buat daftar khusus tahun ini lalu sesuaikan dengan PK-nya.
           <div class="row"><button class="btn p" onclick="siapkan(0)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>Salin dari daftar standar</button><span>atau dari tahun</span>
           <input type="number" id="dari" min="2000" value="${th - 1}"><button class="btn s" onclick="siapkan(+val('dari'))"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>Salin</button></div></div>`;

    const q = val('cari').trim().toLowerCase();
    const tampil = r.iku.filter(i =>
        (!q || i.kode.toLowerCase().includes(q) || i.nama.toLowerCase().includes(q)) &&
        (FILTER === 'semua' || (FILTER === 'belum' ? !(lengkap(i) && narasiLengkap(i)) : i.jenis_satuan === FILTER)));
    document.getElementById('daftar').innerHTML = tampil.length ? tampil.map(blokIku).join('') : '<div class="kosong">Tidak ada IKU yang cocok.</div>';
    r.iku.forEach(i => TW.forEach(t => hitung(i.kode, t)));
}

function blokIku(i) {
    const pk = DATA.pk[i.kode] || {}, pct = i.jenis_satuan === '%', buka = TERBUKA === i.kode;
    const chips = TW.map(t => `<span class="tw-chip ${twTerisi(i, t) ? 'ok' : ''}" title="TW ${t}">${t}</span>`).join('');
    const kolom = TW.map(t => {
        const d = pk[t] || {}, id = `${i.kode}_${t}`;
        return pct ? `<div class="kot"><h4>Triwulan ${t}</h4>
            <label>n (X) — ${esc(i.x_label || 'yang dihitung')}</label><input type="number" min="0" step="any" id="x_${id}" value="${v(d.x)}" oninput="hitung('${i.kode}','${t}')">
            <label>N (Y) — ${esc(i.y_label || 'seluruhnya')}</label><input type="number" min="0" step="any" id="y_${id}" value="${v(d.y)}" oninput="hitung('${i.kode}','${t}')">
            <div class="hasil" id="h_${id}"></div>
            <label>Daftar n (satu baris satu judul)</label><textarea id="dx_${id}">${esc(d.daftar_x)}</textarea>
            <label>Daftar N (satu baris satu judul)</label><textarea id="dy_${id}">${esc(d.daftar_y)}</textarea></div>`
          : `<div class="kot"><h4>Triwulan ${t}</h4><label>Nilai target (${esc(i.satuan)})</label><input type="number" min="0" step="any" id="n_${id}" value="${v(d.nilai)}"></div>`;
    }).join('');
    return `<div class="iku ${buka ? 'buka' : ''}" id="k_${i.kode}">
      <div class="hd" onclick="alih('${i.kode}')"><span class="kode">${esc(i.kode)}</span><span class="nama">${esc(i.nama)}</span>
        <span class="tws">${chips}</span><span class="lencana ${narasiLengkap(i) ? 'ok' : 'k'}">${narasiLengkap(i) ? 'narasi ✓' : 'narasi kosong'}</span><span class="panah">▶</span></div>
      <div class="isi">
        <div class="tab"><button class="on" onclick="tab('${i.kode}',0,this)">Target per triwulan</button><button onclick="tab('${i.kode}',1,this)">Data &amp; narasi</button></div>
        <div class="pane on"><div class="grid">${kolom}</div>
          <div class="aksi"><button class="btn p" onclick="simpanTarget('${i.kode}', this)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>Simpan target ${esc(i.kode)}</button></div></div>
        <div class="pane">${dataIku(i, 'e_' + i.kode + '_', false)}
          <div class="aksi"><button class="btn p" onclick="simpanIku('${i.kode}', false)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>Simpan data IKU</button>
          <button class="btn g" onclick="hapusIku('${i.kode}')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>Keluarkan dari tahun ini</button></div></div>
      </div></div>`;
}
function alih(k) { TERBUKA = TERBUKA === k ? null : k; document.querySelectorAll('.iku').forEach(e => e.classList.toggle('buka', e.id === 'k_' + TERBUKA)); }
function tab(k, n, el) {
    const kartu = document.getElementById('k_' + k);
    kartu.querySelectorAll('.tab button').forEach((b, i) => b.classList.toggle('on', i === n));
    kartu.querySelectorAll('.pane').forEach((p, i) => p.classList.toggle('on', i === n));
}

function hitung(kode, t) {
    const x = document.getElementById(`x_${kode}_${t}`), y = document.getElementById(`y_${kode}_${t}`), h = document.getElementById(`h_${kode}_${t}`);
    if (!x || !h) return;
    const X = parseFloat(x.value), Y = parseFloat(y.value);
    h.textContent = (isNaN(X) || isNaN(Y)) ? '' : (Y > 0 ? `y = ${X}/${Y} × 100% = ${+(X / Y * 100).toFixed(2)}%` : (X === 0 ? 'y = 0%' : ''));
}

function dataIku(i, p, baru) {
    const f = (id, lab, x, tipe = 'text') => `<div><label>${lab}</label><input type="${tipe}" ${tipe === 'number' ? 'min="0" step="any"' : ''} id="${p}${id}" value="${esc(x)}"></div>`;
    return `<div class="grid">
        <div class="span"><label>Nama IKU</label><textarea id="${p}nama" style="min-height:48px">${esc(i.nama)}</textarea></div>
        <div class="span"><label>Sasaran</label><input id="${p}sasaran" value="${esc(i.sasaran_nama)}"></div>
        <div><label>Jenis</label><select id="${p}jenis" ${baru ? '' : 'disabled'}><option value="%" ${i.jenis_satuan === '%' ? 'selected' : ''}>Persen (n/N)</option><option value="Non %" ${i.jenis_satuan === 'Non %' ? 'selected' : ''}>Nilai langsung</option></select></div>
        ${f('satuan', 'Satuan', i.satuan ?? 'Persen')}
        ${f('target', 'Target tahunan', v(i.target), 'number')}
        ${[1,2,3,4].map(n => f('a' + n, 'Alokasi TW ' + TW[n - 1], v(i['alokasi_tw' + n]), 'number')).join('')}
        ${f('renstra', 'Target Renstra (tampil di notula)', i.target_renstra ?? '')}
        <div class="span"><label>Definisi (notula PK)</label><textarea id="${p}def">${esc(i.definisi)}</textarea></div>
        <div class="span"><label>Metode penghitungan tambahan (notula PK)</label><textarea id="${p}met">${esc(i.metode)}</textarea></div>
        <div class="span"><label>Alasan logis penetapan target (notula PK)</label><textarea id="${p}alasan">${esc(i.alasan_logis)}</textarea></div>
        <div class="span"><label>Label X (yang dihitung)</label><input id="${p}xl" value="${esc(i.x_label)}"></div>
        <div class="span"><label>Label Y (seluruhnya)</label><input id="${p}yl" value="${esc(i.y_label)}"></div></div>`;
}

async function simpanTarget(kode, btn) {
    const i = DATA.iku.find(i => i.kode === kode), pct = i.jenis_satuan === '%', tw = {};
    TW.forEach(t => {
        const id = `${kode}_${t}`, g = p => val(`${p}_${id}`);
        tw[t] = pct ? {x: g('x'), y: g('y'), daftar_x: g('dx'), daftar_y: g('dy')} : {nilai: g('n')};
    });
    btn.disabled = true;
    try { await api('pk_save', {tahun: tahunIni(), kode, tw}); toast('Target PK ' + kode + ' tersimpan'); TERBUKA = kode; await muat(); }
    catch (e) { toast('Gagal: ' + e.message, false); btn.disabled = false; }
}
async function simpanIku(kode, baru) {
    const k = baru ? val('nk') : kode, p = baru ? 'n' : 'e_' + kode + '_', g = f => val(p + f);
    try {
        await api('iku_simpan', {tahun: tahunIni(), kode: k, nama: g('nama'), sasaran_nama: g('sasaran'), jenis_satuan: g('jenis') || '%',
            satuan: g('satuan'), target: g('target'), alokasi_tw1: g('a1'), alokasi_tw2: g('a2'), alokasi_tw3: g('a3'), alokasi_tw4: g('a4'),
            x_label: g('xl'), y_label: g('yl'), target_renstra: g('renstra'), definisi: g('def'), metode: g('met'), alasan_logis: g('alasan')});
        toast('IKU ' + k + ' tersimpan');
        if (baru) { tutupDialog('dlg-tambah'); TERBUKA = k; } else TERBUKA = kode;
        await muat();
    } catch (e) { toast('Gagal: ' + e.message, false); }
}
async function hapusIku(kode) {
    if (!confirm(`Keluarkan IKU ${kode} dari tahun ${tahunIni()}? Target PK-nya di tahun ini ikut dihapus.`)) return;
    try { await api('iku_hapus', {tahun: tahunIni(), kode}); toast('IKU dikeluarkan'); TERBUKA = null; muat(); }
    catch (e) { toast(e.message, false); }
}
async function siapkan(dari) {
    try { const r = await api('iku_siapkan', {tahun: tahunIni(), dari: dari || null}); toast(`${r.disalin} IKU disalin`); muat(); }
    catch (e) { toast('Gagal: ' + e.message, false); }
}
async function unduhNotula() {
    const q = new URLSearchParams({action: 'generate_notula_pk', tahun: tahunIni(), jenis: val('nj'), hari_tanggal: val('nh'), waktu: val('nw'),
        tempat: val('nt'), pimpinan: val('np'), kepala_satker: val('nk2'), notulis: val('nn'), tempat_tanggal_ttd: val('nd'), penyampaian: val('ny')});
    const btn = document.getElementById('btn-notula'); btn.disabled = true;
    try {
        const res = await fetch(`../../api/notula_api.php?${q}`);
        if (!res.ok || (res.headers.get('Content-Type') || '').includes('json')) throw new Error((await res.json().catch(() => ({}))).message || 'Gagal membuat notula');
        const nama = ((res.headers.get('Content-Disposition') || '').match(/filename="(.+?)"/) || [])[1] || `Notula_PK_${tahunIni()}.docx`;
        tutupDialog('dlg-notula');
        await berkasSelesai(await res.blob(), nama);   // pratinjau dulu, unduh dari jendela pratinjau
    } catch (e) { toast(e.message, false); }
    btn.disabled = false;
}
muat();
</script>
</body>
</html>
