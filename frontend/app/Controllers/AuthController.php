<?php

namespace App\Controllers;

use App\Core\ApiClient;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Rbac;
use App\Models\KategoriPenjual;

final class AuthController extends Controller {
    public function showLogin(string $intent = 'pembeli'): void
    {
        $this->requireGuest();

        $this->render('auth/login', [
            'pageTitle' => $intent === 'penjual' ? 'Login Penjual - Go Kantin' : 'Login - Go Kantin',
            'intent' => $intent,
            'error' => gk_flash('error'),
            'success' => gk_flash('success'),
            'old' => gk_flash('old', []),
        ], 'layouts/auth');
    }

    public function login(string $intent = 'pembeli'): void {
        $this->requireGuest();
        
        $loginUrl = $intent === 'penjual' ? '/auth/penjual/login.php' : '/auth/login.php';
        $login = trim((string) ($_POST['login'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $this->flash('old', ['login' => $login]);

        if ($login === '' || $password === '') {
            $this->flash('error', 'Username/email dan password wajib diisi.');
            $this->redirect($loginUrl);
        }

        $res = ApiClient::post('/login', ['login' => $login, 'password' => $password]);
        if (!$res['ok'] || !is_array($res['data'])) {
            $this->flash('error', $res['ok']
                ? 'Respons backend tidak sesuai. Hubungi admin.'
                : ($res['message'] ?? 'Login gagal.'));
            $this->redirect($loginUrl);
        }

        $roles = $res['data']['user']['roles'] ?? [];


        if ($intent === 'penjual' && !Rbac::hasAnyRole($roles, ['admin_penjual', 'penjual', 'super_admin'])) {
            $this->flash('error', 'Akun ini tidak memiliki akses penjual/admin.');
            $this->redirect('/auth/penjual/login.php');
        }

        $this->startSession($res['data']);

        if (!empty($_SESSION['gk_wajib_ganti_password'])) {
            $isAdminOrPenjual = Rbac::hasAnyRole($roles, ['admin_penjual', 'penjual', 'super_admin']);
            $this->redirect($isAdminOrPenjual ? '/admin/profil.php?ganti_password=1' : '/user/profil.php?ganti_password=1');
        }

        $this->redirect(Auth::redirectPathForRoles());
    }

    public function showRegister(): void {
        $this->requireGuest();

        $this->render('auth/register', [
            'pageTitle' => 'Daftar Pembeli - Go Kantin',
            'error' => gk_flash('error'),
            'old' => gk_flash('old', []),
        ], 'layouts/auth');
    }

    public function register(): void {
        $this->requireGuest();

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $noHp = trim((string) ($_POST['no_hp'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        $this->flash('old', [
            'username' => $username,
            'email' => $email,
            'no_hp' => $noHp,
        ]);

        if ($username === '' || $password === '') {
            $this->flash('error', 'Username dan password wajib diisi.');
            $this->redirect('/auth/register.php');
        }

        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $this->flash('error', 'Username 3–50 karakter (huruf, angka, titik, underscore, strip).');
            $this->redirect('/auth/register.php');
        }

        if (!preg_match('/^[a-zA-Z0-9._%+-]+@gmail\.com$/i', $email)) {
            $this->flash('error', 'Pendaftaran wajib menggunakan alamat email aktif @gmail.com');
            $this->redirect('/auth/register.php');
        }

        if (!preg_match('/^(\+62|62|0)8[0-9]{8,12}$/', $noHp)) {
            $this->flash('error', 'Nomor HP tidak valid.');
            $this->redirect('/auth/register.php');
        }

        if (strlen($password) < 8) {
            $this->flash('error', 'Password minimal 8 karakter.');
            $this->redirect('/auth/register.php');
        }

        if ($password !== $passwordConfirm) {
            $this->flash('error', 'Konfirmasi password tidak cocok.');
            $this->redirect('/auth/register.php');
        }
        
        $res = ApiClient::post('/register', [
            'role' => 'pembeli',
            'username' => $username,
            'email' => $email,
            'no_hp' => $noHp,
            'password' => $password,
        ]);

        if (!$res['ok']) {
            $messages = array_map('strval', array_values($res['errors']));
            $this->flash('error', $messages ? implode(' ', $messages) : ($res['message'] ?? 'Gagal mendaftar.'));
            $this->redirect('/auth/register.php');
        }

        // Daftar berhasil -> langsung login supaya pengguna tidak perlu mengetik ulang
        $loginRes = ApiClient::post('/login', ['login' => $username, 'password' => $password]);
        if ($loginRes['ok']) {
            $this->startSession($loginRes['data']);

            $this->flash('success', 'Registrasi berhasil. Selamat datang!');
            $this->redirect('/user/beranda.php');
        }
 
        $this->flash('success', 'Registrasi berhasil. Silakan login.');
        $this->redirect('/auth/login.php');
    }

    public function showRegisterPenjual(): void {
        $this->requireGuest();

        $this->render('auth/register-penjual', [
            'pageTitle' => 'Daftar Penjual - Go Kantin',
            'error' => gk_flash('error'),
            'old' => gk_flash('old', []),
            'kategori' => KategoriPenjual::all(),
        ], 'layouts/auth');
    }

    /** Pendaftaran penjual: akun berstatus "pending" sampai disetujui admin. */
    public function registerPenjual(): void {
        $this->requireGuest();

        $back = '/auth/penjual/register-penjual.php';
        $field = static fn (string $k): string => trim((string) ($_POST[$k] ?? ''));

        $username = $field('username');
        $namaUsaha = $field('nama_usaha');
        $noHp = $field('no_hp');
        $email = $field('email');
        $alamat = $field('alamat');
        $idKategori = (int) ($_POST['id_kategori_penjual'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        $this->flash('old', [
            'username' => $username,
            'nama_usaha' => $namaUsaha,
            'no_hp' => $noHp,
            'email' => $email,
            'alamat' => $alamat,
            'id_kategori_penjual' => $idKategori,
        ]);

        $error = null;
        if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $error = 'Username 3–50 karakter (huruf, angka, titik, underscore, strip).';
        } elseif ($namaUsaha === '' || mb_strlen($namaUsaha) > 100) {
            $error = 'Nama usaha wajib diisi (maksimal 100 karakter).';
        } elseif ($idKategori < 1) {
            $error = 'Kategori usaha wajib dipilih.';
        } elseif (!preg_match('/^(\+62|62|0)8[0-9]{8,12}$/', $noHp)) {
            $error = 'Nomor HP tidak valid.';
        } elseif (!preg_match('/^[a-zA-Z0-9._%+-]+@gmail\.com$/i', $email)) {
            $error = 'Pendaftaran wajib menggunakan alamat email aktif @gmail.com';
        } elseif (strlen($password) < 8) {
            $error = 'Password minimal 8 karakter.';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Konfirmasi password tidak cocok.';
        }

        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect($back);
            return;
        }

        $res = ApiClient::post('/register', [
            'role' => 'penjual',
            'username' => $username,
            'nama_usaha' => $namaUsaha,
            'id_kategori_penjual' => $idKategori,
            'no_hp' => $noHp,
            'email' => $email,
            'alamat' => $alamat,
            'password' => $password,
        ]);

        if (!$res['ok']) {
            $messages = array_map('strval', array_values($res['errors']));
            $this->flash('error', $messages ? implode(' ', $messages) : ($res['message'] ?? 'Gagal mendaftar.'));
            $this->redirect($back);
            return;
        }

        gk_flash('old', []);
        $this->flash('success', 'Pendaftaran berhasil. Akun kamu menunggu persetujuan admin sebelum bisa dipakai login.');
        $this->redirect('/auth/penjual/login.php');
    }
 
    public function logout(): void {
        $token = Auth::token();
        if ($token) {
            ApiClient::post('/logout', [], $token); // cabut token di backend
        }
 
        unset(
            $_SESSION['gk_dashboard_notif_shown'],
            $_SESSION['gk_dashboard_notif_shown_penjual'],
            $_SESSION['gk_dashboard_notif_shown_superadmin']
        );
        Auth::logout();
        $this->flash('success', 'Anda sudah logout.');
        $this->redirect('/auth/login.php');
    }
 
    public function pendingArea(): void {
        $this->requireAuth();
 
        $roles = Auth::roles();
        $primary = Rbac::primaryRole($roles);
 
        $this->render('auth/pending-area', [
            'pageTitle' => 'Area Belum Tersedia - Go Kantin',
            'primaryRole' => $primary,
            'username' => Auth::user()['username'] ?? '',
        ], 'layouts/auth');
    }
 
    public function showForgotPassword(): void {
        $this->requireGuest();
        $intent = ($_GET['intent'] ?? '') === 'penjual' ? 'penjual' : 'pembeli';

        $this->render('auth/lupa-password', [
            'pageTitle' => 'Lupa Password - Go Kantin',
            'intent'    => $intent,
            'error'     => gk_flash('error'),
            'success'   => gk_flash('success'),
            'old'       => gk_flash('old', []),
        ], 'layouts/auth');
    }

    public function forgotPassword(): void {
        $this->requireGuest();
        $intent = ($_POST['intent'] ?? $_GET['intent'] ?? '') === 'penjual' ? 'penjual' : 'pembeli';
        $back   = '/auth/lupa-password.php' . ($intent === 'penjual' ? '?intent=penjual' : '');
        $email  = strtolower(trim((string) ($_POST['email'] ?? '')));

        $this->flash('old', ['email' => $email]);

        if (!preg_match('/^[a-z0-9._%+-]+@gmail\.com$/', $email)) {
            $this->flash('error', 'Masukkan alamat @gmail.com yang terdaftar.');
            $this->redirect($back);
        }

        $res = ApiClient::post('/forgot-password', ['email' => $email]);
        if (!$res['ok']) {
            $this->flash('error', $res['message'] ?? 'Gagal memproses permintaan lupa password.');
            $this->redirect($back);
        }

        gk_flash('old', []);
        $this->flash('success', $res['message'] ?? 'Password sementara telah dikirim ke Gmail Anda.');
        $this->redirect($back);
    }

    /** Simpan hasil login API (token + data user) ke session. */
    private function startSession(array $data): void {
        $user = $data['user'] ?? [];

        Auth::login(
            $user,
            $user['roles'] ?? [],
            $user['permissions'] ?? [],
            $data['token'] ?? null,
            (int) ($data['expires_in'] ?? 7200)
        );

        $_SESSION['gk_wajib_ganti_password'] = !empty($user['wajib_ganti_password']);

        unset(
            $_SESSION['gk_dashboard_notif_shown'],
            $_SESSION['gk_dashboard_notif_shown_penjual'],
            $_SESSION['gk_dashboard_notif_shown_superadmin']
        );
    }
}