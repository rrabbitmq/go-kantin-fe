<?php

use App\Controller\ProfileControllers;
use App\Helpers\Response;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    ProfileController::show();
    exit;
}

if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: $_POST) : $_POST;
    if (!is_array($body)) {
        $body = [];
    }

    match ($body['action'] ?? '') {
        'account'  => ProfileController::updateAccount($body),
        'password' => ProfileController::updatePassword($body),
        default    => Response::json(['ok' => false, 'message' => 'Aksi tidak dikenal.'], 400),
    };
    exit;
}

Response::json(['ok' => false, 'message' => 'Method tidak diizinkan.'], 405);