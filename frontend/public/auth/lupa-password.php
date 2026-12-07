<?php
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$controller = new \App\Controllers\AuthController();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $controller->forgotPassword();
} else {
    $controller->showForgotPassword();
}