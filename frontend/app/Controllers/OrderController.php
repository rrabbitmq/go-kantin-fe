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
 
        $userId = (int) Auth::id();
        $orderId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
 
        // Tanpa ?id= tampilkan pesanan terbaru milik pembeli
        $order = $orderId > 0 ? Transaksi::find($orderId) : (Transaksi::forUser($userId)[0] ?? null);
        if (!$order) {
            $this->flash('error', 'Pesanan tidak ditemukan.');
            $this->redirect('/user/riwayat-pesanan.php');
            return;
        }
 
        $items = Transaksi::items((int) $order['id']);
 
        $statusSteps = [
            'received' => ['title' => 'Diterima', 'desc' => 'Pesanan diterima', 'icon' => 'fas fa-check'],
            'processing' => ['title' => 'Dibuat', 'desc' => 'Sedang diproses', 'icon' => 'fas fa-utensils'],
            'ready' => ['title' => 'Siap Ambil', 'desc' => 'Menunggu', 'icon' => 'fas fa-shopping-bag'],
            'done' => ['title' => 'Selesai', 'desc' => 'Menunggu', 'icon' => 'fas fa-check'],
        ];
        $statusOrder = ['received', 'processing', 'ready', 'done'];
        $currentStatus = gk_normalize_order_status((string) ($order['status'] ?? 'processing'));
        $currentIndex = gk_order_step_index($currentStatus);
 
        $this->render('pembeli/status-pesanan', [
            'pageTitle' => 'Status Pesanan — Go Kantin',
            'activeNav' => 'status',
            'currentUser' => $this->currentUserForLayout(),
            'cartCount' => Keranjang::countForUser($userId),
            'order' => $order,
            'items' => $items,
            'statusSteps' => $statusSteps,
            'statusOrder' => $statusOrder,
            'currentIndex' => $currentIndex,
        ]);
    }
 
    public function riwayat(): void
    {
        $this->requirePermission('pesanan.lihat_milik');
 
        $userId = (int) Auth::id();
 
        $this->render('pembeli/riwayat-pesanan', [
            'pageTitle' => 'Riwayat Pesanan — Go Kantin',
            'activeNav' => 'status',
            'currentUser' => $this->currentUserForLayout(),
            'cartCount' => Keranjang::countForUser($userId),
            'orders' => Transaksi::forUser($userId),
        ]);
    }
}