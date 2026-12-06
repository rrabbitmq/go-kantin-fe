<?php
require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    \App\Helpers\Response::json(['ok' => false, 'message' => 'Method not allowed.'], 405);
    exit;
}

\App\Controllers\AuthController::forgotPassword();