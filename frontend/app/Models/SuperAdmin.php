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

    /** @param array<string, scalar> $query */
    public static function pendapatan(array $query = []): array
    {
        $qs = $query === [] ? '' : ('?' . http_build_query($query));
        return ApiClient::get('/superadmin/pendapatan' . $qs, Auth::token());
    }

    /** @param array<string, mixed> $body */
    public static function pendapatanAksi(array $body): array
    {
        return ApiClient::post('/superadmin/pendapatan', $body, Auth::token());
    }
}
