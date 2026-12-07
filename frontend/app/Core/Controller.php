<?php

namespace App\Core;

abstract class Controller
{
    protected function render(string $view, array $data = [], ?string $layout = 'layouts/main'): void
    {
        View::render($view, $data, $layout);
    }

    protected function redirect(string $path): void
    {
        header('Location: ' . $path);
        exit;
    }

    protected function flash(string $key, $value): void
    {
        gk_flash_set($key, $value);
    }

    protected function requireAuth(): void
    {
        Auth::requireAuth();
        $this->enforcePasswordChange();
    }

    protected function requireGuest(): void
    {
        Auth::requireGuest();
    }

    protected function requireRole(string ...$roles): void
    {
        Auth::requireRole(...$roles);
        $this->enforcePasswordChange();
    }

    protected function requirePermission(string ...$permissions): void
    {
        Auth::requirePermission(...$permissions);
        $this->enforcePasswordChange();
    }

    private function enforcePasswordChange(): void
    {
        if (empty($_SESSION['gk_wajib_ganti_password'])) {
            return;
        }

        $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if ($currentPath === '/auth/logout.php') {
            return;
        }

        $isAdminOrPenjual = Rbac::hasAnyRole(Auth::roles(), ['admin_penjual', 'penjual', 'super_admin']);
        $targetProfil = $isAdminOrPenjual ? '/admin/profil.php' : '/user/profil.php';

        if ($currentPath !== $targetProfil) {
            $this->redirect($targetProfil . '?ganti_password=1');
        }
    }

    protected function renderAdmin(string $view, array $data): void
    {
        $roleLabel = 'Staff';
        if (Auth::can('user.kelola') || Auth::hasRole('super_admin')) {
            $roleLabel = 'Super Admin';
        } elseif (Auth::can('analitik.toko') || Auth::can('stand.kelola') || Auth::hasRole('admin_penjual')) {
            $roleLabel = 'Admin Stand';
        } elseif (Auth::can('produk.kelola') || Auth::can('analitik.produk') || Auth::hasRole('penjual')) {
            $roleLabel = 'Penjual / Pemasok';
        }

        $data['currentUser'] = $data['currentUser'] ?? $this->currentUserForLayout();
        $data['standMeta'] = $data['standMeta'] ?? [
            'nama' => 'Stand Kantin JTI',
            'lokasi' => 'Kantin JTI • Lantai 8',
            'jam' => '08.00 - 15.00 WIB',
            'status_buka' => true,
            'role_label' => $roleLabel,
        ];
        $data['queueBadge'] = $data['queueBadge'] ?? (int) ($data['queueCount'] ?? 4);
        $data['flashSuccess'] = $data['flashSuccess'] ?? gk_flash('success');
        $data['flashError'] = $data['flashError'] ?? gk_flash('error');

        $this->render($view, $data, 'layouts/admin');
    }

    protected function currentUserForLayout(): array
    {
        $auth = Auth::user();
        if (!$auth) {
            return [
                'id' => 0,
                'name' => 'Tamu',
                'username' => '',
                'student_id' => '-',
                'avatar_letter' => 'T',
            ];
        }

        return [
            'id' => (int) $auth['id_user'],
            'name' => $auth['username'],
            'username' => $auth['username'],
            'student_id' => 'USR-' . $auth['id_user'],
            'avatar_letter' => gk_avatar_letter($auth['username']),
        ];
    }
}
