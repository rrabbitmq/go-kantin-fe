<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/input.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

$auth          = requireAuth();
$currentUserId = (int) ($auth['sub'] ?? 0);
$method        = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getConnection();

    $cekRole = $pdo->prepare(
        "SELECT 1
         FROM user_roles ur
         JOIN roles r ON r.id_role = ur.id_role
         WHERE ur.id_user = :id AND r.nama_role = 'super_admin'
         LIMIT 1"
    );
    $cekRole->execute([':id' => $currentUserId]);
    if (!$cekRole->fetchColumn()) {
        jsonResponse(403, ['message' => 'Akses ditolak. Khusus Super Admin.']);
    }

    if ($method === 'GET') {
        $rawUsers = $pdo->query('SELECT * FROM users ORDER BY id_user ASC')->fetchAll();
        $roleRows = $pdo->query(
            'SELECT ur.id_user, r.id_role, r.nama_role
             FROM user_roles ur
             JOIN roles r ON r.id_role = ur.id_role
             ORDER BY r.id_role ASC'
        )->fetchAll();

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
        )->fetchAll();

        jsonResponse(200, [
            'success' => true,
            'data'    => [
                'users' => $users,
                'roles' => $roles,
            ],
        ]);
    }

    $in = getInput();

    if ($method === 'POST') {
        $idUser   = (int) ($in['id_user'] ?? 0);
        $isEdit   = $idUser > 0;
        $username = trim((string) ($in['username'] ?? ''));
        $email    = trim((string) ($in['email'] ?? ''));
        $password = (string) ($in['password'] ?? '');
        $status   = (string) ($in['status_akun'] ?? 'aktif');
        $roleIds  = array_values(array_unique(array_filter(array_map('intval', (array) ($in['roles'] ?? [])))));

        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            jsonResponse(422, ['message' => 'Username harus 3–50 karakter (huruf, angka, titik, underscore, strip).']);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(422, ['message' => 'Format email tidak valid.']);
        }
        if ((!$isEdit || $password !== '') && strlen($password) < 8) {
            jsonResponse(422, ['message' => 'Password minimal 8 karakter.']);
        }
        if (!in_array($status, ['aktif', 'nonaktif', 'pending', 'ditolak'], true)) {
            jsonResponse(422, ['message' => 'Status akun tidak valid.']);
        }
        if ($roleIds === []) {
            jsonResponse(422, ['message' => 'Pilih minimal satu role.']);
        }

        $dupUser = $pdo->prepare('SELECT 1 FROM users WHERE lower(username) = lower(:u) AND id_user <> :id');
        $dupUser->execute([':u' => $username, ':id' => $idUser]);
        if ($dupUser->fetchColumn()) {
            jsonResponse(409, ['message' => 'Username sudah digunakan.']);
        }

        if ($email !== '') {
            $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE lower(email) = lower(:e) AND id_user <> :id');
            $dupEmail->execute([':e' => $email, ':id' => $idUser]);
            if ($dupEmail->fetchColumn()) {
                jsonResponse(409, ['message' => 'Email sudah digunakan.']);
            }
        }

        $pdo->beginTransaction();
        try {
            if ($isEdit) {
                if ($idUser === $currentUserId && $status !== 'aktif') {
                    $pdo->rollBack();
                    jsonResponse(422, ['message' => 'Akun Anda sendiri harus tetap aktif.']);
                }

                if ($password !== '') {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET username = :u, email = :e, password_hash = :p, status_akun = :s WHERE id_user = :id'
                    );
                    $stmt->execute([
                        ':u'  => $username,
                        ':e'  => $email !== '' ? strtolower($email) : null,
                        ':p'  => password_hash($password, PASSWORD_BCRYPT),
                        ':s'  => $status,
                        ':id' => $idUser,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET username = :u, email = :e, status_akun = :s WHERE id_user = :id'
                    );
                    $stmt->execute([
                        ':u'  => $username,
                        ':e'  => $email !== '' ? strtolower($email) : null,
                        ':s'  => $status,
                        ':id' => $idUser,
                    ]);
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash, status_akun)
                     VALUES (:u, :e, :p, :s)
                     RETURNING id_user'
                );
                $stmt->execute([
                    ':u' => $username,
                    ':e' => $email !== '' ? strtolower($email) : null,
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
            jsonResponse($isEdit ? 200 : 201, [
                'success' => true,
                'message' => $isEdit ? "Pengguna {$username} diperbarui." : "Pengguna {$username} ditambahkan.",
                'data'    => ['id_user' => $idUser],
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            jsonResponse(500, ['message' => 'Gagal menyimpan pengguna.']);
        }
    }

    if ($method === 'DELETE') {
        $idUser = (int) ($_GET['id'] ?? $in['id_user'] ?? 0);
        if ($idUser < 1) {
            jsonResponse(422, ['message' => 'ID pengguna tidak valid.']);
        }
        if ($idUser === $currentUserId) {
            jsonResponse(422, ['message' => 'Anda tidak dapat menghapus akun sendiri.']);
        }

        try {
            $del = $pdo->prepare('DELETE FROM users WHERE id_user = :id');
            $del->execute([':id' => $idUser]);
            if ($del->rowCount() === 0) {
                jsonResponse(404, ['message' => 'Pengguna tidak ditemukan.']);
            }
            jsonResponse(200, ['success' => true, 'message' => 'Pengguna dihapus.']);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23503'
                ? 'Pengguna masih memiliki data transaksi/produk. Ubah statusnya menjadi nonaktif.'
                : 'Gagal menghapus pengguna.';
            jsonResponse(409, ['message' => $msg]);
        }
    }

    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}