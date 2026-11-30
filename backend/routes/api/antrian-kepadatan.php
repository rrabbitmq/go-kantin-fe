<?php
use App\Models\Antrian;
use App\Services\KepadatanService;

require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';

handleCors();


if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}

$tanggal = isset($_GET['tanggal']) && is_string($_GET['tanggal']) ? trim($_GET['tanggal']) : null;
if ($tanggal !== null && $tanggal !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    jsonResponse(400, ['message' => 'Format tanggal harus YYYY-MM-DD.']);
}

try {
    $saatIni = KepadatanService::saatIni();
    $slots   = Antrian::slots($tanggal ?: null);

    jsonResponse(200, [
        'success' => true,
        'data'    => array_merge($saatIni, [
            'slots'    => $slots,
        ]),
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Gagal memuat jadwal dan kepadatan antrian.']);
}