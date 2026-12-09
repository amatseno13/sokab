<?php
/**
 * SOKAB — Notula Rapat Perjanjian Kinerja (PK) per tahun, dibangun dari nol di atas template kosong.
 * Isi per IKU mengikuti notula PK resmi: tabel ringkas, dasar hitung target (y = n/N × 100%), daftar n dan N,
 * target IKU triwulanan, plus narasi (Definisi, Metode, Alasan Logis) bila diisi di Target PK Triwulanan.
 * Data masuk lewat $data (disusun api/notula_api.php, aksi generate_notula_pk).
 */

const PK_W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

function pkEsc(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

/** Angka gaya Indonesia: koma desimal, nol di belakang dibuang. */
function pkAngka($v): string {
    if ($v === null || $v === '') return 'n/a';
    $s = rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',');
    return $s === '' ? '0' : $s;
}

function pkRun(string $t, array $o = []): string {
    $sz = (int)round(($o['size'] ?? 11) * 2);
    return '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>' . (!empty($o['bold']) ? '<w:b/>' : '')
         . (!empty($o['italic']) ? '<w:i/>' : '') . '<w:sz w:val="' . $sz . '"/><w:szCs w:val="' . $sz . '"/></w:rPr>'
         . '<w:t xml:space="preserve">' . pkEsc($t) . '</w:t></w:r>';
}

function pkP(string $t, array $o = []): string {
    $pPr = '<w:pPr><w:spacing w:before="' . (int)(($o['before'] ?? 0) * 20) . '" w:after="' . (int)(($o['after'] ?? 4) * 20) . '"/>'
         . (isset($o['indent']) ? '<w:ind w:left="' . (int)($o['indent'] * 567) . '" w:hanging="' . (int)(($o['hang'] ?? 0) * 567) . '"/>' : '')
         . (isset($o['align']) ? '<w:jc w:val="' . $o['align'] . '"/>' : '')
         . (!empty($o['keep']) ? '<w:keepNext/>' : '') . (!empty($o['break']) ? '<w:pageBreakBefore/>' : '') . '</w:pPr>';
    return '<w:p>' . $pPr . ($t === '' ? '' : pkRun($t, $o)) . '</w:p>';
}

/** Rumus y = n/N × 100% = hasil% (OMML, tampil sebagai pecahan di Word). */
function pkRumus($n, $N, string $hasil): string {
    $r = fn($t) => '<m:r><m:t>' . pkEsc($t) . '</m:t></m:r>';
    return '<w:p><w:pPr><w:spacing w:after="80"/><w:jc w:val="left"/></w:pPr><m:oMath>' . $r('y=')
        . '<m:f><m:num>' . $r(pkAngka($n)) . '</m:num><m:den>' . $r(pkAngka($N)) . '</m:den></m:f>'
        . $r('×100%=' . $hasil . '%') . '</m:oMath></w:p>';
}

/** Daftar bernomor dari teks satu-baris-satu-butir. */
function pkDaftar(string $teks, int $indent = 1): string {
    $out = ''; $no = 0;
    foreach (preg_split('/\r\n|\r|\n/', $teks) as $l) {
        $l = trim($l);
        if ($l === '') continue;
        $out .= pkP((++$no) . '. ' . $l, ['indent' => $indent, 'hang' => 0.6, 'after' => 1]);
    }
    return $out;
}

function pkTabel(array $baris, array $lebar, bool $judul = true, bool $garis = true): string {
    $b = $garis ? '<w:tblBorders>' . implode('', array_map(fn($s) => "<w:$s w:val=\"single\" w:sz=\"4\" w:color=\"000000\"/>", ['top','left','bottom','right','insideH','insideV'])) . '</w:tblBorders>' : '';
    $x = '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($lebar) . '" w:type="dxa"/>' . $b . '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="80" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'
       . implode('', array_map(fn($w) => '<w:gridCol w:w="' . $w . '"/>', $lebar)) . '</w:tblGrid>';
    foreach ($baris as $i => $kol) {
        $x .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        foreach ($kol as $j => $t) {
            $x .= '<w:tc><w:tcPr><w:tcW w:w="' . $lebar[$j] . '" w:type="dxa"/>' . ($judul && $i === 0 ? '<w:shd w:val="clear" w:color="auto" w:fill="D9D9D9"/>' : '') . '</w:tcPr>'
                . pkP((string)$t, ['bold' => $judul && $i === 0, 'size' => 10, 'after' => 2, 'align' => ($judul && $i === 0) ? 'center' : null]) . '</w:tc>';
        }
        $x .= '</w:tr>';
    }
    return $x . '</w:tbl>' . pkP('', ['after' => 4]);
}

function pkRomawi(int $n): string {
    $r = ''; foreach ([1000=>'M',900=>'CM',500=>'D',400=>'CD',100=>'C',90=>'XC',50=>'L',40=>'XL',10=>'X',9=>'IX',5=>'V',4=>'IV',1=>'I'] as $v => $s) { while ($n >= $v) { $r .= $s; $n -= $v; } }
    return $r;
}

/** Blok satu IKU. */
function pkBlokIku(array $i, int $no, int $tahun): string {
    $pct   = $i['jenis_satuan'] === '%';
    $satuan = (string)$i['satuan'];
    $x = pkP(pkRomawi($no) . '. ' . $i['nama'], ['bold' => true, 'before' => 12, 'keep' => true, 'break' => $no > 1]);
    $x .= pkP('Sasaran : ' . (string)($i['sasaran_nama'] ?? ''), ['keep' => true]);

    $x .= pkTabel([
        ['Target Renstra ' . ($tahun - 1), 'Target PK Tahun ' . ($tahun - 1), 'Satuan', 'Realisasi ' . ($tahun - 1), 'Target Reviu ' . $tahun, 'Target PK ' . $tahun],
        [$i['target_renstra'] !== null && $i['target_renstra'] !== '' ? $i['target_renstra'] : 'n/a', $i['target_lalu'] ?? 'n/a', $satuan,
         $i['realisasi_lalu'] ?? 'n/a', pkAngka($i['target']), pkAngka($i['target'])],
    ], [1560, 1560, 1300, 1560, 1560, 1560]);

    $x .= pkP('Dasar Hitung Penetapan Target PK ' . $tahun, ['bold' => true, 'keep' => true]);
    if (trim((string)$i['definisi']) !== '') {
        $x .= pkP('Definisi', ['bold' => true, 'keep' => true]) . pkP(trim($i['definisi']), ['align' => 'both']);
    }

    $x .= pkP('Metode Penghitungan Indikator', ['bold' => true, 'keep' => true]);
    if ($pct) {
        $x .= '<w:p><w:pPr><w:spacing w:after="80"/></w:pPr><m:oMath><m:r><m:t>y=</m:t></m:r><m:f><m:num><m:r><m:t>n</m:t></m:r></m:num><m:den><m:r><m:t>N</m:t></m:r></m:den></m:f><m:r><m:t>×100%</m:t></m:r></m:oMath></w:p>';
        $x .= pkP('Keterangan:', ['after' => 1])
            . pkP('y : ' . $i['nama'], ['indent' => 1, 'hang' => 1, 'after' => 1])
            . pkP('n : ' . (string)$i['x_label'], ['indent' => 1, 'hang' => 1, 'after' => 1])
            . pkP('N : ' . (string)$i['y_label'], ['indent' => 1, 'hang' => 1]);
    }
    if (trim((string)$i['metode']) !== '') $x .= pkP(trim($i['metode']), ['align' => 'both']);
    elseif (!$pct) $x .= pkP('Nilai indikator ' . $i['nama'] . ' dinyatakan dalam ' . $satuan . '.');

    // Target tahun ini
    $x .= pkP('Target ' . $tahun, ['bold' => true, 'keep' => true]);
    $iv = $i['tw']['IV'] ?? null;
    if ($pct && $iv && $iv['x'] !== null && $iv['y'] !== null) {
        $hasil = (float)$iv['y'] > 0 ? pkAngka((float)$iv['x'] / (float)$iv['y'] * 100) : '0';
        $x .= pkP('Target ' . $tahun . ' diperoleh dari ' . $i['x_label'] . ' dibagi ' . $i['y_label'] . ' dikalikan 100%.', ['align' => 'both'])
            . pkP('dengan dasar hitung:', ['after' => 1]) . pkRumus($iv['x'], $iv['y'], $hasil)
            . pkP('dimana n = ' . pkAngka($iv['x']) . (trim((string)$iv['daftar_x']) !== '' ? ', yaitu sebagai berikut.' : ''), ['after' => 1]) . pkDaftar((string)$iv['daftar_x'])
            . pkP('dan N = ' . pkAngka($iv['y']) . (trim((string)$iv['daftar_y']) !== '' ? ', yaitu sebagai berikut.' : ''), ['before' => 4, 'after' => 1]) . pkDaftar((string)$iv['daftar_y']);
    } else {
        $x .= pkP('Target ' . $tahun . ' ditetapkan sebesar ' . pkAngka($i['target']) . ' ' . $satuan . '.');
    }

    if (trim((string)$i['alasan_logis']) !== '') {
        $x .= pkP('Alasan Logis', ['bold' => true, 'keep' => true, 'before' => 4]) . pkP(trim($i['alasan_logis']), ['align' => 'both']);
    }

    // Target per triwulan (kumulatif)
    $x .= pkP('Target IKU Triwulanan', ['bold' => true, 'keep' => true, 'before' => 4]);
    foreach (['I', 'II', 'III', 'IV'] as $t) {
        $d = $i['tw'][$t] ?? null;
        if ($pct) {
            if (!$d || $d['x'] === null || $d['y'] === null) { $x .= pkP("• Triwulan $t target (kumulatif) = belum ditetapkan", ['indent' => 0.6, 'hang' => 0.6, 'after' => 1]); continue; }
            $hasil = (float)$d['y'] > 0 ? (float)$d['x'] / (float)$d['y'] * 100 : 0;
            if ((float)$d['x'] == 0.0) { $x .= pkP("• Triwulan $t target (kumulatif) = 0", ['indent' => 0.6, 'hang' => 0.6, 'after' => 1]); continue; }
            $x .= pkP("• Triwulan $t target (kumulatif) = " . pkAngka($hasil) . '% dengan penghitungan sebagai berikut.', ['indent' => 0.6, 'hang' => 0.6, 'after' => 1, 'keep' => true])
                . pkRumus($d['x'], $d['y'], pkAngka($hasil))
                . pkP('Dengan publikasi/laporan sebagai berikut.', ['after' => 1]) . pkDaftar((string)$d['daftar_x']);
        } else {
            $x .= pkP("• Triwulan $t target (kumulatif) = " . ($d && $d['nilai'] !== null ? pkAngka($d['nilai']) . ' ' . $satuan : 'belum ditetapkan'), ['indent' => 0.6, 'hang' => 0.6, 'after' => 1]);
        }
    }
    return $x;
}

/**
 * @param array $data tahun, jenis ('penetapan'|'reviu'), agenda[hari_tanggal,waktu,tempat,pimpinan,kepala_satker,notulis,tempat_tanggal_ttd],
 *                    penyampaian (teks, satu butir per baris), satker, iku[] (lihat pkBlokIku)
 */
function buatNotulaPkDocx(array $data, string $templateKosong, string $output): void {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP "zip" tidak aktif.');
    if (!copy($templateKosong, $output)) throw new RuntimeException('Gagal menyalin template.');
    $zip = new ZipArchive();
    if ($zip->open($output) !== true) throw new RuntimeException('Gagal membuka .docx.');

    $tahun = (int)$data['tahun'];
    $jenis = ($data['jenis'] ?? 'penetapan') === 'reviu' ? 'REVIU' : 'PENETAPAN TARGET';
    $a = $data['agenda'] ?? [];
    $satker = strtoupper((string)($data['satker'] ?? (defined('SATKER_NAMA') ? SATKER_NAMA : 'Satker')));

    $x  = pkP("NOTULA RAPAT $jenis PERJANJIAN KINERJA", ['bold' => true, 'align' => 'center', 'size' => 13, 'after' => 0]);
    $x .= pkP("TAHUN $tahun", ['bold' => true, 'align' => 'center', 'size' => 13, 'after' => 0]);
    $x .= pkP("SATUAN KERJA: $satker", ['bold' => true, 'align' => 'center', 'after' => 10]);
    $x .= pkTabel([
        ['Agenda Pembahasan', 'Pembahasan ' . ($jenis === 'REVIU' ? 'Reviu' : 'Penetapan Target') . " Perjanjian Kinerja $tahun"],
        ['Hari/Tanggal', (string)($a['hari_tanggal'] ?? '-')],
        ['Waktu', (string)($a['waktu'] ?? '-')],
        ['Tempat', (string)($a['tempat'] ?? '-')],
        ['Pimpinan Rapat', (string)($a['pimpinan'] ?? '-')],
    ], [2600, 7000], false);

    $pen = trim((string)($data['penyampaian'] ?? ''));
    if ($pen !== '') {
        $x .= pkP('Penyampaian ' . (string)($a['pimpinan'] ?? 'Kepala Satker'), ['bold' => true, 'keep' => true]);
        foreach (preg_split('/\r\n|\r|\n/', $pen) as $l) if (trim($l) !== '') $x .= pkP('• ' . trim($l), ['indent' => 0.6, 'hang' => 0.6, 'after' => 2, 'align' => 'both']);
    }
    $x .= pkP("Pembahasan " . ($jenis === 'REVIU' ? 'Reviu' : 'Penetapan Target') . " Perjanjian Kinerja $satker Tahun $tahun", ['bold' => true, 'before' => 8]);

    foreach ($data['iku'] as $n => $i) $x .= pkBlokIku($i, $n + 1, $tahun);

    $x .= pkP('', ['after' => 12]) . pkTabel([[
        "Mengetahui,\nKepala Satker\n\n\n\n" . (string)($a['kepala_satker'] ?? 'xxx'),
        (string)($a['tempat_tanggal_ttd'] ?? 'Tempat, Tanggal') . "\nNotulis\n\n\n\n" . (string)($a['notulis'] ?? 'xxx'),
    ]], [4800, 4800], false, false);
    // baris baru di sel (\n) → paragraf terpisah
    $x = preg_replace_callback('/<w:t xml:space="preserve">([^<]*\n[^<]*)<\/w:t>/u', fn($m) =>
        '<w:t xml:space="preserve">' . implode('</w:t><w:br/><w:t xml:space="preserve">', explode("\n", $m[1])) . '</w:t>', $x);

    $xml = $zip->getFromName('word/document.xml');
    $pos = strpos($xml, '<w:body>') + strlen('<w:body>');
    $xml = substr($xml, 0, $pos) . $x . substr($xml, $pos);
    $zip->addFromString('word/document.xml', $xml);
    $zip->close();
}
