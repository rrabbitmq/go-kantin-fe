<?php
namespace App\Middleware;

use App\Core\Database;
use App\Helpers\Response;

final class AuthMiddleware {
    private static ?array $user = null;

    public static function handle(string|array|null $roles = null): void {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
                ?? '';
        if ($header === '' && function_exists('getallheaders')) {
            $headers = array_change_key_case(getallheaders(), CASE_LOWER);
            $header = (string) ($headers['authorization'] ?? '');
        }
        if (!preg_match('/Bearer\s+(\S+)/', $header, $m)) {
            self::deny(401, 'Token tidak ditemukan.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT u.id_user AS id, u.username, u.status_akun
             FROM api_tokens t
             JOIN users u ON u.id_user = t.id_user
             WHERE t.token_hash = :h AND t.expires_at > CURRENT_TIMESTAMP"
        );
        $stmt->execute([':h' => hash('sha256', $m[1])]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user) {
            self::deny(401, 'Token tidak valid atau kedaluwarsa.');
        }
        if ($user['status_akun'] !== 'aktif') {
            self::deny(403, 'Akun Anda belum aktif atau sedang menunggu persetujuan Super Admin.');
        }

        $roleStmt = $pdo->prepare(
            "SELECT r.nama_role
             FROM user_roles ur
             JOIN roles r ON r.id_role = ur.id_role
             WHERE ur.id_user = :uid"
        );
        $roleStmt->execute([':uid' => $user['id']]);
        $userRoles = $roleStmt->fetchAll(\PDO::FETCH_COLUMN);
        $user['roles'] = $userRoles;
        $user['role'] = $userRoles[0] ?? null;

        if ($roles !== null) {
            $allowed = is_array($roles) ? $roles : [$roles];
            if (array_intersect($allowed, $userRoles) === []) {
                self::deny(403, 'Akses ditolak untuk role Anda.');
            }
        }

        self::$user = $user;
    }

    public static function user(): array
    {
        return self::$user ?? [];
    }

    private static function deny(int $status, string $msg): never
    {
        Response::json(['ok' => false, 'message' => $msg], $status);
        exit;
    }
}