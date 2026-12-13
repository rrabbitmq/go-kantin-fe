<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Keranjang;
use App\Models\Transaksi;

final class OrderController extends Controller
{
    public function status(): void
    {
        $this->requirePermission('pesanan.lihat_milik');

        $userId    = (int) Auth::id();
        $orderId   = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $orderCode = isset($_GET['kode']) ? trim((string) $_GET['kode']) : '';
        $isJson    = isset($_GET['format']) && $_GET['format'] === 'json';

        if ($orderId > 0) {
            $order = Transaksi::find($orderId);
        } elseif ($orderCode !== '') {
            $order = null;
            foreach (Transaksi::forUser($userId) as $candidate) {
                if (strcasecmp((string) ($candidate['order_code'] ?? ''), $orderCode) === 0) {
                    $order = $candidate;
                    break;
                }
            }
        } else {
            $order = Transaksi::forUser($userId)[0] ?? null;
        }

        if (!$order) {
            if ($isJson) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                http_response_code(404);
                echo json_encode(['ok' => false, 'message' => 'Pesanan tidak ditemukan.']);
                return;
            }
            $this->flash('error', 'Pesanan tidak ditemukan.');
            $this->redirect('/user/riwayat-pesanan.php');
            return;
        }

        $items = Transaksi::items((int) $order['id']);

        $statusSteps = [
            'received'   => ['title' => 'Diterima',   'desc' => 'Pesanan diterima', 'icon' => 'fas fa-check'],
            'processing' => ['title' => 'Dibuat',     'desc' => 'Sedang diproses',  'icon' => 'fas fa-utensils'],
            'ready'      => ['title' => 'Siap Ambil', 'desc' => 'Menunggu',         'icon' => 'fas fa-shopping-bag'],
            'done'       => ['title' => 'Selesai',    'desc' => 'Menunggu',         'icon' => 'fas fa-check'],
        ];
        $statusOrder = ['received', 'processing', 'ready', 'done'];

        $rawStatus = strtolower(trim((string) ($order['status'] ?? '')));
        $payStatus = strtolower(trim((string) ($order['payment_status'] ?? 'pending')));

        $isUnpaidQris = !empty($order['snap_token'])
            && (($order['payment_method'] ?? '') === 'qris')
            && in_array($payStatus, ['pending', 'belum_bayar', 'menunggu_pembayaran'], true)
            && !in_array($rawStatus, ['dibayar', 'diproses', 'processing', 'siap_diambil', 'ready', 'selesai', 'done', 'dibatalkan', 'cancelled'], true);

        if ($isUnpaidQris || $rawStatus === '' || $rawStatus === 'menunggu_pembayaran' || $rawStatus === 'pending') {
            $currentStatus = 'menunggu_pembayaran';
            $currentIndex  = 0;
            $statusSteps['received']['desc'] = 'Menunggu pembayaran';
        } else {
            $currentStatus = gk_normalize_order_status($rawStatus);
            $currentIndex  = gk_order_step_index($currentStatus);
        }

        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-LiteSpeed-Cache-Control: no-cache');

            if ($currentStatus === 'cancelled') {
                $badgeClass = 'gk-badge-danger';
                $badgeLabel = 'Dibatalkan';
                $badgeStyle = '';
                $etaText    = 'Dibatalkan';
            } elseif ($currentStatus === 'done') {
                $badgeClass = 'gk-badge-success';
                $badgeLabel = 'Selesai';
                $badgeStyle = '';
                $etaText    = 'Selesai';
            } elseif ($currentStatus === 'ready') {
                $badgeClass = 'gk-badge-info';
                $badgeLabel = 'Siap Ambil';
                $badgeStyle = '';
                $etaText    = 'Siap diambil';
            } elseif ($currentStatus === 'menunggu_pembayaran') {
                $badgeClass = 'gk-badge-danger';
                $badgeLabel = 'Belum Dibayar';
                $badgeStyle = 'background:#fee2e2;color:#b91c1c;';
                $etaText    = 'Menunggu pembayaran';
            } else {
                $badgeClass = gk_order_badge_class($currentStatus);
                $badgeLabel = gk_order_status_label($currentStatus);
                $badgeStyle = '';
                $etaText    = ((int) ($order['eta_minutes'] ?? 15)) . ' Menit lagi';
            }

            echo json_encode([
                'ok'             => true,
                'order_id'       => (int) $order['id'],
                'order_code'     => (string) ($order['order_code'] ?? ''),
                'status'         => $currentStatus,
                'step_index'     => $currentIndex,
                'badge_class'    => $badgeClass,
                'badge_label'    => $badgeLabel,
                'badge_style'    => $badgeStyle,
                'eta_text'       => $etaText,
                'is_unpaid_qris' => $isUnpaidQris,
            ]);
            return;
        }

        $this->render('pembeli/status-pesanan', [
            'pageTitle'    => 'Status Pesanan — Go Kantin',
            'activeNav'    => 'status',
            'currentUser'  => $this->currentUserForLayout(),
            'cartCount'    => Keranjang::countForUser($userId),
            'order'        => $order,
            'items'        => $items,
            'statusSteps'  => $statusSteps,
            'statusOrder'  => $statusOrder,
            'currentIndex' => $currentIndex,
        ]);
    }

    public function riwayat(): void
    {
        $this->requirePermission('pesanan.lihat_milik');

        $userId = (int) Auth::id();

        $this->render('pembeli/riwayat-pesanan', [
            'pageTitle'   => 'Riwayat Pesanan — Go Kantin',
            'activeNav'   => 'status',
            'currentUser' => $this->currentUserForLayout(),
            'cartCount'   => Keranjang::countForUser($userId),
            'orders'      => Transaksi::forUser($userId),
        ]);
    }
}