<?php

namespace App\Models;

use App\Core\Database;
use App\Core\Media;

/** Daftar menu dan riwayat stok milik penjual (distributor) maupun Stand Utama. */
final class Menu {
    public static function untukPenjual(?int $profilId = null, ?int $penjualUserId = null): array {
        if ($penjualUserId !== null) {
            $where = 'p.id_penjual = :u';
            $bind = [':u' => $penjualUserId];
        } elseif ($profilId !== null) {
            $where = 'p.id_profil_penjual = :p';
            $bind = [':p' => $profilId];
        } else {
            $where = 'TRUE';
            $bind = [];
        }

        $stmt = Database::connection()->prepare(
            "SELECT p.id_produk AS id,
                    p.nama_produk AS nama,
                    p.id_kategori_produk AS kategori_id,
                    k.nama_kategori AS kategori,
                    COALESCE(p.deskripsi, '') AS deskripsi,
                    p.gambar,
                    p.status_produk AS status,
                    pp.nama_usaha AS penjual,
                    COALESCE(up.username, '-') AS pemasok,
                    COALESCE(vc.n, 0) AS varian,
                    pv.id_varian_produk AS id_varian,
                    COALESCE(pv.harga_satuan, 0) AS harga,
                    COALESCE(pv.stok, 0) AS stok,
                    COALESCE(vj.variants_json, '[]'::json) AS variants_json
             FROM produk p
             JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
             JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
             LEFT JOIN users up ON up.id_user = p.id_penjual
             LEFT JOIN LATERAL (
                 SELECT v.id_varian_produk, v.harga_satuan, v.stok
                 FROM varian_produk v
                 WHERE v.id_produk = p.id_produk AND v.status_aktif = TRUE
                 ORDER BY v.id_varian_produk
                 LIMIT 1
             ) pv ON TRUE
             LEFT JOIN LATERAL (
                 SELECT COUNT(*) AS n
                 FROM varian_produk v
                 WHERE v.id_produk = p.id_produk AND v.status_aktif = TRUE
             ) vc ON TRUE
             LEFT JOIN LATERAL (
                 SELECT json_agg(
                     json_build_object(
                         'id', v.id_varian_produk,
                         'nama', v.nama_varian,
                         'harga', v.harga_satuan,
                         'stok', v.stok
                     )
                     ORDER BY v.id_varian_produk
                 ) AS variants_json
                 FROM varian_produk v
                 WHERE v.id_produk = p.id_produk AND v.status_aktif = TRUE
             ) vj ON TRUE
             WHERE $where
             ORDER BY p.id_produk"
        );
        $stmt->execute($bind);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['id']          = (int) $r['id'];
            $r['kategori_id'] = (int) $r['kategori_id'];
            $r['varian']      = (int) $r['varian'];
            $r['id_varian']   = (int) $r['id_varian'];
            $r['harga']       = (int) round((float) $r['harga']);
            $r['stok']        = (int) $r['stok'];
            $r['gambar']      = Media::url($r['gambar']);
            $decoded          = is_string($r['variants_json'] ?? null)
                ? json_decode($r['variants_json'], true)
                : ($r['variants_json'] ?? []);
            $r['variants']    = array_map(static fn (array $v): array => [
                'id'    => (int) ($v['id'] ?? 0),
                'nama'  => (string) ($v['nama'] ?? ''),
                'harga' => (int) round((float) ($v['harga'] ?? 0)),
                'stok'  => (int) ($v['stok'] ?? 0),
            ], is_array($decoded) ? $decoded : []);
             unset($r['variants_json']);
        }
        return $rows;
    }

    public static function riwayatStok(?int $profilId = null, ?int $penjualUserId = null, int $limit = 200): array {
        if ($penjualUserId !== null) {
            $where = 'p.id_penjual = :u';
            $bind = [':u' => $penjualUserId];
        } elseif ($profilId !== null) {
            $where = 'p.id_profil_penjual = :p';
            $bind = [':p' => $profilId];
        } else {
            $where = 'TRUE';
            $bind = [];
        }

        $stmt = Database::connection()->prepare(
            "SELECT to_char(l.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS waktu,
                    p.nama_produk, v.nama_varian,
                    l.jenis_perubahan AS jenis,
                    l.jumlah_perubahan AS jumlah,
                    l.stok_sebelum AS sebelum,
                    l.stok_sesudah AS sesudah,
                    pp.nama_usaha AS stand,
                    COALESCE(u.username, 'Sistem') AS petugas,
                    COALESCE(l.keterangan, '') AS keterangan
             FROM stok_log l
             JOIN varian_produk v ON v.id_varian_produk = l.id_varian_produk
             JOIN produk p ON p.id_produk = v.id_produk
             JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
             LEFT JOIN users u ON u.id_user = l.id_user
             WHERE $where
             ORDER BY l.created_at DESC, l.id_stok_log DESC
             LIMIT " . max(1, min($limit, 500))
        );
        $stmt->execute($bind);

        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[] = [
                'waktu'      => $r['waktu'],
                'produk'     => $r['nama_produk'] . ' / ' . $r['nama_varian'],
                'stand'      => $r['stand'],
                'jenis'      => $r['jenis'],
                'jumlah'     => (int) $r['jumlah'],
                'sebelum'    => (int) $r['sebelum'],
                'sesudah'    => (int) $r['sesudah'],
                'petugas'    => $r['petugas'],
                'keterangan' => $r['keterangan'],
            ];
        }

        return $out;
    }
}