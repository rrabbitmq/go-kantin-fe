<?php

namespace App\Core;

final class Rbac
{
    public static function hasRole(array $roles, string $role): bool
    {
        return in_array($role, $roles, true);
    }

    public static function hasAnyRole(array $roles, array $required): bool
    {
        foreach ($required as $role) {
            if (self::hasRole($roles, $role)) {
                return true;
            }
        }

        return false;
    }

    public static function can(array $permissions, string $permission): bool
    {
        return in_array($permission, $permissions, true);
    }

    public static function canAny(array $permissions, array $required): bool
    {
        foreach ($required as $permission) {
            if (self::can($permissions, $permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public static function staffPermissions(): array
    {
        return [
            'user.kelola',
            'penjual.setujui',
            'analitik.toko',
            'analitik.produk',
            'produk.kelola',
            'pesanan.kelola_toko',
            'pos.kelola',
            'stand.kelola',
            'keuangan.pendapatan',
        ];
    }

    /** @return list<string> */
    public static function pembeliPermissions(): array
    {
        return [
            'katalog.lihat',
            'keranjang.kelola',
            'pesanan.buat',
            'pesanan.lihat_milik',
        ];
    }

    public static function homePathForPermissions(array $permissions): string
    {
        if (self::can($permissions, 'user.kelola')) {
            return '/admin/dashboard-super.php';
        }
        if (self::canAny($permissions, ['analitik.toko', 'analitik.produk'])) {
            return '/admin/dashboard.php';
        }
        if (self::can($permissions, 'produk.kelola')) {
            return '/admin/menu.php';
        }
        if (self::can($permissions, 'pos.kelola')) {
            return '/admin/pos.php';
        }
        if (self::can($permissions, 'pesanan.kelola_toko')) {
            return '/admin/antrian.php';
        }
        if (self::can($permissions, 'stand.kelola')) {
            return '/admin/pengaturan.php';
        }
        if (self::canAny($permissions, self::pembeliPermissions())) {
            return '/user/beranda.php';
        }

        return '/auth/pending-area.php';
    }

    public static function primaryRole(array $roles): ?string
    {
        foreach (['super_admin', 'admin_penjual', 'penjual', 'pembeli'] as $role) {
            if (self::hasRole($roles, $role)) {
                return $role;
            }
        }

        return $roles[0] ?? null;
    }
}
