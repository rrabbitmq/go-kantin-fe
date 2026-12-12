<?php
use App\Core\HttpException;
use App\Models\Menu;
use App\Models\Penjual;
use App\Services\MenuService;

require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/input.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

/*
 * GET    /api/penjual/menu            daftar menu milik penjual
 * POST   /api/penjual/menu            tambah menu (tanpa "id") atau ubah menu (dengan "id")
 * DELETE /api/penjual/menu?id=ID      nonaktifkan menu
 */
$auth   = requirePermission('produk.kelola', 'analitik.toko');
$userId = (int) $auth['sub'];
$method = $_SERVER['REQUEST_METHOD'];
$bisaKelola = hasPermission($auth, 'produk.kelola');
$isSystemViewer = hasPermission($auth, 'user.kelola');
$isAdminStand = hasPermission($auth, 'analitik.toko') || hasPermission($auth, 'stand.kelola');

try {
    $profilId = Penjual::profilIdForUser($userId);

    if ($method === 'GET') {
        if ($isSystemViewer) {
            $data = Menu::untukPenjual(null, null);
        } elseif ($profilId) {
            $data = $isAdminStand
                ? Menu::untukPenjual($profilId, null)
                : Menu::untukPenjual(null, $userId);
        } else {
            jsonResponse(403, ['message' => 'Profil penjual belum tersedia.']);
        }

        jsonResponse(200, [
            'success' => true,
            'data' => $data,
            'meta' => ['read_only' => $isSystemViewer || !$bisaKelola],
        ]);
    }

    if ($isSystemViewer) {
        jsonResponse(403, ['message' => 'Super Admin hanya dapat melihat data menu. Aksi ubah dilakukan oleh penjual/admin stand.']);
    }

    if (!$profilId) {
        jsonResponse(403, ['message' => 'Profil penjual belum tersedia.']);
    }

    if (!$bisaKelola) {
        jsonResponse(403, ['message' => 'Admin kantin hanya dapat melihat daftar produk penjual']);
    }

    if ($method === 'POST') {
        $in = getInput();
        $file = (isset($_FILES['gambar']) && ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
            ? $_FILES['gambar']
            : null;
        $variantFiles = (isset($_FILES['varian_gambar']) && is_array($_FILES['varian_gambar']['tmp_name'] ?? null))
            ? $_FILES['varian_gambar']
            : null;

        $hasil = MenuService::simpan($profilId, $userId, $in, $file, $variantFiles);
        jsonResponse(empty($in['id']) ? 201 : 200, ['success' => true, 'message' => $hasil['pesan'], 'data' => $hasil]);
    }

    if ($method === 'DELETE') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            jsonResponse(400, ['message' => 'Validasi gagal', 'errors' => ['id' => 'ID menu wajib diisi.']]);
        }

        MenuService::nonaktifkan($profilId, $id, $userId);
        jsonResponse(200, ['success' => true, 'message' => 'Menu dinonaktifkan.']);
    }

    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
} catch (HttpException $e) {
    jsonResponse($e->status(), ['message' => $e->getMessage(), 'errors' => $e->errors()]);
} catch (PDOException | RuntimeException $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}
