<?php

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\Response;
use App\Middleware\AuthMiddleware;
use App\Models\Menu;

final class AdminController {
    /** Ambil id_profil_penjual milik admin_penjual yang sedang login. */
    private static function profilStandId(int $userId): int {
        $stmt = Database::connection()->prepare(
            'SELECT id_profil_penjual FROM v_profil_penjual WHERE id_user = :u LIMIT 1'
        );
        $stmt->execute([':u' => $userId]);
        $profilId = (int) $stmt->fetchColumn();

        if ($profilId < 1) {
            Response::json(['ok' => false, 'message' => 'Profil stand untuk admin penjual tidak ditemukan.'], 403);
            exit;
        }

        return $profilId;
    }

    /** GET — Statistik harian stand via FN4 */
    public static function dashboard(): void {
        AuthMiddleware::handle('admin_penjual');
        $current  = AuthMiddleware::user();
        $userId   = (int) ($current['id'] ?? $current['id_user'] ?? 0);
        $profilId = self::profilStandId($userId);
        $tanggal  = (string) ($_GET['tanggal'] ?? date('Y-m-d'));

        $stmt = Database::connection()->prepare(
            'SELECT * FROM fn_ringkasan_dashboard_penjual(:p, :tgl)'
        );
        $stmt->execute([':p' => $profilId, ':tgl' => $tanggal]);

        Response::json([
            'ok'   => true,
            'data' => $stmt->fetch(\PDO::FETCH_ASSOC),
        ], 200);
    }

    /** GET — Rekap penjualan periode (FN6), per kategori (VW10), & transaksi (VW7) */
    public static function laporan(): void {
        AuthMiddleware::handle('admin_penjual');
        $current    = AuthMiddleware::user();
        $userId     = (int) ($current['id'] ?? $current['id_user'] ?? 0);
        $profilId   = self::profilStandId($userId);
        $tglMulai   = (string) ($_GET['mulai'] ?? date('Y-m-01'));
        $tglSelesai = (string) ($_GET['selesai'] ?? date('Y-m-d'));
        $pdo        = Database::connection();

        $rekapStmt = $pdo->prepare('SELECT * FROM fn_rekap_penjualan_periode(:p, :mulai, :selesai)');
        $rekapStmt->execute([':p' => $profilId, ':mulai' => $tglMulai, ':selesai' => $tglSelesai]);

        $katStmt = $pdo->prepare(
    "WITH penjualan_periode AS (
        SELECT
            p.id_kategori_produk,
            COALESCE(SUM(dt.jumlah), 0)::INT AS total_terjual,
            COALESCE(SUM(dt.sub_total), 0) AS total_omzet
        FROM transaksi t
        JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
        JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
        JOIN produk p ON p.id_produk = v.id_produk
        WHERE t.id_profil_penjual = :p
          AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
          AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN :mulai AND :selesai
        GROUP BY p.id_kategori_produk
    )
    SELECT
        vk.id_kategori_produk,
        vk.nama_kategori,
        vk.jumlah_produk,
        vk.total_stok,
        COALESCE(pp.total_terjual, 0) AS total_terjual,
        COALESCE(pp.total_omzet, 0) AS total_omzet
    FROM v_ringkasan_penjualan_kategori vk
    LEFT JOIN penjualan_periode pp ON pp.id_kategori_produk = vk.id_kategori_produk
    WHERE vk.id_profil_penjual = :p
    ORDER BY total_omzet DESC, vk.nama_kategori ASC"
);
$katStmt->execute([':p' => $profilId, ':mulai' => $tglMulai, ':selesai' => $tglSelesai]);

        $trxStmt = $pdo->prepare(
            "SELECT id_transaksi, kode_transaksi, tgl_transaksi, nama_pembeli,
                    total_produk, total_harga, status_transaksi, nama_metode, status_pembayaran
             FROM v_ringkasan_transaksi
             WHERE id_profil_penjual = :p
               AND (tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN :mulai AND :selesai
             ORDER BY tgl_transaksi DESC"
        );
        $trxStmt->execute([':p' => $profilId, ':mulai' => $tglMulai, ':selesai' => $tglSelesai]);

        Response::json([
            'ok'   => true,
            'data' => [
                'rekap_harian' => $rekapStmt->fetchAll(\PDO::FETCH_ASSOC),
                'per_kategori' => $katStmt->fetchAll(\PDO::FETCH_ASSOC),
                'transaksi'    => $trxStmt->fetchAll(\PDO::FETCH_ASSOC),
            ],
        ], 200);
    }

    /** GET — Riwayat mutasi stok via VW9 */
    public static function mutasiStok(): void {
        AuthMiddleware::handle('admin_penjual');
        $current  = AuthMiddleware::user();
        $userId   = (int) ($current['id'] ?? $current['id_user'] ?? 0);
        $profilId = self::profilStandId($userId);

        Response::json([
            'ok'   => true,
            'data' => Menu::riwayatStok($profilId, null, 200),
        ], 200);
    }

    /** POST — Perbarui jam operasional, lokasi, & status buka stand */
    public static function updateStand(array $in): void {
        AuthMiddleware::handle('admin_penjual');
        $current  = AuthMiddleware::user();
        $userId   = (int) ($current['id'] ?? $current['id_user'] ?? 0);
        $profilId = self::profilStandId($userId);

        $stmt = Database::connection()->prepare(
            'UPDATE profil_penjual
             SET lokasi = :lokasi,
                 jam_buka = :buka,
                 jam_tutup = :tutup,
                 status_buka = :status_buka
             WHERE id_profil_penjual = :p'
        );
        $stmt->execute([
            ':lokasi'      => trim((string) ($in['lokasi'] ?? 'Kantin JTI • Lantai 8')),
            ':buka'        => (string) ($in['jam_buka'] ?? '08:00'),
            ':tutup'       => (string) ($in['jam_tutup'] ?? '15:00'),
            ':status_buka' => !empty($in['status_buka']),
            ':p'           => $profilId,
        ]);

        Response::json([
            'ok'      => true,
            'message' => 'Pengaturan operasional stand berhasil diperbarui.',
        ], 200);
    }
}