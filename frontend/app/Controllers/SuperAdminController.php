<?php

namespace App\Controllers;

use App\Core\ApiClient;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\User;

final class SuperAdminController extends Controller
{
    private const USERS_PATH = '/admin/pengguna.php';
    private const ROLES_PATH = '/admin/hak-akses.php';
    private const DASHBOARD_PATH = '/admin/dashboard-super.php';
    private const PENDAPATAN_PATH = '/admin/pendapatan.php';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $cachedApiUsers = null;

    public function dashboard(): void
    {
        $this->requireSuperAdmin();

        $res = SuperAdmin::dashboard();
        if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
            $data = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Data dashboard tidak dapat dimuat.');
            $data = $this->emptyDashboard();
        }

        $users = is_array($data['users'] ?? null) ? $data['users'] : [
            'total' => 0,
            'aktif' => 0,
            'pending' => 0,
            'ditolak' => 0,
            'nonaktif' => 0,
        ];
        $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
        $lowStock = is_array($data['lowStock'] ?? null) ? $data['lowStock'] : [];
        $pending = (int) ($users['pending'] ?? 0);

        $notifications = [];
        if ($pending > 0) {
            $notifications[] = [
                'title' => 'Persetujuan akun menunggu',
                'message' => $pending . ' akun berstatus pending perlu ditinjau.',
                'href' => '/admin/pengguna.php',
            ];
        }
        foreach ($lowStock as $item) {
            $stok = (int) ($item['stok'] ?? 0);
            $notifications[] = [
                'title' => $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis',
                'message' => ($item['nama'] ?? 'Menu') . ' memiliki sisa stok ' . $stok . '.',
                'href' => '/admin/menu.php',
            ];
        }

        $firstNotification = $notifications[0] ?? null;
        $showDashboardNotif = false;
        if (
            $firstNotification !== null
            && empty($_SESSION['gk_dashboard_notif_shown_superadmin'])
        ) {
            $showDashboardNotif = true;
            $_SESSION['gk_dashboard_notif_shown_superadmin'] = true;
        }

        $this->renderAdmin('admin/dashboard-super', [
            'pageTitle' => 'Dashboard Super Admin - Go Kantin',
            'activeNav' => 'dashboard-super',
            'users' => $users,
            'rolesCount' => (int) ($data['roles_count'] ?? 0),
            'stats' => array_merge($this->emptyDashboard()['stats'], $stats),
            'lowStock' => $lowStock,
            'categories' => is_array($data['categories'] ?? null) ? $data['categories'] : [],
            'weeklyRevenue' => is_array($data['weeklyRevenue'] ?? null) ? $data['weeklyRevenue'] : [],
            'bestsellers' => is_array($data['bestsellers'] ?? null) ? $data['bestsellers'] : [],
            'queueBadge' => (int) ($data['antrian_aktif'] ?? 0),
            'notifications' => $notifications,
            'firstNotification' => $firstNotification,
            'showDashboardNotif' => $showDashboardNotif,
        ]);
    }

    /** @return array<string, mixed> */
    private function emptyDashboard(): array
    {
        return [
            'users' => [
                'total' => 0,
                'aktif' => 0,
                'pending' => 0,
                'ditolak' => 0,
                'nonaktif' => 0,
            ],
            'roles_count' => 0,
            'stats' => [
                'pendapatan' => 0,
                'transaksi' => 0,
                'qris' => 0,
                'tunai' => 0,
                'menu_aktif' => 0,
                'makanan' => 0,
                'minuman' => 0,
                'snack' => 0,
                'stok_menipis' => 0,
            ],
            'lowStock' => [],
            'categories' => [],
            'weeklyRevenue' => [],
            'bestsellers' => [],
            'antrian_aktif' => 0,
        ];
    }

    public function users(): void
    {
        $this->requireSuperAdmin();

        $users = [];
        $roles = [];
        $token = $this->apiToken();

        if ($token !== null) {
            $res = ApiClient::get('/superadmin/users', $token);
            if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
                $users = (array) ($res['data']['users'] ?? []);
                $roles = (array) ($res['data']['roles'] ?? []);
                $this->cachedApiUsers = $users;
            } else {
                $this->flash('error', $res['message'] ?? 'Gagal memuat daftar pengguna dari server.');
            }
        } elseif (Database::available()) {
            $users = User::allWithRoles();
            $roles = Role::all();
            $this->cachedApiUsers = $users;
        }

        $this->renderAdmin('admin/pengguna', [
            'pageTitle'     => 'Manajemen Pengguna - Go Kantin',
            'activeNav'     => 'pengguna',
            'users'         => $users,
            'roles'         => $roles,
            'statuses'      => User::STATUSES,
            'currentUserId' => Auth::id(),
            'old'           => gk_flash('old'),
        ]);
    }

    public function handleUsers(): void
    {
        $this->requireSuperAdmin();
        if (!gk_csrf_valid()) {
            $this->fail(self::USERS_PATH, 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
        }

        match ($_POST['action'] ?? '') {
            'save'   => $this->saveUser(),
            'delete' => $this->deleteUser(),
            default  => $this->fail(self::USERS_PATH, 'Aksi tidak dikenal.'),
        };
    }

    public function roles(): void
    {
        $this->requireSuperAdmin();

        $this->renderAdmin('admin/hak-akses', [
            'pageTitle'     => 'Hak Akses - Go Kantin',
            'activeNav'     => 'hak-akses',
            'roles'         => Database::available() ? Role::all() : [],
            'permissions'   => Database::available() ? Role::allPermissions() : [],
            'permissionMap' => Database::available() ? Role::permissionMap() : [],
            'builtInRoles'  => Role::BUILT_IN,
        ]);
    }

    public function handleRoles(): void
    {
        $this->requireSuperAdmin();
        $this->guardPost(self::ROLES_PATH);

        match ($_POST['action'] ?? '') {
            'permissions' => $this->savePermissions(),
            'create_role' => $this->createRole(),
            'delete_role' => $this->deleteRole(),
            default       => $this->fail(self::ROLES_PATH, 'Aksi tidak dikenal.'),
        };
    }

    private function saveUser(): void
    {
        $idUser   = (int) ($_POST['id_user'] ?? 0);
        $isEdit   = $idUser > 0;
        $username = trim((string) ($_POST['username'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $status   = (string) ($_POST['status_akun'] ?? '');
        $roleIds  = array_map('intval', (array) ($_POST['roles'] ?? []));

        $this->flash('old', [
            'id_user'     => $idUser,
            'username'    => $username,
            'email'       => $email,
            'status_akun' => $status,
            'roles'       => $roleIds,
        ]);

        $token = $this->apiToken();
        if ($token === null) {
            $this->fail(self::USERS_PATH, 'Sesi API tidak ditemukan. Silakan login ulang.');
        }

        $res = ApiClient::post('/superadmin/users', [
            'id_user'     => $idUser,
            'username'    => $username,
            'email'       => $email,
            'password'    => $password,
            'status_akun' => $status,
            'roles'       => $roleIds,
        ], $token);

        if (empty($res['ok'])) {
            $this->fail(self::USERS_PATH, $res['message'] ?? 'Gagal menyimpan pengguna.');
        }

        gk_flash('old');
        $this->flash('success', $res['message'] ?? ($isEdit ? "Pengguna {$username} diperbarui." : "Pengguna {$username} ditambahkan."));
        $this->redirect(self::USERS_PATH);
    }

    private function deleteUser(): void
    {
        $idUser = (int) ($_POST['id_user'] ?? 0);

        if ($idUser === (int) Auth::id()) {
            $this->fail(self::USERS_PATH, 'Anda tidak dapat menghapus akun sendiri.');
        }

        $token = $this->apiToken();
        if ($token === null) {
            $this->fail(self::USERS_PATH, 'Sesi API tidak ditemukan. Silakan login ulang.');
        }

        $res = ApiClient::request('DELETE', '/superadmin/users?id=' . $idUser, [], $token);
        if (empty($res['ok'])) {
            $this->fail(self::USERS_PATH, $res['message'] ?? 'Gagal menghapus pengguna.');
        }

        $this->flash('success', $res['message'] ?? 'Pengguna dihapus.');
        $this->redirect(self::USERS_PATH);
    }

    private function savePermissions(): void
    {
        $idRole = (int) ($_POST['id_role'] ?? 0);
        $role = Role::find($idRole);
        if (!$role) {
            $this->fail(self::ROLES_PATH, 'Role tidak ditemukan.');
        }

        try {
            Role::syncPermissions($idRole, (array) ($_POST['permissions'] ?? []));
        } catch (\Throwable $e) {
            $this->fail(self::ROLES_PATH, 'Gagal menyimpan hak akses.');
        }

        if (Auth::hasRole($role['nama_role'])) {
            $id = (int) Auth::id();
            Auth::login(User::findById($id), User::rolesForUser($id), User::permissionsForUser($id));
        }

        $this->flash('success', "Hak akses role {$role['nama_role']} disimpan.");
        $this->redirect(self::ROLES_PATH);
    }

    private function createRole(): void
    {
        $nama = strtolower(trim((string) ($_POST['nama_role'] ?? '')));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));

        if (!preg_match('/^[a-z0-9_]{3,50}$/', $nama)) {
            $this->fail(self::ROLES_PATH, 'Nama role 3–50 karakter (huruf kecil, angka, underscore).');
        }

        if (mb_strlen($deskripsi) > 255) {
            $this->fail(self::ROLES_PATH, 'Deskripsi maksimal 255 karakter.');
        }

        if (Role::nameExists($nama)) {
            $this->fail(self::ROLES_PATH, 'Nama role sudah ada.');
        }

        try {
            Role::create($nama, $deskripsi);
        } catch (\Throwable $e) {
            $this->fail(self::ROLES_PATH, 'Gagal menambah role.');
        }

        $this->flash('success', "Role {$nama} ditambahkan. Atur hak aksesnya di bawah.");
        $this->redirect(self::ROLES_PATH);
    }

    private function deleteRole(): void
    {
        $idRole = (int) ($_POST['id_role'] ?? 0);
        $role = Role::find($idRole);
        if (!$role) {
            $this->fail(self::ROLES_PATH, 'Role tidak ditemukan.');
        }

        if (in_array($role['nama_role'], Role::BUILT_IN, true)) {
            $this->fail(self::ROLES_PATH, 'Role bawaan tidak dapat dihapus.');
        }

        try {
            Role::delete($idRole);
        } catch (\PDOException $e) {
            $message = $e->getCode() === '23503'
                ? "Role {$role['nama_role']} masih dipakai pengguna. Lepaskan role dari pengguna terlebih dahulu."
                : 'Gagal menghapus role.';
            $this->fail(self::ROLES_PATH, $message);
        }

        $this->flash('success', "Role {$role['nama_role']} dihapus.");
        $this->redirect(self::ROLES_PATH);
    }

    private function apiToken(): ?string
    {
        return Auth::token();
    }

    protected function renderAdmin(string $view, array $data): void
    {
        $data['currentUser'] = $data['currentUser'] ?? $this->currentUserForLayout();
        if (!isset($data['standMeta'])) {
            $jamOps = gk_jam_operasional();
            $data['standMeta'] = [
                'nama'        => 'Sistem Go Kantin',
                'lokasi'      => 'Panel Super Admin',
                'jam'         => $jamOps['label'],
                'status_buka' => $jamOps['status_buka'],
                'role_label'  => 'Super Admin',
            ];
        }
        if (isset($data['queueCount'])) {
            $data['queueBadge'] = (int) $data['queueCount'];
        } elseif (Auth::can('pesanan.kelola_toko')) {
            $data['queueBadge'] = \App\Models\Penjual::jumlahAntrian();
        } else {
            $data['queueBadge'] = (int) ($data['queueBadge'] ?? 0);
        }

        if (!isset($data['notifications'])) {
            $notifications = [];

            if (is_array($this->cachedApiUsers)) {
                $inactiveCount = count(array_filter(
                    $this->cachedApiUsers,
                    static fn (array $u): bool => ($u['status_akun'] ?? '') !== 'aktif'
                ));
                if ($inactiveCount > 0) {
                    $notifications[] = [
                        'title'   => 'Akun Pengguna Nonaktif',
                        'message' => "Terdapat {$inactiveCount} akun berstatus nonaktif/menunggu persetujuan.",
                        'href'    => '/admin/pengguna.php',
                    ];
                }
            } elseif (Auth::token() !== null) {
                $notifRes = ApiClient::get('/notifikasi', Auth::token());
                if (!empty($notifRes['ok']) && is_array($notifRes['data'] ?? null)) {
                    $notifications = $notifRes['data'];
                }
            }

            $data['notifications'] = $notifications;
            $data['firstNotification'] = $notifications[0] ?? null;

            $showPopup = false;
            if ($data['firstNotification'] !== null && empty($_SESSION['gk_dashboard_notif_shown_superadmin'])) {
                $showPopup = true;
                $_SESSION['gk_dashboard_notif_shown_superadmin'] = true;
            }
            $data['showDashboardNotif'] = $showPopup;
        }

        $data['notifCount'] = count($data['notifications']);
        parent::renderAdmin($view, $data);
    }

    public function pendapatan(): void
    {
        $this->requirePermission('keuangan.pendapatan');

        $jenis = (string) ($_GET['jenis'] ?? 'bulanan');
        if (!in_array($jenis, ['harian', 'mingguan', 'bulanan'], true)) {
            $jenis = 'bulanan';
        }
        $tanggal = (string) ($_GET['tanggal'] ?? date('Y-m-d'));
        $bulan = (string) ($_GET['bulan'] ?? date('Y-m'));

        $query = ['jenis' => $jenis];
        if ($jenis === 'bulanan') {
            $query['bulan'] = $bulan;
        } else {
            $query['tanggal'] = $tanggal;
        }

        $rasio = [
            'persen_pemasok' => 70.0,
            'persen_stand' => 0.0,
            'persen_platform' => 30.0,
            'persen_kantin' => 30.0,
        ];
        $ringkasan = [
            'mulai' => $jenis === 'bulanan' ? ($bulan . '-01') : $tanggal,
            'selesai' => $jenis === 'bulanan' ? date('Y-m-t', strtotime($bulan . '-01') ?: time()) : $tanggal,
            'omzet' => 0.0,
            'bagian_pemasok' => 0.0,
            'bagian_stand' => 0.0,
            'bagian_platform' => 0.0,
            'bagian_kantin' => 0.0,
            'pemasok' => [],
            'rasio' => $rasio,
        ];
        $periode = [];

        $res = SuperAdmin::pendapatan($query);
        if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
            $data = $res['data'];
            $rasio = is_array($data['rasio'] ?? null) ? array_merge($rasio, $data['rasio']) : $rasio;
            $ringkasan = is_array($data['ringkasan'] ?? null) ? array_merge($ringkasan, $data['ringkasan']) : $ringkasan;
            $periode = is_array($data['periode'] ?? null) ? $data['periode'] : [];
            if (!empty($data['jenis_periode'])) {
                $jenis = (string) $data['jenis_periode'];
            }
        } else {
            $this->flash('error', $res['message'] ?? 'Data pendapatan tidak dapat dimuat. Pastikan migrasi 010_pendapatan.sql sudah dijalankan.');
        }

        $this->renderAdmin('admin/pendapatan', [
            'pageTitle' => 'Pendapatan — Go Kantin',
            'activeNav' => 'pendapatan',
            'jenis' => $jenis,
            'tanggal' => $tanggal,
            'bulan' => $bulan,
            'rasio' => $rasio,
            'ringkasan' => $ringkasan,
            'periode' => $periode,
        ]);
    }

    public function handlePendapatan(): void
    {
        $this->requirePermission('keuangan.pendapatan');
        if (!gk_csrf_valid()) {
            $this->fail(self::PENDAPATAN_PATH, 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
        }

        $aksi = (string) ($_POST['action'] ?? '');
        $jenis = (string) ($_POST['jenis_periode'] ?? 'bulanan');
        if (!in_array($jenis, ['harian', 'mingguan', 'bulanan'], true)) {
            $jenis = 'bulanan';
        }
        $tanggal = (string) ($_POST['tanggal'] ?? date('Y-m-d'));
        $bulan = (string) ($_POST['bulan'] ?? date('Y-m'));
        $backQs = $jenis === 'bulanan'
            ? http_build_query(['jenis' => 'bulanan', 'bulan' => $bulan])
            : http_build_query(['jenis' => $jenis, 'tanggal' => $tanggal]);
        $back = self::PENDAPATAN_PATH . '?' . $backQs;

        $body = match ($aksi) {
            'simpan_rasio' => [
                'aksi' => 'simpan_rasio',
                'persen_pemasok' => (float) ($_POST['persen_pemasok'] ?? 0),
                'persen_kantin' => (float) ($_POST['persen_kantin'] ?? 0),
            ],
            'kunci' => [
                'aksi' => 'kunci',
                'jenis_periode' => $jenis,
                'tanggal' => $tanggal,
                'bulan' => $bulan,
            ],
            'bayar' => [
                'aksi' => 'bayar',
                'id_periode' => (int) ($_POST['id_periode'] ?? 0),
            ],
            default => null,
        };

        if ($body === null) {
            $this->fail($back, 'Aksi tidak dikenal.');
        }

        $res = SuperAdmin::pendapatanAksi($body);
        if (empty($res['ok'])) {
            $this->fail($back, $res['message'] ?? 'Gagal memproses pendapatan.');
        }

        $this->flash('success', $res['message'] ?? 'Berhasil.');
        $this->redirect($back);
    }

    private function requireSuperAdmin(): void
    {
        $this->requirePermission('user.kelola');
    }

    private function guardPost(string $back): void
    {
        if (!gk_csrf_valid()) {
            $this->fail($back, 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
        }

        if (!Database::available()) {
            $this->fail($back, 'Database tidak tersedia.');
        }
    }

    private function fail(string $path, string $message): void
    {
        $this->flash('error', $message);
        $this->redirect($path);
    }
}