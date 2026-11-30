<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/response.php';
require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/input.php';
require_once __DIR__ . '/../../config/auth.php';

handleCors();

$auth   = requireAuth();
$userId = (int) ($auth['sub'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getConnection();

    $roleStmt = $pdo->prepare(
        'SELECT r.nama_role
         FROM user_roles ur
         JOIN roles r ON r.id_role = ur.id_role
         WHERE ur.id_user = :id
         ORDER BY r.id_role'
    );
    $roleStmt->execute([':id' => $userId]);
    $roles = array_column($roleStmt->fetchAll(), 'nama_role');

    if ($method === 'GET') {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id_user = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            jsonResponse(404, ['message' => 'Pengguna tidak ditemukan.']);
        }

        $account = [
            'id_user'     => (int) $row['id_user'],
            'username'    => (string) ($row['username'] ?? ''),
            'email'       => $row['email'] ?? null,
            'status_akun' => (string) ($row['status_akun'] ?? 'aktif'),
            'created_at'  => $row['created_at'] ?? $row['dibuat_pada'] ?? null,
        ];

        $systemStats = null;
        if (in_array('super_admin', $roles, true)) {
            $systemStats = [
                'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'roles' => (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(),
            ];
        }

        jsonResponse(200, [
            'success' => true,
            'data'    => [
                'account'     => $account,
                'roles'       => $roles,
                'systemStats' => $systemStats,
            ],
        ]);
    }

    if ($method === 'POST') {
        $in     = getInput();
        $action = (string) ($in['action'] ?? '');

        if ($action === 'account') {
            $username = trim((string) ($in['username'] ?? ''));
            $email    = trim((string) ($in['email'] ?? ''));

            if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
                jsonResponse(422, ['message' => 'Username 3–50 karakter (huruf, angka, titik, underscore, strip).']);
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                jsonResponse(422, ['message' => 'Format email tidak valid.']);
            }

            $dupUser = $pdo->prepare('SELECT 1 FROM users WHERE lower(username) = lower(:u) AND id_user <> :id');
            $dupUser->execute([':u' => $username, ':id' => $userId]);
            if ($dupUser->fetchColumn()) {
                jsonResponse(409, ['message' => 'Username sudah digunakan.']);
            }

            if ($email !== '') {
                $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE lower(email) = lower(:e) AND id_user <> :id');
                $dupEmail->execute([':e' => $email, ':id' => $userId]);
                if ($dupEmail->fetchColumn()) {
                    jsonResponse(409, ['message' => 'Email sudah digunakan.']);
                }
            }

            $upd = $pdo->prepare('UPDATE users SET username = :u, email = :e WHERE id_user = :id');
            $upd->execute([
                ':u'  => $username,
                ':e'  => $email !== '' ? strtolower($email) : null,
                ':id' => $userId,
            ]);

            $sel = $pdo->prepare('SELECT * FROM users WHERE id_user = :id LIMIT 1');
            $sel->execute([':id' => $userId]);
            $row = $sel->fetch();

            jsonResponse(200, [
                'success' => true,
                'message' => 'Data akun berhasil diperbarui.',
                'data'    => [
                    'account' => [
                        'id_user'     => (int) $row['id_user'],
                        'username'    => (string) ($row['username'] ?? ''),
                        'email'       => $row['email'] ?? null,
                        'status_akun' => (string) ($row['status_akun'] ?? 'aktif'),
                        'created_at'  => $row['created_at'] ?? $row['dibuat_pada'] ?? null,
                    ],
                ],
            ]);
        }

        if ($action === 'password') {
            $current = (string) ($in['current_password'] ?? '');
            $new     = (string) ($in['new_password'] ?? '');
            $confirm = (string) ($in['new_password_confirm'] ?? '');

            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id_user = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $hash = $stmt->fetchColumn();

            if (!is_string($hash) || !password_verify($current, $hash)) {
                jsonResponse(422, ['message' => 'Password saat ini salah.']);
            }
            if (strlen($new) < 8) {
                jsonResponse(422, ['message' => 'Password baru minimal 8 karakter.']);
            }
            if ($new !== $confirm) {
                jsonResponse(422, ['message' => 'Konfirmasi password baru tidak cocok.']);
            }
            if (password_verify($new, $hash)) {
                jsonResponse(422, ['message' => 'Password baru harus berbeda dari password saat ini.']);
            }

            $upd = $pdo->prepare('UPDATE users SET password_hash = :p WHERE id_user = :id');
            $upd->execute([
                ':p'  => password_hash($new, PASSWORD_BCRYPT),
                ':id' => $userId,
            ]);

            jsonResponse(200, [
                'success' => true,
                'message' => 'Password berhasil diganti.',
            ]);
        }

        jsonResponse(400, ['message' => 'Aksi tidak dikenal.']);
    }

    jsonResponse(405, ['message' => 'Method tidak diizinkan']);
} catch (Throwable $e) {
    error_log($e->getMessage());
    jsonResponse(500, ['message' => 'Terjadi kesalahan pada server']);
}