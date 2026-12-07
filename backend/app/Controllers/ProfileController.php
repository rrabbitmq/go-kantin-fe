<?php

namespace App\Controllers;

use App\Controllers\ProfileControllers;
use App\Helpers\Response;
use App\Core\Database;
use App\Middleware\AuthMiddleware;

final class ProfileController {
    public static function show(): void {
        AuthMiddleware::handle();
        $auth   = AuthMiddleware::user();
        $userId = (int) ($auth['id'] ?? 0);
        $roles  = (array) ($auth['roles'] ?? []);

        $pdo  = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id_user = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            Response::json(['ok' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
            exit;
        }

        $account = [
            'id_user'     => (int) $row['id_user'],
            'username'    => (string) ($row['username'] ?? ''),
            'email'       => $row['email'] ?? null,
            'status_akun' => (string) ($row['status_akun'] ?? 'aktif'),
            'wajib_ganti_password' =>filter_var($row['wajib_ganti_password'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'created_at'  => $row['created_at'] ?? $row['dibuat_pada'] ?? null,
        ];

        $systemStats = null;
        if (in_array('super_admin', $roles, true)) {
            $systemStats = [
                'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'roles' => (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(),
            ];
        }

        Response::json([
            'ok'   => true,
            'data' => [
                'account'     => $account,
                'roles'       => $roles,
                'systemStats' => $systemStats,
            ],
        ], 200);
    }

    public static function updateAccount(array $in): void {
        AuthMiddleware::handle();
        $auth   = AuthMiddleware::user();
        $userId = (int) ($auth['id'] ?? 0);

        $username = trim((string) ($in['username'] ?? ''));
        $email    = trim((string) ($in['email'] ?? ''));

        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            Response::json(['ok' => false, 'message' => 'Username 3–50 karakter (huruf, angka, titik, underscore, strip).'], 422);
            exit;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::json(['ok' => false, 'message' => 'Format email tidak valid.'], 422);
            exit;
        }

        $pdo = Database::connection();

        $dupUser = $pdo->prepare('SELECT 1 FROM users WHERE lower(username) = lower(:u) AND id_user <> :id');
        $dupUser->execute([':u' => $username, ':id' => $userId]);
        if ($dupUser->fetchColumn()) {
            Response::json(['ok' => false, 'message' => 'Username sudah digunakan.'], 409);
            exit;
        }

        if ($email !== '') {
            $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE lower(email) = lower(:e) AND id_user <> :id');
            $dupEmail->execute([':e' => $email, ':id' => $userId]);
            if ($dupEmail->fetchColumn()) {
                Response::json(['ok' => false, 'message' => 'Email sudah digunakan.'], 409);
                exit;
            }
        }

        try {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET username = :u, email = :e
                 WHERE id_user = :id
                 RETURNING id_user, username, email, status_akun, created_at'
            );
            $stmt->execute([
                ':u'  => $username,
                ':e'  => $email !== '' ? $email : null,
                ':id' => $userId,
            ]);
            $updated = $stmt->fetch(\PDO::FETCH_ASSOC);

            Response::json([
                'ok'      => true,
                'message' => 'Data akun berhasil diperbarui.',
                'data'    => ['account' => $updated],
            ], 200);
        } catch (\Throwable $e) {
            error_log($e->getMessage());
            Response::json(['ok' => false, 'message' => 'Gagal menyimpan data akun.'], 500);
        }
    }

    public static function updatePassword(array $in): void {
        AuthMiddleware::handle();
        $auth   = AuthMiddleware::user();
        $userId = (int) ($auth['id'] ?? 0);

        $current = (string) ($in['current_password'] ?? '');
        $new     = (string) ($in['new_password'] ?? '');
        $confirm = (string) ($in['new_password_confirm'] ?? '');

        $pdo = Database::connection();

        $colStmt = $pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_name = 'users' AND column_name IN ('password_hash', 'password')
             LIMIT 1"
        );
        $passCol = (string) ($colStmt->fetchColumn() ?: 'password_hash');

        $stmt = $pdo->prepare("SELECT {$passCol}, COALESCE(wajib_ganti_password, false) AS wajib_ganti FROM users WHERE id_user = :id LIMIT 1");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $hash = $row[$passCol] ?? null;
        $wajibGanti = filter_var($row['wajib_ganti'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (!$wajibGanti) {
            if (!is_string($hash) || !password_verify($current, $hash)) {
                Response::json(['ok' => false, 'message' => 'Password saat ini salah.'], 422);
                exit;
            }
        }

        if (strlen($new) < 8) {
            Response::json(['ok' => false, 'message' => 'Password baru minimal 8 karakter.'], 422);
            exit;
        }

        if ($new !== $confirm) {
            Response::json(['ok' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
            exit;
        }

        if (is_string($hash) && password_verify($new, $hash)) {
            Response::json(['ok' => false, 'message' => 'Password baru harus berbeda dari password saat ini.'], 422);
            exit;
        }

        try {
            $upd = $pdo->prepare("UPDATE users SET {$passCol} = :p, wajib_ganti_password = false, update_at = NOW() WHERE id_user = :id");
            $upd->execute([
                ':p'  => password_hash($new, PASSWORD_BCRYPT),
                ':id' => $userId,
            ]);

            Response::json([
                'ok'      => true,
                'message' => 'Password berhasil diganti.',
            ], 200);
        } catch (\Throwable $e) {
            error_log($e->getMessage());
            Response::json(['ok' => false, 'message' => 'Gagal mengganti password.'], 500);
        }
    }
}