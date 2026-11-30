<?php

namespace App\Models;

use App\Services\KepadatanService;

final class Antrian {
    public static function slots(?string $tanggal = null): array {
        $tz  = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $raw = KepadatanService::daftarSlot($tanggal);

        $hasil = [];
        foreach ($raw as $idx => $s) {
            $awal  = new \DateTimeImmutable($s['slot_value']);
            $akhir = $awal->modify('+1 hour');
            $isCurrent = ($now >= $awal && $now < $akhir);

            $hasil[] = [
                'id'             => $idx + 1,
                'slot_label'     => $awal->format('H.i') . '–' . $akhir->format('H.i'),
                'slot_value'     => $s['slot_value'],
                'queue_count'    => (int) $s['jumlah_pembeli'],
                'jumlah_pembeli' => (int) $s['jumlah_pembeli'],
                'total_pesanan'  => (int) $s['total_pesanan'],
                'kapasitas'      => (int) $s['kapasitas'],
                'persen'         => (int) $s['persen'],
                'label'          => $s['label'],
                'sudah_lewat'    => (bool) $s['sudah_lewat'],
                'is_current'     => $isCurrent,
                'sort_order'     => $idx + 1,
            ];
        }

        return $hasil;
    }

    public static function current(): ?array {
        $slots = self::slots();
        foreach ($slots as $slot) {
            if (!empty($slot['is_current'])) {
                return $slot;
            }
        }

        return $slots[0] ?? null;
    }
}