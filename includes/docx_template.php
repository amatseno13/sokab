<?php
/**
 * SOKAB — pengisi template Word berpenanda (PHP murni: ZipArchive + DOM).
 *
 * Penanda di dokumen Word (diketik biasa, boleh diformat):
 *   {{nama}}                    nilai teks (baris baru dalam nilai jadi baris baru Word)
 *   {{#blok}} ... {{/blok}}     ulangi bagian di antaranya untuk tiap butir daftar `blok`.
 *                               Penanda buka/tutup berdiri sendiri di satu paragraf, atau di satu baris tabel
 *                               (baris itu diulang), atau masing-masing di satu baris tabel (baris di antaranya diulang).
 *   {{@foto}}                   di satu paragraf sendiri: sisipkan gambar dari daftar `foto` (path + keterangan)
 * Di dalam blok, nama dicari di butirnya dulu, lalu di lingkup luar.
 *
 * tmplIsi()     isi template dengan data → berkas .docx
 * tmplPindai()  daftar penanda yang dipakai template (untuk pemeriksaan tanpa mengisi)
 */

const TM_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
const TM_RE = '/\{\{\s*([#\/@]?)\s*([A-Za-z0-9_]+)\s*\}\}/';

function tmTeks(DOMNode $n): string {
    $o = '';
    foreach (tmXp($n->ownerDocument)->query('.//w:t', $n) as $t) $o .= $t->nodeValue;
    return $o;
}
function tmXp(DOMDocument $d): DOMXPath { $x = new DOMXPath($d); $x->registerNamespace('w', TM_W); return $x; }

/** Word sering memecah "{{nama}}" ke beberapa run: gabungkan teks paragraf ke run pertama bila ada penanda. */
function tmGabung(DOMElement $p): void {
    if (strpos(tmTeks($p), '{{') === false) return;
    $x = tmXp($p->ownerDocument);
    $ts = $x->query('.//w:t', $p);
    if ($ts->length < 2) return;
    $semua = ''; foreach ($ts as $t) $semua .= $t->nodeValue;
    $pertama = true;
    foreach ($ts as $t) { $t->nodeValue = $pertama ? $semua : ''; if ($pertama) $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve'); $pertama = false; }
}

/** Butir daftar untuk blok: daftar (list) → tiap elemen; true → satu butir kosong; lainnya → tidak ada. */
function tmButir($scope, string $nama): array {
    $v = $scope[$nama] ?? null;
    if (is_array($v)) return array_values(array_map(fn($b) => is_array($b) ? $b : ['nilai' => $b], $v));
    return $v === true ? [[]] : [];
}

/** Penanda tunggal di satu paragraf/baris: ['#'|'/'|'@', nama] atau null. */
function tmPenandaTunggal(DOMNode $n): ?array {
    $t = trim(tmTeks($n));
    return preg_match('/^\{\{\s*([#\/@])\s*([A-Za-z0-9_]+)\s*\}\}$/', $t, $m) ? [$m[1], $m[2]] : null;
}
/** Satu baris tabel: {{#nama}} ... {{/nama}} dalam baris yang sama. */
function tmBarisBlok(DOMNode $tr): ?string {
    $t = tmTeks($tr);
    return preg_match('/\{\{\s*#\s*([A-Za-z0-9_]+)\s*\}\}/', $t, $m) && preg_match('/\{\{\s*\/\s*' . preg_quote($m[1], '/') . '\s*\}\}/', $t) ? $m[1] : null;
}

class TmKonteks {
    public array $tak_ada = [];      // nama penanda yang tidak ada di data
    public array $masalah = [];      // masalah struktur (blok tak tertutup, dst.)
    public int $gambar_ok = 0;
    public array $gambar_gagal = [];
    public ?DOMDocument $doc = null;
    public ZipArchive $zip;
    public string $rels = '';
    public int $rid;
    public int $img = 1;
}

function tmCari(array $scope, string $nama) { return array_key_exists($nama, $scope) ? $scope[$nama] : null; }

function tmIsiSkalar(DOMElement $p, array $scope, TmKonteks $k): void {
    if (strpos(tmTeks($p), '{{') === false) return;
    tmGabung($p);
    $x = tmXp($p->ownerDocument);
    $ts = $x->query('.//w:t', $p);
    foreach ($ts as $t) {
        if (strpos($t->nodeValue, '{{') === false) continue;
        $nilai = null;
        $baru = preg_replace_callback(TM_RE, function ($m) use ($scope, $k, &$nilai) {
            if ($m[1] !== '') { $k->masalah[] = 'Penanda {{' . $m[1] . $m[2] . '}} harus berdiri sendiri di satu paragraf atau baris tabel.'; return ''; }
            if (!array_key_exists($m[2], $scope)) { $k->tak_ada[$m[2]] = true; return ''; }
            $v = $scope[$m[2]];
            return is_array($v) ? '' : (string)$v;
        }, $t->nodeValue);
        $baris = preg_split('/\r\n|\r|\n/', $baru);
        $t->nodeValue = $baris[0];
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $run = $t->parentNode;
        for ($i = 1; $i < count($baris); $i++) {
            $run->appendChild($t->ownerDocument->createElementNS(TM_W, 'w:br'));
            $nt = $t->ownerDocument->createElementNS(TM_W, 'w:t', $baris[$i]);
            $nt->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $run->appendChild($nt);
        }
    }
}

/** Paragraf gambar (+ keterangan) dari daftar foto [path, keterangan]. */
function tmParaGambar(DOMDocument $doc, array $foto, TmKonteks $k): array {
    $hasil = [];
    foreach ($foto as $f) {
        $path = (string)($f['path'] ?? '');
        $ukuran = $path !== '' && is_file($path) ? @getimagesize($path) : false;
        $ext = $ukuran ? ['image/jpeg' => 'jpeg', 'image/png' => 'png'][$ukuran['mime'] ?? ''] ?? null : null;
        if (!$ext) { $k->gambar_gagal[] = $path ?: '(kosong)'; continue; }
        [$w, $h] = $ukuran;
        $rid = 'rId' . $k->rid++;
        $nama = 'tm_image' . $k->img . '.' . $ext;
        $k->zip->addFromString('word/media/' . $nama, file_get_contents($path));
        $k->rels .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $nama . '"/>';
        $cx = (int)round(11.0 * 360000); $cy = (int)round($cx * $h / $w);
        if ($cy > (int)(11.0 * 360000)) { $cy = (int)(11.0 * 360000); $cx = (int)round($cy * $w / $h); }
        $id = $k->img++;
        $xml = '<w:p xmlns:w="' . TM_W . '"><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:drawing xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="' . (5000 + $id) . '" name="Picture ' . $id . '"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:nvPicPr><pic:cNvPr id="' . (5000 + $id) . '" name="Picture ' . $id . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
        $ket = trim((string)($f['keterangan'] ?? ''));
        $xml .= '<w:p xmlns:w="' . TM_W . '"><w:pPr><w:jc w:val="center"/></w:pPr>' . ($ket !== '' ? '<w:r><w:rPr><w:sz w:val="17"/></w:rPr><w:t xml:space="preserve">' . htmlspecialchars($ket, ENT_XML1) . '</w:t></w:r>' : '') . '</w:p>';
        $tmp = new DOMDocument();
        $tmp->loadXML('<r xmlns:w="' . TM_W . '">' . str_replace(' xmlns:w="' . TM_W . '"', '', $xml) . '</r>');
        foreach ($tmp->documentElement->childNodes as $c) $hasil[] = $doc->importNode($c, true);   // importNode: tetap hidup setelah $tmp dibuang
        $k->gambar_ok++;
    }
    return $hasil;
}

/** Proses daftar node bersaudara; kembalikan daftar node hasil (terlepas dari pohon). */
function tmDaftar(array $nodes, array $scope, TmKonteks $k): array {
    $hasil = [];
    $n = count($nodes);
    for ($i = 0; $i < $n; $i++) {
        $node = $nodes[$i];
        if (!($node instanceof DOMElement) || $node->namespaceURI !== TM_W) { $hasil[] = $node; continue; }
        $nama = $node->localName;

        if ($nama === 'p' || $nama === 'tr') {
            if ($nama === 'p') tmGabung($node);
            $tp = $nama === 'tr' ? null : tmPenandaTunggal($node);
            if ($nama === 'tr') { foreach (tmXp($node->ownerDocument)->query('.//w:p', $node) as $pp) tmGabung($pp); $tp = tmPenandaTunggal($node); }

            if ($tp && $tp[0] === '#') {                      // blok beberapa paragraf/baris
                $dalam = []; $depth = 1; $j = $i + 1;
                for (; $j < $n; $j++) {
                    $m = $nodes[$j] instanceof DOMElement && in_array($nodes[$j]->localName, ['p', 'tr'], true) ? tmPenandaTunggal($nodes[$j]) : null;
                    if ($m && $m[1] === $tp[1]) { $depth += $m[0] === '#' ? 1 : ($m[0] === '/' ? -1 : 0); if ($depth === 0) break; }
                    $dalam[] = $nodes[$j];
                }
                if ($j >= $n) { $k->masalah[] = "Blok {{#{$tp[1]}}} tidak ditutup dengan {{/{$tp[1]}}}."; $i = $n; break; }
                foreach (tmButir($scope, $tp[1]) as $butir) {
                    $klon = array_map(fn($d) => $d->cloneNode(true), $dalam);
                    foreach (tmDaftar($klon, $butir + $scope, $k) as $h) $hasil[] = $h;
                }
                if (!array_key_exists($tp[1], $scope)) $k->tak_ada[$tp[1]] = true;
                $i = $j; continue;
            }
            if ($tp && $tp[0] === '/') { $k->masalah[] = "Penutup {{/{$tp[1]}}} tanpa pembuka."; continue; }
            if ($tp && $tp[0] === '@' && $nama === 'p') {    // gambar
                $foto = $scope[$tp[1]] ?? null;
                if (!array_key_exists($tp[1], $scope)) $k->tak_ada[$tp[1]] = true;
                foreach (tmParaGambar($node->ownerDocument, is_array($foto) ? $foto : [], $k) as $g) $hasil[] = $g;
                continue;
            }
            if ($nama === 'tr' && ($blok = tmBarisBlok($node))) {   // satu baris: {{#x}} ... {{/x}}
                foreach (tmButir($scope, $blok) as $butir) {
                    $klon = $node->cloneNode(true);
                    foreach (tmXp($klon->ownerDocument)->query('.//w:t', $klon) as $t)
                        $t->nodeValue = preg_replace('/\{\{\s*[#\/]\s*' . preg_quote($blok, '/') . '\s*\}\}/', '', $t->nodeValue);
                    tmKontainer($klon, $butir + $scope, $k);
                    $hasil[] = $klon;
                }
                if (!array_key_exists($blok, $scope)) $k->tak_ada[$blok] = true;
                continue;
            }
            if ($nama === 'p') { tmIsiSkalar($node, $scope, $k); $hasil[] = $node; continue; }
            tmKontainer($node, $scope, $k); $hasil[] = $node; continue;   // baris biasa: proses sel-selnya
        }
        if (in_array($nama, ['tbl', 'tc', 'sdt', 'sdtContent'], true)) { tmKontainer($node, $scope, $k); $hasil[] = $node; continue; }
        $hasil[] = $node;
    }
    return $hasil;
}

/** Proses anak-anak sebuah elemen di tempat (properti seperti tblPr/tcPr/sectPr dibiarkan). */
function tmKontainer(DOMElement $el, array $scope, TmKonteks $k): void {
    $tetap = ['tblPr', 'tblGrid', 'tcPr', 'trPr', 'sectPr', 'sdtPr', 'sdtEndPr', 'pPr'];
    $proses = []; $awal = []; $akhir = [];
    foreach (iterator_to_array($el->childNodes) as $c) {
        if ($c instanceof DOMElement && $c->namespaceURI === TM_W && in_array($c->localName, $tetap, true)) { if (empty($proses)) $awal[] = $c; else $akhir[] = $c; }
        else $proses[] = $c;
    }
    foreach ($proses as $c) $el->removeChild($c);
    $baru = tmDaftar($proses, $scope, $k);
    $sect = null;
    foreach ($akhir as $a) if ($a->localName === 'sectPr') $sect = $a;
    foreach ($baru as $b) { $sect ? $el->insertBefore($b, $sect) : $el->appendChild($b); }
}

/**
 * Isi template. $scopes = satu lingkup data, atau daftar lingkup (tiap lingkup = satu salinan isi template, dipisah halaman baru).
 * @return array [gambar_ok, gambar_gagal, tak_ada[], masalah[]]
 */
function tmplIsi(string $template, array $scopes, string $output): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP "zip" tidak aktif.');
    if (!copy($template, $output)) throw new RuntimeException('Gagal menyalin template.');
    $zip = new ZipArchive();
    if ($zip->open($output) !== true) throw new RuntimeException('Template bukan berkas .docx yang valid.');
    $doc = new DOMDocument(); $doc->preserveWhiteSpace = true;
    if (!$doc->loadXML((string)$zip->getFromName('word/document.xml'), LIBXML_PARSEHUGE)) throw new RuntimeException('document.xml tidak terbaca.');

    $k = new TmKonteks(); $k->doc = $doc; $k->zip = $zip;
    $relsXml = (string)$zip->getFromName('word/_rels/document.xml.rels');
    $maks = 0; if (preg_match_all('/Id="rId(\d+)"/', $relsXml, $mm)) $maks = max(array_map('intval', $mm[1]));
    $k->rid = $maks + 1;

    $body = $doc->getElementsByTagNameNS(TM_W, 'body')->item(0);
    if (!$body) throw new RuntimeException('Struktur dokumen tidak sesuai (body tidak ada).');
    if (!isset($scopes[0]) || !is_array($scopes[0])) $scopes = [$scopes];

    $sect = null; $model = [];
    foreach (iterator_to_array($body->childNodes) as $c) {
        if ($c instanceof DOMElement && $c->localName === 'sectPr') $sect = $c; else $model[] = $c;
    }
    foreach ($model as $c) $body->removeChild($c);

    foreach ($scopes as $no => $scope) {
        if ($no > 0) { $br = $doc->createDocumentFragment(); $br->appendXML('<w:p xmlns:w="' . TM_W . '"><w:r><w:br w:type="page"/></w:r></w:p>'); $sect ? $body->insertBefore($br, $sect) : $body->appendChild($br); }
        $klon = array_map(fn($c) => $c->cloneNode(true), $model);
        foreach (tmDaftar($klon, $scope, $k) as $h) { $sect ? $body->insertBefore($h, $sect) : $body->appendChild($h); }
    }

    $zip->addFromString('word/document.xml', $doc->saveXML());
    if ($k->rels !== '') $zip->addFromString('word/_rels/document.xml.rels', str_replace('</Relationships>', $k->rels . '</Relationships>', $relsXml));
    if ($k->gambar_ok) {   // pastikan tipe gambar terdaftar
        $ct = (string)$zip->getFromName('[Content_Types].xml');
        foreach (['png' => 'image/png', 'jpeg' => 'image/jpeg'] as $e => $mime)
            if (stripos($ct, 'Extension="' . $e . '"') === false) $ct = str_replace('</Types>', '<Default Extension="' . $e . '" ContentType="' . $mime . '"/></Types>', $ct);
        $zip->addFromString('[Content_Types].xml', ltrim($ct));
    }
    $zip->close();
    return ['gambar_ok' => $k->gambar_ok, 'gambar_gagal' => $k->gambar_gagal, 'tak_ada' => array_keys($k->tak_ada), 'masalah' => array_values(array_unique($k->masalah))];
}

/**
 * Pindai template tanpa mengisi: daftar penanda per jenis, dan masalah struktur (blok tak seimbang).
 * @return array [penanda => [[jenis, nama, jalur(blok induk)]...], masalah[]]
 */
function tmplPindai(string $template): array {
    $zip = new ZipArchive();
    if ($zip->open($template) !== true) throw new RuntimeException('Bukan berkas .docx yang valid.');
    $doc = new DOMDocument(); $doc->preserveWhiteSpace = true;
    if (!$doc->loadXML((string)$zip->getFromName('word/document.xml'), LIBXML_PARSEHUGE)) throw new RuntimeException('document.xml tidak terbaca.');
    $zip->close();
    $penanda = []; $masalah = []; $stack = [];
    foreach (tmXp($doc)->query('//w:p') as $p) {
        $teks = tmTeks($p);
        if (strpos($teks, '{{') === false) continue;
        if (preg_match_all(TM_RE, $teks, $ms, PREG_SET_ORDER)) foreach ($ms as $m) {
            [$_, $j, $nama] = $m;
            if ($j === '#') { $penanda[] = ['#', $nama, implode('/', $stack)]; $stack[] = $nama; }
            elseif ($j === '/') {
                if (!$stack || end($stack) !== $nama) $masalah[] = "Penutup {{/$nama}} tidak cocok dengan pembuka" . ($stack ? " (yang terbuka: {{#" . end($stack) . "}})" : ' (tidak ada blok terbuka)') . '.';
                else array_pop($stack);
            } else $penanda[] = [$j === '@' ? '@' : '', $nama, implode('/', $stack)];
        }
        // sisa "{{" yang tidak membentuk penanda utuh (salah ketik)
        $sisa = preg_replace(TM_RE, '', $teks);
        if (strpos($sisa, '{{') !== false || strpos($sisa, '}}') !== false) $masalah[] = 'Ada "{{" atau "}}" yang tidak membentuk penanda utuh di: "' . mb_substr(trim($teks), 0, 60) . '…"';
    }
    foreach ($stack as $s) $masalah[] = "Blok {{#$s}} tidak ditutup dengan {{/$s}}.";
    return ['penanda' => $penanda, 'masalah' => array_values(array_unique($masalah))];
}
