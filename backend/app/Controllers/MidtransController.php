<?php

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\Response;
use App\Services\MidtransService;
use App\Services\NotificationService;

final class MidtransController
{
    /**
     * POST /api/midtrans/notification
     * Endpoint publik khusus menerima webhook dari server Midtrans (tanpa AuthMiddleware).
     */
    public static function notification(array $payload): void {
        $orderId     = (string) ($payload['order_id'] ?? '');
        $statusCode  = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature   = (string) ($payload['signature_key'] ?? '');
        $trxStatus   = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');
        $midtransId  = (string) ($payload['transaction_id'] ?? $orderId);

        if ($orderId === '' || !MidtransService::verifySignature($orderId, $statusCode, $grossAmount, $signature)) {
            Response::json(['ok' => false, 'message' => 'Signature tidak valid.'], 403);
            return;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id_transaksi, id_pembeli, id_profil_penjual, total_harga, status_transaksi
                 FROM transaksi
                 WHERE kode_transaksi = :kode
                 FOR UPDATE'
            );
            $stmt->execute([':kode' => $orderId]);
            $trx = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$trx) {
                $pdo->rollBack();
                Response::json(['ok' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
                return;
            }

            $idTransaksi   = (int) $trx['id_transaksi'];
            $statusSaatIni = (string) $trx['status_transaksi'];

            // 1. Tangani pengembalian dana (refund) dari dashboard Midtrans
            if ($trxStatus === 'refund') {
                $pdo->prepare(
                    "UPDATE pembayaran
                     SET status_pembayaran = 'dikembalikan',
                         referensi_provider = :ref
                     WHERE id_transaksi = :id"
                )->execute([
                    ':ref' => $midtransId,
                    ':id'  => $idTransaksi,
                ]);

                $pdo->commit();
                Response::json(['ok' => true, 'message' => 'Status pembayaran diperbarui ke dikembalikan.'], 200);
                return;
            }

            // 2. Idempotency: abaikan jika transaksi sudah diproses final sebelumnya
            if (in_array($statusSaatIni, ['dibayar', 'diproses', 'siap_diambil', 'selesai', 'dibatalkan'], true)) {
                $pdo->commit();
                Response::json(['ok' => true, 'message' => 'Notifikasi sudah diproses sebelumnya.'], 200);
                return;
            }

            if ($trxStatus === 'settlement' || ($trxStatus === 'capture' && $fraudStatus === 'accept')) {
                // 3. Pembayaran lunas -> sesuai DDL: 'dibayar'
                $pdo->prepare(
                    "UPDATE pembayaran
                     SET status_pembayaran = 'dibayar',
                         referensi_provider = :ref,
                         waktu_bayar = CURRENT_TIMESTAMP
                     WHERE id_transaksi = :id"
                )->execute([
                    ':ref' => $midtransId,
                    ':id'  => $idTransaksi,
                ]);

                $pdo->prepare(
                    "UPDATE transaksi
                     SET status_transaksi = 'dibayar'
                     WHERE id_transaksi = :id"
                )->execute([':id' => $idTransaksi]);
            } elseif (in_array($trxStatus, ['deny', 'cancel', 'expire'], true)) {
                // 4. Sesuaikan nilai status_pembayaran dengan DDL ('gagal', 'kedaluwarsa', 'dibatalkan')
                $statusPembayaran = match ($trxStatus) {
                    'expire' => 'kedaluwarsa',
                    'cancel' => 'dibatalkan',
                    default  => 'gagal',
                };

                $pdo->prepare(
                    'UPDATE pembayaran
                     SET status_pembayaran = :status_bayar,
                         referensi_provider = :ref
                     WHERE id_transaksi = :id'
                )->execute([
                    ':status_bayar' => $statusPembayaran,
                    ':ref'          => $midtransId,
                    ':id'           => $idTransaksi,
                ]);

                $pdo->prepare(
                    "UPDATE transaksi
                     SET status_transaksi = 'dibatalkan'
                     WHERE id_transaksi = :id"
                )->execute([':id' => $idTransaksi]);

                // Kembalikan stok varian produk yang sebelumnya dipotong saat checkout
                $itemsStmt = $pdo->prepare(
                    'SELECT id_varian_produk, jumlah FROM detail_transaksi WHERE id_transaksi = :id'
                );
                $itemsStmt->execute([':id' => $idTransaksi]);

                foreach ($itemsStmt->fetchAll(\PDO::FETCH_ASSOC) as $item) {
                    $idVarian = (int) $item['id_varian_produk'];
                    $qty      = (int) $item['jumlah'];

                    $updStok = $pdo->prepare(
                        'UPDATE varian_produk SET stok = stok + :qty
                         WHERE id_varian_produk = :v
                         RETURNING stok'
                    );
                    $updStok->execute([':qty' => $qty, ':v' => $idVarian]);
                    $sesudah = (int) $updStok->fetchColumn();

                    $pdo->prepare(
                        "INSERT INTO stok_log
                            (id_varian_produk, id_user, jenis_perubahan, jumlah_perubahan,
                             stok_sebelum, stok_sesudah, keterangan)
                         VALUES (:v, :u, 'masuk', :perubahan, :sebelum, :sesudah, :ket)"
                    )->execute([
                        ':v'         => $idVarian,
                        ':u'         => (int) $trx['id_pembeli'],
                        ':perubahan' => $qty,
                        ':sebelum'   => $sesudah - $qty,
                        ':sesudah'   => $sesudah,
                        ':ket'       => 'Pembayaran ' . $statusPembayaran . ' Midtrans ' . $orderId,
                    ]);
                }
            }

            $pdo->commit();

            // Kirim notifikasi email non-blocking setelah transaksi database selesai
            try {
                $pStmt = $pdo->prepare('SELECT id_user, username, email FROM users WHERE id_user = :id LIMIT 1');
                $pStmt->execute([':id' => (int) $trx['id_pembeli']]);
                $pembeli = $pStmt->fetch(\PDO::FETCH_ASSOC) ?: null;

                $sStmt = $pdo->prepare(
                    'SELECT u.id_user, u.username, u.email
                     FROM profil_penjual pp
                     JOIN users u ON u.id_user = pp.id_user
                     WHERE pp.id_profil_penjual = :pp
                     LIMIT 1'
                );
                $sStmt->execute([':pp' => (int) $trx['id_profil_penjual']]);
                $penjual = $sStmt->fetch(\PDO::FETCH_ASSOC) ?: null;

                $trxPayload = [
                    'kode_transaksi' => $orderId,
                    'total_harga'    => $trx['total_harga'],
                ];

                if ($trxStatus === 'settlement' || ($trxStatus === 'capture' && $fraudStatus === 'accept')) {
                    if ($pembeli && $penjual) {
                        NotificationService::notifyPaymentSuccess($pembeli, $penjual, $trxPayload);
                    }
                } elseif (in_array($trxStatus, ['deny', 'cancel', 'expire'], true)) {
                    if ($pembeli) {
                        NotificationService::notifyPaymentExpired($pembeli, $trxPayload);
                    }
                }
            } catch (\Throwable $mailErr) {
                error_log('Midtrans Email Notification Error: ' . $mailErr->getMessage());
            }

            Response::json(['ok' => true, 'message' => 'Notifikasi diproses.'], 200);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Midtrans Notification Error: ' . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Internal server error.'], 500);
        }
    }
}