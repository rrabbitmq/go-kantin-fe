<?php

namespace App\Controllers;

use App\Core\ApiClient;
use App\Core\Auth;
use App\Core\Controller;
use App\Models\Keranjang;
use App\Models\Role;
use App\Models\Transaksi;
use App\Models\User;

final class ProfileController extends Controller
{
    private string $path = '/user/profil.php';

    public function show(): void
    {
        $this->requirePermission(...\App\Core\Rbac::pembeliPermissions());

        $userId = (int) Auth::id();
        $profileData = $this->fetchProfileFromApi($userId);

        $this->render('pembeli/profil', [
            'pageTitle' => 'Profil & Pengaturan - Go Kantin',
            'activeNav' => 'profil',
            'currentUser' => $this->currentUserForLayout(),
            'cartCount' => Keranjang::countForUser($userId),
            'account' => $profileData['account'],
            'summary' => Transaksi::summaryForUser($userId),
            'old' => gk_flash('old', []),
            'flashSuccess' => gk_flash('success'),
            'flashError' => gk_flash('error'),
        ]);
    }

    public function handle(): void
    {
        $this->requirePermission(...\App\Core\Rbac::pembeliPermissions());
        $this->processForm();
    }

    public function showAdmin(): void
    {
        $this->requirePermission(...\App\Core\Rbac::staffPermissions());

        $userId = (int) Auth::id();
        $isSuperAdmin = Auth::can('user.kelola');
        $profileData = $this->fetchProfileFromApi($userId);

        $systemStats = $profileData['systemStats'];
        if ($isSuperAdmin && $systemStats === null) {
            $systemStats = [
                'users' => count(User::allWithRoles()),
                'roles' => count(Role::all()),
            ];
        }

        $this->renderAdmin('admin/profil', [
            'pageTitle' => 'Profil & Pengaturan Akun - Go Kantin POS',
            'activeNav' => 'profil',
            'account' => $profileData['account'],
            'roles' => $profileData['roles'] ?: (User::rolesForUser($userId) ?: Auth::roles()),
            'isSuperAdmin' => $isSuperAdmin,
            'systemStats' => $systemStats,
            'old' => gk_flash('old', []),
        ]);
    }

    public function handleAdmin(): void
    {
        $this->requirePermission(...\App\Core\Rbac::staffPermissions());
        $this->path = '/admin/profil.php';
        $this->processForm();
    }

    private function apiToken(): ?string
    {
        if (method_exists(Auth::class, 'token')) {
            $token = Auth::token();
            if (is_string($token) && $token !== '') {
                return $token;
            }
        }
        $sessionToken = $_SESSION['gk_token'] ?? $_SESSION['api_token'] ?? $_SESSION['token'] ?? null;
        return is_string($sessionToken) && $sessionToken !== '' ? $sessionToken : null;
    }

    private function fetchProfileFromApi(int $userId): array
    {
        $token = $this->apiToken();
        if ($token !== null) {
            $res = ApiClient::get('/profile', $token);
            if (!empty($res['ok']) && is_array($res['data']['account'] ?? null)) {
                return [
                    'account' => $res['data']['account'],
                    'roles' => (array) ($res['data']['roles'] ?? []),
                    'systemStats' => $res['data']['systemStats'] ?? null,
                ];
            }
        }

        $session = Auth::user() ?? [];
        $account = User::findById($userId) ?? [
            'username' => $session['username'] ?? '',
            'email' => $session['email'] ?? null,
            'status_akun' => $session['status_akun'] ?? 'aktif',
            'created_at' => null,
        ];

        return [
            'account' => $account,
            'roles' => Auth::roles(),
            'systemStats' => null,
        ];
    }

    private function processForm(): void
    {
        if (!gk_csrf_valid()) {
            $this->fail('Sesi formulir kedaluwarsa. Silakan coba lagi.');
        }

        match ($_POST['action'] ?? '') {
            'account' => $this->updateAccount(),
            'password' => $this->updatePassword(),
            default => $this->fail('Aksi tidak dikenal.'),
        };
    }

    private function updateAccount(): void
    {
        $userId = (int) Auth::id();
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        $this->flash('old', ['username' => $username, 'email' => $email]);

        $token = $this->apiToken();
        if ($token === null) {
            $this->fail('Sesi API kedaluwarsa. Silakan login ulang.');
        }

        $res = ApiClient::post('/profile', [
            'action' => 'account',
            'username' => $username,
            'email' => $email,
        ], $token);

        if (empty($res['ok'])) {
            $this->fail($res['message'] ?? 'Gagal menyimpan data akun.');
        }

        $updatedAccount = is_array($res['data']['account'] ?? null)
            ? array_merge(Auth::user() ?? [], $res['data']['account'])
            : (User::findById($userId) ?? Auth::user() ?? []);

        $roles = User::rolesForUser($userId) ?: Auth::roles();
        $perms = User::permissionsForUser($userId);

        if (method_exists(Auth::class, 'token') && Auth::token()) {
            Auth::login($updatedAccount, $roles, $perms, Auth::token());
        } else {
            Auth::login($updatedAccount, $roles, $perms);
        }

        gk_flash('old');
        $this->flash('success', $res['message'] ?? 'Data akun berhasil diperbarui.');
        $this->redirect($this->path);
    }

   private function updatePassword(): void
    {
        $token = $this->apiToken();
        if ($token === null) {
            $this->fail('Sesi API kedaluwarsa. Silakan login ulang.');
        }

        $res = ApiClient::post('/profile', [
            'action' => 'password',
            'current_password' => (string) ($_POST['current_password'] ?? ''),
            'new_password' => (string) ($_POST['new_password'] ?? ''),
            'new_password_confirm' => (string) ($_POST['new_password_confirm'] ?? ''),
        ], $token);

        if (empty($res['ok'])) {
            $this->fail($res['message'] ?? 'Gagal mengganti password.');
        }

        unset($_SESSION['gk_wajib_ganti_password'], $_SESSION['wajib_ganti_password']);

        $currentUser = Auth::user();
        if (is_array($currentUser)) {
            $currentUser['wajib_ganti_password'] = false;
            $userId = (int) Auth::id();
            $roles = User::rolesForUser($userId) ?: Auth::roles();
            $perms = User::permissionsForUser($userId);

            if (method_exists(Auth::class, 'token') && Auth::token()) {
                Auth::login($currentUser, $roles, $perms, Auth::token());
            } else {
                Auth::login($currentUser, $roles, $perms);
            }
        }

        $this->flash('success', $res['message'] ?? 'Password berhasil diganti.');
        $this->redirect($this->path);
    }

    protected function renderAdmin(string $view, array $data): void
    {
        $data['currentUser'] = $data['currentUser'] ?? $this->currentUserForLayout();
        if (!isset($data['standMeta'])) {
            $isSuperAdmin = Auth::can('user.kelola');
            $roleLabel = 'Staff';
            if ($isSuperAdmin) {
                $roleLabel = 'Super Admin';
            } elseif (Auth::can('analitik.toko') || Auth::can('stand.kelola')) {
                $roleLabel = 'Admin Stand';
            } elseif (Auth::can('produk.kelola') || Auth::can('analitik.produk')) {
                $roleLabel = 'Penjual / Pemasok';
            }
            $jamOps = gk_jam_operasional();
            $data['standMeta'] = [
                'nama' => $isSuperAdmin ? 'Sistem Go Kantin' : 'Stand Kantin JTI',
                'lokasi' => $isSuperAdmin ? 'Panel Super Admin' : 'Kantin JTI • Lantai 8',
                'jam' => $jamOps['label'],
                'status_buka' => $jamOps['status_buka'],
                'role_label' => $roleLabel,
            ];
        }
        $data['queueBadge'] = (int) ($data['queueBadge'] ?? 0);

        if (!isset($data['notifications'])) {
            $notifications = [];
            $token = $this->apiToken();
            if ($token !== null) {
                $notifRes = ApiClient::get('/notifikasi', $token);
                if (!empty($notifRes['ok']) && is_array($notifRes['data'] ?? null)) {
                    $notifications = $notifRes['data'];
                }
            }
            $data['notifications'] = $notifications;
        }

        $data['notifCount'] = count($data['notifications']);
        parent::renderAdmin($view, $data);
    }

    private function fail(string $message): void
    {
        $this->flash('error', $message);
        $this->redirect($this->path);
    }
}