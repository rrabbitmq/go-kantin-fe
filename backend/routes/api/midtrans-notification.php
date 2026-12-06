<?php

use App\Controllers\MidtransController;
use App\Helpers\Response;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);
    exit;
}

$raw   = file_get_contents('php://input');
$input = json_decode($raw ?: '{}', true);

if (!is_array($input)) {
    Response::json(['ok' => false, 'message' => 'Payload JSON tidak valid.'], 400);
    exit;
}

MidtransController::notification($input);