<?php
/**
 * SOKAB — Template Dokumen: unggah, periksa, dan pratinjau template Word berpenanda
 * untuk Dokumen Sumber, Bukti Solusi, dan Bukti Tindak Lanjut.
 */
session_start();
require_once __DIR__ . '/../../includes/check_session.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Template Dokumen — SOKAB</title>
<style>
:root{--ink:#1f2937;--soft:#64748b;--faint:#94a3b8;--line:#e7eaf0;--bg:#f4f6f9;--paper:#fff;--brand:#f97316;--ok:#1f9d5c;--ok-t:#e9f9ef;--warn-t:#fff7e6;--err:#dc2626;--err-t:#fef2f2;--info-t:#eef4ff}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter','Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--ink);padding:1.2rem 1.5rem 3rem;-webkit-font-smoothing:antialiased}
button{font-family:inherit;cursor:pointer}
.intro{background:var(--info-t);border:1px solid #c9dcfb;color:#2b4a86;border-radius:12px;padding:.9rem 1.1rem;font-size:.85rem;line-height:1.6;margin-bottom:1.1rem}
.intro code,.kat code{background:#fff;border:1px solid #d6e4fb;border-radius:5px;padding:.05rem .35rem;font-size:.82rem}
.kartu{background:var(--paper);border:1px solid var(--line);border-radius:12px;padding:1rem 1.1rem;margin-bottom:.8rem}
.kartu h3{font-size:.98rem;display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}
.lencana{font-size:.7rem;font-weight:700;border-radius:99px;padding:.18rem .6rem}
.lencana.b{background:#f3f4f6;color:#4b5563}.lencana.k{background:var(--ok-t);color:var(--ok)}
.meta{font-size:.78rem;color:var(--soft);margin:.35rem 0 .8rem}
.aksi{display:flex;gap:.5rem;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:.45rem;border:0;border-radius:.5rem;padding:.48rem .85rem;font-size:.84rem;font-weight:600;box-shadow:0 1px 2px rgba(0,0,0,.05);transition:.15s;text-decoration:none}
.btn svg{width:1rem;height:1rem;flex:none}
.btn.p{background:#f97316;color:#fff}.btn.p:hover{background:#ea580c}
.btn.s{background:#fff;color:#111827;box-shadow:0 1px 2px rgba(0,0,0,.05),inset 0 0 0 1px #d1d5db}.btn.s:hover{background:#f9fafb}
.btn.g{background:var(--err-t);color:#b91c1c;box-shadow:inset 0 0 0 1px #fecaca}.btn.g:hover{background:#fee2e2}
.btn:disabled{opacity:.5;cursor:not-allowed}
.lap{margin-top:.9rem;border-top:1px dashed var(--line);padding-top:.8rem;display:none;font-size:.82rem}
.lap.on{display:block}
.lap h4{font-size:.8rem;margin-bottom:.4rem}
.tag{display:inline-block;border-radius:6px;padding:.12rem .45rem;margin:.12rem .15rem .12rem 0;font-family:ui-monospace,Menlo,monospace;font-size:.76rem}
.tag.ok{background:var(--ok-t);color:#166534}.tag.x{background:var(--err-t);color:#991b1b;font-weight:700}
.masalah{background:var(--err-t);border:1px solid #fecaca;color:#991b1b;border-radius:8px;padding:.5rem .8rem;margin-bottom:.5rem;line-height:1.5}
.good{background:var(--ok-t);border:1px solid #bfe6cf;color:#166534;border-radius:8px;padding:.5rem .8rem;margin-bottom:.5rem}
details.kat{background:var(--paper);border:1px solid var(--line);border-radius:12px;margin-top:1rem}
details.kat summary{cursor:pointer;padding:.8rem 1.1rem;font-weight:700;font-size:.9rem}
.kat .isi{padding:0 1.1rem 1rem;font-size:.82rem}
.kat table{width:100%;border-collapse:collapse;margin:.4rem 0 1rem}.kat td,.kat th{border-bottom:1px solid var(--line);padding:.35rem .5rem;text-align:left;vertical-align:top}.kat th{font-size:.72rem;text-transform:uppercase;color:var(--soft)}
.toast{position:fixed;bottom:1.2rem;right:1.2rem;padding:.7rem 1.2rem;border-radius:10px;color:#fff;font-weight:700;font-size:.88rem;opacity:0;transform:translateY(12px);transition:.3s;z-index:99}
.toast.show{opacity:1;transform:none}
</style>
</head>
<body>
<div class="intro">
    <b>Cara kerja:</b> unduh <b>template contoh</b>, ubah tata letaknya di Word sesuka Anda, lalu unggah. Tulis data dengan <b>penanda</b>:
    <code>{{kendala}}</code> menampilkan nilai; <code>{{#ro}}</code> … <code>{{/ro}}</code> mengulang bagian di antaranya untuk tiap rincian output
    (penanda buka dan tutup masing-masing di satu paragraf sendiri, atau di satu baris tabel); <code>{{@foto}}</code> di satu paragraf sendiri menyisipkan foto.
    Setelah diunggah, template langsung dipakai tombol <i>Generate Dokumen Sumber</i> (Word). <b>PDF tetap memakai tata letak bawaan.</b>
    Penanda boleh diformat (tebal, ukuran, dll.) seperti teks biasa.
</div>
<div id="daftar">Memuat…</div>
<details class="kat"><summary>Daftar penanda yang tersedia</summary><div class="isi" id="katalog">Memuat…</div></details>
<div class="toast" id="toast"></div>
<input type="file" id="berkas" accept=".docx" style="display:none">

<script src="../../assets/js/pratinjau.js"></script>
<script>
const API = '../../api/template_api.php';
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
let ADMIN = false, JENIS_UNGGAH = null;
const IKON = {
  down: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 19h16"/></svg>',
  up: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m0 0L8 7m4-4 4 4M4 19h16"/></svg>',
  eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>',
  ok: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>',
  undo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5"/></svg>'
};
function toast(m, ok = true) { const t = document.getElementById('toast'); t.textContent = m; t.style.background = ok ? '#1f9d5c' : '#dc2626'; t.classList.add('show'); clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('show'), 4000); }

async function muat() {
    const r = await fetch(`${API}?action=status`).then(r => r.json());
    ADMIN = r.admin;
    document.getElementById('daftar').innerHTML = r.template.map(t => `
      <div class="kartu" id="k_${t.jenis}">
        <h3>${esc(t.judul)} <span class="lencana ${t.kustom ? 'k' : 'b'}">${t.kustom ? 'Template kustom aktif' : 'Tata letak bawaan'}</span></h3>
        <div class="meta">${t.kustom ? `${esc(t.nama_asli || 'template.docx')} · diunggah ${esc(t.diubah)}${t.oleh ? ' oleh ' + esc(t.oleh) : ''} · ${Math.round(t.ukuran / 1024)} KB` : 'Belum ada template kustom. Dokumen dibuat dengan tata letak bawaan.'}</div>
        <div class="aksi">
          <a class="btn s" href="${API}?action=contoh&jenis=${t.jenis}">${IKON.down}Unduh template contoh</a>
          ${t.kustom ? `<a class="btn s" href="${API}?action=unduh&jenis=${t.jenis}">${IKON.down}Unduh template aktif</a>` : ''}
          <button class="btn s" onclick="periksa('${t.jenis}')">${IKON.ok}Periksa penanda</button>
          <button class="btn p" onclick="pratinjau('${t.jenis}', this)">${IKON.eye}Pratinjau (data contoh)</button>
          ${ADMIN ? `<button class="btn s" onclick="unggah('${t.jenis}')">${IKON.up}Unggah template</button>` : ''}
          ${ADMIN && t.kustom ? `<button class="btn g" onclick="pulihkan('${t.jenis}')">${IKON.undo}Pulihkan bawaan</button>` : ''}
        </div>
        <div class="lap" id="lap_${t.jenis}"></div>
      </div>`).join('');
}

function tampilLaporan(jenis, r, judul) {
    const el = document.getElementById('lap_' + jenis);
    const nama = p => (p.jenis === '#' ? '{{#' : p.jenis === '@' ? '{{@' : '{{') + p.nama + '}}';
    const ada = {};
    (r.penanda || []).forEach(p => { const k = nama(p) + (p.status === 'ok' ? '' : '!'); ada[k] = p; });
    el.innerHTML = `<h4>${esc(judul)}</h4>
        ${(r.masalah || []).map(m => `<div class="masalah">⚠ ${esc(m)}</div>`).join('')}
        ${r.tak_dikenal ? `<div class="masalah">⚠ ${r.tak_dikenal} penanda tidak dikenal (akan menjadi kosong di dokumen): ${Object.values(ada).filter(p => p.status !== 'ok').map(p => `<span class="tag x">${esc(nama(p))}${p.jalur ? ' di ' + esc(p.jalur) : ''}</span>`).join('')}</div>` : ''}
        ${!(r.masalah || []).length && !r.tak_dikenal ? '<div class="good">✔ Semua penanda dikenal dan blok seimbang.</div>' : ''}
        <div>${Object.values(ada).filter(p => p.status === 'ok').map(p => `<span class="tag ok">${esc(nama(p))}</span>`).join('')}</div>`;
    el.classList.add('on');
}

async function periksa(jenis) {
    const r = await fetch(`${API}?action=periksa&jenis=${jenis}`).then(r => r.json());
    if (!r.success) return toast(r.message, false);
    tampilLaporan(jenis, r, r.sumber === 'kustom' ? 'Hasil pemeriksaan template kustom' : 'Belum ada template kustom — ini pemeriksaan template contoh');
}

async function pratinjau(jenis, btn) {
    btn.disabled = true;
    try {
        const res = await fetch(`${API}?action=pratinjau&jenis=${jenis}`);
        if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || 'Gagal membuat pratinjau');
        const info = JSON.parse(res.headers.get('X-Template-Info') || '{}');
        if ((info.tak_ada || []).length) toast('Penanda tidak dikenal (kosong di hasil): ' + info.tak_ada.join(', '), false);
        await berkasSelesai(await res.blob(), `Pratinjau_${jenis}.docx`);
    } catch (e) { toast(e.message, false); }
    btn.disabled = false;
}

function unggah(jenis) { JENIS_UNGGAH = jenis; const i = document.getElementById('berkas'); i.value = ''; i.click(); }
document.getElementById('berkas').addEventListener('change', async e => {
    const f = e.target.files[0]; if (!f) return;
    const fd = new FormData(); fd.append('jenis', JENIS_UNGGAH); fd.append('file', f);
    const r = await fetch(`${API}?action=unggah`, {method: 'POST', body: fd}).then(r => r.json()).catch(() => ({success: false, message: 'Respons server tidak valid'}));
    if (!r.success) return toast(r.message, false);
    toast(r.message);
    await muat();
    tampilLaporan(JENIS_UNGGAH, r, 'Hasil pemeriksaan template yang baru diunggah');
});
async function pulihkan(jenis) {
    if (!confirm('Kembali ke tata letak bawaan? Template kustom akan dihapus.')) return;
    const r = await fetch(`${API}?action=pulihkan`, {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'jenis=' + jenis}).then(r => r.json());
    toast(r.message, r.success); muat();
}

async function katalog() {
    const k = (await fetch(`${API}?action=katalog`).then(r => r.json())).katalog;
    const tabel = (judul, baris) => `<table><tr><th style="width:34%">${judul}</th><th>Keterangan</th></tr>${baris}</table>`;
    const skalar = o => Object.entries(o).map(([n, d]) => `<tr><td><code>{{${n}}}</code></td><td>${esc(d)}</td></tr>`).join('');
    const blok = (nama, b, tingkat = 0) => `<tr><td style="padding-left:${.5 + tingkat}rem"><code>{{#${nama}}} … {{/${nama}}}</code></td><td><b>${esc(b.label)}</b></td></tr>`
        + Object.entries(b.skalar || {}).map(([n, d]) => `<tr><td style="padding-left:${1.5 + tingkat}rem"><code>{{${n}}}</code></td><td>${esc(d)}</td></tr>`).join('')
        + Object.entries(b.gambar || {}).map(([n, d]) => `<tr><td style="padding-left:${1.5 + tingkat}rem"><code>{{@${n}}}</code></td><td>${esc(d)}</td></tr>`).join('')
        + Object.entries(b.blok || {}).map(([n, c]) => blok(n, c, tingkat + 1)).join('');
    document.getElementById('katalog').innerHTML = tabel('Penanda umum', skalar(k.skalar))
        + tabel('Blok berulang (nilai di dalamnya hanya berlaku di dalam blok)', Object.entries(k.blok).map(([n, b]) => blok(n, b)).join(''));
}
muat(); katalog();
</script>
</body>
</html>
