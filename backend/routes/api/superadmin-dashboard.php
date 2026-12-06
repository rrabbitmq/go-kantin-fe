<?php

use App\Models\Penjual;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}

requirePermission('user.kelola');

try {
    $pdo = getConnection();

    $statusRows = $pdo->query(
        "SELECT COALESCE(status_akun, 'aktif') AS status_akun, COUNT(*) AS jumlah
         FROM users
         GROUP BY COALESCE(status_akun, 'aktif')"
    )->fetchAll();

    $users = [
        'total' => 0,
        'aktif' => 0,
        'pending' => 0,
        'ditolak' => 0,
        'nonaktif' => 0,
    ];

    foreach ($statusRows as $row) {
        $status = (string) ($row['status_akun'] ?? 'aktif');
        $count = (int) ($row['jumlah'] ?? 0);
        $users['total'] += $count;
        if (array_key_exists($status, $users)) {
            $users[$status] = $count;
        }
    }

    $rolesCount = (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
    $ops = Penjual::dashboard(null);

    jsonResponse(200, [
        'success' => true,
        'data' => [
            'users' => $users,
            'roles_count' => $rolesCount,
            'stats' => $ops['stats'] ?? [],
            'lowStock' => $ops['lowStock'] ?? [],
            'categories' => $ops['categories'] ?? [],
            'weeklyRevenue' => $ops['weeklyRevenue'] ?? [],
            'bestsellers' => $ops['bestsellers'] ?? [],
            'antrian_aktif' => (int) ($ops['antrian_aktif'] ?? 0),
        ],
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}
