<?php

use App\Core\HttpException;
use App\Services\PendapatanService;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/input.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

$auth = requirePermission('keuangan.pendapatan');
$userId = (int) $auth['sub'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $jenis = (string) ($_GET['jenis'] ?? 'bulanan');
        if (!in_array($jenis, ['harian', 'mingguan', 'bulanan'], true)) {
            $jenis = 'bulanan';
        }
        $rentang = PendapatanService::rentangDariInput(
            $jenis,
            isset($_GET['tanggal']) ? (string) $_GET['tanggal'] : null,
            isset($_GET['bulan']) ? (string) $_GET['bulan'] : null
        );
        $ringkasan = PendapatanService::ringkasan($rentang['mulai'], $rentang['selesai']);

        jsonResponse(200, [
            'success' => true,
            'data' => [
                'jenis_periode' => $jenis,
                'rasio' => PendapatanService::rasioAktif(),
                'ringkasan' => $ringkasan,
                'periode' => PendapatanService::daftarPeriode(40),
            ],
        ]);
    }

    if ($method !== 'POST') {
        jsonResponse(405, ['message' => 'Method tidak diizinkan']);
    }

    $in = getInput();
    $aksi = (string) ($in['aksi'] ?? '');

    if ($aksi === 'simpan_rasio') {
        $kantin = $in['persen_kantin'] ?? $in['persen_platform'] ?? 0;
        $hasil = PendapatanService::simpanRasio(
            (float) ($in['persen_pemasok'] ?? 0),
            (float) $kantin,
            $userId
        );
        jsonResponse(200, ['success' => true, 'message' => 'Rasio pendapatan disimpan.', 'data' => $hasil]);
    }

    if ($aksi === 'kunci') {
        $jenis = (string) ($in['jenis_periode'] ?? 'bulanan');
        $rentang = PendapatanService::rentangDariInput(
            $jenis,
            isset($in['tanggal']) ? (string) $in['tanggal'] : null,
            isset($in['bulan']) ? (string) $in['bulan'] : null
        );
        $hasil = PendapatanService::kunciPeriode($jenis, $rentang['mulai'], $rentang['selesai'], $userId);
        jsonResponse(200, ['success' => true, 'message' => 'Periode dikunci.', 'data' => $hasil]);
    }

    if ($aksi === 'bayar') {
        $id = (int) ($in['id_periode'] ?? 0);
        if ($id < 1) {
            jsonResponse(422, ['message' => 'ID periode tidak valid.']);
        }
        $hasil = PendapatanService::tandaiDibayar($id);
        jsonResponse(200, ['success' => true, 'message' => 'Periode ditandai dibayar.', 'data' => $hasil]);
    }

    jsonResponse(400, ['message' => 'Aksi tidak dikenal.']);
} catch (HttpException $e) {
    jsonResponse($e->status(), [
        'message' => $e->getMessage(),
        'errors' => $e->errors(),
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}
