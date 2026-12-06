<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

date_default_timezone_set('Asia/Jakarta');

require __DIR__ . '/../../env.php';
load_dotenv(dirname(__DIR__, 2));

require __DIR__ . '/../app/Core/Autoloader.php';
App\Core\Autoloader::register(__DIR__ . '/../app');

use App\Core\Database;
use App\Services\NotificationService;

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    // Ambil transaksi QRIS yang masih pending > 5 menit dan belum pernah diingatkan
    $stmt = $pdo->prepare(
        "SELECT p.id_pembayaran,
                t.kode_transaksi,
                t.total_harga,
                u.id_user,
                u.username,
                u.email
         FROM pembayaran p
         JOIN transaksi t ON t.id_transaksi = p.id_transaksi
         JOIN metode_pembayaran m ON m.id_metode_pembayaran = p.id_metode_pembayaran
         JOIN users u ON u.id_user = t.id_pembeli
         WHERE m.kode_metode = 'qris'
           AND p.status_pembayaran = 'pending'
           AND t.status_transaksi = 'menunggu_pembayaran'
           AND p.is_qris_reminded = FALSE
           AND t.tgl_transaksi <= CURRENT_TIMESTAMP - INTERVAL '5 minutes'
           AND t.tgl_transaksi > CURRENT_TIMESTAMP - INTERVAL '30 minutes'
         ORDER BY t.tgl_transaksi ASC
         LIMIT 25
         FOR UPDATE OF p SKIP LOCKED"
    );
    $stmt->execute();
    $targets = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    if (!$targets) {
        $pdo->commit();
        exit(0);
    }

    // Tandai sudah diingatkan sebelum mengirim email agar idempotent
    $ids = array_map(static fn(array $r): int => (int) $r['id_pembayaran'], $targets);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $upd = $pdo->prepare("UPDATE pembayaran SET is_qris_reminded = TRUE WHERE id_pembayaran IN ({$placeholders})");
    $upd->execute($ids);

    $pdo->commit();

    foreach ($targets as $row) {
        NotificationService::notifyQrisReminder(
            [
                'id_user'  => (int) $row['id_user'],
                'username' => $row['username'],
                'email'    => $row['email'],
            ],
            [
                'kode_transaksi' => $row['kode_transaksi'],
                'total_harga'    => $row['total_harga'],
            ]
        );
    }

    echo '[' . date('Y-m-d H:i:s') . '] Terkirim ' . count($targets) . " pengingat QRIS.\n";
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Cron qris_reminder] ' . $e->getMessage());
    exit(1);
}