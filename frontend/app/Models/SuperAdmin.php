<?php

namespace App\Models;

use App\Core\ApiClient;
use App\Core\Auth;

final class SuperAdmin
{
    public static function dashboard(): array
    {
        return ApiClient::get('/superadmin/dashboard', Auth::token());
    }
}
