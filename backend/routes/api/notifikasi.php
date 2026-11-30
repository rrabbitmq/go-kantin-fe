<?php

use App\Core\Database;
use App\Helpers\Response;
use App\Middleware\AuthMiddleware;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan'], 405);
    exit;
}

AuthMiddleware::handle();
$auth   = AuthMiddleware::user();
$userId = (int) ($auth['id'] ?? 0);
$roles  = (array) ($auth['roles'] ?? []);

try {
    $pdo = Database::connection();
    $notifications = [];

    if (in_array('super_admin', $roles, true)) {
        $nonaktif = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status_akun <> 'aktif'")->fetchColumn();
        $total    = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

        if ($nonaktif > 0) {
            $notifications[] = [
                'title'   => 'Akun Pengguna Nonaktif',
                'message' => "Terdapat {$nonaktif} akun berstatus nonaktif/menunggu persetujuan.",
                'href'    => '/admin/pengguna.php',
            ];
        }
        $notifications[] = [
            'title'   => 'Ringkasan Sistem & Pengguna',
            'message' => "Total {$total} pengguna terdaftar di sistem Go Kantin.",
            'href'    => '/admin/pengguna.php',
        ];
    } elseif (in_array('admin_penjual', $roles, true)) {
        $stmt = $pdo->query(
            "SELECT p.nama_produk, COALESCE(SUM(v.stok), 0) AS stok
             FROM produk p
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE p.status_produk <> 'nonaktif'
             GROUP BY p.id_produk, p.nama_produk
             HAVING COALESCE(SUM(v.stok), 0) <= 5
             ORDER BY stok ASC
             LIMIT 5"
        );
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $notifications[] = [
                'title'   => 'Peringatan Stok Menipis',
                'message' => $row['nama_produk'] . ' memiliki sisa stok ' . (int) $row['stok'] . '.',
                'href'    => '/admin/menu.php',
            ];
        }
    } elseif (in_array('penjual', $roles, true)) {
        $stmt = $pdo->prepare(
            "SELECT p.nama_produk, COALESCE(SUM(v.stok), 0) AS stok
             FROM produk p
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE p.id_penjual = :u AND p.status_produk <> 'nonaktif'
             GROUP BY p.id_produk, p.nama_produk
             HAVING COALESCE(SUM(v.stok), 0) <= 5
             ORDER BY stok ASC
             LIMIT 5"
        );
        $stmt->execute([':u' => $userId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $stok = (int) $row['stok'];
            $notifications[] = [
                'title'   => $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis',
                'message' => $row['nama_produk'] . ' memiliki sisa stok ' . $stok . '.',
                'href'    => '/admin/menu.php',
            ];
        }

        if ($notifications === []) {
            $aktifStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM produk WHERE id_penjual = :u AND status_produk = 'aktif'"
            );
            $aktifStmt->execute([':u' => $userId]);
            $menuAktif = (int) $aktifStmt->fetchColumn();

            $notifications[] = [
                'title'   => 'Ringkasan Produk Pemasok',
                'message' => $menuAktif > 0
                    ? "Anda memiliki {$menuAktif} produk aktif dengan stok aman."
                    : 'Belum ada produk aktif. Tambahkan menu titipan Anda sekarang.',
                'href'    => '/admin/menu.php',
            ];
        }
    }

    Response::json([
        'ok'      => true,
        'success' => true,
        'data'    => $notifications,
    ], 200);
} catch (\Throwable $e) {
    error_log($e->getMessage());
    Response::json(['ok' => false, 'message' => 'Gagal memuat notifikasi'], 500);
}