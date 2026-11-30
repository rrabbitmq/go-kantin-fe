<?php

use App\Controllers\SuperAdminController;
use App\Helpers\Response;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    SuperAdminController::indexUsers();
    exit;
}

$raw  = file_get_contents('php://input');
$body = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: $_POST) : $_POST;
if (!is_array($body)) {
    $body = [];
}

if ($method === 'POST') {
    SuperAdminController::saveUser($body);
    exit;
}

if ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? $body['id_user'] ?? 0);
    SuperAdminController::deleteUser($id);
    exit;
}

Response::json(['ok' => false, 'message' => 'Method tidak diizinkan'], 405);