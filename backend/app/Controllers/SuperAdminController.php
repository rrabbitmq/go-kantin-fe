<?php

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\Response;
use App\Middleware\AuthMiddleware;

final class SuperAdminController {
    public static function indexUsers(): void {
        AuthMiddleware::handle('super_admin');

        try {
            $pdo = Database::connection();

            $rawUsers = $pdo->query('SELECT * FROM users ORDER BY id_user ASC')->fetchAll(\PDO::FETCH_ASSOC);
            $roleRows = $pdo->query(
                'SELECT ur.id_user, r.id_role, r.nama_role
                 FROM user_roles ur
                 JOIN roles r ON r.id_role = ur.id_role
                 ORDER BY r.id_role ASC'
            )->fetchAll(\PDO::FETCH_ASSOC);

            $rolesByUser   = [];
            $roleIdsByUser = [];
            foreach ($roleRows as $rr) {
                $uid = (int) $rr['id_user'];
                $rolesByUser[$uid][]   = (string) $rr['nama_role'];
                $roleIdsByUser[$uid][] = (int) $rr['id_role'];
            }

            $users = [];
            foreach ($rawUsers as $u) {
                $uid = (int) $u['id_user'];
                $users[] = [
                    'id_user'     => $uid,
                    'username'    => (string) ($u['username'] ?? ''),
                    'email'       => (string) ($u['email'] ?? ''),
                    'status_akun' => (string) ($u['status_akun'] ?? 'aktif'),
                    'created_at'  => $u['created_at'] ?? $u['dibuat_pada'] ?? null,
                    'roles'       => $rolesByUser[$uid] ?? [],
                    'role_ids'    => $roleIdsByUser[$uid] ?? [],
                ];
            }

            $roles = $pdo->query(
                "SELECT id_role, nama_role, COALESCE(deskripsi, '') AS deskripsi
                 FROM roles
                 ORDER BY id_role ASC"
            )->fetchAll(\PDO::FETCH_ASSOC);

            Response::json([
                'ok'   => true,
                'data' => [
                    'users' => $users,
                    'roles' => $roles,
                ],
            ], 200);
        } catch (\Throwable $e) {
            error_log('SuperAdmin indexUsers: ' . $e->getMessage());
            Response::json([
                'ok'      => false,
                'message' => 'Gagal memuat pengguna: ' . $e->getMessage(),
            ], 500);
        }
    }

    public static function saveUser(array $in): void {
        AuthMiddleware::handle('super_admin');
        $current = AuthMiddleware::user();
        $pdo     = Database::connection();

        $idUser   = (int) ($in['id_user'] ?? 0);
        $isEdit   = $idUser > 0;
        $username = trim((string) ($in['username'] ?? ''));
        $email    = trim((string) ($in['email'] ?? ''));
        $password = (string) ($in['password'] ?? '');
        $status   = (string) ($in['status_akun'] ?? 'aktif');
        $roleIds  = array_values(array_unique(array_filter(array_map('intval', (array) ($in['roles'] ?? [])))));

        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            Response::json(['ok' => false, 'message' => 'Username harus 3–50 karakter (huruf, angka, titik, underscore, strip).'], 422);
            exit;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::json(['ok' => false, 'message' => 'Format email tidak valid.'], 422);
            exit;
        }
        if ((!$isEdit || $password !== '') && strlen($password) < 8) {
            Response::json(['ok' => false, 'message' => 'Password minimal 8 karakter.'], 422);
            exit;
        }
        if (!in_array($status, ['aktif', 'nonaktif', 'pending'], true)) {
            Response::json(['ok' => false, 'message' => 'Status akun tidak valid.'], 422);
            exit;
        }
        if ($roleIds === []) {
            Response::json(['ok' => false, 'message' => 'Pilih minimal satu role.'], 422);
            exit;
        }

        $dupStmt = $pdo->prepare('SELECT 1 FROM users WHERE lower(username) = lower(:u) AND id_user <> :id');
        $dupStmt->execute([':u' => $username, ':id' => $idUser]);
        if ($dupStmt->fetchColumn()) {
            Response::json(['ok' => false, 'message' => 'Username sudah digunakan.'], 409);
            exit;
        }

        if ($email !== '') {
            $mailStmt = $pdo->prepare('SELECT 1 FROM users WHERE lower(email) = lower(:e) AND id_user <> :id');
            $mailStmt->execute([':e' => $email, ':id' => $idUser]);
            if ($mailStmt->fetchColumn()) {
                Response::json(['ok' => false, 'message' => 'Email sudah digunakan.'], 409);
                exit;
            }
        }

        $colStmt = $pdo->query(
            "SELECT column_name FROM information_schema.columns
             WHERE table_name = 'users' AND column_name IN ('password_hash', 'password')
             LIMIT 1"
        );
        $passCol = (string) ($colStmt->fetchColumn() ?: 'password_hash');

        $pdo->beginTransaction();
        try {
            if ($isEdit) {
                if ($idUser === (int) ($current['id'] ?? 0) && $status !== 'aktif') {
                    $pdo->rollBack();
                    Response::json(['ok' => false, 'message' => 'Akun Anda sendiri harus tetap aktif.'], 422);
                    exit;
                }

                if ($password !== '') {
                    $sql = "UPDATE users SET username = :u, email = :e, {$passCol} = :p, status_akun = :s WHERE id_user = :id";
                    $params = [
                        ':u'  => $username,
                        ':e'  => $email !== '' ? $email : null,
                        ':p'  => password_hash($password, PASSWORD_BCRYPT),
                        ':s'  => $status,
                        ':id' => $idUser,
                    ];
                } else {
                    $sql = "UPDATE users SET username = :u, email = :e, status_akun = :s WHERE id_user = :id";
                    $params = [
                        ':u'  => $username,
                        ':e'  => $email !== '' ? $email : null,
                        ':s'  => $status,
                        ':id' => $idUser,
                    ];
                }
                $pdo->prepare($sql)->execute($params);
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO users (username, email, {$passCol}, status_akun)
                     VALUES (:u, :e, :p, :s)
                     RETURNING id_user"
                );
                $stmt->execute([
                    ':u' => $username,
                    ':e' => $email !== '' ? $email : null,
                    ':p' => password_hash($password, PASSWORD_BCRYPT),
                    ':s' => $status,
                ]);
                $idUser = (int) $stmt->fetchColumn();
            }

            $pdo->prepare('DELETE FROM user_roles WHERE id_user = :id')->execute([':id' => $idUser]);
            $insRole = $pdo->prepare('INSERT INTO user_roles (id_user, id_role) VALUES (:u, :r)');
            foreach ($roleIds as $rid) {
                $insRole->execute([':u' => $idUser, ':r' => $rid]);
            }

            $pdo->commit();
            Response::json([
                'ok'      => true,
                'message' => $isEdit ? "Pengguna {$username} diperbarui." : "Pengguna {$username} ditambahkan.",
                'data'    => ['id_user' => $idUser],
            ], $isEdit ? 200 : 201);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            Response::json(['ok' => false, 'message' => 'Gagal menyimpan data pengguna.'], 500);
        }
    }

    public static function deleteUser(int $idUser): void {
        AuthMiddleware::handle('super_admin');
        $current = AuthMiddleware::user();

        if ($idUser < 1) {
            Response::json(['ok' => false, 'message' => 'ID pengguna tidak valid.'], 422);
            exit;
        }
        if ($idUser === (int) ($current['id'] ?? 0)) {
            Response::json(['ok' => false, 'message' => 'Anda tidak dapat menghapus akun sendiri.'], 422);
            exit;
        }

        $pdo = Database::connection();
        try {
            $stmt = $pdo->prepare('DELETE FROM users WHERE id_user = :id');
            $stmt->execute([':id' => $idUser]);
            if ($stmt->rowCount() === 0) {
                Response::json(['ok' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
                exit;
            }
            Response::json(['ok' => true, 'message' => 'Pengguna berhasil dihapus.'], 200);
        } catch (\PDOException $e) {
            $msg = $e->getCode() === '23503'
                ? 'Pengguna masih memiliki data transaksi/produk. Ubah status akun menjadi nonaktif.'
                : 'Gagal menghapus pengguna.';
            Response::json(['ok' => false, 'message' => $msg], 409);
        }
    }
}