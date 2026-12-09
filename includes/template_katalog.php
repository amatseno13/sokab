<?php
/**
 * SOKAB — katalog penanda & template Word kustom untuk dokumen sumber / bukti.
 * Template kustom disimpan di uploads/template/{jenis}.docx. Bila ada, dipakai (menggantikan tata letak bawaan di kode);
 * bila tidak ada, dokumen dibuat dengan tata letak bawaan. Cara kerja penanda: includes/docx_template.php.
 */
require_once __DIR__ . '/docx_template.php';

const TPL_DIR = __DIR__ . '/../uploads/template';

function tplJenis(): array {
    return [
        'dokumen_sumber'      => 'Dokumen Sumber (bukti dukung) per IKU',
        'bukti_solusi'        => 'Bukti Solusi dari Kendala',
        'bukti_tindak_lanjut' => 'Bukti Tindak Lanjut TW Sebelumnya',
    ];
}

function tplKustomPath(string $jenis): ?string {
    $f = TPL_DIR . '/' . $jenis . '.docx';
    return isset(tplJenis()[$jenis]) && is_file($f) ? $f : null;
}

/** Penanda yang tersedia (dipakai halaman Template Dokumen dan pemeriksaan). */
function tplKatalog(): array {
    $foto = ['foto' => 'Foto bukti (daftar gambar). Taruh {{@foto}} di satu paragraf sendiri.'];
    return [
        'skalar' => [
            'satker' => 'Nama satuan kerja', 'triwulan' => 'Triwulan (I–IV)', 'tahun' => 'Tahun periode',
            'kode' => 'Kode IKU', 'nama' => 'Nama indikator kinerja', 'sasaran_nama' => 'Sasaran kegiatan',
            'target_pk' => 'Target PK tahunan', 'satuan' => 'Satuan target', 'alokasi_tw' => 'Target triwulan berjalan',
            'real_tw' => 'Realisasi triwulan berjalan', 'capaian_tw' => 'Capaian terhadap target triwulan (%)', 'capaian_pk' => 'Capaian terhadap target PK (%)',
            'kendala' => 'Kendala (teks utuh)', 'solusi' => 'Solusi (teks utuh)', 'rtl' => 'Rencana tindak lanjut (teks utuh)',
            'pic' => 'PIC tindak lanjut', 'batas' => 'Batas waktu tindak lanjut', 'aktivitas' => 'Ringkasan aktivitas (gabungan narasi RO)',
            'tw_laksana' => 'Triwulan pelaksanaan tindak lanjut (khusus bukti tindak lanjut)', 'tahun_laksana' => 'Tahun pelaksanaan tindak lanjut',
            'link_tl' => 'Tautan bukti tindak lanjut', 'progres' => 'Progres pelaksanaan tindak lanjut (%)',
        ],
        'blok' => [
            'kendala_poin' => ['label' => 'Poin kendala (satu butir per baris kendala)', 'skalar' => ['no' => 'Nomor poin', 'teks' => 'Isi poin', 'no_teks' => 'Nomor + isi (subjudul tanpa nomor)']],
            'solusi_poin'  => ['label' => 'Poin solusi', 'skalar' => ['no' => 'Nomor poin', 'teks' => 'Isi poin', 'no_teks' => 'Nomor + isi'], 'gambar' => $foto],
            'rtl_poin'     => ['label' => 'Poin rencana tindak lanjut', 'skalar' => ['no' => 'Nomor poin', 'teks' => 'Isi poin', 'no_teks' => 'Nomor + isi']],
            'ro' => ['label' => 'Rincian Output (atau poin tindak lanjut pada bukti tindak lanjut)',
                'skalar' => ['nama_ro' => 'Nama rincian output', 'narasi' => 'Narasi realisasi'], 'gambar' => $foto,
                'blok' => ['uraian' => ['label' => 'Uraian kegiatan (kegiatan / sub / tahapan)',
                    'skalar' => ['nomor' => 'Nomor (1., 1.1, 1.a …)', 'narasi' => 'Uraian'], 'gambar' => $foto]]],
        ],
    ];
}

/** Cocokkan hasil tmplPindai() dengan katalog → tiap penanda diberi status ok / tak_dikenal. */
function tplPeriksa(array $pindai): array {
    $kat = tplKatalog();
    $hasil = [];
    foreach ($pindai['penanda'] as [$jenis, $nama, $jalur]) {
        $rantai = $jalur === '' ? [] : explode('/', $jalur);
        $def = ['skalar' => $kat['skalar'], 'blok' => $kat['blok'], 'gambar' => []]; $skalar = $kat['skalar']; $ok = true;
        foreach ($rantai as $b) {
            if (!isset($def['blok'][$b])) { $ok = false; break; }
            $def = $def['blok'][$b] + ['skalar' => [], 'blok' => [], 'gambar' => []];
            $skalar += $def['skalar'];
        }
        if ($ok) $ok = $jenis === '#' ? isset($def['blok'][$nama]) : ($jenis === '@' ? isset($def['gambar'][$nama]) : isset($skalar[$nama]));
        $hasil[] = ['jenis' => $jenis, 'nama' => $nama, 'jalur' => $jalur, 'status' => $ok ? 'ok' : 'tak_dikenal'];
    }
    return $hasil;
}

/** Jenis template untuk satu payload dokumen sumber. */
function tplJenisPayload(array $p): string {
    return !empty($p['hanya_solusi']) ? 'bukti_solusi' : (!empty($p['mode_tl']) ? 'bukti_tindak_lanjut' : 'dokumen_sumber');
}

/** Data payload dokumen sumber → lingkup data template. */
function tplScopeDariPayload(array $p): array {
    $poin = function (?string $teks, array $foto = []) {
        $o = [];
        foreach (dsParsePoin($teks) as $it) {
            $no = $it['no'] ?? null;
            $o[] = ['no' => $no ? $no . '.' : '', 'teks' => (string)$it['teks'], 'no_teks' => ($no ? $no . '. ' : '') . $it['teks'],
                    'foto' => !$it['judul'] && !empty($it['idx']) ? ($foto[$it['idx']] ?? []) : []];
        }
        return $o;
    };
    $ro = [];
    foreach (($p['ro_list'] ?? []) as $r) {
        $ro[] = ['nama_ro' => (string)($r['nama_ro'] ?? ''), 'narasi' => (string)($r['narasi'] ?? ''), 'foto' => $r['foto'] ?? [],
                 'uraian' => array_map(fn($u) => ['nomor' => (string)($u['nomor'] ?? ''), 'narasi' => (string)($u['narasi'] ?? ''), 'foto' => $u['foto'] ?? []], $r['uraian'] ?? [])];
    }
    $s = [];
    foreach (['satker','triwulan','tahun','kode','nama','sasaran_nama','target_pk','satuan','alokasi_tw','real_tw','capaian_tw','capaian_pk',
              'kendala','solusi','rtl','pic','batas','tw_laksana','tahun_laksana','link_tl','progres'] as $k) $s[$k] = (string)($p[$k] ?? '');
    $s['aktivitas'] = dsAktivitas($p['ro_list'] ?? []);
    $s['kendala_poin'] = $poin($p['kendala'] ?? '');
    $s['solusi_poin']  = $poin($p['solusi'] ?? '', $p['solusi_foto'] ?? []);
    $s['rtl_poin']     = $poin($p['rtl'] ?? '');
    $s['ro'] = $ro;
    return $s;
}

/**
 * Buat dokumen sumber .docx: pakai template kustom bila ada, selain itu tata letak bawaan (buatDokumenSumberDocx).
 * Payload gabungan ($p['gabungan']) → satu salinan template per IKU, dipisah halaman baru.
 */
function buatDokumenSumberAtauTemplate(array $payload, string $templateKosong, string $out): array {
    $daftar = $payload['gabungan'] ?? [$payload];
    $tpl = tplKustomPath(tplJenisPayload($daftar[0]));
    if (!$tpl) return buatDokumenSumberDocx($payload, $templateKosong, $out);
    $r = tmplIsi($tpl, array_map('tplScopeDariPayload', $daftar), $out);
    return ['ro_terisi' => array_sum(array_map(fn($d) => count($d['ro_list'] ?? []), $daftar)),
            'foto_terpasang' => $r['gambar_ok'], 'foto_gagal' => $r['gambar_gagal'], 'tak_ada' => $r['tak_ada'], 'masalah' => $r['masalah']];
}

/** Data contoh (untuk pratinjau template): dua RO, uraian bertingkat, foto buatan. */
function tplDataContoh(string $jenis): array {
    $png = __DIR__ . '/../tools/notula/tmp/sokab_contoh_' . getmypid() . '.png';
    if (function_exists('imagecreatetruecolor')) {
        $im = imagecreatetruecolor(640, 400); imagefill($im, 0, 0, imagecolorallocate($im, 226, 232, 240));
        imagestring($im, 5, 250, 190, 'Foto contoh', imagecolorallocate($im, 71, 85, 105)); imagepng($im, $png); imagedestroy($im);
    }
    $foto = [['path' => $png, 'keterangan' => 'Keterangan foto contoh']];
    return tplScopeDariPayload([
        'satker' => SATKER_NAMA, 'triwulan' => 'II', 'tahun' => 2026, 'kode' => '1.1.1.1',
        'nama' => 'Persentase Publikasi/Laporan Statistik yang Berkualitas (contoh)', 'sasaran_nama' => 'Terwujudnya Penyediaan Data dan Insight Statistik yang Berkualitas',
        'target_pk' => '100', 'satuan' => 'Persen', 'alokasi_tw' => '0', 'real_tw' => '0', 'capaian_tw' => '-', 'capaian_pk' => '0',
        'kendala' => "Kendala utama A\n1. Contoh poin kendala pertama\n2. Contoh poin kendala kedua", 'solusi' => "1. Contoh solusi pertama\n2. Contoh solusi kedua",
        'rtl' => "1. Contoh rencana tindak lanjut pertama\n2. Contoh rencana tindak lanjut kedua", 'pic' => 'Tim Statistik', 'batas' => '30 Juni 2026',
        'tw_laksana' => 'III', 'tahun_laksana' => 2026, 'link_tl' => 'https://contoh.example/tl', 'progres' => '100',
        'mode_tl' => $jenis === 'bukti_tindak_lanjut', 'hanya_solusi' => $jenis === 'bukti_solusi',
        'solusi_foto' => [1 => $foto, 2 => $foto],
        'ro_list' => [
            ['nama_ro' => 'Publikasi Statistik Contoh', 'narasi' => 'Narasi realisasi rincian output pertama.', 'foto' => $foto,
             'uraian' => [['nomor' => '1.', 'level' => 1, 'narasi' => 'Kegiatan contoh', 'foto' => $foto], ['nomor' => '1.1', 'level' => 2, 'narasi' => 'Sub kegiatan contoh', 'foto' => []]]],
            ['nama_ro' => 'Laporan Kegiatan Contoh', 'narasi' => 'Narasi realisasi rincian output kedua.', 'foto' => [], 'uraian' => []],
        ],
    ]);
}

/** Template contoh berpenanda (titik awal untuk diedit di Word). */
function tplBuatContoh(string $jenis, string $out): void {
    require_once __DIR__ . '/docx_notula_pk.php';   // pembantu pkP / pkTabel
    $judul = ['dokumen_sumber' => 'Dokumen Sumber (Bukti Dukung)', 'bukti_solusi' => 'Bukti Dokumen Sumber Solusi dari Kendala', 'bukti_tindak_lanjut' => 'Bukti Tindak Lanjut Triwulan Sebelumnya'][$jenis];
    $x  = pkP($judul, ['bold' => true, 'align' => 'center', 'size' => 14, 'after' => 2]);
    $x .= pkP('Triwulan {{triwulan}} Tahun {{tahun}}', ['bold' => true, 'align' => 'center', 'size' => 12, 'after' => 8]);
    $x .= pkTabel([['Sasaran', '{{sasaran_nama}}'], ['Indikator Kinerja ({{kode}})', '{{nama}}']], [2600, 7000], false);
    if ($jenis === 'dokumen_sumber') {
        $x .= pkTabel([['Target PK {{tahun}}', 'Target TW {{triwulan}}', 'Realisasi', 'Capaian TW', 'Capaian PK'],
                       ['{{target_pk}} {{satuan}}', '{{alokasi_tw}}', '{{real_tw}}', '{{capaian_tw}}', '{{capaian_pk}}']], [2400, 1800, 1800, 1800, 1800]);
        $x .= pkP('Analisis Capaian Kinerja', ['bold' => true, 'keep' => true]);
        $x .= pkP('Aktivitas yang dilakukan: {{aktivitas}}', ['align' => 'both']);
        $x .= pkP('Bukti Dokumen Sumber', ['bold' => true, 'before' => 6, 'keep' => true]);
        foreach (['{{#ro}}', '• {{nama_ro}} {{narasi}}', '{{@foto}}', '{{#uraian}}', '{{nomor}} {{narasi}}', '{{@foto}}', '{{/uraian}}', '{{/ro}}'] as $l) $x .= pkP($l, ['after' => 2]);
        $x .= pkP('Kendala', ['bold' => true, 'before' => 6]) . pkP('{{kendala}}');
        $x .= pkP('Solusi', ['bold' => true]) . pkP('{{solusi}}');
        $x .= pkP('Rencana Tindak Lanjut', ['bold' => true]) . pkP('{{rtl}}');
        $x .= pkP('PIC Tindak Lanjut: {{pic}}', ['after' => 1]) . pkP('Batas Waktu Tindak Lanjut: {{batas}}');
    } elseif ($jenis === 'bukti_solusi') {
        $x .= pkP('Kendala :', ['bold' => true, 'keep' => true]);
        foreach (['{{#kendala_poin}}', '{{no_teks}}', '{{/kendala_poin}}'] as $l) $x .= pkP($l, ['after' => 2]);
        $x .= pkP('Solusi :', ['bold' => true, 'before' => 6, 'keep' => true]);
        foreach (['{{#solusi_poin}}', '{{no_teks}}', '{{@foto}}', '{{/solusi_poin}}'] as $l) $x .= pkP($l, ['after' => 2]);
    } else {
        $x .= pkP('Laporan Pelaksanaan Tindak Lanjut Monitoring Kinerja', ['bold' => true, 'keep' => true]);
        $x .= pkP('Aksi Tindak Lanjut :', ['bold' => true, 'keep' => true]);
        foreach (['{{#rtl_poin}}', '{{no_teks}}', '{{/rtl_poin}}'] as $l) $x .= pkP($l, ['after' => 2]);
        $x .= pkP('PIC Tindak Lanjut: {{pic}}', ['after' => 1]) . pkP('Batas Waktu Tindak Lanjut: {{batas}}', ['after' => 1]) . pkP('Progres Pelaksanaan: {{progres}}%');
        $x .= pkP('Bukti Tindak Lanjut :', ['bold' => true, 'before' => 6, 'keep' => true]);
        $x .= pkP('Tindak lanjut tersebut telah dilaksanakan pada Triwulan {{tw_laksana}} {{tahun_laksana}}.');
        foreach (['{{#ro}}', '{{narasi}}', '{{@foto}}', '{{/ro}}'] as $l) $x .= pkP($l, ['after' => 2]);
        $x .= pkP('Tautan bukti: {{link_tl}}');
    }
    $blank = __DIR__ . '/../tools/notula/template/blank_dokumen_sumber.docx';
    copy($blank, $out);
    $zip = new ZipArchive(); $zip->open($out);
    $xml = (string)$zip->getFromName('word/document.xml');
    $pos = strpos($xml, '<w:body>') + 8;
    $zip->addFromString('word/document.xml', substr($xml, 0, $pos) . $x . substr($xml, $pos));
    $zip->close();
}
