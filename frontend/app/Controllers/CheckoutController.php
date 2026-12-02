<?php
 
namespace App\Controllers;
 
use App\Core\Controller;
use App\Models\Antrian;
use App\Models\Keranjang;
use App\Models\Transaksi;
 
final class CheckoutController extends Controller {
    public function index(): void {
        $this->requirePermission('pesanan.buat');

        $summary = Keranjang::summary();
        $cartItems = $summary['items'];
 
        if (!$cartItems) {
            $this->redirect('/user/cart.php');
            return;
        }
 
        $slots = Antrian::slots();
        $currentSlot = Antrian::current();
        $queueThreshold = 30;
        $currentQueue = $currentSlot ? (int) $currentSlot['queue_count'] : 0;
 
        $subtotal = $summary['subtotal'];
 
        $this->render('pembeli/checkout', [
            'pageTitle' => 'Checkout - Go Kantin',
            'activeNav' => 'cart',
            'currentUser' => $this->currentUserForLayout(),
            'cartCount' => $summary['jumlah'],
            'cartItems' => $cartItems,
            'slots' => $slots,
            'currentSlot' => $currentSlot,
            'queueThreshold' => $queueThreshold,
            'currentQueue' => $currentQueue,
            'subtotal' => $subtotal,
            'total' => $subtotal,
        ]);
    }
 
    /** Membuat pesanan dari keranjang (POST /user/checkout.php, field opsional: catatan). */
    public function store(): void {
        $this->requirePermission('pesanan.buat');
 
        // Textarea di form bernama "note"
        $note = trim((string) ($_POST['note'] ?? ($_POST['catatan'] ?? '')));
 
        //jadwal pengambilan dicatat di awal catatan(belum ada dalam database)
        if (($_POST['order_timing'] ?? 'now') === 'schedule') {
            $slotValue = (string) ($_POST['pickup_slot'] ?? '');
            foreach (Antrian::slots() as $slot) { 
                if ($slot['slot_value'] === $slotValue) {
                    $note = trim('[Ambil ' . $slot['slot_label'] . '] ' . $note);
                    break;
                }
            }
        }
        $note = mb_substr($note, 0, 500);

        $metode = (string) ($_POST['metode_bayar'] ?? 'tunai');
        if(!in_array($metode, ['qris', 'tunai'], true)) {
            $metode = 'tunai'; 
        }

        $res = Transaksi::checkout($note, $metode);

        if (!$res['ok']) {
            $errors = array_map('strval', array_values($res['errors']));
            $this->flash('error', $errors ? implode(' ', $errors) : ($res['message'] ?? 'Checkout gagal.'));
            $this->redirect('/user/checkout.php');
            return;
        }
 
        $orders = $res['data']['orders'] ?? [];
        if (!empty($orders[0]['snap_token'])) {
            $_SESSION['auto_snap_token'] = (string) $orders[0]['snap_token'];
        }

        $this->flash('success', 'Pesanan berhasil dibuat.');

        // Satu penjual = satu pesanan -> langsung ke status. Beberapa penjual -> ke riwayat.
        $this->redirect(count($orders) === 1
            ? '/user/status-pesanan.php?id=' . (int) $orders[0]['id']
            : '/user/riwayat-pesanan.php');
    }
}