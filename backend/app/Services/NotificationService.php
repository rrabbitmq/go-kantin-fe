<?php

namespace App\Services;

use App\Core\Database;
use PDO;

final class NotificationService {
    /**
     * Simpan notifikasi in-app ke tabel `notifikasi` sekaligus kirim email ke user terkait.
     */
    public static function notifyUser(int $idUser, string $judul, string $pesanHtml, bool $sendEmail = true): void {
        $pdo = Database::connection();

        // 1. Simpan ke tabel notifikasi (untuk pop-up saat user login)
        $stmt = $pdo->prepare(
            'INSERT INTO notifikasi (id_user, judul, pesan, status_dibaca, created_at)
             VALUES (:id_user, :judul, :pesan, false, NOW())'
        );
        $stmt->execute([
            ':id_user' => $idUser,
            ':judul'   => $judul,
            ':pesan'   => strip_tags($pesanHtml),
        ]);

        if (!$sendEmail) {
            return;
        }

        // 2. Ambil email & username penerima
        $uStmt = $pdo->prepare('SELECT username, email FROM users WHERE id_user = :id LIMIT 1');
        $uStmt->execute([':id' => $idUser]);
        $user = $uStmt->fetch(PDO::FETCH_ASSOC);

        if ($user && !empty($user['email'])) {
            MailerService::send((string) $user['email'], (string) $user['username'], $judul, $pesanHtml);
        }
    }

    /**
     * Kirim notifikasi & email ke semua user berdasarkan nama_role (contoh: 'super_admin', 'admin_penjual').
     */
    public static function notifyByRole(string $namaRole, string $judul, string $pesanHtml): void {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT u.id_user
             FROM users u
             JOIN user_roles ur ON ur.id_user = u.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE LOWER(r.nama_role) = LOWER(:role)'
        );
        $stmt->execute([':role' => $namaRole]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $idUser) {
            self::notifyUser((int) $idUser, $judul, $pesanHtml, true);
        }
    }

    public static function notifyOrderCreated(array $pembeli, array $transaksi): void {
        try {
            $idUser = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $nama   = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            if ($idUser < 1) {
                return;
            }

            $kode   = htmlspecialchars((string) $transaksi['kode_transaksi']);
            $total  = number_format((float) $transaksi['total_harga'], 0, ',', '.');
            $metode = strtoupper((string) $transaksi['metode_pembayaran']);

            $instruksi = ($transaksi['metode_pembayaran'] === 'qris')
                ? 'Silakan selesaikan pembayaran melalui QRIS sebelum batas waktu berakhir.'
                : 'Silakan lakukan pembayaran tunai langsung di kasir kantin untuk memproses pesanan.';

            $title = "Pesanan #{$kode} Menunggu Pembayaran";
            $body  = "
                <p>Halo <strong>{$nama}</strong>,</p>
                <p>Pesanan kamu berhasil dibuat dengan rincian berikut:</p>
                <ul>
                    <li><strong>Kode Pesanan:</strong> #{$kode}</li>
                    <li><strong>Total Bayar:</strong> Rp {$total}</li>
                    <li><strong>Metode Pembayaran:</strong> {$metode}</li>
                </ul>
                <p>{$instruksi}</p>
            ";

            self::notifyUser($idUser, $title, $body, true);
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyOrderCreated] ' . $e->getMessage());
        }
    }

    public static function notifyPaymentSuccess(array $pembeli, array $penjual, array $transaksi): void {
        try {
            $idPembeli   = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $namaPembeli = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            $idPenjual   = (int) ($penjual['id_user'] ?? $penjual['id'] ?? 0);
            $namaPenjual = htmlspecialchars((string) ($penjual['username'] ?? $penjual['nama'] ?? 'Penjual'));

            $kode  = htmlspecialchars((string) $transaksi['kode_transaksi']);
            $total = number_format((float) $transaksi['total_harga'], 0, ',', '.');

            if ($idPembeli > 0) {
                $titlePembeli = "Pembayaran Lunas - Pesanan #{$kode}";
                $bodyPembeli  = "
                    <p>Halo <strong>{$namaPembeli}</strong>,</p>
                    <p>Pembayaran untuk pesanan <strong>#{$kode}</strong> sebesar <strong>Rp {$total}</strong> telah diterima.</p>
                    <p>Pesananmu diteruskan ke kantin untuk segera disiapkan.</p>
                ";
                self::notifyUser($idPembeli, $titlePembeli, $bodyPembeli, true);
            }

            if ($idPenjual > 0) {
                $titlePenjual = "Pesanan Baru Masuk #{$kode}";
                $bodyPenjual  = "
                    <p>Halo <strong>{$namaPenjual}</strong>,</p>
                    <p>Ada pesanan baru yang sudah lunas dari <strong>{$namaPembeli}</strong>:</p>
                    <ul>
                        <li><strong>Kode Pesanan:</strong> #{$kode}</li>
                        <li><strong>Total Transaksi:</strong> Rp {$total}</li>
                    </ul>
                    <p>Silakan buka dashboard Go Kantin untuk segera memproses pesanan.</p>
                ";
                self::notifyUser($idPenjual, $titlePenjual, $bodyPenjual, true);
            }
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyPaymentSuccess] ' . $e->getMessage());
        }
    }

    public static function notifyOrderStatusUpdated(array $pembeli, array $transaksi, string $statusBaru, string $alasan = ''): void {
        try {
            $idPembeli   = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $namaPembeli = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            if ($idPembeli < 1) {
                return;
            }

            $kode = htmlspecialchars((string) $transaksi['kode_transaksi']);
            $mapPesan = [
                'diproses'     => ['Pesanan Sedang Disiapkan', "Pesanan <strong>#{$kode}</strong> sedang dimasak/disiapkan oleh penjual."],
                'siap_diambil' => ['Pesanan Siap Diambil!', "Pesanan <strong>#{$kode}</strong> sudah selesai disiapkan. Silakan segera ambil di stan kantin."],
                'dibatalkan'   => ['Pesanan Dibatalkan', "Mohon maaf, pesanan <strong>#{$kode}</strong> dibatalkan oleh penjual." . ($alasan !== '' ? "<br><strong>Alasan:</strong> " . htmlspecialchars($alasan) : '')],
            ];

            if (!isset($mapPesan[$statusBaru])) {
                return;
            }

            [$judulStatus, $detailHtml] = $mapPesan[$statusBaru];
            $title = "{$judulStatus} (#{$kode})";
            $body  = "<p>Halo <strong>{$namaPembeli}</strong>,</p><p>{$detailHtml}</p>";

            self::notifyUser($idPembeli, $title, $body, true);
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyOrderStatusUpdated] ' . $e->getMessage());
        }
    }

    public static function notifyPaymentExpired(array $pembeli, array $transaksi): void {
        try {
            $idPembeli   = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $namaPembeli = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            if ($idPembeli < 1) {
                return;
            }

            $kode  = htmlspecialchars((string) $transaksi['kode_transaksi']);
            $title = "Pembayaran Kedaluwarsa - Pesanan #{$kode}";
            $body  = "
                <p>Halo <strong>{$namaPembeli}</strong>,</p>
                <p>Batas waktu pembayaran untuk pesanan <strong>#{$kode}</strong> telah berakhir sehingga pesanan dibatalkan secara otomatis.</p>
                <p>Silakan lakukan pemesanan ulang melalui aplikasi Go Kantin jika masih membutuhkan.</p>
            ";

            self::notifyUser($idPembeli, $title, $body, true);
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyPaymentExpired] ' . $e->getMessage());
        }
    }

    public static function notifyStockAlert(array $penjual, string $namaMenu, int $sisaStok): void {
        try {
            $idPenjual   = (int) ($penjual['id_user'] ?? $penjual['id'] ?? 0);
            $namaPenjual = htmlspecialchars((string) ($penjual['username'] ?? $penjual['nama'] ?? 'Penjual'));
            if ($idPenjual < 1) {
                return;
            }

            $menuAman = htmlspecialchars($namaMenu);
            $isHabis  = ($sisaStok <= 0);

            $title = $isHabis
                ? "Stok Habis: {$menuAman}"
                : "Stok Menipis ({$sisaStok} tersisa): {$menuAman}";

            $body = $isHabis
                ? "<p>Halo <strong>{$namaPenjual}</strong>,</p><p>Stok menu <strong>{$menuAman}</strong> saat ini telah <strong>HABIS (0)</strong>. Segera perbarui stok agar pembeli dapat kembali memesan.</p>"
                : "<p>Halo <strong>{$namaPenjual}</strong>,</p><p>Stok menu <strong>{$menuAman}</strong> tersisa <strong>{$sisaStok} porsi</strong>. Segera lakukan restok sebelum habis.</p>";

            self::notifyUser($idPenjual, $title, $body, true);
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyStockAlert] ' . $e->getMessage());
        }
    }
    /**
     * 6. Pengingat pembayaran QRIS yang masih pending setelah 5 menit -> ke Pembeli
     */
    public static function notifyQrisReminder(array $pembeli, array $transaksi): void {
        try {
            $idPembeli   = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $namaPembeli = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            if ($idPembeli < 1) {
                return;
            }

            $kode  = htmlspecialchars((string) $transaksi['kode_transaksi']);
            $total = number_format((float) $transaksi['total_harga'], 0, ',', '.');

            $title = "Pengingat Pembayaran QRIS - Pesanan #{$kode}";
            $body  = "
                <p>Halo <strong>{$namaPembeli}</strong>,</p>
                <p>Pesanan <strong>#{$kode}</strong> sebesar <strong>Rp {$total}</strong> masih menunggu pembayaran QRIS.</p>
                <p>Segera selesaikan pemindaian kode QRIS di halaman riwayat pesanan Go Kantin sebelum batas waktu pembayaran berakhir dan pesanan dibatalkan otomatis.</p>
            ";

            self::notifyUser($idPembeli, $title, $body, true);
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyQrisReminder] ' . $e->getMessage());
        }
    }
}