<?php

use App\Services\NotificationService;

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/input.php';

handleCors();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
}

$auth   = verifyToken();
$userId = (int) $auth['sub'];

try {
    $pdo = getConnection();

    if ($method === 'POST') {
        $in     = getInput();
        $action = (string) ($in['action'] ?? 'read');

        if ($action === 'read_all') {
            $keys = is_array($in['keys'] ?? null) ? $in['keys'] : [];
            NotificationService::markKeysRead($pdo, $userId, $keys);
        } else {
            $key = trim((string) ($in['key'] ?? ''));
            if ($key !== '') {
                NotificationService::markKeysRead($pdo, $userId, [$key]);
            }
        }

        jsonResponse(200, ['success' => true]);
    }

    $roleStmt = $pdo->prepare(
        'SELECT r.nama_role
         FROM user_roles ur
         JOIN roles r ON r.id_role = ur.id_role
         WHERE ur.id_user = :id'
    );
    $roleStmt->execute([':id' => $userId]);
    $roles = array_column($roleStmt->fetchAll(), 'nama_role');
    if (!empty($auth['role']) && !in_array($auth['role'], $roles, true)) {
        $roles[] = (string) $auth['role'];
    }

    $readKeys = NotificationService::getReadKeys($pdo, $userId);
    $rawNotifications = [];
    $lowStockForPopup = [];
    $queueBadge       = 0;
    $buyerPopup       = null;

    $activeStandCondition = "EXISTS (
        SELECT 1
        FROM profil_penjual pp_act
        JOIN users u_act ON u_act.id_user = pp_act.id_user
        WHERE pp_act.id_profil_penjual = t.id_profil_penjual
          AND COALESCE(u_act.status_akun, 'aktif') = 'aktif'
    )";

    $statusLabels = [
        'menunggu_pembayaran' => 'Menunggu Konfirmasi/Bayar',
        'dibayar'             => 'Diterima (Lunas)',
        'diproses'            => 'Sedang Dibuat',
        'siap_diambil'        => 'Siap Diambil',
        'selesai'             => 'Selesai',
        'dibatalkan'          => 'Dibatalkan',
    ];

    if (in_array('super_admin', $roles, true)) {
        // 1. Jumlah antrean aktif seluruh stand aktif
        $queueBadge = (int) $pdo->query(
            "SELECT COUNT(*) FROM transaksi t
             WHERE {$activeStandCondition}
               AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')"
        )->fetchColumn();

        // 2. Pesanan masuk aktif -> masuk lonceng & teks lewat 2-3 detik (BUKAN pop-up)
        $orderStmt = $pdo->query(
            "SELECT t.id_transaksi, t.kode_transaksi, t.status_transaksi, t.total_harga,
                    u.username AS pembeli
             FROM transaksi t
             JOIN users u ON u.id_user = t.id_pembeli
             WHERE {$activeStandCondition}
               AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
             ORDER BY t.id_transaksi DESC
             LIMIT 10"
        );
        foreach ($orderStmt->fetchAll(PDO::FETCH_ASSOC) as $ord) {
            $st = (string) $ord['status_transaksi'];
            $rawNotifications[] = [
                'key'     => 'order:' . (int) $ord['id_transaksi'] . ':' . $st,
                'type'    => 'order',
                'title'   => $st === 'dibayar'
                    ? 'Pesanan Baru Dibayar #' . $ord['kode_transaksi']
                    : 'Pesanan Masuk #' . $ord['kode_transaksi'],
                'message' => $ord['pembeli'] . ' · Rp' . number_format((float) $ord['total_harga'], 0, ',', '.')
                    . ' (' . ($statusLabels[$st] ?? $st) . ')',
                'href'    => '/admin/antrian.php',
            ];
        }

        // 3. Stok menipis/habis -> masuk lonceng + pop-up & email tiap 3 jam
        $stockStmt = $pdo->query(
            "SELECT p.id_produk, p.nama_produk, COALESCE(up.username, '-') AS penjual,
                    COALESCE(SUM(v.stok), 0) AS stok
             FROM produk p
             JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
             JOIN users us ON us.id_user = pp.id_user AND COALESCE(us.status_akun, 'aktif') = 'aktif'
             LEFT JOIN users up ON up.id_user = p.id_penjual
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE p.status_produk <> 'nonaktif'
             GROUP BY p.id_produk, p.nama_produk, up.username
             HAVING COALESCE(SUM(v.stok), 0) <= 5
             ORDER BY stok ASC, p.nama_produk ASC
             LIMIT 10"
        );
        foreach ($stockStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stok = (int) $row['stok'];
            $judulStok = $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis';
            $pesanStok = $row['nama_produk'] . ' (' . $row['penjual'] . ') memiliki sisa stok ' . $stok . '.';

            $lowStockForPopup[] = [
                'title'   => $judulStok,
                'message' => $pesanStok,
                'nama'    => $row['nama_produk'] . ' (' . $row['penjual'] . ')',
                'stok'    => $stok,
                'href'    => '/admin/menu.php',
            ];

            $rawNotifications[] = [
                'key'     => 'stock:' . (int) $row['id_produk'] . ':' . $stok,
                'type'    => 'stock',
                'title'   => $judulStok,
                'message' => $pesanStok,
                'href'    => '/admin/menu.php',
            ];
        }

        // 4. Persetujuan akun pending
        $pending = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status_akun = 'pending'")->fetchColumn();
        if ($pending > 0) {
            $rawNotifications[] = [
                'key'     => 'pending_users:' . $pending,
                'type'    => 'system',
                'title'   => 'Persetujuan Akun Menunggu',
                'message' => "Terdapat {$pending} akun berstatus pending perlu ditinjau.",
                'href'    => '/admin/pengguna.php',
            ];
        }
    } elseif (in_array('admin_penjual', $roles, true)) {
        $queueBadge = (int) $pdo->query(
            "SELECT COUNT(*) FROM transaksi t
             WHERE {$activeStandCondition}
               AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')"
        )->fetchColumn();

        // 1. Pesanan masuk aktif -> masuk lonceng & teks lewat 2-3 detik (BUKAN pop-up)
        $orderStmt = $pdo->query(
            "SELECT t.id_transaksi, t.kode_transaksi, t.status_transaksi, t.total_harga,
                    u.username AS pembeli
             FROM transaksi t
             JOIN users u ON u.id_user = t.id_pembeli
             WHERE {$activeStandCondition}
               AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
             ORDER BY t.id_transaksi DESC
             LIMIT 10"
        );
        foreach ($orderStmt->fetchAll(PDO::FETCH_ASSOC) as $ord) {
            $st = (string) $ord['status_transaksi'];
            $rawNotifications[] = [
                'key'     => 'order:' . (int) $ord['id_transaksi'] . ':' . $st,
                'type'    => 'order',
                'title'   => $st === 'dibayar'
                    ? 'Pesanan Baru Dibayar #' . $ord['kode_transaksi']
                    : 'Pesanan Masuk #' . $ord['kode_transaksi'],
                'message' => $ord['pembeli'] . ' · Rp' . number_format((float) $ord['total_harga'], 0, ',', '.')
                    . ' (' . ($statusLabels[$st] ?? $st) . ')',
                'href'    => '/admin/antrian.php',
            ];
        }

        // 2. Stok menipis/habis -> masuk lonceng + pop-up & email tiap 3 jam
        $stockStmt = $pdo->query(
            "SELECT p.id_produk, p.nama_produk, COALESCE(SUM(v.stok), 0) AS stok
             FROM produk p
             JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
             JOIN users us ON us.id_user = pp.id_user AND COALESCE(us.status_akun, 'aktif') = 'aktif'
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE p.status_produk <> 'nonaktif'
             GROUP BY p.id_produk, p.nama_produk
             HAVING COALESCE(SUM(v.stok), 0) <= 5
             ORDER BY stok ASC, p.nama_produk ASC
             LIMIT 10"
        );
        foreach ($stockStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stok = (int) $row['stok'];
            $judulStok = $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis';
            $pesanStok = $row['nama_produk'] . ' memiliki sisa stok ' . $stok . '.';

            $lowStockForPopup[] = [
                'title'   => $judulStok,
                'message' => $pesanStok,
                'nama'    => $row['nama_produk'],
                'stok'    => $stok,
                'href'    => '/admin/menu.php',
            ];

            $rawNotifications[] = [
                'key'     => 'stock:' . (int) $row['id_produk'] . ':' . $stok,
                'type'    => 'stock',
                'title'   => $judulStok,
                'message' => $pesanStok,
                'href'    => '/admin/menu.php',
            ];
        }
    } elseif (in_array('penjual', $roles, true)) {
        // 1. Pesanan masuk yang memuat produk milik penjual ini -> lonceng + teks lewat 2-3 detik (BUKAN pop-up)
        $orderStmt = $pdo->prepare(
            "SELECT t.id_transaksi, t.kode_transaksi, t.status_transaksi,
                    u.username AS pembeli,
                    SUM(dt.jumlah) AS jumlah_item,
                    SUM(dt.sub_total) AS subtotal_penjual
             FROM transaksi t
             JOIN users u ON u.id_user = t.id_pembeli
             JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
             JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
             JOIN produk p ON p.id_produk = vp.id_produk
             WHERE p.id_penjual = :u
               AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
             GROUP BY t.id_transaksi, t.kode_transaksi, t.status_transaksi, u.username
             ORDER BY t.id_transaksi DESC
             LIMIT 10"
        );
        $orderStmt->execute([':u' => $userId]);
        foreach ($orderStmt->fetchAll(PDO::FETCH_ASSOC) as $ord) {
            $st = (string) $ord['status_transaksi'];
            $rawNotifications[] = [
                'key'     => 'seller_order:' . (int) $ord['id_transaksi'] . ':' . $st,
                'type'    => 'order',
                'title'   => 'Pesanan Produk Masuk #' . $ord['kode_transaksi'],
                'message' => (int) $ord['jumlah_item'] . ' item dari ' . $ord['pembeli']
                    . ' · Rp' . number_format((float) $ord['subtotal_penjual'], 0, ',', '.')
                    . ' (' . ($statusLabels[$st] ?? $st) . ')',
                'href'    => '/admin/dashboard.php',
            ];
        }

        // 2. Stok menipis/habis milik penjual ini -> lonceng + pop-up & email tiap 3 jam
        $stockStmt = $pdo->prepare(
            "SELECT p.id_produk, p.nama_produk, COALESCE(SUM(v.stok), 0) AS stok
             FROM produk p
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE p.id_penjual = :u AND p.status_produk <> 'nonaktif'
             GROUP BY p.id_produk, p.nama_produk
             HAVING COALESCE(SUM(v.stok), 0) <= 5
             ORDER BY stok ASC, p.nama_produk ASC
             LIMIT 10"
        );
        $stockStmt->execute([':u' => $userId]);
        foreach ($stockStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stok = (int) $row['stok'];
            $judulStok = $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis';
            $pesanStok = $row['nama_produk'] . ' memiliki sisa stok ' . $stok . '.';

            $lowStockForPopup[] = [
                'title'   => $judulStok,
                'message' => $pesanStok,
                'nama'    => $row['nama_produk'],
                'stok'    => $stok,
                'href'    => '/admin/menu.php',
            ];

            $rawNotifications[] = [
                'key'     => 'stock:' . (int) $row['id_produk'] . ':' . $stok,
                'type'    => 'stock',
                'title'   => $judulStok,
                'message' => $pesanStok,
                'href'    => '/admin/menu.php',
            ];
        }
    } else {
        // Sisi Pembeli: semua pesanan aktif (termasuk dari hari sebelumnya) + riwayat 7 hari terakhir
        $buyerStmt = $pdo->prepare(
            "SELECT id_transaksi, kode_transaksi, status_transaksi, total_harga
             FROM transaksi
             WHERE id_pembeli = :u
               AND (
                   status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
                   OR tgl_transaksi >= NOW() - INTERVAL '7 days'
               )
             ORDER BY id_transaksi DESC
             LIMIT 6"
        );
        $buyerStmt->execute([':u' => $userId]);
        $buyerOrders = $buyerStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($buyerOrders as $idx => $ord) {
            $idTrx = (int) $ord['id_transaksi'];
            $st    = (string) $ord['status_transaksi'];
            $kode  = (string) $ord['kode_transaksi'];

            [$judul, $ket, $href] = match ($st) {
                'menunggu_pembayaran' => [
                    'Menunggu Pembayaran',
                    'Segera selesaikan pembayaran untuk pesanan #' . $kode . '.',
                    '/user/status-pesanan.php?id=' . $idTrx,
                ],
                'dibayar' => [
                    'Pesanan Diterima',
                    'Pembayaran pesanan #' . $kode . ' diterima dan masuk antrean.',
                    '/user/status-pesanan.php?id=' . $idTrx,
                ],
                'diproses' => [
                    'Pesanan Sedang Disiapkan',
                    'Pesanan #' . $kode . ' sedang dimasak/disiapkan penjual.',
                    '/user/status-pesanan.php?id=' . $idTrx,
                ],
                'siap_diambil' => [
                    'Pesanan Siap Diambil!',
                    'Pesanan #' . $kode . ' sudah siap! Silakan ambil di stan kantin.',
                    '/user/status-pesanan.php?id=' . $idTrx,
                ],
                'selesai' => [
                    'Pesanan Selesai',
                    'Pesanan #' . $kode . ' telah selesai diambil.',
                    '/user/riwayat-pesanan.php',
                ],
                'dibatalkan' => [
                    'Pesanan Dibatalkan',
                    'Pesanan #' . $kode . ' telah dibatalkan.',
                    '/user/riwayat-pesanan.php',
                ],
                default => [
                    'Update Pesanan',
                    'Pembaruan status pada pesanan #' . $kode . '.',
                    '/user/status-pesanan.php?id=' . $idTrx,
                ],
            };

            $notifKey = 'buyer_order:' . $idTrx . ':' . $st;

            // Pop-up pembeli HANYA untuk pesanan TERBARU ($idx === 0) jika belum bayar atau siap diambil
            if ($idx === 0 && in_array($st, ['menunggu_pembayaran', 'siap_diambil'], true)) {
                $buyerPopup = [
                    'key'     => 'buyer_popup:' . $idTrx . ':' . $st,
                    'title'   => $judul,
                    'message' => $ket,
                    'href'    => $href,
                ];
            }

            $rawNotifications[] = [
                'key'     => $notifKey,
                'type'    => 'buyer_order',
                'title'   => $judul,
                'message' => $ket,
                'href'    => $href,
            ];
        }
    }

    // Filter notifikasi yang sudah dibaca user
    $notifications = array_values(array_filter(
        $rawNotifications,
        static fn (array $n): bool => !isset($readKeys[(string) ($n['key'] ?? '')])
    ));

    // Trigger pop-up & email stok menipis/habis tiap 3 jam untuk penjual, admin_penjual, super_admin
    $isStaffRole = in_array('penjual', $roles, true)
        || in_array('admin_penjual', $roles, true)
        || in_array('super_admin', $roles, true);

    $showStockPopup = false;
    $stockPopup     = null;
    if ($isStaffRole && $lowStockForPopup !== []) {
        $showStockPopup = NotificationService::checkAndTriggerPeriodicStockAlert($pdo, $userId, $lowStockForPopup);
        $firstStock     = $lowStockForPopup[0];
        $extraCount     = count($lowStockForPopup) - 1;
        $stockPopup     = [
            'title'   => $firstStock['title'],
            'message' => $firstStock['message']
                . ($extraCount > 0 ? " (+{$extraCount} menu lainnya juga menipis/habis)." : ''),
            'href'    => '/admin/menu.php',
        ];
    }

    jsonResponse(200, [
        'success'          => true,
        'data'             => $notifications,
        'queue_badge'      => $queueBadge,
        'show_stock_popup' => $showStockPopup,
        'stock_popup'      => $stockPopup,
        'buyer_popup'      => $buyerPopup,
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Gagal memuat notifikasi']);
}