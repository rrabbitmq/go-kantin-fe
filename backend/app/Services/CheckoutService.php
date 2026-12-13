<?php
 
namespace App\Services;
 
use App\Core\Database;
use App\Core\HttpException;
use App\Models\Keranjang;
 
/**
 * Membuat pesanan dari isi keranjang.
 * - Satu transaksi hanya untuk satu penjual, jadi keranjang dipecah per penjual.
 * - Stok dikurangi saat checkout (dan dicatat di stok_log).
 * - Status awal: menunggu_pembayaran.
 * Semua langkah berjalan dalam satu transaksi database (gagal satu = batal semua).
 */
final class CheckoutService {
    public static function checkout(int $userId, string $catatan = '', string $metode = 'tunai', string $slot = 'now'): array {
        date_default_timezone_set('Asia/Jakarta');    

        $metode = strtolower(trim($metode));
        if (!in_array($metode, ['tunai', 'qris'], true)) {
            throw new HttpException(400, 'Metode pembayaran harus tunai atau qris.');
        }

        [$slotMulai, $slotSelesai] = SlotService::pilih($slot);
        
        $pdo = Database::connection();
        $pdo->beginTransaction();
 
        try {
            $stmt = $pdo->prepare(
                'SELECT id_metode_pembayaran FROM metode_pembayaran WHERE kode_metode = :k AND status_aktif = TRUE'
            );
            $stmt->execute([':k' => $metode]);
            $idMetode = $stmt->fetchColumn();
            if (!$idMetode) {
                throw new HttpException(400, 'Metode pembayaran tidak tersedia.');
            }

            $idKeranjang = Keranjang::idForUser($pdo, $userId);
 
            $stmt = $pdo->prepare(
                "SELECT dk.id_varian_produk, dk.jumlah,
                        v.nama_varian, v.harga_satuan,
                        p.nama_produk, p.id_profil_penjual,
                        CASE WHEN v.status_aktif AND p.status_produk = 'aktif' THEN 1 ELSE 0 END AS tersedia
                 FROM detail_keranjang dk
                 JOIN varian_produk v ON v.id_varian_produk = dk.id_varian_produk
                 JOIN produk p ON p.id_produk = v.id_produk
                 WHERE dk.id_keranjang = :k
                 ORDER BY p.id_profil_penjual, dk.id_detail_keranjang"
            );
            $stmt->execute([':k' => $idKeranjang]);
            $items = $stmt->fetchAll();
 
            if (!$items) {
                throw new HttpException(400, 'Keranjang masih kosong.');
            }
 
            $standStmt = $pdo->query(
                "SELECT pp.id_profil_penjual
                FROM profil_penjual pp
                JOIN user_roles ur ON ur.id_user = pp.id_user
                JOIN roles r ON r.id_role = ur.id_role
                WHERE r.nama_role = 'admin_penjual'
                ORDER BY pp.id_profil_penjual ASC
                LIMIT 1"
            );
            $idStandUtama = (int) $standStmt->fetchColumn();
            if ($idStandUtama < 1) {
                throw new HttpException(500, 'Profil Admin Penjual (Stand Utama) belum dikonfigurasi.');
            }
            foreach ($items as $item) {
                if ((int) $item['tersedia'] !== 1) {
                    throw new HttpException(409, $item['nama_produk'] . ' sedang tidak tersedia. Hapus dari keranjang lalu coba lagi.');
                }
            }
            $perPenjual = [$idStandUtama => $items];
 
            $hasil = [];
 
            foreach ($perPenjual as $idPenjual => $rows) {
                $totalProduk = 0;
                $subtotal = 0.0;
                foreach ($rows as $r) {
                    $totalProduk += (int) $r['jumlah'];
                    $subtotal += (float) $r['harga_satuan'] * (int) $r['jumlah'];
                }
                $biaya = 0.0;
                $total = $subtotal;
                $kode  = self::generateKodePesanan($pdo, 'GK');
 
                $stmt = $pdo->prepare(
                    'INSERT INTO transaksi
                        (kode_transaksi, id_pembeli, id_profil_penjual, total_produk,
                         subtotal, biaya_layanan, total_harga, catatan_pembeli, slot_mulai, slot_selesai)
                     VALUES (:kode, :pembeli, :penjual, :total_produk,
                             :subtotal, :biaya, :total, :catatan, :slot_mulai, :slot_selesai)
                     RETURNING id_transaksi'
                );
                $stmt->execute([
                    ':kode'         => $kode,
                    ':pembeli'      => $userId,
                    ':penjual'      => $idPenjual,
                    ':total_produk' => $totalProduk,
                    ':subtotal'     => $subtotal,
                    ':biaya'        => $biaya,
                    ':total'        => $total,
                    ':catatan'      => $catatan !== '' ? $catatan : null,
                    ':slot_mulai'   => $slotMulai->format('Y-m-d H:i:sP'),
                    ':slot_selesai' => $slotSelesai->format('Y-m-d H:i:sP')
                ]);
                $idTransaksi = (int) $stmt->fetchColumn();
 
                foreach ($rows as $r) {
                    $n = (int) $r['jumlah'];
                    $idVarian = (int) $r['id_varian_produk'];
 
                    // Kurangi stok secara atomik; gagal kalau stok tidak cukup
                    $upd = $pdo->prepare(
                        'UPDATE varian_produk SET stok = stok - :qty
                         WHERE id_varian_produk = :v AND stok >= :qty
                         RETURNING stok'
                    );
                    $upd->execute([':qty' => $n, ':v' => $idVarian]);
                    $sesudah = $upd->fetchColumn();
                    if ($sesudah === false) {
                        throw new HttpException(409, 'Stok ' . $r['nama_produk'] . ' tidak mencukupi.');
                    }
                    $sesudah = (int) $sesudah;
 
                    $pdo->prepare(
                        "INSERT INTO stok_log
                            (id_varian_produk, id_user, jenis_perubahan, jumlah_perubahan,
                             stok_sebelum, stok_sesudah, keterangan)
                         VALUES (:v, :u, 'keluar', :perubahan, :sebelum, :sesudah, :ket)"
                    )->execute([
                        ':v'         => $idVarian,
                        ':u'         => $userId,
                        ':perubahan' => -$n,
                        ':sebelum'   => $sesudah + $n,
                        ':sesudah'   => $sesudah,
                        ':ket'       => 'Pesanan ' . $kode,
                    ]);
 
                    $pdo->prepare(
                        'INSERT INTO detail_transaksi
                            (id_transaksi, id_varian_produk, nama_produk_snapshot,
                             nama_varian_snapshot, jumlah, harga_satuan, sub_total)
                         VALUES (:t, :v, :np, :nv, :j, :h, :s)'
                    )->execute([
                        ':t'  => $idTransaksi,
                        ':v'  => $idVarian,
                        ':np' => $r['nama_produk'],
                        ':nv' => $r['nama_varian'],
                        ':j'  => $n,
                        ':h'  => (float) $r['harga_satuan'],
                        ':s'  => (float) $r['harga_satuan'] * $n,
                    ]);
                }

                $provider    = 'manual';
$snapToken   = null;
$redirectUrl = null;

if ($metode === 'qris') {
    $userStmt = $pdo->prepare('SELECT username, email, no_hp FROM users WHERE id_user = :u');
    $userStmt->execute([':u' => $userId]);
    $pembeli = $userStmt->fetch(\PDO::FETCH_ASSOC) ?: [];

    $itemDetails = [];
    foreach ($rows as $r) {
        $itemDetails[] = [
            'id'       => 'VAR-' . $r['id_varian_produk'],
            'price'    => (int) round((float) $r['harga_satuan']),
            'quantity' => (int) $r['jumlah'],
            'name'     => mb_substr($r['nama_produk'] . ' (' . $r['nama_varian'] . ')', 0, 50),
        ];
    }

    $snap = MidtransService::createSnapToken([
        'transaction_details' => [
            'order_id'     => $kode,
            'gross_amount' => (int) round($total),
        ],
        'item_details'     => $itemDetails,
        'customer_details' => [
            'first_name' => $pembeli['username'] ?? ('User-' . $userId),
            'email'      => !empty($pembeli['email']) ? $pembeli['email'] : 'pembeli@gokantin.local',
            'phone'      => $pembeli['no_hp'] ?? '',
        ],
        'enabled_payments' => ['other_qris'],
    ]);

    $provider    = 'midtrans';
    $snapToken   = $snap['token'];
    $redirectUrl = $snap['redirect_url'];
}

        // Satu pesanan = satu catatan pembayaran (status awal: pending)
        $pdo->prepare(
            "INSERT INTO pembayaran
            (id_transaksi, id_metode_pembayaran, provider, referensi_provider, snap_token, jumlah_bayar, status_pembayaran)
            VALUES (:t, :m, :provider, :ref, :snap, :jumlah, 'pending')"
            )->execute([
            ':t'        => $idTransaksi,
            ':m'        => (int) $idMetode,
            ':provider' => $provider,
            ':ref'      => $kode,
            ':snap'     => $snapToken,
            ':jumlah'   => $total,
        ]);

            $hasil[] = [
                'id'           => $idTransaksi,
                'order_code'   => $kode,
                'status'       => 'menunggu_pembayaran',
                'metode'       => $metode,
                'item_count'   => $totalProduk,
                'total_amount' => $total,
                'snap_token'   => $snapToken,
                'redirect_url' => $redirectUrl,
            ];
            }
 
            $pdo->prepare('DELETE FROM detail_keranjang WHERE id_keranjang = :k')
                ->execute([':k' => $idKeranjang]);
 
        $pdo->commit();

            // Kirim notifikasi pesanan dibuat (non-blocking setelah commit)
            $uStmt = $pdo->prepare('SELECT id_user, username, email FROM users WHERE id_user = :u LIMIT 1');
            $uStmt->execute([':u' => $userId]);
            $pembeliRow = $uStmt->fetch(\PDO::FETCH_ASSOC);

            if ($pembeliRow) {
                foreach ($hasil as $trxItem) {
                    NotificationService::notifyOrderCreated($pembeliRow, [
                        'id_transaksi'      => $trxItem['id'],
                        'kode_transaksi'    => $trxItem['order_code'],
                        'total_harga'       => $trxItem['total_amount'],
                        'metode_pembayaran' => $trxItem['metode'],
                    ]);
                }
            }
 
            return $hasil;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function generateKodePesanan(\PDO $pdo, string $prefix = 'GK'): string {
        $stmt = $pdo->prepare("SELECT fn_generate_kode_pesanan(:prefix)");
        $stmt->execute([':prefix' => 'GK']);

        return (string) $stmt->fetchColumn();
    }
}