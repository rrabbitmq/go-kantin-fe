<?php

namespace App\Controllers;

use App\Core\Database;
use App\Services\MidtransService;
use App\Services\NotificationService;

final class MidtransController
{
    private static function sendJson(array $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * POST /api/midtrans/notification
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
            self::sendJson([
                'ok'      => false,
                'message' => 'Signature tidak valid.',
                'debug'   => MidtransService::debugSignatureInfo($orderId, $statusCode, $grossAmount),
            ], 403);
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
                self::sendJson(['ok' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
                return;
            }

            $idTransaksi   = (int) $trx['id_transaksi'];
            $statusSaatIni = (string) $trx['status_transaksi'];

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
                self::sendJson(['ok' => true, 'message' => 'Status pembayaran diperbarui ke dikembalikan.'], 200);
                return;
            }

            if (in_array($statusSaatIni, ['dibayar', 'diproses', 'siap_diambil', 'selesai', 'dibatalkan'], true)) {
                $pdo->commit();
                self::sendJson(['ok' => true, 'message' => 'Notifikasi sudah diproses sebelumnya.'], 200);
                return;
            }

            if ($trxStatus === 'settlement' || ($trxStatus === 'capture' && $fraudStatus === 'accept')) {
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

            // Kirim notifikasi email non-blocking ke pembeli + seluruh penjual produk terkait
            try {
                $pStmt = $pdo->prepare('SELECT id_user, username, email FROM users WHERE id_user = :id LIMIT 1');
                $pStmt->execute([':id' => (int) $trx['id_pembeli']]);
                $pembeli = $pStmt->fetch(\PDO::FETCH_ASSOC) ?: null;

                // Kumpulkan semua penjual (pemilik stan + setiap penjual dari produk yang dibeli)
                $sellersMap = [];

                $stanStmt = $pdo->prepare(
                    'SELECT u.id_user, u.username, u.email
                     FROM profil_penjual pp
                     JOIN users u ON u.id_user = pp.id_user
                     WHERE pp.id_profil_penjual = :pp
                     LIMIT 1'
                );
                $stanStmt->execute([':pp' => (int) $trx['id_profil_penjual']]);
                if ($stanUser = $stanStmt->fetch(\PDO::FETCH_ASSOC)) {
                    $sellersMap[(int) $stanUser['id_user']] = $stanUser;
                }

                $prodSellerStmt = $pdo->prepare(
                    'SELECT DISTINCT u.id_user, u.username, u.email
                     FROM detail_transaksi dt
                     JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
                     JOIN produk p ON p.id_produk = vp.id_produk
                     JOIN users u ON u.id_user = p.id_penjual
                     WHERE dt.id_transaksi = :id
                       AND p.id_penjual IS NOT NULL'
                );
                $prodSellerStmt->execute([':id' => $idTransaksi]);
                foreach ($prodSellerStmt->fetchAll(\PDO::FETCH_ASSOC) as $ps) {
                    $sellersMap[(int) $ps['id_user']] = $ps;
                }

                $trxPayload = [
                    'id_transaksi'   => $idTransaksi,
                    'kode_transaksi' => $orderId,
                    'total_harga'    => $trx['total_harga'],
                ];

                if ($trxStatus === 'settlement' || ($trxStatus === 'capture' && $fraudStatus === 'accept')) {
                    $sellers = array_values($sellersMap);
                    if ($pembeli && !empty($sellers)) {
                        // Panggilan pertama mengirim email ke pembeli + penjual pertama
                        NotificationService::notifyPaymentSuccess($pembeli, $sellers[0], $trxPayload);

                        // Jika ada penjual produk lain di transaksi yang sama, kirimkan notifikasi juga
                        for ($i = 1; $i < count($sellers); $i++) {
                            NotificationService::notifyPaymentSuccess(
                                ['id_user' => 0, 'username' => '', 'email' => ''],
                                $sellers[$i],
                                $trxPayload
                            );
                        }
                    }
                } elseif (in_array($trxStatus, ['deny', 'cancel', 'expire'], true)) {
                    if ($pembeli) {
                        NotificationService::notifyPaymentExpired($pembeli, $trxPayload);
                    }
                }
            } catch (\Throwable $mailErr) {
                error_log('Midtrans Email Notification Error: ' . $mailErr->getMessage());
            }

            self::sendJson(['ok' => true, 'message' => 'Notifikasi diproses.'], 200);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Midtrans Notification Error: ' . $e->getMessage());
            self::sendJson(['ok' => false, 'message' => 'Internal server error.'], 500);
        }
    }

    /**
     * POST /api/midtrans/sync
     */
    public static function syncStatus(string $orderId): void {
        if ($orderId === '') {
            self::sendJson(['ok' => false, 'message' => 'order_id wajib diisi.'], 400);
            return;
        }

        try {
            $statusData = MidtransService::getTransactionStatus($orderId);
            if (empty($statusData['signature_key']) || empty($statusData['transaction_status'])) {
                self::sendJson(['ok' => false, 'message' => 'Transaksi belum tercatat di Midtrans.'], 404);
                return;
            }

            self::notification($statusData);
        } catch (\Throwable $e) {
            error_log('Midtrans Sync Error: ' . $e->getMessage());
            self::sendJson(['ok' => false, 'message' => $e->getMessage()], 502);
        }
    }
}