<?php
use App\Models\Penjual;

require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}

$auth = requirePermission('analitik.toko', 'analitik.produk');
$userId = (int) $auth['sub'];
$isSystemViewer = hasPermission($auth, 'user.kelola');
$isAdminStand = hasPermission($auth, 'analitik.toko');

try {
    $profilId = null;
    $penjualUserId = null;

    if ($isSystemViewer) {
        // Super Admin: ringkasan seluruh kantin
        $profilId = null;
    } elseif ($isAdminStand) {
        $profilId = Penjual::profilIdForUser($userId);
        if (!$profilId) {
            jsonResponse(403, ['message' => 'Profil Stand Utama belum tersedia.']);
        }
    } else {
        $penjualUserId = $userId;
    }

    jsonResponse(200, ['success' => true, 'data' => Penjual::dashboard($profilId, $penjualUserId)]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}
