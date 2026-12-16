<?php

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Media;

/**
 * Tambah, ubah, nonaktifkan menu, dan sesuaikan stok.
 * Harga & stok dikelola per varian (minimal 1 varian aktif).
 * Semua perubahan stok dicatat di stok_log (tampil di halaman Mutasi Stok).
 */
final class MenuService {
    private const STATUS = ['aktif', 'habis', 'nonaktif'];

    /** Tambah menu (tanpa id) atau ubah menu (id diisi). $file = $_FILES['gambar'] atau null. */
    public static function simpan(int $profilId, int $userId, array $in, ?array $file, ?array $variantFiles = null): array {
        $id = (int) ($in['id'] ?? 0);
        $data = self::validasi($profilId, $userId, $in, $id);

        $gambarBaru = null;
        $varianGambarBaru = [];

        $pdo = Database::connection();
        try {
            if ($file !== null) {
                $gambarBaru = Media::simpan($file);
            }

            if (is_array($variantFiles) && is_array($variantFiles['tmp_name'] ?? null)) {
                foreach ($variantFiles['tmp_name'] as $idx => $tmpPath) {
                    $err = $variantFiles['error'][$idx] ?? UPLOAD_ERR_NO_FILE;
                    if ($tmpPath !== '' && $err !== UPLOAD_ERR_NO_FILE) {
                        $singleFile = [
                            'name'     => $variantFiles['name'][$idx] ?? '',
                            'type'     => $variantFiles['type'][$idx] ?? '',
                            'tmp_name' => $tmpPath,
                            'error'    => $err,
                            'size'     => $variantFiles['size'][$idx] ?? 0,
                        ];
                        $varianGambarBaru[(int) $idx] = Media::simpan($singleFile);
                    }
                }
            }

            $pdo->beginTransaction();
            $hasil = $id > 0
                ? self::ubah($pdo, $profilId, $userId, $id, $data, $gambarBaru, $varianGambarBaru)
                : self::tambah($pdo, $profilId, $userId, $data, $gambarBaru, $varianGambarBaru);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Media::hapus($gambarBaru);
            foreach ($varianGambarBaru as $pathBaru) {
                Media::hapus($pathBaru);
            }
            throw $e;
        }

        Media::hapus($hasil['gambar_lama'] ?? null);
        foreach ($hasil['gambar_varian_lama'] ?? [] as $pathLama) {
            Media::hapus($pathLama);
        }
        unset($hasil['gambar_lama'], $hasil['gambar_varian_lama']);

        return $hasil;
    }

    /** "Hapus" menu = nonaktifkan, karena menu bisa sudah tercatat di transaksi lama. */
    public static function nonaktifkan(int $profilId, int $idProduk, int $userId = 0): void {
        if ($userId > 0) {
            $sql = "UPDATE produk SET status_produk = 'nonaktif'
                    WHERE id_produk = :id AND (id_penjual = :u OR id_profil_penjual = :p)";
            $params = [':id' => $idProduk, ':u' => $userId, ':p' => $profilId];
        } else {
            $sql = "UPDATE produk SET status_produk = 'nonaktif'
                    WHERE id_produk = :id AND id_profil_penjual = :p";
            $params = [':id' => $idProduk, ':p' => $profilId];
        }

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() === 0) {
            throw new HttpException(404, 'Menu tidak ditemukan.');
        }
    }

    /**
     * masuk        : stok bertambah sebanyak jumlah
     * keluar       : stok berkurang sebanyak jumlah
     * penyesuaian  : stok DIATUR menjadi jumlah
     */
    public static function ubahStok(int $profilId, int $userId, int $idVarian, string $jenis, int $jumlah, string $keterangan): array {
        if (!in_array($jenis, ['masuk', 'keluar', 'penyesuaian'], true)) {
            throw new HttpException(400, 'Validasi gagal', ['jenis' => 'Jenis harus masuk, keluar, atau penyesuaian.']);
        }
        $min = $jenis === 'penyesuaian' ? 0 : 1;
        if ($jumlah < $min || $jumlah > 100000) {
            throw new HttpException(400, 'Validasi gagal', ['jumlah' => "Jumlah harus $min - 100000."]);
        }

        $pdo = Database::connection();

        // 1. Pastikan varian benar" milik penjual yang sedang login
        $cekStmt = $pdo->prepare(
            'SELECT 1
            FROM varian_produk v
            JOIN produk p ON p.id_produk = v.id_produk
            WHERE v.id_varian_produk = :v AND (p.id_penjual = :u OR p.id_profil_penjual = :p)
            LIMIT 1'
        );
        $cekStmt->execute([':v' => $idVarian, ':u' => $userId, ':p' => $profilId]);
        if (!$cekStmt->fetchColumnn()) {
            throw new HttpException(404, 'Varian menu tidak ditemukan');
        }

        // 2. Eksekusi mutasi stok, pencatatan stok_log, & notifikasi stok menipis lewat Stored Procedure
        try {
            $stmt = $pdo->prepare(
                "CALL sp_sesuaikan_stok_varian(:id_varian, :id_user, :jenis, :nilai, :ket, 0, '')"
            );
            $stmt->execute([
                ':id_varian' => $idVarian,
                ':id_user'   => $userId,
                ':jenis'     => $jenis,
                ':nilai'     => $jumlah,
                ':ket'       => $keterangan !== '' ? $keterangan : 'Penyesuaian manual',
            ]);

            $hasil = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

            return [
                'stok'  => (int) ($hasil['p_stok_akhir'] ?? 0),
                'pesan' => (string) ($hasil['p_pesan'] ?? 'Stok berhasil diperbarui.'),
            ];
        } catch (\PDOException $e) {
            // Tangkap pesan RAISE EXCEPTION dari PostgreSQL (misal stok tidak mencukupi)
            $pesanError = preg_replace('/^SQLSTATE\[[^\]]+\]:[^:]+:\s*\d+\s*ERROR:\s*/i', '', $e->getMessage());
            $pesanError = trim(explode("\n", $pesanError)[0]);
            throw new HttpException(409, $pesanError !== '' ? $pesanError : 'Gagal memperbarui stok.');
        }
    }

    private static function validasi(int $profilId, int $userId, array $in, int $id): array {
        $err = [];

        $nama = trim((string) ($in['nama'] ?? ''));
        if (mb_strlen($nama) < 2 || mb_strlen($nama) > 150) {
            $err['nama'] = 'Nama menu 2-150 karakter.';
        }

        $deskripsi = trim((string) ($in['deskripsi'] ?? ''));
        if (mb_strlen($deskripsi) > 1000) {
            $err['deskripsi'] = 'Deskripsi maksimal 1000 karakter.';
        }

        $kategori = filter_var($in['id_kategori'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$kategori) {
            $err['id_kategori'] = 'Kategori wajib dipilih.';
        }

        $status = (string) ($in['status'] ?? 'aktif');
        if (!in_array($status, self::STATUS, true)) {
            $err['status'] = 'Status tidak valid.';
        }

        $variants = self::parseVariants($in);
        if ($variants === []) {
            $harga = filter_var($in['harga'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000000]]);
            $stok = filter_var($in['stok'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
            if ($harga === false || $harga === null || $stok === false || $stok === null) {
                $err['varian'] = 'Minimal satu varian dengan nama, harga, dan stok.';
            } else {
                $variants = [[
                    'id' => 0,
                    'nama' => 'Reguler',
                    'harga' => (int) $harga,
                    'stok' => (int) $stok,
                ]];
            }
        }

        $names = [];
        foreach ($variants as $i => $v) {
            $key = 'varian.' . ($i + 1);
            $vNama = trim((string) ($v['nama'] ?? ''));
            if ($vNama === '' || mb_strlen($vNama) > 100) {
                $err[$key . '.nama'] = 'Nama varian wajib (maks. 100 karakter).';
            }
            $lower = mb_strtolower($vNama);
            if ($vNama !== '' && isset($names[$lower])) {
                $err[$key . '.nama'] = 'Nama varian duplikat: ' . $vNama;
            }
            $names[$lower] = true;

            $vHarga = filter_var($v['harga'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000000]]);
            if ($vHarga === false || $vHarga === null) {
                $err[$key . '.harga'] = 'Harga varian harus 0 - 10.000.000.';
            }

            $vStok = filter_var($v['stok'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
            if ($vStok === false || $vStok === null) {
                $err[$key . '.stok'] = 'Stok varian harus 0 - 100000.';
            }

            $variants[$i] = [
                'id' => max(0, (int) ($v['id'] ?? 0)),
                'nama' => $vNama,
                'harga' => (int) ($vHarga ?? 0),
                'stok' => (int) ($vStok ?? 0),
                'gambar_lama' => trim((string) ($v['gambar_lama'] ?? '')),
            ];
        }

        if (!$err) {
            $pdo = Database::connection();

            $katStmt = $pdo->prepare(
                'SELECT kp.id_kategori_produk
                 FROM profil_penjual pp
                 JOIN kategori_penjual kp ON kp.id_kategori_penjual = pp.id_kategori_penjual
                 WHERE pp.id_user = :u AND kp.id_kategori_produk IS NOT NULL
                 LIMIT 1'
            );
            $katStmt->execute([':u' => $userId]);
            $kategoriWajib = $katStmt->fetchColumn();
            if ($kategoriWajib) {
                $kategori = (int) $kategoriWajib;
            }

            $stmt = $pdo->prepare('SELECT 1 FROM kategori_produk WHERE id_kategori_produk = :k AND status_aktif = TRUE');
            $stmt->execute([':k' => $kategori]);
            if (!$stmt->fetchColumn()) {
                $err['id_kategori'] = 'Kategori tidak ditemukan.';
            }

            $stmt = $pdo->prepare(
                'SELECT 1 FROM produk
                 WHERE (id_penjual = :u OR id_profil_penjual = :p)
                   AND lower(nama_produk) = lower(:n)
                   AND id_produk <> :id'
            );
            $stmt->execute([':u' => $userId, ':p' => $profilId, ':n' => $nama, ':id' => $id]);
            if ($stmt->fetchColumn()) {
                $err['nama'] = 'Nama menu sudah dipakai.';
            }
        }

        if ($err) {
            throw new HttpException(400, 'Validasi gagal', $err);
        }

        $stokTotal = array_sum(array_column($variants, 'stok'));

        return [
            'nama' => $nama,
            'deskripsi' => $deskripsi,
            'kategori' => (int) $kategori,
            'status' => $status,
            'variants' => $variants,
            'stok_total' => $stokTotal,
        ];
    }

    /** @return list<array{id?:int,nama?:string,harga?:mixed,stok?:mixed}> */
    private static function parseVariants(array $in): array {
        if (!empty($in['varian_json']) && is_string($in['varian_json'])) {
            $decoded = json_decode($in['varian_json'], true);
            if (is_array($decoded)) {
                return array_values(array_filter($decoded, 'is_array'));
            }
        }

        if (!empty($in['varian']) && is_array($in['varian'])) {
            return array_values(array_filter($in['varian'], 'is_array'));
        }

        return [];
    }

    private static function tambah(\PDO $pdo, int $profilId, int $userId, array $d, ?string $gambar, array $varianGambarBaru = []): array {
        $status = ($d['stok_total'] === 0 && $d['status'] === 'aktif') ? 'habis' : $d['status'];

        $standStmt = $pdo->query(
            "SELECT pp.id_profil_penjual
             FROM profil_penjual pp
             JOIN user_roles ur ON ur.id_user = pp.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE r.nama_role = 'admin_penjual'
             ORDER BY pp.id_profil_penjual ASC
             LIMIT 1"
        );
        $idStandUtama = (int) ($standStmt->fetchColumn() ?: $profilId);
        $stmt = $pdo->prepare(
            'INSERT INTO produk (id_profil_penjual, id_penjual, id_kategori_produk, nama_produk, deskripsi, gambar, status_produk)
             VALUES (:p, :u, :k, :n, :d, :g, :s)
             RETURNING id_produk'
        );
        $stmt->execute([
            ':p' => $idStandUtama,
            ':u' => $userId,
            ':k' => $d['kategori'],
            ':n' => $d['nama'],
            ':d' => $d['deskripsi'] !== '' ? $d['deskripsi'] : null,
            ':g' => $gambar,
            ':s' => $status,
        ]);
        $idProduk = (int) $stmt->fetchColumn();

        foreach ($d['variants'] as$idx => $variant) {
            self::insertVariant($pdo, $idProduk, $userId, $variant, true, $varianGambarBaru[$idx] ?? null);
        }

        return ['id' => $idProduk, 'pesan' => 'Menu ditambahkan.'];
    }

    private static function ubah(\PDO $pdo, int $profilId, int $userId, int $id, array $d, ?string $gambarBaru, array $varianGambarBaru = []): array {
        $stmt = $pdo->prepare(
            'SELECT gambar, status_produk
             FROM produk
             WHERE id_produk = :id AND (id_penjual = :u OR id_profil_penjual = :p)
             FOR UPDATE'
        );
        $stmt->execute([':id' => $id, ':u' => $userId, ':p' => $profilId]);
        $produk = $stmt->fetch();
        if (!$produk) {
            throw new HttpException(404, 'Menu tidak ditemukan.');
        }

        $stmt = $pdo->prepare(
            'SELECT id_varian_produk, nama_varian, harga_satuan, stok, gambar, status_aktif
             FROM varian_produk
             WHERE id_produk = :id
             ORDER BY id_varian_produk
             FOR UPDATE'
        );
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetchAll();
        $byId = [];
        foreach ($existing as $row) {
            $byId[(int) $row['id_varian_produk']] = $row;
        }

        $status = $d['status'];
        if ($status === 'aktif' && $d['stok_total'] === 0) {
            $status = 'habis';
        } elseif ($status === 'habis' && $d['stok_total'] > 0) {
            $status = 'aktif';
        }

        $sets = 'id_kategori_produk = :k, nama_produk = :n, deskripsi = :d, status_produk = :s';
        $params = [
            ':k' => $d['kategori'],
            ':n' => $d['nama'],
            ':d' => $d['deskripsi'] !== '' ? $d['deskripsi'] : null,
            ':s' => $status,
            ':id' => $id,
        ];
        if ($gambarBaru !== null) {
            $sets .= ', gambar = :g';
            $params[':g'] = $gambarBaru;
        }
        $pdo->prepare("UPDATE produk SET $sets WHERE id_produk = :id")->execute($params);

        $keepIds = [];
        $oldVariantImages = [];
        foreach ($d['variants'] as $idx => $variant) {
            $vid = (int) $variant['id'];
            $gambarVarBaru = $varianGambarBaru[$idx] ?? null;

            if ($vid > 0 && isset($byId[$vid])) {
                self::updateVariant($pdo, $userId, $byId[$vid], $variant, $gambarVarBaru);
                if ($gambarVarBaru !== null && !empty($byId[$vid]['gambar'])) {
                    $oldVariantImages[] = $byId[$vid]['gambar'];
                }
                $keepIds[$vid] = true;
            } else {
                $newId = self::insertVariant($pdo, $id, $userId, $variant, false, $gambarVarBaru);
                $keepIds[$newId] = true;
            }
        }

        foreach ($byId as $vid => $row) {
            if (isset($keepIds[$vid])) {
                continue;
            }
            if (!(bool) $row['status_aktif']) {
                continue;
            }
            // Soft-delete: jangan hard delete karena bisa sudah dipakai transaksi
            $pdo->prepare(
                'UPDATE varian_produk SET status_aktif = FALSE WHERE id_varian_produk = :v'
            )->execute([':v' => $vid]);
        }

        $activeLeft = $pdo->prepare(
            'SELECT COUNT(*) FROM varian_produk WHERE id_produk = :id AND status_aktif = TRUE'
        );
        $activeLeft->execute([':id' => $id]);
        if ((int) $activeLeft->fetchColumn() < 1) {
            throw new HttpException(400, 'Validasi gagal', ['varian' => 'Minimal satu varian aktif.']);
        }

        return [
            'id' => $id,
            'pesan' => 'Menu diperbarui.',
            'gambar_lama' => $gambarBaru !== null ? $produk['gambar'] : null,
            'gambar_varian_lama' => $oldVariantImages,
        ];
    }

    /** @param array{id?:int,nama:string,harga:int,stok:int} $variant */
    private static function insertVariant(\PDO $pdo, int $idProduk, int $userId, array $variant, bool $isNewProduct, ?string $gambarBaru = null): int {
        $stmt = $pdo->prepare(
            'SELECT id_varian_produk, stok FROM varian_produk
             WHERE id_produk = :p AND lower(nama_varian) = lower(:n)
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':p' => $idProduk, ':n' => $variant['nama']]);
        $existing = $stmt->fetch();
        if ($existing) {
            $vid = (int) $existing['id_varian_produk'];
            $lama = (int) $existing['stok'];
            $sets = 'nama_varian = :n, harga_satuan = :h, stok = :s, status_aktif = TRUE';
            $params = [
                ':n' => $variant['nama'],
                ':h' => $variant['harga'],
                ':s' => $variant['stok'],
                ':v' => $vid,
            ];
            if ($gambarBaru !== null) {
                $sets .= ', gambar = :g';
                $params[':g'] = $gambarBaru;
            }
            $pdo->prepare("UPDATE varian_produk SET $sets WHERE id_varian_produk = :v")->execute($params);
            if ($variant['stok'] !== $lama) {
                self::catatStok(
                    $pdo,
                    $vid,
                    $userId,
                    'penyesuaian',
                    $variant['stok'] - $lama,
                    $lama,
                    $variant['stok'],
                    $isNewProduct ? 'Stok awal' : 'Diubah dari form menu'
                );
            }
            return $vid;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO varian_produk (id_produk, nama_varian, harga_satuan, stok, gambar, batas_stok_minimum)
             VALUES (:p, :n, :h, :s, :g, 5)
             RETURNING id_varian_produk'
        );
        $stmt->execute([
            ':p' => $idProduk,
            ':n' => $variant['nama'],
            ':h' => $variant['harga'],
            ':s' => $variant['stok'],
            ':g' => $gambarBaru,
        ]);
        $vid = (int) $stmt->fetchColumn();

        if ($variant['stok'] > 0) {
            self::catatStok(
                $pdo,
                $vid,
                $userId,
                'masuk',
                $variant['stok'],
                0,
                $variant['stok'],
                $isNewProduct ? 'Stok awal' : 'Varian baru'
            );
        }

        return $vid;
    }

    /**
     * @param array $current row dari DB
     * @param array{nama:string,harga:int,stok:int} $variant
     */
    private static function updateVariant(\PDO $pdo, int $userId, array $current, array $variant, ?string $gambarBaru = null): void {
        $vid = (int) $current['id_varian_produk'];
        $lama = (int) $current['stok'];

        $sets = 'nama_varian = :n, harga_satuan = :h, stok = :s, status_aktif = TRUE';
        $params = [
            ':n' => $variant['nama'],
            ':h' => $variant['harga'],
            ':s' => $variant['stok'],
            ':v' => $vid,
        ];
        if ($gambarBaru !== null) {
            $sets .= ', gambar = :g';
            $params[':g'] = $gambarBaru;
        }

        $pdo->prepare("UPDATE varian_produk 
        SET $sets 
        WHERE id_varian_produk = :v"
        )->execute($params);

        if ($variant['stok'] !== $lama) {
            self::catatStok(
                $pdo,
                $vid,
                $userId,
                'penyesuaian',
                $variant['stok'] - $lama,
                $lama,
                $variant['stok'],
                'Diubah dari form menu'
            );
        }
    }

    private static function catatStok(\PDO $pdo, int $idVarian, int $userId, string $jenis, int $perubahan, int $sebelum, int $sesudah, string $keterangan): void {
        $pdo->prepare(
            'INSERT INTO stok_log
                (id_varian_produk, id_user, jenis_perubahan, jumlah_perubahan, stok_sebelum, stok_sesudah, keterangan)
             VALUES (:v, :u, :j, :p, :sb, :sa, :k)'
        )->execute([
            ':v' => $idVarian, ':u' => $userId, ':j' => $jenis, ':p' => $perubahan,
            ':sb' => $sebelum, ':sa' => $sesudah, ':k' => mb_substr($keterangan, 0, 255),
        ]);
    }

    private static function cekPeringatanStok(\PDO $pdo, int $idVarian, int $stokBaru): void {
        $stmt = $pdo->prepare(
            'SELECT v.nama_varian, COALESCE(v.batas_stok_minimum, 3) AS batas_min,
                    p.nama_produk,
                    u.id_user, u.username, u.email
             FROM varian_produk v
             JOIN produk p ON p.id_produk = v.id_produk
             JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
             JOIN users u ON u.id_user = pp.id_user
             WHERE v.id_varian_produk = :v
             LIMIT 1'
        );
        $stmt->execute([':v' => $idVarian]);
        $info = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$info || $stokBaru > (int) $info['batas_min']) {
            return;
        }

        $namaLabel = $info['nama_produk'] . ' (' . $info['nama_varian'] . ')';
        NotificationService::notifyStockAlert($info, $namaLabel, $stokBaru);
    }
}