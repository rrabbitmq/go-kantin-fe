<?php

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Auth;
use App\Controllers\LandingController;

if (Auth::check()) {
    header('Location: ' . Auth::redirectPathForRoles());
    exit;
}

(new LandingController())->index();
