<?php

namespace App\Services;

use App\Core\Database;
use PDO;

final class NotificationService {
    private const STOCK_ALERT_INTERVAL_SECONDS = 10800; // 3 jam

    /**
     * Simpan notifikasi in-app ke tabel `notifikasi` sekaligus kirim email ke user terkait.
     */
    public static function notifyUser(int $idUser, string $judul, string $pesanHtml, bool $sendEmail = true): void {
        $pdo = Database::connection();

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
            "SELECT u.id_user
             FROM users u
             JOIN user_roles ur ON ur.id_user = u.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE LOWER(r.nama_role) = LOWER(:role)
               AND COALESCE(u.status_akun, 'aktif') = 'aktif'"
        );
        $stmt->execute([':role' => $namaRole]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $idUser) {
            self::notifyUser((int) $idUser, $judul, $pesanHtml, true);
        }
    }

    /**
     * Kumpulkan penerima staf (penjual pemilik produk, admin_penjual, dan super_admin) tanpa duplikat.
     *
     * @return array<int, array{id_user:int, username:string, email:string}>
     */
    private static function collectOrderStaffRecipients(PDO $pdo, int $idTransaksi = 0): array {
        $recipients = [];

        if ($idTransaksi > 0) {
            // 1. Penjual pemilik produk pada transaksi
            $prodSellerStmt = $pdo->prepare(
                "SELECT DISTINCT u.id_user, u.username, u.email
                 FROM detail_transaksi dt
                 JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
                 JOIN produk p ON p.id_produk = vp.id_produk
                 JOIN users u ON u.id_user = p.id_penjual
                 WHERE dt.id_transaksi = :id
                   AND p.id_penjual IS NOT NULL
                   AND COALESCE(u.status_akun, 'aktif') = 'aktif'"
            );
            $prodSellerStmt->execute([':id' => $idTransaksi]);
            foreach ($prodSellerStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $recipients[(int) $row['id_user']] = $row;
            }

            // 2. Pemilik stand transaksi
            $stanStmt = $pdo->prepare(
                "SELECT u.id_user, u.username, u.email
                 FROM transaksi t
                 JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
                 JOIN users u ON u.id_user = pp.id_user
                 WHERE t.id_transaksi = :id
                   AND COALESCE(u.status_akun, 'aktif') = 'aktif'
                 LIMIT 1"
            );
            $stanStmt->execute([':id' => $idTransaksi]);
            if ($stanRow = $stanStmt->fetch(PDO::FETCH_ASSOC)) {
                $recipients[(int) $stanRow['id_user']] = $stanRow;
            }
        }

        // 3. Semua admin_penjual & super_admin aktif
        $roleStmt = $pdo->query(
            "SELECT DISTINCT u.id_user, u.username, u.email
             FROM users u
             JOIN user_roles ur ON ur.id_user = u.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE LOWER(r.nama_role) IN ('admin_penjual', 'super_admin')
               AND COALESCE(u.status_akun, 'aktif') = 'aktif'"
        );
        foreach ($roleStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $recipients[(int) $row['id_user']] = $row;
        }

        return array_values($recipients);
    }

    /**
     * Kirim email pesanan masuk ke penjual produk, admin_penjual, dan super_admin.
     */
    public static function notifyNewOrderToStaff(
        int $idTransaksi,
        string $kodeTransaksi,
        float $totalHarga,
        string $metodeBayar,
        string $statusPembayaran,
        string $namaPembeli
    ): void {
        try {
            $pdo = Database::connection();
            $recipients = self::collectOrderStaffRecipients($pdo, $idTransaksi);
            if ($recipients === []) {
                return;
            }

            $kode   = htmlspecialchars($kodeTransaksi);
            $total  = number_format($totalHarga, 0, ',', '.');
            $metode = strtoupper($metodeBayar);
            $buyer  = htmlspecialchars($namaPembeli !== '' ? $namaPembeli : 'Pembeli');
            $isPaid = ($statusPembayaran === 'dibayar');

            $title = $isPaid
                ? "Pesanan Baru Dibayar #{$kode}"
                : "Pesanan Baru Masuk #{$kode}";

            $statusText = $isPaid
                ? 'Pembayaran telah <strong>LUNAS</strong> dan siap diproses.'
                : ($metodeBayar === 'tunai'
                    ? 'Pembayaran <strong>TUNAI</strong> saat pengambilan (menunggu konfirmasi).'
                    : 'Menunggu penyelesaian pembayaran <strong>QRIS</strong>.');

            foreach ($recipients as $staff) {
                $idStaff   = (int) ($staff['id_user'] ?? 0);
                $namaStaff = htmlspecialchars((string) ($staff['username'] ?? 'Admin'));
                if ($idStaff < 1) {
                    continue;
                }

                $body = "
                    <p>Halo <strong>{$namaStaff}</strong>,</p>
                    <p>Ada pesanan masuk baru di Go Kantin dari <strong>{$buyer}</strong>:</p>
                    <ul>
                        <li><strong>Kode Pesanan:</strong> #{$kode}</li>
                        <li><strong>Total Transaksi:</strong> Rp {$total}</li>
                        <li><strong>Metode:</strong> {$metode}</li>
                    </ul>
                    <p>{$statusText}</p>
                ";

                self::notifyUser($idStaff, $title, $body, true);
            }
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyNewOrderToStaff] ' . $e->getMessage());
        }
    }

    public static function notifyOrderCreated(array $pembeli, array $transaksi): void {
        try {
            $idUser = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $nama   = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            if ($idUser < 1) {
                return;
            }

            $idTransaksi = (int) ($transaksi['id_transaksi'] ?? 0);
            $kodeRaw     = (string) $transaksi['kode_transaksi'];
            $kode        = htmlspecialchars($kodeRaw);
            $totalFloat  = (float) $transaksi['total_harga'];
            $total       = number_format($totalFloat, 0, ',', '.');
            $metodeRaw   = (string) $transaksi['metode_pembayaran'];
            $metode      = strtoupper($metodeRaw);

            $instruksi = ($metodeRaw === 'qris')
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

            // Beritahu penjual, admin_penjual, dan super_admin via email
            self::notifyNewOrderToStaff(
                $idTransaksi,
                $kodeRaw,
                $totalFloat,
                $metodeRaw,
                'pending',
                (string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli')
            );
        } catch (\Throwable $e) {
            error_log('[NotificationService::notifyOrderCreated] ' . $e->getMessage());
        }
    }

    public static function notifyPaymentSuccess(array $pembeli, array $penjual, array $transaksi): void {
        try {
            $idPembeli   = (int) ($pembeli['id_user'] ?? $pembeli['id'] ?? 0);
            $namaPembeli = htmlspecialchars((string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli'));
            $idTransaksi = (int) ($transaksi['id_transaksi'] ?? 0);

            $kodeRaw    = (string) $transaksi['kode_transaksi'];
            $kode       = htmlspecialchars($kodeRaw);
            $totalFloat = (float) $transaksi['total_harga'];
            $total      = number_format($totalFloat, 0, ',', '.');

            if ($idPembeli > 0) {
                $titlePembeli = "Pembayaran Lunas - Pesanan #{$kode}";
                $bodyPembeli  = "
                    <p>Halo <strong>{$namaPembeli}</strong>,</p>
                    <p>Pembayaran untuk pesanan <strong>#{$kode}</strong> sebesar <strong>Rp {$total}</strong> telah diterima.</p>
                    <p>Pesananmu diteruskan ke kantin untuk segera disiapkan.</p>
                ";
                self::notifyUser($idPembeli, $titlePembeli, $bodyPembeli, true);
            }

            if ($idTransaksi > 0) {
                self::notifyNewOrderToStaff(
                    $idTransaksi,
                    $kodeRaw,
                    $totalFloat,
                    'qris',
                    'dibayar',
                    (string) ($pembeli['username'] ?? $pembeli['nama'] ?? 'Pembeli')
                );
            } else {
                $idPenjual   = (int) ($penjual['id_user'] ?? $penjual['id'] ?? 0);
                $namaPenjual = htmlspecialchars((string) ($penjual['username'] ?? $penjual['nama'] ?? 'Penjual'));
                if ($idPenjual > 0) {
                    $titlePenjual = "Pesanan Baru Dibayar #{$kode}";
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
                'dibayar'      => ['Pesanan Diterima', "Pesanan <strong>#{$kode}</strong> telah diterima oleh kantin dan masuk antrean."],
                'diproses'     => ['Pesanan Sedang Disiapkan', "Pesanan <strong>#{$kode}</strong> sedang dimasak/disiapkan oleh penjual."],
                'siap_diambil' => ['Pesanan Siap Diambil!', "Pesanan <strong>#{$kode}</strong> sudah selesai disiapkan. Silakan segera ambil di stan kantin."],
                'selesai'      => ['Pesanan Selesai', "Terima kasih! Pesanan <strong>#{$kode}</strong> telah selesai diambil."],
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
     * Cek interval 3 jam (10.800 detik) untuk pop-up & email peringatan stok menipis/habis.
     * Mengembalikan true jika pop-up dan email harus dipicu sekarang.
     *
     * @param array<int, array{nama:string, stok:int}> $lowStockItems
     */
    public static function checkAndTriggerPeriodicStockAlert(PDO $pdo, int $userId, array $lowStockItems): bool {
        if ($userId < 1 || $lowStockItems === []) {
            return false;
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT EXTRACT(EPOCH FROM (NOW() - created_at)) AS elapsed
                 FROM notifikasi
                 WHERE id_user = :u AND judul = 'STOCK_ALERT_3H'
                 ORDER BY created_at DESC
                 LIMIT 1"
            );
            $stmt->execute([':u' => $userId]);
            $elapsed = $stmt->fetchColumn();

            if ($elapsed !== false && (float) $elapsed < self::STOCK_ALERT_INTERVAL_SECONDS) {
                return false;
            }

            // Catat timestamp siklus 3 jam baru
            $ins = $pdo->prepare(
                "INSERT INTO notifikasi (id_user, judul, pesan, status_dibaca, created_at)
                 VALUES (:u, 'STOCK_ALERT_3H', :pesan, true, NOW())"
            );
            $ins->execute([
                ':u'     => $userId,
                ':pesan' => 'Peringatan stok menipis (' . count($lowStockItems) . ' item)',
            ]);

            // Kirim email ringkasan stok menipis/habis ke user terkait
            $uStmt = $pdo->prepare('SELECT username, email FROM users WHERE id_user = :u LIMIT 1');
            $uStmt->execute([':u' => $userId]);
            $user = $uStmt->fetch(PDO::FETCH_ASSOC);

            if ($user && !empty($user['email'])) {
                $namaUser = htmlspecialchars((string) ($user['username'] ?? 'Admin'));
                $listHtml = '';
                foreach ($lowStockItems as $item) {
                    $namaItem = htmlspecialchars((string) ($item['nama'] ?? 'Menu'));
                    $sisa     = (int) ($item['stok'] ?? 0);
                    $badge    = $sisa === 0 ? '<strong>HABIS (0)</strong>' : "sisa <strong>{$sisa}</strong>";
                    $listHtml .= "<li>{$namaItem} &mdash; {$badge}</li>";
                }

                $subject = 'Peringatan Stok Menipis / Habis (' . count($lowStockItems) . ' Menu) - Go Kantin';
                $body    = "
                    <p>Halo <strong>{$namaUser}</strong>,</p>
                    <p>Berikut daftar menu yang stoknya menipis atau habis (pengingat berkala tiap 3 jam):</p>
                    <ul>{$listHtml}</ul>
                    <p>Silakan buka halaman <strong>Manajemen Menu &amp; Stok</strong> di Go Kantin untuk memperbarui stok.</p>
                ";

                MailerService::send((string) $user['email'], (string) $user['username'], $subject, $body);
            }

            return true;
        } catch (\Throwable $e) {
            error_log('[NotificationService::checkAndTriggerPeriodicStockAlert] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ambil daftar key notifikasi yang sudah ditandai dibaca oleh user.
     *
     * @return array<string, bool>
     */
    public static function getReadKeys(PDO $pdo, int $userId): array {
        if ($userId < 1) {
            return [];
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT SUBSTRING(judul FROM 6) AS notif_key
                 FROM notifikasi
                 WHERE id_user = :u
                   AND status_dibaca = TRUE
                   AND judul LIKE 'READ:%'
                   AND created_at >= NOW() - INTERVAL '7 days'"
            );
            $stmt->execute([':u' => $userId]);
            $map = [];
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $key) {
                $key = trim((string) $key);
                if ($key !== '') {
                    $map[$key] = true;
                }
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Tandai satu atau beberapa key notifikasi sebagai sudah dibaca.
     *
     * @param array<int, string> $keys
     */
    public static function markKeysRead(PDO $pdo, int $userId, array $keys): void {
        if ($userId < 1 || $keys === []) {
            return;
        }

        $existing = self::getReadKeys($pdo, $userId);
        $ins = $pdo->prepare(
            "INSERT INTO notifikasi (id_user, judul, pesan, status_dibaca, created_at)
             VALUES (:u, :judul, 'Dibaca', true, NOW())"
        );

        foreach ($keys as $rawKey) {
            $k = trim((string) $rawKey);
            if ($k === '' || isset($existing[$k])) {
                continue;
            }
            $existing[$k] = true;
            $ins->execute([
                ':u'     => $userId,
                ':judul' => 'READ:' . mb_substr($k, 0, 180),
            ]);
        }
    }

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