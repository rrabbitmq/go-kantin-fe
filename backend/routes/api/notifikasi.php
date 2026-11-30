<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}

$auth   = verifyToken();
$userId = (int) $auth['sub'];

try {
    $pdo = getConnection();

    $roleStmt = $pdo->prepare(
        'SELECT r.nama_role
         FROM user_roles ur
         JOIN roles r ON r.id_role = ur.id_role
         WHERE ur.id_user = :id'
    );
    $roleStmt->execute([':id' => $userId]);
    $roles = array_column($roleStmt->fetchAll(), 'nama_role');
    if (!in_array($auth['role'], $roles, true)) {
        $roles[] = (string) $auth['role'];
    }

    $notifications = [];

    if (in_array('super_admin', $roles, true)) {
        $nonaktif = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status_akun <> 'aktif'")->fetchColumn();
        $total    = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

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
        foreach ($stmt->fetchAll() as $row) {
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
        foreach ($stmt->fetchAll() as $row) {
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

    jsonResponse(200, [
        'success' => true,
        'data'    => $notifications,
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Gagal memuat notifikasi']);
}