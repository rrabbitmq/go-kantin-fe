<?php

namespace App\Models;

use App\Core\Database;

/**
 * Data dashboard dan antrean:
 * - admin_penjual: seluruh transaksi & produk pada Stand Utama ($profilId)
 * - penjual (distributor): analitik khusus produk miliknya sendiri ($penjualUserId)
 */
final class Penjual {
    private const PEMASUKAN = "'dibayar','diproses','siap_diambil','selesai'";
    private const AKTIF = ['menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil'];
    private const SEMUA = ['menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil', 'selesai', 'dibatalkan'];

    private const HARI = "(t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::date";
    private const HARI_INI = "(CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::date";

    private static function activeStandWhere(string $alias = 't'): string {
        return "EXISTS (
            SELECT 1
            FROM profil_penjual pp_act
            JOIN users u_act ON u_act.id_user = pp_act.id_user
            WHERE pp_act.id_profil_penjual = {$alias}.id_profil_penjual
              AND COALESCE(u_act.status_akun, 'aktif') = 'aktif'
        )";
    }

    public static function profilIdForUser(int $userId): ?int {
        $stmt = Database::connection()->prepare(
            'SELECT id_profil_penjual FROM profil_penjual WHERE id_user = :id'
        );
        $stmt->execute([':id' => $userId]);
        $id = $stmt->fetchColumn();

        return $id ? (int) $id : null;
    }

    /** Profil usaha untuk pengaturan stand dan meta sidebar. */
    public static function profil(int $profilId): ?array {
        $stmt = Database::connection()->prepare(
            "SELECT id_profil_penjual, id_user, nama_usaha, no_hp,
                    COALESCE(alamat, '') AS alamat,
                    to_char(COALESCE(jam_buka, TIME '08:00'), 'HH24:MI') AS jam_buka,
                    to_char(COALESCE(jam_tutup, TIME '15:00'), 'HH24:MI') AS jam_tutup,
                    COALESCE(status_buka, TRUE) AS status_buka
             FROM profil_penjual
             WHERE id_profil_penjual = :p"
        );
        $stmt->execute([':p' => $profilId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return [
            'id' => (int) $row['id_profil_penjual'],
            'id_user' => (int) $row['id_user'],
            'nama_usaha' => $row['nama_usaha'],
            'lokasi' => $row['alamat'],
            'no_hp' => (string) ($row['no_hp'] ?? ''),
            'jam_buka' => $row['jam_buka'],
            'jam_tutup' => $row['jam_tutup'],
            'status_buka' => (bool) $row['status_buka'],
            'jam' => str_replace(':', '.', $row['jam_buka']) . ' - ' . str_replace(':', '.', $row['jam_tutup']) . ' WIB',
        ];
    }

    public static function updateProfil(int $profilId, array $data): array {
        $stmt = Database::connection()->prepare(
            'UPDATE profil_penjual
             SET nama_usaha = :nama,
                 alamat = :alamat,
                 no_hp = :hp,
                 jam_buka = CAST(:buka AS TIME),
                 jam_tutup = CAST(:tutup AS TIME),
                 status_buka = :buka_status
             WHERE id_profil_penjual = :p
             RETURNING id_profil_penjual'
        );
        $stmt->execute([
            ':nama' => $data['nama_usaha'],
            ':alamat' => $data['lokasi'] !== '' ? $data['lokasi'] : null,
            ':hp' => $data['no_hp'] !== '' ? $data['no_hp'] : null,
            ':buka' => $data['jam_buka'],
            ':tutup' => $data['jam_tutup'],
            ':buka_status' => $data['status_buka'] ? 'true' : 'false',
            ':p' => $profilId,
        ]);

        if (!$stmt->fetchColumn()) {
            throw new \RuntimeException('Profil penjual tidak ditemukan.');
        }

        return self::profil($profilId) ?? [];
    }

    public static function dashboard(?int $profilId = null, ?int $penjualUserId = null): array {
        $pdo = Database::connection();
        $in = self::PEMASUKAN;
        $hari = self::HARI;
        $hariIni = self::HARI_INI;

        $isDistributor = $penjualUserId !== null;
        if ($isDistributor) {
            $fP = 'p.id_penjual = :u';
            $bindP = [':u' => $penjualUserId];
        } elseif ($profilId !== null) {
            $fP = 'p.id_profil_penjual = :p';
            $bindP = [':p' => $profilId];
        } else {
            $fP = self::activeStandWhere('p');
            $bindP = [];
        }

        // 1. Pendapatan hari ini & jumlah transaksi selesai
        if ($isDistributor) {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(dt.sub_total) FILTER (WHERE t.status_transaksi IN ($in) AND $hari = $hariIni), 0) AS pendapatan,
                        COUNT(DISTINCT t.id_transaksi) FILTER (WHERE t.status_transaksi = 'selesai') AS transaksi
                 FROM transaksi t
                 JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
                 JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
                 JOIN produk p ON p.id_produk = v.id_produk
                 WHERE p.id_penjual = :u"
            );
            $stmt->execute([':u' => $penjualUserId]);
        } else {
            $whereT = $profilId !== null ? 't.id_profil_penjual = :p' : self::activeStandWhere('t');
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(t.subtotal) FILTER (WHERE t.status_transaksi IN ($in) AND $hari = $hariIni), 0) AS pendapatan,
                        COUNT(*) FILTER (WHERE t.status_transaksi = 'selesai') AS transaksi
                 FROM transaksi t
                 WHERE $whereT"
            );
            $stmt->execute($bindP);
        }
        $ringkas = $stmt->fetch();

        // 2. Jumlah menu aktif per kategori
        $stmt = $pdo->prepare(
            "SELECT lower(k.nama_kategori) AS kategori, COUNT(*) AS jumlah
             FROM produk p
             JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
             WHERE $fP AND p.status_produk = 'aktif'
             GROUP BY lower(k.nama_kategori)"
        );
        $stmt->execute($bindP);
        $perKategori = [];
        foreach ($stmt->fetchAll() as $r) {
            $perKategori[$r['kategori']] = (int) $r['jumlah'];
        }

        // 3. Peringatan stok menipis
        $stmt = $pdo->prepare(
            "SELECT p.nama_produk, v.nama_varian, v.stok
             FROM varian_produk v
             JOIN produk p ON p.id_produk = v.id_produk
             WHERE $fP AND p.status_produk = 'aktif' AND v.status_aktif = TRUE
               AND v.stok <= CASE WHEN v.batas_stok_minimum > 0 THEN v.batas_stok_minimum ELSE 5 END
             ORDER BY v.stok, p.nama_produk"
        );
        $stmt->execute($bindP);
        $menipis = $stmt->fetchAll();
        $lowStock = [];
        foreach (array_slice($menipis, 0, 5) as $r) {
            $lowStock[] = ['nama' => self::namaItem($r['nama_produk'], $r['nama_varian']), 'stok' => (int) $r['stok']];
        }

        // 4. Ringkasan per kategori: sisa stok dan penjualan hari ini
        $stmt = $pdo->prepare(
            "SELECT k.nama_kategori AS nama, COALESCE(SUM(v.stok), 0) AS sisa
             FROM kategori_produk k
             JOIN produk p ON p.id_kategori_produk = k.id_kategori_produk
                  AND $fP AND p.status_produk = 'aktif'
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             WHERE k.status_aktif = TRUE
             GROUP BY k.id_kategori_produk, k.nama_kategori
             ORDER BY k.id_kategori_produk"
        );
        $stmt->execute($bindP);
        $sisaRows = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            "SELECT k.nama_kategori AS nama, SUM(dt.jumlah) AS terjual, SUM(dt.sub_total) AS omzet
             FROM transaksi t
             JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
             JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
             JOIN produk p ON p.id_produk = v.id_produk
             JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
             WHERE $fP
               AND t.status_transaksi IN ($in)
               AND $hari = $hariIni
             GROUP BY k.nama_kategori"
        );
        $stmt->execute($bindP);
        $jual = [];
        foreach ($stmt->fetchAll() as $r) {
            $jual[$r['nama']] = $r;
        }

        $categories = [];
        foreach ($sisaRows as $r) {
            $categories[] = [
                'nama'    => $r['nama'],
                'terjual' => (int) ($jual[$r['nama']]['terjual'] ?? 0),
                'sisa'    => (int) $r['sisa'],
                'omzet'   => (float) ($jual[$r['nama']]['omzet'] ?? 0),
            ];
        }

        // 5. Pendapatan 7 hari terakhir (hari ini di paling kanan)
        if ($isDistributor) {
            $stmt = $pdo->prepare(
                "SELECT $hari AS hari, SUM(dt.sub_total) AS total
                 FROM transaksi t
                 JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
                 JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
                 JOIN produk p ON p.id_produk = v.id_produk
                 WHERE p.id_penjual = :u
                   AND t.status_transaksi IN ($in)
                   AND $hari >= $hariIni - 6
                 GROUP BY 1"
            );
            $stmt->execute([':u' => $penjualUserId]);
        } else {
            $whereT = $profilId !== null ? 't.id_profil_penjual = :p' : self::activeStandWhere('t');
            $stmt = $pdo->prepare(
                "SELECT $hari AS hari, SUM(t.subtotal) AS total
                 FROM transaksi t
                 WHERE $whereT
                   AND t.status_transaksi IN ($in)
                   AND $hari >= $hariIni - 6
                 GROUP BY 1"
            );
            $stmt->execute($bindP);
        }
        $perHari = [];
        foreach ($stmt->fetchAll() as $r) {
            $perHari[$r['hari']] = (float) $r['total'];
        }

        $namaHari = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $sekarang = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $weeklyRevenue = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $sekarang->modify("-$i day");
            $weeklyRevenue[] = [
                'label' => $namaHari[(int) $d->format('N')],
                'value' => $perHari[$d->format('Y-m-d')] ?? 0.0,
            ];
        }

        // 6. Menu terlaris
        $stmt = $pdo->prepare(
            "SELECT p.nama_produk AS nama,
                    COALESCE(MIN(v.harga_satuan), 0) AS harga,
                    COALESCE(SUM(v.stok), 0) AS stok,
                    COALESCE(s.terjual, 0) AS terjual
             FROM produk p
             JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
             LEFT JOIN (
                 SELECT vp.id_produk, SUM(dt.jumlah) AS terjual
                 FROM detail_transaksi dt
                 JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
                      AND t.status_transaksi IN ($in)
                 JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
                 GROUP BY vp.id_produk
             ) s ON s.id_produk = p.id_produk
             WHERE $fP AND p.status_produk = 'aktif'
             GROUP BY p.id_produk, s.terjual
             HAVING COALESCE(s.terjual, 0) > 0
             ORDER BY COALESCE(s.terjual, 0) DESC, p.id_produk
             LIMIT 5"
        );
        $stmt->execute($bindP);
        $bestsellers = [];
        $rank = 1;
        foreach ($stmt->fetchAll() as $r) {
            $bestsellers[] = [
                'rank' => $rank++,
                'nama' => $r['nama'],
                'harga' => (float) $r['harga'],
                'stok' => (int) $r['stok'],
                'terjual' => (int) $r['terjual'],
            ];
        }

        // 7. Jumlah pesanan aktif (sinkron antara admin_penjual dan super_admin)
        $aktif = 0;
        if (!$isDistributor) {
            $whereU = $profilId !== null ? 't.id_profil_penjual = :p' : self::activeStandWhere('t');
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM transaksi t
                 WHERE ' . $whereU . ' AND t.status_transaksi IN (\'' . implode("','", self::AKTIF) . '\')'
            );
            $stmt->execute($bindP);
            $aktif = (int) $stmt->fetchColumn();
        }

        // 8. Transaksi selesai per metode
        if ($isDistributor) {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(pb.kode_metode, 'tunai') AS metode, COUNT(DISTINCT t.id_transaksi) AS jumlah
                 FROM transaksi t
                 JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
                 JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
                 JOIN produk p ON p.id_produk = v.id_produk
                 LEFT JOIN LATERAL (
                     SELECT m.kode_metode
                     FROM pembayaran pay
                     JOIN metode_pembayaran m ON m.id_metode_pembayaran = pay.id_metode_pembayaran
                     WHERE pay.id_transaksi = t.id_transaksi
                     ORDER BY pay.id_pembayaran DESC
                     LIMIT 1
                 ) pb ON TRUE
                 WHERE p.id_penjual = :u AND t.status_transaksi = 'selesai'
                 GROUP BY 1"
            );
            $stmt->execute([':u' => $penjualUserId]);
        } else {
            $whereT = $profilId !== null ? 't.id_profil_penjual = :p' : self::activeStandWhere('t');
            $stmt = $pdo->prepare(
                "SELECT COALESCE(pb.kode_metode, 'tunai') AS metode, COUNT(*) AS jumlah
                 FROM transaksi t
                 LEFT JOIN LATERAL (
                     SELECT m.kode_metode
                     FROM pembayaran pay
                     JOIN metode_pembayaran m ON m.id_metode_pembayaran = pay.id_metode_pembayaran
                     WHERE pay.id_transaksi = t.id_transaksi
                     ORDER BY pay.id_pembayaran DESC
                     LIMIT 1
                 ) pb ON TRUE
                 WHERE $whereT AND t.status_transaksi = 'selesai'
                 GROUP BY 1"
            );
            $stmt->execute($bindP);
        }
        $perMetode = [];
        foreach ($stmt->fetchAll() as $r) {
            $perMetode[$r['metode']] = (int) $r['jumlah'];
        }

        return [
            'stats' => [
                'pendapatan'   => (float) ($ringkas['pendapatan'] ?? 0),
                'transaksi'    => (int) ($ringkas['transaksi'] ?? 0),
                'qris'         => $perMetode['qris'] ?? 0,
                'tunai'        => $perMetode['tunai'] ?? 0,
                'menu_aktif'   => array_sum($perKategori),
                'makanan'      => ($perKategori['makanan berat'] ?? 0) + ($perKategori['makanan'] ?? 0),
                'minuman'      => $perKategori['minuman'] ?? 0,
                'snack'        => $perKategori['snack'] ?? 0,
                'stok_menipis' => count($menipis),
            ],
            'lowStock'      => $lowStock,
            'categories'    => $categories,
            'weeklyRevenue' => $weeklyRevenue,
            'bestsellers'   => $bestsellers,
            'antrian_aktif' => $aktif,
        ];
    }

    /**
     * @param string $mode 'aktif' (antrean berjalan, terlama dulu) atau 'semua' (riwayat, terbaru dulu)
     */
    public static function pesanan(?int $profilId = null, string $mode = 'aktif', int $limit = 100): array {
        $pdo = Database::connection();
        $statuses = $mode === 'semua' ? self::SEMUA : self::AKTIF;
        $urut = $mode === 'semua' ? 'DESC' : 'ASC';

        $params = $profilId === null ? [] : [':p' => $profilId];
        $holders = [];
        foreach ($statuses as $i => $status) {
            $holders[] = ':s' . $i;
            $params[':s' . $i] = $status;
        }

        $whereScope = $profilId === null ? self::activeStandWhere('t') : 't.id_profil_penjual = :p';

        $sql = "WITH harian AS (
                    SELECT t.*, ROW_NUMBER() OVER (PARTITION BY " . self::HARI . " ORDER BY t.id_transaksi) AS no_antri
                    FROM transaksi t
                    WHERE {$whereScope}
                )
                SELECT t.id_transaksi AS id,
                       t.kode_transaksi,
                       t.status_transaksi AS status,
                       t.total_harga,
                       COALESCE(t.catatan_pembeli, '') AS catatan_raw,
                       t.no_antri,
                       to_char(t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta', 'HH24:MI') AS waktu,
                       to_char(t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS tanggal,
                       u.username AS pembeli,
                       COALESCE(u.no_hp, u.email, '-') AS kontak,
                       COALESCE(pb.kode_metode, 'tunai') AS metode,
                       COALESCE(pb.status_pembayaran, 'pending') AS status_bayar,
                       pp.nama_usaha AS stand,
                       CASE WHEN t.slot_mulai IS NOT NULL
                            THEN to_char(t.slot_mulai AT TIME ZONE 'Asia/Jakarta', 'HH24.MI') || '–' || to_char(t.slot_selesai AT TIME ZONE 'Asia/Jakarta', 'HH24.MI')
                       END AS slot_label
                FROM harian t
                JOIN users u ON u.id_user = t.id_pembeli
                JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
                LEFT JOIN LATERAL (
                    SELECT m.kode_metode, p.status_pembayaran
                    FROM pembayaran p
                    JOIN metode_pembayaran m ON m.id_metode_pembayaran = p.id_metode_pembayaran
                    WHERE p.id_transaksi = t.id_transaksi
                    ORDER BY p.id_pembayaran DESC
                    LIMIT 1
                ) pb ON TRUE
                WHERE t.status_transaksi IN (" . implode(',', $holders) . ")
                ORDER BY t.tgl_transaksi $urut, t.id_transaksi $urut
                LIMIT " . max(1, min($limit, 500));

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if (!$rows) {
            return [];
        }

        $params = [];
        $holders = [];
        foreach ($rows as $i => $r) {
            $holders[] = ':i' . $i;
            $params[':i' . $i] = (int) $r['id'];
        }
        $stmt = $pdo->prepare(
            'SELECT dt.id_transaksi, dt.jumlah, dt.harga_satuan,
                    dt.nama_produk_snapshot, dt.nama_varian_snapshot,
                    COALESCE(up.username, \'\') AS penjual_username
             FROM detail_transaksi dt
             LEFT JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
             LEFT JOIN produk pr ON pr.id_produk = vp.id_produk
             LEFT JOIN users up ON up.id_user = pr.id_penjual
             WHERE dt.id_transaksi IN (' . implode(',', $holders) . ')
             ORDER BY dt.id_detail_transaksi'
        );
        $stmt->execute($params);
        $items = [];
        $penjualByTrx = [];
        foreach ($stmt->fetchAll() as $it) {
            $trxId = (int) $it['id_transaksi'];
            $items[$trxId][] = [
                'qty'   => (int) $it['jumlah'],
                'nama'  => self::namaItem($it['nama_produk_snapshot'], $it['nama_varian_snapshot']),
                'harga' => (float) $it['harga_satuan'],
            ];
            $pUser = trim((string) ($it['penjual_username'] ?? ''));
            if ($pUser !== '' && !in_array($pUser, $penjualByTrx[$trxId] ?? [], true)) {
                $penjualByTrx[$trxId][] = $pUser;
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $trxId = (int) $r['id'];
            $slot = !empty($r['slot_label']) ? $r['slot_label'] : 'Segera';
            $catatan = (string) $r['catatan_raw'];
            if (empty($r['slot_label']) && preg_match('/^\[Ambil ([^\]]+)\]\s*/u', $catatan, $m)) {
                $slot = $m[1];
                $catatan = trim(substr($catatan, strlen($m[0])));
            }
            $listPenjual = $penjualByTrx[$trxId] ?? [];

            $out[] = [
                'id'           => $trxId,
                'queue'        => 'A-' . str_pad((string) $r['no_antri'], 3, '0', STR_PAD_LEFT),
                'stand'        => $r['stand'],
                'penjual'      => $listPenjual !== [] ? implode(', ', $listPenjual) : 'Stand Utama',
                'penjual_list' => $listPenjual,
                'kode'         => '#' . $r['kode_transaksi'],
                'kode_raw'     => $r['kode_transaksi'],
                'status'       => $r['status'],
                'slot'         => $slot,
                'pembayar'     => self::labelBayar($r['metode'], $r['status_bayar']),
                'metode'       => $r['metode'],
                'status_bayar' => $r['status_bayar'],
                'pembeli'      => $r['pembeli'],
                'nim'          => $r['kontak'],
                'waktu'        => $r['waktu'],
                'tanggal'      => $r['tanggal'],
                'total'        => (float) $r['total_harga'],
                'catatan'      => $catatan,
                'items'        => $items[$trxId] ?? [],
            ];
        }

        return $out;
    }

    private static function labelBayar(string $metode, string $status): string {
        if ($metode === 'qris') {
            return 'QRIS - ' . match ($status) {
                'dibayar' => 'Terverifikasi',
                'dikembalikan' => 'Perlu dikembalikan',
                'dibatalkan' => 'Dibatalkan',
                default => 'Menunggu verifikasi',
            };
        }

        return 'Tunai - ' . match ($status) {
            'dibayar' => 'Lunas',
            'dibatalkan', 'dikembalikan' => 'Dibatalkan',
            default => 'Bayar saat ambil',
        };
    }

    private static function namaItem(string $produk, string $varian): string {
        return strtolower($varian) === 'reguler' ? $produk : $produk . ' - ' . $varian;
    }
}