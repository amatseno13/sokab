<?php
/**
 * SOKAB — IKU per tahun.
 * Daftar IKU (nama, target, alokasi TW, label X/Y, urutan) mengikuti Perjanjian Kinerja tiap tahun: tabel ck_iku_tahun.
 * Tahun yang belum punya baris di sana memakai ck_iku_master (katalog lama), jadi tidak ada yang rusak sebelum tahun itu disiapkan.
 */

$IKU_TAHUN_ADA = [];

const IKU_KOLOM = 'kode, nama, sasaran_kode, sasaran_nama, tujuan_nama, jenis_iku, jenis_periode, jenis_satuan, target, satuan,
    alokasi_tw1, alokasi_tw2, alokasi_tw3, alokasi_tw4, has_xy, x_label, y_label, x_default, y_default, pic_default, row_order';

/** Apakah tahun ini sudah punya daftar IKU sendiri? */
function ikuTahunAda(PDO $db, int $tahun): bool {
    global $IKU_TAHUN_ADA;
    $cache = &$IKU_TAHUN_ADA;
    if (!isset($cache[$tahun])) {
        try {
            $st = $db->prepare("SELECT 1 FROM ck_iku_tahun WHERE tahun = ? LIMIT 1");
            $st->execute([$tahun]);
            $cache[$tahun] = (bool)$st->fetchColumn();
        } catch (PDOException $e) { $cache[$tahun] = false; }   // sql/ck_iku_tahun.sql belum dijalankan
    }
    return $cache[$tahun];
}

/** Sumber IKU untuk klausa FROM ("... FROM {sumber} m"): bentuknya sama dengan ck_iku_master. */
function ikuSumber(PDO $db, int $tahun): string {
    return ikuTahunAda($db, $tahun)
        ? '(SELECT ' . IKU_KOLOM . ' FROM ck_iku_tahun WHERE tahun = ' . $tahun . ')'
        : 'ck_iku_master';
}

/** Tahun dari periode_id. */
function tahunPeriode(PDO $db, int $periode_id): int {
    $st = $db->prepare("SELECT tahun FROM ck_periode WHERE id = ?");
    $st->execute([$periode_id]);
    return (int)$st->fetchColumn();
}

/** Satu IKU pada satu tahun (atau null). */
function ikuBaris(PDO $db, int $tahun, string $kode): ?array {
    $st = $db->prepare('SELECT * FROM ' . ikuSumber($db, $tahun) . ' m WHERE m.kode = ?');
    $st->execute([$kode]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Semua IKU satu tahun, berurutan. */
function ikuDaftar(PDO $db, int $tahun): array {
    return $db->query('SELECT * FROM ' . ikuSumber($db, $tahun) . ' m ORDER BY m.row_order')->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Pastikan tahun punya daftar IKU sendiri; bila belum, salin dari tahun $dari (atau katalog/tahun terdekat sebelumnya).
 * @return int jumlah IKU yang disalin (0 bila sudah ada)
 */
function ikuSiapkanTahun(PDO $db, int $tahun, ?int $dari = null): int {
    if (ikuTahunAda($db, $tahun)) return 0;
    $sumber = $dari !== null ? ikuSumber($db, $dari) : 'ck_iku_master';
    $n = $db->exec("INSERT INTO ck_iku_tahun (tahun, " . IKU_KOLOM . ") SELECT $tahun, " . IKU_KOLOM . " FROM $sumber m");
    unset($GLOBALS['IKU_TAHUN_ADA'][$tahun]);
    return (int)$n;
}
