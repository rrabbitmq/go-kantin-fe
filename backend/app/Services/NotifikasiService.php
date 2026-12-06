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
}