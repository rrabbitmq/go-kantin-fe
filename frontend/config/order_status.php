<?php

declare(strict_types=1);

if (!function_exists('gk_resolve_order_status')) {
    /**
     * Memetakan status_transaksi (dan status_pembayaran) ke label UI yang seragam.
     *
     * @param array<string, mixed> $order
     * @return array{
     *   code: string,
     *   label: string,
     *   badge_bg: string,
     *   badge_color: string,
     *   estimasi_text: string,
     *   step: int,
     *   can_pay: bool,
     *   filter_key: string
     * }
     */
    function gk_resolve_order_status(array $order): array
    {
        $rawStatus = strtolower(trim((string) ($order['status_transaksi'] ?? '')));
        $payStatus = strtolower(trim((string) ($order['status_pembayaran'] ?? '')));
        $slotAmbil = trim((string) ($order['slot_waktu_ambil'] ?? $order['jam_ambil'] ?? ''));

        // Jika status transaksi masih kosong atau pembayaran belum lunas dan belum diproses dapur
        if (
            $rawStatus === '' ||
            $rawStatus === 'menunggu_pembayaran' ||
            (
                in_array($payStatus, ['belum_bayar', 'menunggu_pembayaran', 'pending'], true) &&
                !in_array($rawStatus, ['dibayar', 'diproses', 'siap_diambil', 'selesai', 'dibatalkan'], true)
            )
        ) {
            return [
                'code'          => 'menunggu_pembayaran',
                'label'         => 'Belum Dibayar',
                'badge_bg'      => '#fee2e2',
                'badge_color'   => '#b91c1c',
                'estimasi_text' => 'Menunggu Pembayaran',
                'step'          => 0,
                'can_pay'       => true,
                'filter_key'    => 'belum_dibayar',
            ];
        }

        return match ($rawStatus) {
            'dibayar' => [
                'code'          => 'dibayar',
                'label'         => 'Menunggu Konfirmasi',
                'badge_bg'      => '#fef3c7',
                'badge_color'   => '#92400e',
                'estimasi_text' => $slotAmbil !== '' ? $slotAmbil : 'Menunggu Diproses Kantin',
                'step'          => 1,
                'can_pay'       => false,
                'filter_key'    => 'diproses',
            ],
            'diproses' => [
                'code'          => 'diproses',
                'label'         => 'Sedang Diproses',
                'badge_bg'      => '#fef3c7',
                'badge_color'   => '#92400e',
                'estimasi_text' => $slotAmbil !== '' ? $slotAmbil : 'Sedang Disiapkan',
                'step'          => 2,
                'can_pay'       => false,
                'filter_key'    => 'diproses',
            ],
            'siap_diambil' => [
                'code'          => 'siap_diambil',
                'label'         => 'Siap Diambil',
                'badge_bg'      => '#dbeafe',
                'badge_color'   => '#1d4ed8',
                'estimasi_text' => 'Siap Diambil di Kantin',
                'step'          => 3,
                'can_pay'       => false,
                'filter_key'    => 'siap_ambil',
            ],
            'selesai' => [
                'code'          => 'selesai',
                'label'         => 'Selesai',
                'badge_bg'      => '#dcfce7',
                'badge_color'   => '#15803d',
                'estimasi_text' => 'Selesai',
                'step'          => 4,
                'can_pay'       => false,
                'filter_key'    => 'selesai',
            ],
            'dibatalkan' => [
                'code'          => 'dibatalkan',
                'label'         => 'Dibatalkan',
                'badge_bg'      => '#f3f4f6',
                'badge_color'   => '#4b5563',
                'estimasi_text' => 'Dibatalkan',
                'step'          => -1,
                'can_pay'       => false,
                'filter_key'    => 'dibatalkan',
            ],
            default => [
                'code'          => $rawStatus,
                'label'         => 'Belum Dibayar',
                'badge_bg'      => '#fee2e2',
                'badge_color'   => '#b91c1c',
                'estimasi_text' => 'Menunggu Pembayaran',
                'step'          => 0,
                'can_pay'       => true,
                'filter_key'    => 'belum_dibayar',
            ],
        };
    }
}