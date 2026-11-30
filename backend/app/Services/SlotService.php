<?php

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Validasi dan penentuan slot pengambilan pesanan per 1 jam (Asia/Jakarta).
 */
final class SlotService
{
    private const AKTIF = [
        'menunggu_pembayaran',
        'dibayar',
        'diproses',
        'siap_diambil',
    ];

    /**
     * Mengembalikan pasangan [\DateTimeImmutable $slotMulai, \DateTimeImmutable $slotSelesai].
     * Format $slot yang didukung:
     * - 'now' / 'segera' / '' -> slot 1 jam yang sedang berjalan saat ini
     * - 'HH:00' atau 'HH:00 - HH:00' -> slot pada hari ini di jam tersebut
     * - ISO-8601 datetime (mis. '2026-11-29T10:00:00+07:00') -> dari daftarSlot()
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function pilih(string $slot = 'now', ?int $userId = null): array
    {
        $tz  = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $pdo = Database::connection();

        // Ambil konfigurasi operasional Stand Utama (admin_penjual)
        $standStmt = $pdo->query(
            "SELECT TO_CHAR(pp.jam_buka, 'HH24:MI') AS jam_buka,
                    TO_CHAR(pp.jam_tutup, 'HH24:MI') AS jam_tutup,
                    COALESCE(pp.status_buka, TRUE) AS status_buka
             FROM profil_penjual pp
             JOIN user_roles ur ON ur.id_user = pp.id_user
             JOIN roles r ON r.id_role = ur.id_role
             WHERE r.nama_role = 'admin_penjual'
             LIMIT 1"
        );
        $stand = $standStmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        if (isset($stand['status_buka']) && !$stand['status_buka']) {
            throw new HttpException(409, 'Stand kantin sedang tutup sementara.');
        }

        $sysCfg = $pdo->query(
            "SELECT kunci, nilai FROM pengaturan_sistem WHERE kunci IN ('jam_buka', 'jam_tutup')"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);

        $jamBukaStr  = $stand['jam_buka'] ?? $sysCfg['jam_buka'] ?? '08:00';
        $jamTutupStr = $stand['jam_tutup'] ?? $sysCfg['jam_tutup'] ?? '15:00';

        $slot = trim($slot);
        if ($slot === '' || in_array(strtolower($slot), ['now', 'segera'], true)) {
            $slotMulai = $now->setTime((int) $now->format('H'), 0, 0);
        } elseif (preg_match('/^(\d{2})[:.](\d{2})/', $slot, $m)) {
            // Format '09:00' atau '09:00 - 10:00'
            if ($m[2] !== '00') {
                throw new HttpException(400, 'Slot pengambilan harus per 1 jam bulat (contoh: 09:00).');
            }
            $slotMulai = $now->setTime((int) $m[1], 0, 0);
        } else {
            try {
                $parsed = (new \DateTimeImmutable($slot))->setTimezone($tz);
            } catch (\Throwable) {
                throw new HttpException(400, 'Format jadwal pengambilan tidak valid.');
            }
            if ((int) $parsed->format('i') !== 0) {
                throw new HttpException(400, 'Slot pengambilan harus per 1 jam bulat.');
            }
            $slotMulai = $parsed->setTime((int) $parsed->format('H'), 0, 0);
        }

        $slotSelesai = $slotMulai->modify('+1 hour');

        // Validasi slot belum berakhir
        if ($slotSelesai <= $now) {
            throw new HttpException(400, 'Jadwal pengambilan yang dipilih sudah lewat. Pilih jam berikutnya.');
        }

        // Validasi berada di dalam jam operasional stand pada tanggal slot tersebut
        $tglSlot  = $slotMulai->format('Y-m-d');
        $batasBuka  = new \DateTimeImmutable("$tglSlot $jamBukaStr:00", $tz);
        $batasTutup = new \DateTimeImmutable("$tglSlot $jamTutupStr:00", $tz);

        if ($slotMulai < $batasBuka || $slotSelesai > $batasTutup) {
            throw new HttpException(
                400,
                "Jadwal pengambilan di luar jam operasional kantin ({$jamBukaStr} - {$jamTutupStr} WIB)."
            );
        }

        // Validasi kapasitas pembeli unik pada slot 1 jam tersebut
        $aktifStatuses = "'" . implode("','", self::AKTIF) . "'";
        $capStmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT t.id_pembeli)
             FROM transaksi t
             WHERE t.status_transaksi IN ($aktifStatuses)
               AND t.slot_mulai >= :awal
               AND t.slot_mulai < :akhir"
               . ($userId !== null ? ' AND t.id_pembeli <> :uid' : '')
        );
        $params = [
            ':awal'  => $slotMulai->format('Y-m-d H:i:sP'),
            ':akhir' => $slotSelesai->format('Y-m-d H:i:sP'),
        ];
        if ($userId !== null) {
            $params[':uid'] = $userId;
        }
        $capStmt->execute($params);

        if ((int) $capStmt->fetchColumn() >= KepadatanService::KAPASITAS_SLOT) {
            throw new HttpException(409, 'Slot jam ' . $slotMulai->format('H:i') . ' sudah penuh. Silakan pilih jam lain.');
        }

        return [$slotMulai, $slotSelesai];
    }
}