<?php

use App\Controllers\MidtransController;

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

$raw     = file_get_contents('php://input');
$input   = json_decode($raw ?: '{}', true);
$orderId = trim((string) ($input['order_id'] ?? $_POST['order_id'] ?? ''));

MidtransController::syncStatus($orderId);