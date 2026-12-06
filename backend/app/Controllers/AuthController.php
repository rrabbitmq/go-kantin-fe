<?php
namespace App\Controllers;

use App\Core\Database;
use App\Helpers\Response;
use App\Services\MailerService;

final class AuthController {
    public function login(): void {
        $in    = json_decode(file_get_contents('php://input'), true) ?: [];
        $pdo   = Database::connection();
        $stmt  = $pdo->prepare("SELECT id_user, role, password FROM users WHERE email = :e");
        $stmt->execute([':e' => (string) ($in['email'] ?? '')]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        $isNormalLogin = password_verify($passwordInput, (string) $user['password_hash']);
$isTempLogin   = false;

if (!$isNormalLogin && !empty($user['temp_password_hash'])) {
    $notExpired = empty($user['temp_password_expires']) || strtotime($user['temp_password_expires']) >= time();
    if ($notExpired && password_verify($passwordInput, (string) $user['temp_password_hash'])) {
        $isTempLogin = true;
    }
}

if (!$isNormalLogin && !$isTempLogin) {
    // Password salah -> kembalikan pesan gagal login
}

// Jika login memakai password sementara:
// 1. Langsung hanguskan (NULL) agar tidak bisa dipakai kedua kalinya
// 2. Tandai wajib_ganti_password = true agar diarahkan ke halaman Profil
if ($isTempLogin) {
    $clearStmt = $pdo->prepare(
        'UPDATE users
         SET temp_password_hash = NULL,
             temp_password_expires = NULL,
             wajib_ganti_password = true
         WHERE id_user = :id'
    );
    $clearStmt->execute([':id' => $user['id_user']]);
}

        if (!$user || !password_verify((string) ($in['password'] ?? ''), $user['password'])) {
            Response::json(['ok' => false, 'message' => 'Email atau password salah.'], 401);
            return;
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare("INSERT INTO api_tokens (id_user, token_hash, expires_at)
                       VALUES (:u, :h, CURRENT_TIMESTAMP, INTERVAL '1 DAY'))")
            ->execute([':u' => $user['id_user'], ':h' => hash('sha256', $token)]);

        Response::json(['ok' => true, 'data' => [
            'token' => $token,
            'user'  => ['id' => $user['id_user'], 'role' => $user['role']],
        ]]);
    }

    public static function forgotPassword(): void {
        date_default_timezone_set('Asia/Jakarta');
        $input     = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $email  = strtolower(trim((string) ($input['email'] ?? '')));

        if (!preg_match('/^[a-z0-9._%+-]+gmail\.com$/', $email)) {
            Response::json(['ok' => false, 'message' => 'Masukkan alamat @gmail.com yang terdaftar'], 422);
            return;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id_user, username, email, staus_akun FROM users WHERE LOWER(email) = :e LIMIT 1');
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user) {
            Response::json(['ok' => false, 'message' => 'Alamat Gmail tersebut tidak terdaftar di Go Kantin'], 404);
            return;
        }

        if (($user['status_akun'] ?? 'aktif') !== 'aktif') {
            Response::json(['ok' => false, 'message' => 'Akun Anda belum aktif atau sedang dinonaktifkan'], 403);
            return;
        }

        // Buat password sementara 8 karakter (berlaku 30 menit & hanya 1x pakai)
        $tempPassword = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $tempHash     = password_hash($tempPassword, PASSWORD_BCRYPT);

        $upd = $pdo->prepare(
            "UPDATE users
             SET temp_password_hash = :hash,
                 temp_password_expires = NOW() + INTERVAL '30 minutes'
             WHERE id_user = :id"
        );
        $upd->execute([
            ':hash' => $tempHash,
            ':id'   => (int) $user['id_user'],
        ]);

        $username = htmlspecialchars((string) $user['username'], ENT_QUOTES, 'UTF-8');
        $body = "
            <p>Halo <strong>{$username}</strong>,</p>
            <p>Kami menerima permintaan pengaturan ulang kata sandi untuk akun Go Kantin Anda. Gunakan kata sandi sementara berikut untuk masuk:</p>
            <div style='background:#fef3c7; border:1px dashed #d97706; padding:14px; text-align:center; font-size:22px; font-weight:bold; letter-spacing:3px; margin:16px 0;'>
                {$tempPassword}
            </div>
            <p><strong>Ketentuan Penggunaan:</strong></p>
            <ul>
                <li>Kata sandi sementara ini hanya berlaku untuk <strong>1 kali login</strong> dan kedaluwarsa dalam <strong>30 menit</strong>.</li>
                <li>Setelah berhasil masuk, segera buat kata sandi baru Anda melalui menu <strong>Profil</strong>.</li>
            </ul>
        ";

        $sent = MailerService::send($email, (string) $user['username'], 'Kata Sandi Sementara Akun Go Kantin', $body);
        if (!$sent) {
            Response::json(['ok' => false, 'message' => 'Gagal mengirim email ke Gmail. Periksa konfigurasi SMTP server.'], 500);
            return;
        }

        Response::json([
            'ok'      => true,
            'message' => 'Kata sandi sementara telah dikirim ke alamat Gmail Anda. Silakan cek kotak masuk atau folder Spam.',
        ], 200);
    }
}