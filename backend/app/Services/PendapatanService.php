<?php

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use PDO;

final class PendapatanService
{
    /**
     * Rasio aktif. UI memakai pemasok + kantin (platform); persen_stand disimpan 0
     * agar nanti bisa dipisah lagi tanpa ubah skema.
     *
     * @return array{persen_pemasok:float,persen_stand:float,persen_platform:float,persen_kantin:float,berlaku_dari:?string}
     */
    public static function rasioAktif(): array
    {
        $pdo = Database::connection();
        $row = $pdo->query(
            'SELECT persen_pemasok, persen_stand, persen_platform, berlaku_dari
             FROM pendapatan_rasio
             ORDER BY berlaku_dari DESC, id_rasio DESC
             LIMIT 1'
        )->fetch();

        if (!$row) {
            return [
                'persen_pemasok' => 70.0,
                'persen_stand' => 0.0,
                'persen_platform' => 30.0,
                'persen_kantin' => 30.0,
                'berlaku_dari' => null,
            ];
        }

        $persenPlatform = (float) $row['persen_platform'];
        $persenStand = (float) $row['persen_stand'];

        return [
            'persen_pemasok' => (float) $row['persen_pemasok'],
            'persen_stand' => $persenStand,
            'persen_platform' => $persenPlatform,
            // Kantin = stand + platform (mode gabungan; stand biasanya 0)
            'persen_kantin' => round($persenStand + $persenPlatform, 2),
            'berlaku_dari' => $row['berlaku_dari'] ?? null,
        ];
    }

    /**
     * @return array{mulai:string,selesai:string}
     */
    public static function rentangDariInput(string $jenis, ?string $tanggal, ?string $bulan): array
    {
        $tz = new \DateTimeZone('Asia/Jakarta');

        if ($jenis === 'bulanan') {
            $bulan = $bulan ?: date('Y-m');
            if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
                throw new HttpException(422, 'Format bulan tidak valid (YYYY-MM).');
            }
            $mulai = $bulan . '-01';
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $mulai, $tz);
            if ($dt === false) {
                throw new HttpException(422, 'Bulan tidak valid.');
            }
            return [
                'mulai' => $mulai,
                'selesai' => $dt->modify('last day of this month')->format('Y-m-d'),
            ];
        }

        $tanggal = $tanggal ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new HttpException(422, 'Format tanggal tidak valid (YYYY-MM-DD).');
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $tanggal, $tz);
        if ($dt === false) {
            throw new HttpException(422, 'Tanggal tidak valid.');
        }

        if ($jenis === 'mingguan') {
            // Senin–Minggu (1=Mon .. 7=Sun)
            $n = (int) $dt->format('N');
            $senin = $dt->modify('-' . ($n - 1) . ' days');
            return [
                'mulai' => $senin->format('Y-m-d'),
                'selesai' => $senin->modify('+6 days')->format('Y-m-d'),
            ];
        }

        return ['mulai' => $tanggal, 'selesai' => $tanggal];
    }

    /**
     * Preview ringkasan tanpa menulis DB.
     *
     * @return array<string, mixed>
     */
    public static function ringkasan(string $mulai, string $selesai, ?array $rasio = null): array
    {
        $rasio = $rasio ?? self::rasioAktif();
        $rows = self::omzetPerPemasok($mulai, $selesai);

        $omzetTotal = 0.0;
        foreach ($rows as $r) {
            $omzetTotal += (float) $r['omzet'];
        }
        $omzetTotal = round($omzetTotal, 2);

        $pctPemasok = (float) ($rasio['persen_pemasok'] ?? 70);
        $pctKantin = (float) ($rasio['persen_kantin'] ?? ((float) ($rasio['persen_stand'] ?? 0) + (float) ($rasio['persen_platform'] ?? 30)));

        $pemasokList = [];
        $bagianPemasok = 0.0;
        foreach ($rows as $r) {
            $omzet = round((float) $r['omzet'], 2);
            $nominal = round($omzet * $pctPemasok / 100, 2);
            $bagianPemasok += $nominal;
            $pemasokList[] = [
                'id_user' => (int) $r['id_penjual'],
                'username' => (string) $r['username'],
                'omzet_dasar' => $omzet,
                'nominal' => $nominal,
            ];
        }
        $bagianPemasok = round($bagianPemasok, 2);
        // Kantin = sisa omzet (pembulatan); stand terpisah = 0 di mode gabungan
        $bagianKantin = round($omzetTotal - $bagianPemasok, 2);
        if ($bagianKantin < 0) {
            $bagianKantin = 0.0;
        }

        return [
            'mulai' => $mulai,
            'selesai' => $selesai,
            'rasio' => [
                'persen_pemasok' => $pctPemasok,
                'persen_stand' => 0.0,
                'persen_platform' => $pctKantin,
                'persen_kantin' => $pctKantin,
            ],
            'omzet' => $omzetTotal,
            'bagian_pemasok' => $bagianPemasok,
            'bagian_stand' => 0.0,
            'bagian_platform' => $bagianKantin,
            'bagian_kantin' => $bagianKantin,
            'pemasok' => $pemasokList,
        ];
    }

    /** Simpan rasio 2 pihak: pemasok + kantin (disimpan sebagai platform, stand = 0). */
    public static function simpanRasio(float $pemasok, float $kantin, int $userId): array
    {
        $pemasok = round($pemasok, 2);
        $kantin = round($kantin, 2);
        $sum = round($pemasok + $kantin, 2);
        if (abs($sum - 100.0) > 0.001) {
            throw new HttpException(422, 'Total rasio harus 100%.', [
                'rasio' => 'Jumlah persen pemasok + kantin harus 100.',
            ]);
        }
        if ($pemasok < 0 || $kantin < 0) {
            throw new HttpException(422, 'Persentase tidak boleh negatif.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO pendapatan_rasio (persen_pemasok, persen_stand, persen_platform, updated_by)
             VALUES (:p, 0, :k, :u)
             RETURNING id_rasio, persen_pemasok, persen_stand, persen_platform, berlaku_dari'
        );
        $stmt->execute([
            ':p' => $pemasok,
            ':k' => $kantin,
            ':u' => $userId,
        ]);
        $row = $stmt->fetch();

        return [
            'persen_pemasok' => (float) $row['persen_pemasok'],
            'persen_stand' => (float) $row['persen_stand'],
            'persen_platform' => (float) $row['persen_platform'],
            'persen_kantin' => (float) $row['persen_platform'],
            'berlaku_dari' => $row['berlaku_dari'],
        ];
    }

    public static function kunciPeriode(string $jenis, string $mulai, string $selesai, int $userId): array
    {
        if (!in_array($jenis, ['harian', 'mingguan', 'bulanan'], true)) {
            throw new HttpException(422, 'Jenis periode harus harian, mingguan, atau bulanan.');
        }

        $ringkas = self::ringkasan($mulai, $selesai);
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $cek = $pdo->prepare(
                'SELECT id_periode FROM pendapatan_periode
                 WHERE jenis_periode = :j AND mulai = :m AND selesai = :s
                 LIMIT 1'
            );
            $cek->execute([':j' => $jenis, ':m' => $mulai, ':s' => $selesai]);
            if ($cek->fetch()) {
                throw new HttpException(409, 'Periode ini sudah dikunci sebelumnya.');
            }

            $ins = $pdo->prepare(
                'INSERT INTO pendapatan_periode
                    (jenis_periode, mulai, selesai, omzet, bagian_pemasok, bagian_stand, bagian_platform,
                     persen_pemasok, persen_stand, persen_platform, status, created_by)
                 VALUES
                    (:j, :m, :s, :omzet, :bp, :bs, :bpl, :pp, :ps, :ppl, \'dikunci\', :u)
                 RETURNING id_periode'
            );
            $ins->execute([
                ':j' => $jenis,
                ':m' => $mulai,
                ':s' => $selesai,
                ':omzet' => $ringkas['omzet'],
                ':bp' => $ringkas['bagian_pemasok'],
                ':bs' => 0,
                ':bpl' => $ringkas['bagian_kantin'],
                ':pp' => $ringkas['rasio']['persen_pemasok'],
                ':ps' => 0,
                ':ppl' => $ringkas['rasio']['persen_kantin'],
                ':u' => $userId,
            ]);
            $idPeriode = (int) $ins->fetchColumn();

            $insRinci = $pdo->prepare(
                'INSERT INTO pendapatan_rincian (id_periode, jenis, id_user, omzet_dasar, nominal)
                 VALUES (:p, :jenis, :u, :omzet, :nominal)'
            );

            foreach ($ringkas['pemasok'] as $row) {
                $insRinci->execute([
                    ':p' => $idPeriode,
                    ':jenis' => 'pemasok',
                    ':u' => $row['id_user'],
                    ':omzet' => $row['omzet_dasar'],
                    ':nominal' => $row['nominal'],
                ]);
            }

            // Kantin disimpan sebagai jenis platform (stand digabung)
            $insRinci->execute([
                ':p' => $idPeriode,
                ':jenis' => 'platform',
                ':u' => null,
                ':omzet' => $ringkas['omzet'],
                ':nominal' => $ringkas['bagian_kantin'],
            ]);

            $pdo->commit();
            return self::detailPeriode($idPeriode);
        } catch (HttpException $e) {
            $pdo->rollBack();
            throw $e;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function tandaiDibayar(int $idPeriode): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id_periode, status FROM pendapatan_periode WHERE id_periode = :id LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([':id' => $idPeriode]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new HttpException(404, 'Periode tidak ditemukan.');
            }
            if (($row['status'] ?? '') === 'dibayar') {
                throw new HttpException(409, 'Periode sudah ditandai dibayar.');
            }
            if (($row['status'] ?? '') !== 'dikunci') {
                throw new HttpException(409, 'Hanya periode terkunci yang bisa ditandai dibayar.');
            }
            $pdo->prepare(
                "UPDATE pendapatan_periode SET status = 'dibayar' WHERE id_periode = :id"
            )->execute([':id' => $idPeriode]);
            $pdo->commit();
            return self::detailPeriode($idPeriode);
        } catch (HttpException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> */
    public static function daftarPeriode(int $limit = 30): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id_periode, jenis_periode, mulai, selesai, omzet,
                    bagian_pemasok, bagian_stand, bagian_platform,
                    persen_pemasok, persen_stand, persen_platform,
                    status, created_at
             FROM pendapatan_periode
             ORDER BY mulai DESC, id_periode DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        return array_map(static function (array $r): array {
            $bagianStand = (float) $r['bagian_stand'];
            $bagianPlatform = (float) $r['bagian_platform'];
            return [
                'id_periode' => (int) $r['id_periode'],
                'jenis_periode' => (string) $r['jenis_periode'],
                'mulai' => (string) $r['mulai'],
                'selesai' => (string) $r['selesai'],
                'omzet' => (float) $r['omzet'],
                'bagian_pemasok' => (float) $r['bagian_pemasok'],
                'bagian_stand' => $bagianStand,
                'bagian_platform' => $bagianPlatform,
                'bagian_kantin' => round($bagianStand + $bagianPlatform, 2),
                'persen_pemasok' => (float) $r['persen_pemasok'],
                'persen_stand' => (float) $r['persen_stand'],
                'persen_platform' => (float) $r['persen_platform'],
                'persen_kantin' => round((float) $r['persen_stand'] + (float) $r['persen_platform'], 2),
                'status' => (string) $r['status'],
                'created_at' => $r['created_at'] ?? null,
            ];
        }, $rows);
    }

    /** @return array<string, mixed> */
    public static function detailPeriode(int $idPeriode): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT * FROM pendapatan_periode WHERE id_periode = :id LIMIT 1'
        );
        $stmt->execute([':id' => $idPeriode]);
        $p = $stmt->fetch();
        if (!$p) {
            throw new HttpException(404, 'Periode tidak ditemukan.');
        }

        $rinci = $pdo->prepare(
            'SELECT r.jenis, r.id_user, r.omzet_dasar, r.nominal, u.username
             FROM pendapatan_rincian r
             LEFT JOIN users u ON u.id_user = r.id_user
             WHERE r.id_periode = :id
             ORDER BY r.jenis, r.id_rincian'
        );
        $rinci->execute([':id' => $idPeriode]);

        $bagianStand = (float) $p['bagian_stand'];
        $bagianPlatform = (float) $p['bagian_platform'];

        return [
            'id_periode' => (int) $p['id_periode'],
            'jenis_periode' => (string) $p['jenis_periode'],
            'mulai' => (string) $p['mulai'],
            'selesai' => (string) $p['selesai'],
            'omzet' => (float) $p['omzet'],
            'bagian_pemasok' => (float) $p['bagian_pemasok'],
            'bagian_stand' => $bagianStand,
            'bagian_platform' => $bagianPlatform,
            'bagian_kantin' => round($bagianStand + $bagianPlatform, 2),
            'persen_pemasok' => (float) $p['persen_pemasok'],
            'persen_stand' => (float) $p['persen_stand'],
            'persen_platform' => (float) $p['persen_platform'],
            'persen_kantin' => round((float) $p['persen_stand'] + (float) $p['persen_platform'], 2),
            'status' => (string) $p['status'],
            'created_at' => $p['created_at'] ?? null,
            'rincian' => array_map(static function (array $r): array {
                $jenis = (string) $r['jenis'];
                return [
                    'jenis' => $jenis,
                    'label' => $jenis === 'platform' ? 'kantin' : $jenis,
                    'id_user' => $r['id_user'] !== null ? (int) $r['id_user'] : null,
                    'username' => $r['username'] ?? null,
                    'omzet_dasar' => (float) $r['omzet_dasar'],
                    'nominal' => (float) $r['nominal'],
                ];
            }, $rinci->fetchAll()),
        ];
    }

    /** @return list<array{id_penjual:int,username:string,omzet:float}> */
    private static function omzetPerPemasok(string $mulai, string $selesai): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT p.id_penjual, u.username,
                    COALESCE(SUM(dt.sub_total), 0) AS omzet
             FROM detail_transaksi dt
             JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
             JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
             JOIN produk p ON p.id_produk = v.id_produk
             JOIN users u ON u.id_user = p.id_penjual
             WHERE t.status_transaksi = 'selesai'
               AND COALESCE(
                     (t.waktu_selesai AT TIME ZONE 'Asia/Jakarta')::date,
                     (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::date
                   ) BETWEEN :mulai AND :selesai
             GROUP BY p.id_penjual, u.username
             ORDER BY omzet DESC, u.username ASC"
        );
        $stmt->execute([':mulai' => $mulai, ':selesai' => $selesai]);
        return array_map(static function (array $r): array {
            return [
                'id_penjual' => (int) $r['id_penjual'],
                'username' => (string) $r['username'],
                'omzet' => (float) $r['omzet'],
            ];
        }, $stmt->fetchAll());
    }

}
