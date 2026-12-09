/* SOKAB — pratinjau dokumen di browser sebelum diunduh.
   Word (.docx) → HTML lewat mammoth.js (lib/); PDF → penampil bawaan browser. Jendela ditampilkan di halaman paling atas
   (dashboard), supaya tampil di tengah layar walau dipanggil dari halaman yang dimuat dalam iframe.
   Pakai:  await berkasSelesai(blob, namaBerkas)  — dokumen Word/PDF dipratinjau dulu; jenis lain langsung diunduh. */
(function () {
    const BASE = document.currentScript ? new URL('.', document.currentScript.src).href : '';
    let mammothMuat = null;

    function unduh(blob, nama) {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob); a.download = nama;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 4000);
    }

    function muatMammoth() {
        if (window.mammoth) return Promise.resolve();
        return mammothMuat || (mammothMuat = new Promise((ok, gagal) => {
            const s = document.createElement('script');
            s.src = BASE + 'lib/mammoth.browser.min.js';
            s.onload = ok; s.onerror = () => gagal(new Error('mammoth.js tidak termuat'));
            document.head.appendChild(s);
        }));
    }

    const GAYA = `body{font-family:Arial,Helvetica,sans-serif;font-size:11pt;line-height:1.45;color:#111;margin:0;padding:24px;background:#e5e7eb}
      .kertas{background:#fff;max-width:820px;margin:0 auto;padding:40px 48px;box-shadow:0 2px 12px rgba(0,0,0,.2);min-height:90vh}
      table{border-collapse:collapse;width:100%;margin:8px 0} td,th{border:1px solid #888;padding:4px 7px;vertical-align:top;font-size:10pt}
      img{max-width:100%;height:auto} p{margin:0 0 6px} h1,h2,h3{margin:12px 0 6px}`;

    async function tampilkan(blob, nama) {
        const doc = document;
        const lama = doc.getElementById('sokab-pratinjau'); if (lama) lama.remove();
        const kotak = doc.createElement('div');
        kotak.id = 'sokab-pratinjau';
        kotak.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:100000;display:flex;align-items:center;justify-content:center;padding:2vh 2vw';
        kotak.innerHTML = `<div style="background:#fff;border-radius:14px;width:min(980px,96vw);height:94vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px -12px rgba(0,0,0,.5);font-family:system-ui,sans-serif">
            <div style="display:flex;align-items:center;gap:.8rem;padding:.8rem 1.1rem;border-bottom:1px solid #e5e7eb">
                <b style="font-size:.95rem">Pratinjau</b><span id="sp-nama" style="font-size:.82rem;color:#6b7280;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1"></span>
                <button id="sp-unduh" style="background:#f97316;color:#fff;border:0;border-radius:8px;padding:.5rem 1rem;font-weight:600;font-size:.85rem;cursor:pointer">⬇ Unduh</button>
                <button id="sp-tutup" style="background:#fff;color:#111827;border:0;box-shadow:inset 0 0 0 1px #d1d5db;border-radius:8px;padding:.5rem 1rem;font-weight:600;font-size:.85rem;cursor:pointer">Tutup</button>
            </div>
            <div id="sp-info" style="padding:.45rem 1.1rem;font-size:.76rem;background:#fff7ed;color:#9a3412;border-bottom:1px solid #fed7aa;display:none"></div>
            <iframe id="sp-isi" style="flex:1;border:0;width:100%;background:#e5e7eb"></iframe></div>`;
        doc.body.appendChild(kotak);
        const q = id => kotak.querySelector('#' + id);
        q('sp-nama').textContent = nama;
        const tutup = () => { kotak.remove(); if (q.url) URL.revokeObjectURL(q.url); };
        q('sp-tutup').onclick = tutup; q('sp-unduh').onclick = () => unduh(blob, nama);
        kotak.addEventListener('click', e => { if (e.target === kotak) tutup(); });
        doc.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') { tutup(); doc.removeEventListener('keydown', esc); } });

        const info = q('sp-info'), isi = q('sp-isi');
        if (/\.pdf$/i.test(nama) || blob.type === 'application/pdf') {
            q.url = URL.createObjectURL(blob); isi.src = q.url; return;
        }
        isi.srcdoc = '<p style="font-family:sans-serif;padding:2rem;color:#6b7280">Menyiapkan pratinjau…</p>';
        try {
            await muatMammoth();
            // Blob bisa berasal dari iframe (realm JS lain): ArrayBuffer-nya ditolak JSZip (instanceof gagal).
            // Dibaca ulang lewat FileReader milik jendela ini supaya ArrayBuffer-nya sejenis dengan mammoth.
            const data = await new Promise((ok, gagal) => {
                const fr = new FileReader();
                fr.onload = () => ok(fr.result); fr.onerror = () => gagal(fr.error);
                fr.readAsArrayBuffer(blob);
            });
            const hasil = await mammoth.convertToHtml({arrayBuffer: data});
            isi.srcdoc = `<!doctype html><meta charset="utf-8"><style>${GAYA}</style><div class="kertas">${hasil.value}</div>`;
            info.style.display = 'block';
            info.textContent = 'Pratinjau disederhanakan: rumus (y = n/N), garis tabel, dan tata letak halaman bisa berbeda dari file Word. Isi dan urutan sudah sesuai data.';
        } catch (e) {
            isi.srcdoc = '<p style="font-family:sans-serif;padding:2rem;color:#b91c1c">Pratinjau tidak bisa ditampilkan (' + (e.message || e) + '). Gunakan tombol Unduh.</p>';
        }
    }

    // Foto / PDF yang sudah tersimpan di server: tampil di halaman yang sama (tanpa tab baru), ditutup dengan Esc / klik luar / Tutup
    function lihat(url, nama) {
        const doc = document;
        const lama = doc.getElementById('sokab-lihat'); if (lama) lama.remove();
        const pdf = /\.pdf(\?|$)/i.test(url);
        const kotak = doc.createElement('div');
        kotak.id = 'sokab-lihat';
        kotak.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.8);z-index:100001;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:3vh 3vw;font-family:system-ui,sans-serif';
        kotak.innerHTML = `<div style="display:flex;align-items:center;gap:.8rem;width:min(1100px,94vw);color:#fff;padding-bottom:.6rem">
                <span id="sl-nama" style="flex:1;font-size:.88rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                <a id="sl-baru" target="_blank" rel="noopener" style="color:#fed7aa;font-size:.8rem;text-decoration:underline">Buka di tab baru</a>
                <button id="sl-tutup" style="background:#fff;color:#111827;border:0;border-radius:8px;padding:.45rem 1rem;font-weight:700;font-size:.85rem;cursor:pointer">✕ Tutup</button></div>
            <div style="flex:1;min-height:0;width:min(1100px,94vw);display:flex;align-items:center;justify-content:center;overflow:auto"></div>`;
        doc.body.appendChild(kotak);
        kotak.querySelector('#sl-nama').textContent = nama || '';
        kotak.querySelector('#sl-baru').href = url;
        const isi = kotak.lastElementChild;
        if (pdf) { const f = doc.createElement('iframe'); f.src = url; f.style.cssText = 'width:100%;height:100%;border:0;background:#fff;border-radius:8px'; isi.appendChild(f); }
        else { const i = doc.createElement('img'); i.src = url; i.alt = nama || ''; i.style.cssText = 'max-width:100%;max-height:100%;object-fit:contain;border-radius:8px;background:#fff'; isi.appendChild(i); }
        const tutup = () => { kotak.remove(); doc.removeEventListener('keydown', esc); };
        const esc = e => { if (e.key === 'Escape') tutup(); };
        doc.addEventListener('keydown', esc);
        kotak.querySelector('#sl-tutup').onclick = tutup;
        kotak.addEventListener('click', e => { if (e.target === kotak || e.target === isi) tutup(); });
    }

    window.pratinjauDokumen = tampilkan;
    window.lihatBerkas = function (url, nama) {
        // url relatif (dari halaman iframe) dijadikan mutlak sebelum dibuka di jendela paling atas
        const mutlak = new URL(url, location.href).href;
        let atas = window; try { if (window.top.lihatBerkasLokal) atas = window.top; } catch (e) { /* lintas origin */ }
        return (atas === window ? lihat : atas.lihatBerkasLokal)(mutlak, nama);
    };
    window.lihatBerkasLokal = lihat;
    // Dokumen Word/PDF → pratinjau dulu (di jendela paling atas); lainnya langsung unduh
    window.berkasSelesai = async function (blob, nama) {
        if (!/\.(docx?|pdf)$/i.test(nama)) { unduh(blob, nama); return; }
        let atas = window; try { if (window.top.pratinjauDokumen) atas = window.top; } catch (e) { /* lintas origin */ }
        return atas.pratinjauDokumen(blob, nama);
    };
})();
