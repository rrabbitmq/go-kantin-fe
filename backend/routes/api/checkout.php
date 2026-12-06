<?php
use App\Core\HttpException;
use App\Services\CheckoutService;
 
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/input.php';
require_once __DIR__ . '/../../config/auth.php';
 
handleCors();
 
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}
 
$auth    = requirePermission('pesanan.buat');
$userId = (int) $auth['sub'];
$in     = getInput();
$catatan = is_string($in['catatan'] ?? null) ? trim($in['catatan']) : '';
$metode  = is_string($in['metode_bayar'] ?? null) ? strtolower(trim($in['metode_bayar'])) : 'tunai';
$slot    = is_string($in['slot'] ?? null) ? trim($in['slot']) : 'now';
 
if (strlen($catatan) > 500) {
    jsonResponse(400, ['message' => 'Validasi gagal', 'errors' => ['catatan' => 'Catatan maksimal 500 karakter.']]);
}
if (!in_array($metode, ['tunai', 'qris'], true)) {
    jsonResponse(400, ['message' => 'Validasi gagal', 'errors' => ['metode_bayar' => 'Metode pembayaran harus tunai atau qris.']]);
}
 
try {
    $hasil = CheckoutService::checkout($userId, $catatan, $metode, $slot);

    jsonResponse(201, [
        'success' => true,
        'message' => 'Pesanan berhasil dibuat.',
        'data'    => $hasil,
    ]);
} catch (HttpException $e) {
    jsonResponse($e->status(), ['message' => $e->getMessage(), 'errors' => $e->errors()]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}