<?php

namespace App\Models;

use App\Core\ApiClient;

final class Antrian {
    public const KAPASITAS_SLOT = 20;

    private static ?array $cachedApi = null;

    private static function fetchApi(): ?array {
        if (self::$cachedApi !== null) {
            return self::$cachedApi;
        }

        $res = ApiClient::get('/antrian/kepadatan');
        if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
            self::$cachedApi = $res['data'];
            return self::$cachedApi;
        }

        return null;
    }

    public static function slots(): array {
        $data = self::fetchApi();
        if ($data !== null && is_array($data['slots'] ?? null) && $data['slots'] !== []) {
            return $data['slots'];
        }

        // Fallback dinamis per 1 jam jika API sedang tidak dapat dijangkau
        $tz = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        $fallback = [];

        for ($jam = 8; $jam < 15; $jam++) {
            $awal = new \DateTimeImmutable(sprintf('%s %02d:00:00', $today, $jam), $tz);
            $akhir = $awal->modify('+1 hour');
            $isCurrent = ($now >= $awal && $now < $akhir);

            $fallback[] = [
                'id'             => $jam - 7,
                'slot_label'     => $awal->format('H.i') . '–' . $akhir->format('H.i'),
                'slot_value'     => $awal->format('Y-m-d\TH:i:sP'),
                'queue_count'    => 0,
                'jumlah_pembeli' => 0,
                'kapasitas'      => self::KAPASITAS_SLOT,
                'persen'         => 0,
                'label'          => 'Sepi',
                'sudah_lewat'    => $akhir <= $now,
                'is_current'     => $isCurrent,
                'sort_order'     => $jam - 7,
            ];
        }

        return $fallback;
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

    /** Kepadatan slot 1 jam saat ini dari API backend. */
    public static function kepadatan(): array {
        $fallback = self::fallbackKepadatan();
        $data = self::fetchApi();
        if ($data === null) {
            return $fallback;
        }

        $aktif = (int) ($data['aktif'] ?? 0);
        $kapasitas = (int) ($data['kapasitas'] ?? self::KAPASITAS_SLOT);
        $persen = (int) ($data['persen'] ?? 0);
        $label = (string) ($data['label'] ?? \gk_queue_density_label($persen));

        return [
            'aktif'      => $aktif,
            'kapasitas'  => $kapasitas > 0 ? $kapasitas : self::KAPASITAS_SLOT,
            'persen'     => max(0, min(100, $persen)),
            'label'      => $label,
            'slot_label' => (string) ($data['slot_label'] ?? $fallback['slot_label']),
            'pesan'      => (string) ($data['pesan'] ?? \gk_queue_density_message($label)),
        ];
    }

    private static function fallbackKepadatan(): array {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $now = new \DateTimeImmutable('now', $tz);
        $slotStart = $now->setTime((int) $now->format('H'), 0, 0);
        $slotEnd = $slotStart->modify('+1 hour');
        $label = 'Sepi';

        return [
            'aktif'      => 0,
            'kapasitas'  => self::KAPASITAS_SLOT,
            'persen'     => 0,
            'label'      => $label,
            'slot_label' => $slotStart->format('H.i') . '–' . $slotEnd->format('H.i'),
            'pesan'      => \gk_queue_density_message($label),
        ];
    }
}