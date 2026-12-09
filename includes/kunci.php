<?php
/**
 * SOKAB — kunci entry capaian oleh admin (tabel ck_kunci).
 * Dikunci per periode (iku_kode '') atau per IKU. Admin tidak pernah terblokir; non-admin ditolak mengubah.
 */

/** 'periode' | 'iku' | null — mengapa entri ini terkunci (null = bebas). Tabel belum ada → tidak terkunci. */
function kunciPeriksa(PDO $db, int $periode_id, string $kode = ''): ?string {
    try {
        $st = $db->prepare("SELECT iku_kode FROM ck_kunci WHERE periode_id = ? AND (iku_kode = '' OR iku_kode = ?) ORDER BY iku_kode = '' DESC LIMIT 1");
        $st->execute([$periode_id, $kode]);
        $r = $st->fetchColumn();
        return $r === false ? null : ($r === '' ? 'periode' : 'iku');
    } catch (PDOException $e) { return null; }
}

/** Hentikan permintaan ubah-data (JSON 403) bila terkunci dan pengguna bukan admin. */
function kunciTolak(PDO $db, int $periode_id, string $kode = ''): void {
    if (isAdmin()) return;
    $k = kunciPeriksa($db, $periode_id, $kode);
    if ($k) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => ($k === 'periode' ? 'Triwulan ini' : 'IKU ini') . ' dikunci oleh admin. Hubungi admin untuk membuka kunci.']);
        exit;
    }
}
