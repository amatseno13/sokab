<?php
/**
 * SOKAB — Target Perjanjian Kinerja per triwulan (Perencanaan)
 * Diisi sekali per tahun; otomatis jadi isian awal di Entry Capaian Kinerja (realisasi = target).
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
:root{--ink:#1f2937;--soft:#64748b;--line:#e7eaf0;--bg:#f4f6f9;--brand:#e67e22;--brand-d:#c8641a;--tint:#fff3e8;--ok:#1f9d5c;--info:#eef4ff;--info-l:#c9dcfb}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter','Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--ink);padding:1.2rem 1.5rem 3rem}
.bar{display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem}
.bar select{padding:.45rem .8rem;border:1px solid var(--line);border-radius:8px;font-size:.9rem}
.panduan{background:var(--info);border:1px solid var(--info-l);color:#2b4a86;border-radius:8px;padding:.75rem 1rem;font-size:.84rem;line-height:1.55;margin-bottom:1.1rem}
details{background:#fff;border:1px solid var(--line);border-radius:10px;margin-bottom:.7rem}
summary{cursor:pointer;padding:.8rem 1rem;font-weight:700;font-size:.9rem;list-style:none;display:flex;gap:.6rem;align-items:center}
summary::before{content:'▸'} details[open] summary::before{content:'▾'}
summary .kode{color:var(--brand-d);white-space:nowrap} summary .st{margin-left:auto;font-size:.75rem;font-weight:600;color:var(--soft)} summary .st.ok{color:var(--ok)}
.isi{padding:0 1rem 1rem}
.tw{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.7rem}
.tw>div{background:var(--bg);border:1px solid var(--line);border-radius:8px;padding:.7rem}
.tw h4{font-size:.76rem;color:var(--brand-d);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem}
label{display:block;font-size:.72rem;font-weight:700;color:var(--soft);margin:.45rem 0 .2rem}
input,textarea{width:100%;padding:.45rem .6rem;border:1px solid var(--line);border-radius:6px;font-size:.86rem;font-family:inherit;background:#fff}
textarea{min-height:60px;resize:vertical}
input:focus,textarea:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px var(--tint)}
.hasil{font-size:.8rem;font-weight:700;color:var(--ok);margin-top:.4rem}
.simpan{margin-top:.9rem;background:var(--brand);color:#fff;border:none;border-radius:99px;padding:.6rem 1.4rem;font-weight:700;font-size:.85rem;cursor:pointer}
.simpan:hover{background:var(--brand-d)} .simpan:disabled{background:#ccc}
.toast{position:fixed;bottom:1.2rem;right:1.2rem;padding:.7rem 1.2rem;border-radius:8px;color:#fff;font-weight:600;font-size:.88rem;opacity:0;transition:.3s;z-index:99}
.toast.show{opacity:1}
</style>
</head>
<body>
<div class="bar">
    <b>Tahun:</b>
    <select id="tahun" onchange="muat()">
        <?php for ($t = (int)date('Y') + 1; $t >= 2024; $t--): ?>
        <option value="<?= $t ?>" <?= $t === $tahun ? 'selected' : '' ?>><?= $t ?></option>
        <?php endfor; ?>
    </select>
</div>
<div class="panduan">💡 Isi <b>target Perjanjian Kinerja</b> tiap triwulan sekali saja untuk satu tahun. Di Entry Capaian Kinerja, angka dan daftar ini terisi otomatis (realisasi dianggap sama dengan target), lalu bisa diubah kalau kenyataannya berbeda.
Untuk IKU persen isi <b>n (X)</b> dan <b>N (Y)</b> beserta daftar judulnya; untuk IKU non-persen isi <b>nilai target</b>. Triwulan tanpa target cukup diisi 0.</div>
<div id="daftar">Memuat...</div>
<div class="toast" id="toast"></div>

<script>
const API = '../../api/capaian_api.php';
const TW = ['I','II','III','IV'];
let DATA = null;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const v = x => (x === null || x === undefined) ? '' : String(parseFloat(x));

function toast(m, ok = true) {
    const t = document.getElementById('toast');
    t.textContent = m; t.style.background = ok ? '#1f9d5c' : '#e0483f'; t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 3500);
}

async function muat() {
    const tahun = document.getElementById('tahun').value;
    const r = await fetch(`${API}?action=pk_list&tahun=${tahun}`).then(r => r.json());
    if (!r.success) { document.getElementById('daftar').textContent = r.message; return; }
    DATA = r;
    document.getElementById('daftar').innerHTML = r.iku.map(i => blokIku(i, r.pk[i.kode] || {})).join('');
    r.iku.forEach(i => TW.forEach(t => hitung(i.kode, t)));
}

function blokIku(i, pk) {
    const pct = i.jenis_satuan === '%';
    const terisi = TW.filter(t => pk[t] && (pk[t].x !== null || pk[t].y !== null || pk[t].nilai !== null)).length;
    const kolom = TW.map(t => {
        const d = pk[t] || {};
        const id = `${i.kode}_${t}`;
        return pct ? `<div><h4>Triwulan ${t}</h4>
            <label>n (X) — ${esc(i.x_label || 'yang dihitung')}</label><input type="number" min="0" step="any" id="x_${id}" value="${v(d.x)}" oninput="hitung('${i.kode}','${t}')">
            <label>N (Y) — ${esc(i.y_label || 'seluruhnya')}</label><input type="number" min="0" step="any" id="y_${id}" value="${v(d.y)}" oninput="hitung('${i.kode}','${t}')">
            <div class="hasil" id="h_${id}"></div>
            <label>Daftar n (satu baris satu judul)</label><textarea id="dx_${id}">${esc(d.daftar_x)}</textarea>
            <label>Daftar N (satu baris satu judul)</label><textarea id="dy_${id}">${esc(d.daftar_y)}</textarea></div>`
          : `<div><h4>Triwulan ${t}</h4>
            <label>Nilai target (${esc(i.satuan)})</label><input type="number" min="0" step="any" id="n_${id}" value="${v(d.nilai)}"></div>`;
    }).join('');
    return `<details><summary><span class="kode">${esc(i.kode)}</span><span>${esc(i.nama)}</span>
        <span class="st ${terisi === 4 ? 'ok' : ''}">${terisi}/4 TW terisi</span></summary>
        <div class="isi"><div class="tw">${kolom}</div>
        <button class="simpan" onclick="simpan('${i.kode}', this)">💾 Simpan IKU ${esc(i.kode)}</button></div></details>`;
}

function hitung(kode, t) {
    const x = document.getElementById(`x_${kode}_${t}`), y = document.getElementById(`y_${kode}_${t}`), h = document.getElementById(`h_${kode}_${t}`);
    if (!x || !h) return;
    const X = parseFloat(x.value), Y = parseFloat(y.value);
    h.textContent = (isNaN(X) || isNaN(Y)) ? '' : (Y > 0 ? `y = ${X}/${Y} × 100% = ${+(X / Y * 100).toFixed(2)}%` : (X === 0 ? 'y = 0%' : ''));
}

async function simpan(kode, btn) {
    const i = DATA.iku.find(i => i.kode === kode), pct = i.jenis_satuan === '%';
    const tw = {};
    TW.forEach(t => {
        const id = `${kode}_${t}`, g = p => document.getElementById(`${p}_${id}`)?.value ?? '';
        tw[t] = pct ? {x: g('x'), y: g('y'), daftar_x: g('dx'), daftar_y: g('dy')} : {nilai: g('n')};
    });
    btn.disabled = true;
    try {
        const r = await fetch(`${API}?action=pk_save`, {method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({tahun: +document.getElementById('tahun').value, kode, tw})}).then(r => r.json());
        if (!r.success) throw new Error(r.message);
        toast('Target PK ' + kode + ' tersimpan');
    } catch (e) { toast('Gagal: ' + e.message, false); }
    btn.disabled = false;
}
muat();
</script>
</body>
</html>
