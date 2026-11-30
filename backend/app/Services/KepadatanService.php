<?php

namespace App\Services;

use App\Core\Database;

/** Kepadatan antrian per slot 30 menit (Asia/Jakarta). */
final class KepadatanService {
    public const KAPASITAS_SLOT = 20;

    private const AKTIF = [
        'menunggu_pembayaran',
        'dibayar',
        'diproses',
        'siap_diambil',
    ];

    /** Mengembalikan seluruh daftar slot per 1 jam pada tanggal tertentu beserta jumlah akun pembeli unik. */
    public static function daftarSlot(?string $tanggal = null): array {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $targetDate = $tanggal ?: $now->format('Y-m-d');

        $pdo = Database::connection();

        $standStmt = $pdo->query(
            "SELECT TO_CHAR(pp.jam_buka, 'HH24:MI') AS jam_buka,
                    TO_CHAR(pp.jam_tutup, 'HH24:MI') AS jam_tutup
             FROM profil_penjual pp
             JOIN user_roles ur ON ur.id_user = pp.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE r.nama_role = 'admin_penjual'
             LIMIT 1"
        );
        $standCfg = $standStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        
        $cfgStmt = $pdo->query("SELECT kunci, nilai FROM pengaturan_sistem WHERE kunci IN ('jam_buka', 'jam_tutup')");
        $cfg = $cfgStmt->fetchAll(\PDO::FETCH_KEY_PAIR);
        $jamBuka = $standCfg['jam_buka'] ?? $cfg['jam_buka'] ?? '08:00';
        $jamTutup = $standCfg['jam_tutup'] ?? $cfg['jam_tutup'] ?? '15:00';

        $aktifStatuses = "'" . implode("','", self::AKTIF) . "'";

        $sql = "
            WITH slots AS (
                SELECT generate_series(
                    (:tgl || ' ' || :buka)::timestamp AT TIME ZONE 'Asia/Jakarta',
                    (:tgl || ' ' || :tutup)::timestamp AT TIME ZONE 'Asia/Jakarta' - INTERVAL '1 hour',
                    INTERVAL '1 hour'
                ) AS slot_awal
            )
            SELECT
                s.slot_awal,
                s.slot_awal + INTERVAL '1 hour' AS slot_akhir,
                COUNT(DISTINCT t.id_pembeli) AS jumlah_pembeli,
                COUNT(t.id_transaksi) AS total_pesanan
            FROM slots s
            LEFT JOIN transaksi t
                ON t.slot_mulai >= s.slot_awal
               AND t.slot_mulai < (s.slot_awal + INTERVAL '1 hour')
               AND t.status_transaksi IN ($aktifStatuses)
            GROUP BY s.slot_awal
            ORDER BY s.slot_awal ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':tgl' => $targetDate,
            ':buka' => $jamBuka,
            ':tutup' => $jamTutup,
        ]);

        $hasil = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $awal = new \DateTimeImmutable($row['slot_awal'], $tz);
            $akhir = new \DateTimeImmutable($row['slot_akhir'], $tz);
            $pembeli = (int) $row['jumlah_pembeli'];
            $persen = min(100, (int) round(($pembeli / self::KAPASITAS_SLOT) * 100));
            $label = self::labelDariPersen($persen);

            $hasil[] = [
                'slot_value'     => $awal->format('Y-m-d\TH:i:sP'),
                'slot_label'     => $awal->format('H:i') . ' - ' . $akhir->format('H:i'),
                'jumlah_pembeli' => $pembeli,
                'total_pesanan'  => (int) $row['total_pesanan'],
                'kapasitas'      => self::KAPASITAS_SLOT,
                'persen'         => $persen,
                'label'          => $label,
                'sudah_lewat'    => $akhir <= $now,
                'pesan'          => $pembeli === 0
                    ? 'Belum ada pembeli di jam ini'
                    : "{$pembeli} pembeli terjadwal mengambil pesanan",
            ];
        }

        return $hasil;
    }

    public static function saatIni(): array {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $slotStart = $now->setTime((int) $now->format('H'), 0, 0);
        $slotEnd = $slotStart->modify('+1 hours');

        $aktifStatuses = "'" . implode("','", self::AKTIF) . "'";
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(DISTINCT t.id_pembeli) AS n
             FROM transaksi t
             WHERE t.status_transaksi IN ($aktifStatuses)
               AND t.slot_mulai >= :awal
               AND t.slot_mulai < :akhir"
        );
        $stmt->execute([
            ':awal' => $slotStart->format('Y-m-d H:i:sP'),
            ':akhir' => $slotEnd->format('Y-m-d H:i:sP'),
        ]);
        $pembeli = (int) $stmt->fetchColumn();
        $persen = min(100, (int) round(($pembeli / self::KAPASITAS_SLOT) * 100));
        $label = self::labelDariPersen($persen);

        return [
            'aktif' => $pembeli,
            'kapasitas' => self::KAPASITAS_SLOT,
            'persen' => $persen,
            'label' => $label,
            'slot_label' => $slotStart->format('H.i') . '–' . $slotEnd->format('H.i'),
            'pesan' => "{$pembeli} pembeli mengambil pesanan pada jam ini ({$label})",
        ];
    }

    public static function labelDariPersen(int $persen): string {
        if ($persen >= 100) {
            return 'Penuh';
        }
        if ($persen >= 81) {
            return 'Ramai';
        }
        if ($persen >= 41) {
            return 'Sedang';
        }
        return 'Sepi';
    }

    public static function pesanDariLabel(string $label): string {
        return match ($label) {
            'Penuh' => 'Kapasitas pesanan sudah penuh',
            'Ramai' => 'Kapasitas pesanan hampir penuh',
            default => 'Kapasitas pesanan masih tersedia',
        };
    }
}