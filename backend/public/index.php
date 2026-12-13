<?php
date_default_timezone_set('Asia/Jakarta');
// Router sederhana: /api/xxx -> routes/api/xxx.php
$rootDir = dirname(__DIR__, 2);
require $rootDir . '/env.php';
load_dotenv($rootDir);

// Pastikan seluruh variabel .env (termasuk MIDTRANS_SIGNATURE_KEY) masuk ke $_ENV
$envFile = $rootDir . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && (!isset($_ENV[$k]) || $_ENV[$k] === '')) {
            $_ENV[$k]    = $v;
            $_SERVER[$k] = $v;
            putenv($k . '=' . $v);
        }
    }
}

require __DIR__ . '/../app/Core/Autoloader.php';
App\Core\Autoloader::register(__DIR__ . '/../app');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false; // biarkan php -S melayani file statis
}

$path = rtrim($path, '/') ?: '/';

$routes = [
    '/api/register'              => 'register.php',
    '/api/login'                 => 'login.php',
    '/api/logout'                => 'logout.php',
    '/api/forgot-password'       => 'forgot-password.php',
    '/api/kategori'              => 'kategori.php',
    '/api/kategori-penjual'      => 'kategori-penjual.php',
    '/api/produk'                => 'produk.php',
    '/api/keranjang'             => 'keranjang.php',
    '/api/keranjang/jumlah'      => 'keranjangJumlah.php',
    '/api/checkout'              => 'checkout.php',
    '/api/midtrans/notification' => 'midtrans-notification.php',
    '/api/midtrans/sync'         => 'midtrans-sync.php',
    '/api/transaksi'             => 'transaksi.php',
    '/api/antrian'               => 'antrian.php',
    '/api/penjual/dashboard'     => 'penjual-dashboard.php',
    '/api/penjual/pesanan'       => 'penjual-pesanan.php',
    '/api/penjual/menu'          => 'penjual-menu.php',
    '/api/penjual/stok'          => 'penjual-stok.php',
    '/api/penjual/stand'         => 'penjual-stand.php',
    '/api/penjual/pos'           => 'penjual-pos.php',
    '/api/antrian/kepadatan'     => 'antrian-kepadatan.php',
    '/api/notifikasi'            => 'notifikasi.php',
    '/api/superadmin/users'      => 'superadmin-users.php',
    '/api/superadmin/dashboard'  => 'superadmin-dashboard.php',
    '/api/superadmin/pendapatan' => 'superadmin-pendapatan.php',
    '/api/profile'               => 'profile.php',
];

if (isset($routes[$path])) {
    require __DIR__ . '/../routes/api/' . $routes[$path];
    exit;
}

http_response_code(404);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['message' => 'Endpoint tidak ditemukan']);