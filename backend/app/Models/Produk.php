<?php
 
namespace App\Models;
 
use App\Core\Database;
use App\Core\Media;
 
final class Produk {
    public static function all(?int $categoryId = null, bool $terlaris = false, int $limit = 50): array {
        $where  = [];
        $params = [];
        if ($categoryId) {
            $where[] = 'v.id_kategori_produk = :kategori';
            $params[':kategori'] = $categoryId;
        }
 
        return self::query($where, $params, $terlaris, $limit);
    }
 
    public static function find(int $id): ?array {
        $rows = self::query(['v.id_produk = :id'], [':id' => $id], false, 1);
        if (!$rows) {
            return null;
        }
 
        $product = $rows[0];
        $product['variants'] = self::variants($id);
 
        return $product;
    }
 
    public static function variants(int $productId): array {
        $stmt = Database::connection()->prepare(
            'SELECT id_varian_produk AS id, nama_varian AS name, harga_satuan AS price, stok AS stock
             FROM v_katalog_produk
             WHERE id_produk = :id
             ORDER BY harga_satuan, id_varian_produk'
        );
        $stmt->execute([':id' => $productId]);
        $rows = $stmt->fetchAll();
 
        foreach ($rows as &$row) {
            $row['id']    = (int) $row['id'];
            $row['price'] = (float) $row['price'];
            $row['stock'] = (int) $row['stock'];
        }
        unset($row);
 
        return $rows;
    }
 
    private static function query(array $extraWhere, array $params, bool $terlaris, int $limit): array {
        $whereSql = $extraWhere ? ('WHERE ' . implode(' AND ', $extraWhere)) : '';
        $order    = $terlaris ? 'COALESCE(s.terjual, 0) DESC, v.id_produk' : 'v.id_produk';

        $sql = "SELECT v.id_produk AS id,
                       v.id_kategori_produk AS category_id,
                       v.nama_produk AS name,
                       COALESCE(v.deskripsi, '') AS description,
                       v.gambar AS image_path,
                       COALESCE(MIN(v.harga_satuan), 0) AS price,
                       v.nama_kategori AS category_name,
                       v.slug_kategori AS category_slug,
                       COALESCE(s.terjual, 0) AS terjual
                FROM v_katalog_produk v
                LEFT JOIN (
                    SELECT vp.id_produk, SUM(dt.jumlah) AS terjual
                    FROM detail_transaksi dt
                    JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
                         AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
                    JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
                    GROUP BY vp.id_produk
                ) s ON s.id_produk = v.id_produk
                $whereSql
                GROUP BY v.id_produk, v.id_kategori_produk, v.nama_produk, v.deskripsi,
                         v.gambar, v.nama_kategori, v.slug_kategori, s.terjual
                ORDER BY $order
                LIMIT " . max(1, $limit);
 
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
 
        foreach ($rows as &$row) {
            $row['id']          = (int) $row['id'];
            $row['category_id'] = (int) $row['category_id'];
            $row['price']       = (float) $row['price'];
            $row['terjual']     = (int) $row['terjual'];
            $row['image_path']  = Media::url($row['image_path'] ?? '');
        }
        unset($row);
 
        return $rows;
    }
}