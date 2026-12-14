<?php

namespace App\Controllers;

use App\Core\ApiClient;
use App\Core\Auth;
use App\Core\Controller;
use App\Models\KategoriProduk;
use App\Models\Penjual;

final class AdminController extends Controller {
    public function dashboard(): void {
        $this->requireAuth();

        if (!Auth::can('analitik.toko') && Auth::can('analitik.produk')) {
            $this->dashboardPenjual();
            return;
        }

        $this->requirePermission('analitik.toko');

        $res = Penjual::dashboard();

        if ($res['ok'] && is_array($res['data'])) {
            $data = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Data dashboard tidak dapat dimuat');
            $data = $this->emptyDashboard();
        }

        $notifBundle = $this->fetchAdminNotificationBundle($data['lowStock'] ?? []);

        $this->renderAdmin('admin/dashboard', [
            'pageTitle'          => 'Dashboard Admin - Go Kantin',
            'activeNav'          => 'dashboard',
            'stats'              => $data['stats'],
            'lowStock'           => $data['lowStock'],
            'categories'         => $data['categories'],
            'weeklyRevenue'      => $data['weeklyRevenue'],
            'bestsellers'        => $data['bestsellers'],
            'queueBadge'         => (int) ($data['antrian_aktif'] ?? 0),
            'notifications'      => $notifBundle['notifications'],
            'firstNotification'  => $notifBundle['firstNotification'],
            'showDashboardNotif' => $notifBundle['showDashboardNotif'],
        ]);
    }

    public function dashboardPenjual(): void {
        $this->requirePermission('analitik.produk');

        $res = Penjual::dashboard();

        if ($res['ok'] && is_array($res['data'])) {
            $data = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Data analitik produk tidak dapat dimuat');
            $data = $this->emptyDashboard();
        }

        $notifBundle = $this->fetchAdminNotificationBundle($data['lowStock'] ?? []);

        $this->renderAdmin('admin/dashboard', [
            'pageTitle'          => 'Analitik Produk Saya - Go Kantin',
            'activeNav'          => 'dashboard',
            'stats'              => $data['stats'],
            'lowStock'           => $data['lowStock'],
            'categories'         => $data['categories'],
            'weeklyRevenue'      => $data['weeklyRevenue'],
            'bestsellers'        => $data['bestsellers'],
            'queueBadge'         => 0,
            'notifications'      => $notifBundle['notifications'],
            'firstNotification'  => $notifBundle['firstNotification'],
            'showDashboardNotif' => $notifBundle['showDashboardNotif'],
        ]);
    }

    public function antrian(): void {
        $this->requirePermission('pesanan.kelola_toko');

        $res = Penjual::antrian();
        $orders = [];
        if ($res['ok'] && is_array($res['data'])) {
            $orders = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Antrian pesanan tidak dapat dimuat');
        }

        $this->renderAdmin('admin/antrian', [
            'pageTitle'       => 'Antrian Pesanan - Go Kantin',
            'activeNav'       => 'antrian',
            'orders'          => $orders,
            'queueCount'      => count($orders),
            'canManageOrders' => !Auth::can('user.kelola'),
        ]);
    }

    public function ubahStatus(): void {
        $this->requirePermission('pesanan.kelola_toko');

        if (Auth::can('user.kelola')) {
            $this->flash('error', 'Super Admin hanya dapat melihat antrian.');
            $this->redirect('/admin/antrian.php');
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        $aksi = (string) ($_POST['aksi'] ?? '');

        if ($id < 1 || $aksi === '') {
            $this->flash('error', 'Permintaan tidak valid');
            $this->redirect('/admin/antrian.php');
            return;
        }

        $res = Penjual::ubahStatus($id, $aksi);

        if ($res['ok']) {
            $this->flash('success', $res['message'] ?? 'Status pesanan diperbarui');
        } else {
            $this->flash('error', $res['message'] ?? 'Status pesanan gagal diperbarui');
        }
        $this->redirect('/admin/antrian.php');
    }

    private function emptyDashboard(): array
    {
        return [
            'stats' => [
                'pendapatan'   => 0,
                'transaksi'    => 0,
                'qris'         => 0,
                'tunai'        => 0,
                'menu_aktif'   => 0,
                'makanan'      => 0,
                'minuman'      => 0,
                'snack'        => 0,
                'stok_menipis' => 0,
            ],
            'lowStock'      => [],
            'categories'    => [],
            'weeklyRevenue' => [],
            'bestsellers'   => [],
            'antrian_aktif' => 0,
        ];
    }

    public function pos(): void {
        $this->requirePermission('pos.kelola');

        $res = Penjual::pos();
        $products = [];
        $receiptNo = 'POS-' . date('ymd') . '-…';
        if ($res['ok'] && is_array($res['data'])) {
            $products = $res['data']['products'] ?? [];
            $prefix = (string) ($res['data']['receipt_prefix'] ?? ('POS-' . date('ymd')));
            $receiptNo = $prefix . '-…';
        } else {
            $this->flash('error', $res['message'] ?? 'Katalog POS tidak dapat dimuat.');
        }

        $this->renderAdmin('admin/pos', [
            'pageTitle'     => 'Kasir POS - Go Kantin',
            'activeNav'     => 'pos',
            'products'      => $products,
            'receiptNo'     => $receiptNo,
            'canOperatePos' => !Auth::can('user.kelola'),
        ]);
    }

    public function aksiPos(): void
    {
        $this->requirePermission('pos.kelola');
        header('Content-Type: application/json; charset=utf-8');

        $raw = file_get_contents('php://input');
        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $_POST;
        if (!is_array($body)) {
            echo json_encode(['ok' => false, 'message' => 'Body tidak valid.']);
            exit;
        }

        $res = Penjual::aksiPos($body);
        http_response_code($res['ok'] ? 200 : (int) ($res['status'] ?: 400));
        echo json_encode([
            'ok'      => $res['ok'],
            'message' => $res['message'] ?? ($res['ok'] ? 'OK' : 'Gagal'),
            'data'    => $res['data'],
            'errors'  => $res['errors'] ?? [],
        ]);
        exit;
    }

    public function menu(): void {
        $this->requirePermission('produk.kelola', 'analitik.toko');

        $res = Penjual::menu();
        $products = [];
        if ($res['ok'] && is_array($res['data'])) {
            $products = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Daftar menu tidak dapat dimuat.');
        }

        $this->renderAdmin('admin/menu', [
            'pageTitle'     => 'Manajemen Menu & Stok - Go Kantin',
            'activeNav'     => 'menu',
            'products'      => $products,
            'categories'    => KategoriProduk::all(),
            'canManageMenu' => Auth::can('produk.kelola') && !Auth::can('user.kelola'),
        ]);
    }

    public function simpanMenu(): void
    {
        $this->requirePermission('produk.kelola');

        if (Auth::can('user.kelola')) {
            $this->flash('error', 'Super Admin hanya dapat melihat menu.');
            $this->redirect('/admin/menu.php');
            return;
        }

        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->flash('error', 'Ukuran data yang dikirim terlalu besar. Gunakan gambar maksimal 2 MB.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $upload = $_FILES['gambar'] ?? null;
        $kodeUpload = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($kodeUpload === UPLOAD_ERR_INI_SIZE || $kodeUpload === UPLOAD_ERR_FORM_SIZE) {
            $this->flash('error', 'Ukuran gambar maksimal 2 MB.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $variantUploads = $_FILES['varian_gambar'] ?? null;
        if (is_array($variantUploads) && is_array($variantUploads['error'] ?? null)) {
            foreach ($variantUploads['error'] as $errVar) {
                if ($errVar === UPLOAD_ERR_INI_SIZE || $errVar === UPLOAD_ERR_FORM_SIZE) {
                    $this->flash('error', 'Ukuran gambar maksimal 2 MB.');
                    $this->redirect('/admin/menu.php');
                    return;
                }
            }
        }

        $variants = [];
        $rawJson = trim((string) ($_POST['varian_json'] ?? ''));
        if ($rawJson !== '') {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $variants[] = [
                        'id'          => (int) ($row['id'] ?? 0),
                        'nama'        => trim((string) ($row['nama'] ?? '')),
                        'harga'       => (int) ($row['harga'] ?? 0),
                        'stok'        => (int) ($row['stok'] ?? 0),
                        'gambar_lama' => trim((string) ($row['gambar_lama'] ?? '')),
                    ];
                }
            }
        } elseif (is_array($_POST['varian'] ?? null)) {
            foreach ($_POST['varian'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $variants[] = [
                    'id'    => (int) ($row['id'] ?? 0),
                    'nama'  => trim((string) ($row['nama'] ?? '')),
                    'harga' => (int) ($row['harga'] ?? 0),
                    'stok'  => (int) ($row['stok'] ?? 0),
                ];
            }
        }

        $fields = [
            'nama'        => trim((string) ($_POST['nama'] ?? '')),
            'id_kategori' => (int) ($_POST['id_kategori'] ?? 0),
            'status'      => (string) ($_POST['status'] ?? 'aktif'),
            'deskripsi'   => trim((string) ($_POST['deskripsi'] ?? '')),
            'varian_json' => json_encode($variants, JSON_UNESCAPED_UNICODE),
        ];
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $fields['id'] = $id;
        }

        $res = Penjual::simpanMenu($fields, $upload, $variantUploads);

        if ($res['ok']) {
            $this->flash('success', $res['message'] ?? 'Menu disimpan.');
        } else {
            $messages = array_map('strval', array_values($res['errors']));
            $this->flash('error', $messages ? implode(' ', $messages) : ($res['message'] ?? 'Menu gagal disimpan.'));
        }

        $this->redirect('/admin/menu.php');
    }

    public function nonaktifkanMenu(): void
    {
        $this->requirePermission('produk.kelola');

        if (Auth::can('user.kelola')) {
            $this->flash('error', 'Super Admin hanya dapat melihat menu.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id < 1) {
            $this->flash('error', 'Menu tidak valid.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $res = Penjual::nonaktifkanMenu($id);
        $this->flash($res['ok'] ? 'success' : 'error', $res['message'] ?? ($res['ok'] ? 'Menu dinonaktifkan.' : 'Menu gagal dinonaktifkan.'));
        $this->redirect('/admin/menu.php');
    }

    public function ubahStok(): void
    {
        $this->requirePermission('produk.kelola');

        if (Auth::can('user.kelola')) {
            $this->flash('error', 'Super Admin hanya dapat melihat stok.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $idVarian = (int) ($_POST['id_varian'] ?? 0);
        $jenis = (string) ($_POST['jenis'] ?? '');
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

        if ($idVarian < 1) {
            $this->flash('error', 'Menu tidak valid.');
            $this->redirect('/admin/menu.php');
            return;
        }

        $res = Penjual::ubahStok($idVarian, $jenis, $jumlah, $keterangan);

        if ($res['ok']) {
            $this->flash('success', $res['message'] ?? 'Stok diperbarui.');
        } else {
            $messages = array_map('strval', array_values($res['errors']));
            $this->flash('error', $messages ? implode(' ', $messages) : ($res['message'] ?? 'Stok gagal diperbarui.'));
        }

        $this->redirect('/admin/menu.php');
    }

    public function mutasiStok(): void
    {
        $this->requirePermission('produk.kelola', 'analitik.toko');

        $res = Penjual::stokLog();
        $logs = [];
        if ($res['ok'] && is_array($res['data'])) {
            $logs = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Riwayat stok tidak dapat dimuat.');
        }

        $this->renderAdmin('admin/mutasi-stok', [
            'pageTitle'        => 'Mutasi Stok - Go Kantin',
            'activeNav'        => 'mutasi',
            'logs'             => $logs,
            'canFilterTanggal' => true,
        ]);
    }

    public function laporan(): void {
        $this->requirePermission('pesanan.kelola_toko', 'analitik.toko');

        $res = Penjual::semuaPesanan();
        $orders = [];
        if ($res['ok'] && is_array($res['data'])) {
            $orders = $res['data'];
        } else {
            $this->flash('error', $res['message'] ?? 'Laporan transaksi tidak dapat dimuat');
        }

        $rows = array_map(static fn(array $o): array => [
            'kode'       => $o['kode_raw'],
            'waktu'      => $o['tanggal'],
            'pembeli'    => $o['pembeli'],
            'kontak'     => $o['nim'] ?? '',
            'slot'       => $o['slot'],
            'sumber'     => 'online',
            'metode'     => $o['metode'] === 'qris' ? 'QRIS' : 'Tunai',
            'pembayaran' => $o['pembayar'] ?? '',
            'total'      => $o['total'],
            'status'     => $o['status'],
            'catatan'    => $o['catatan'] ?? '',
            'items'      => $o['items'] ?? [],
        ], $orders);

        $this->renderAdmin('admin/laporan', [
            'pageTitle'        => 'Laporan Transaksi - Go Kantin',
            'activeNav'        => 'laporan',
            'rows'             => $rows,
            'canFilterTanggal' => true,
        ]);
    }

    public function pengaturan(): void
    {
        $this->requirePermission('stand.kelola');

        $stand = $this->standData();
        if ($stand === null) {
            $this->flash('error', 'Pengaturan stand tidak dapat dimuat.');
            $jamOps = gk_jam_operasional();
            $stand = [
                'nama_usaha'  => '',
                'lokasi'      => '',
                'jam_buka'    => $jamOps['jam_buka'],
                'jam_tutup'   => $jamOps['jam_tutup'],
                'status_buka' => $jamOps['status_buka'],
                'no_hp'       => '',
            ];
        }

        $this->renderAdmin('admin/pengaturan', [
            'pageTitle' => 'Pengaturan Stand - Go Kantin',
            'activeNav' => 'pengaturan',
            'stand'     => $stand,
        ]);
    }

    public function simpanPengaturan(): void
    {
        $this->requirePermission('stand.kelola');

        $fields = [
            'nama_usaha'  => trim((string) ($_POST['nama_usaha'] ?? '')),
            'lokasi'      => trim((string) ($_POST['lokasi'] ?? '')),
            'jam_buka'    => trim((string) ($_POST['jam_buka'] ?? '')),
            'jam_tutup'   => trim((string) ($_POST['jam_tutup'] ?? '')),
            'no_hp'       => trim((string) ($_POST['no_hp'] ?? '')),
            'status_buka' => isset($_POST['status_buka']),
        ];

        $res = Penjual::simpanStand($fields);
        if ($res['ok']) {
            $this->flash('success', $res['message'] ?? 'Pengaturan stand disimpan.');
        } else {
            $messages = array_map('strval', array_values($res['errors'] ?? []));
            $this->flash('error', $messages ? implode(' ', $messages) : ($res['message'] ?? 'Pengaturan gagal disimpan.'));
        }
        $this->redirect('/admin/pengaturan.php');
    }

    private function standData(): ?array
    {
        static $cached = false;
        static $stand = null;
        if ($cached) {
            return $stand;
        }
        $cached = true;
        $res = Penjual::stand();
        if ($res['ok'] && is_array($res['data'])) {
            $stand = $res['data'];
        }
        return $stand;
    }

    /**
     * Ambil daftar notifikasi lonceng + flag pop-up stok menipis tiap 3 jam.
     *
     * @param array<int, array<string, mixed>> $fallbackLowStock
     * @return array{notifications: array<int, array<string, mixed>>, firstNotification: ?array<string, mixed>, showDashboardNotif: bool}
     */
    private function fetchAdminNotificationBundle(array $fallbackLowStock = []): array
    {
        $token = Auth::token();
        if ($token !== null) {
            $notifRes = ApiClient::get('/notifikasi', $token);
            if (!empty($notifRes['ok']) && is_array($notifRes['data'] ?? null)) {
                $raw = is_array($notifRes['raw'] ?? null) ? $notifRes['raw'] : $notifRes;
                $showStock = !empty($raw['show_stock_popup']);
                $stockPopup = is_array($raw['stock_popup'] ?? null) ? $raw['stock_popup'] : null;
                $sessionKey = Auth::hasRole('super_admin')
                    ? 'gk_dashboard_notif_shown_superadmin'
                    : 'gk_dashboard_notif_shown_penjual';

                return [
                    'notifications'      => $notifRes['data'],
                    'firstNotification'  => $stockPopup,
                    'showDashboardNotif' => gk_should_show_staff_popup($stockPopup, $showStock, $sessionKey),
                ];
            }
        }

        // Fallback lokal jika API /notifikasi gagal dihubungi
        $notifications = [];
        foreach ($fallbackLowStock as $item) {
            $stok = (int) ($item['stok'] ?? 0);
            $notifications[] = [
                'key'     => 'stock_local:' . ($item['nama'] ?? 'menu') . ':' . $stok,
                'type'    => 'stock',
                'title'   => $stok === 0 ? 'Stok Produk Habis' : 'Peringatan Stok Menipis',
                'message' => ($item['nama'] ?? 'Menu') . ' memiliki sisa stok ' . $stok . '.',
                'href'    => '/admin/menu.php',
            ];
        }

        $firstStock = $notifications[0] ?? null;
        $lastShown  = (int) ($_SESSION['gk_stock_popup_last_at'] ?? 0);
        $periodicShow = $firstStock !== null && (time() - $lastShown) >= 10800;
        $sessionKey = Auth::hasRole('super_admin')
            ? 'gk_dashboard_notif_shown_superadmin'
            : 'gk_dashboard_notif_shown_penjual';
        $showPopup = gk_should_show_staff_popup($firstStock, $periodicShow, $sessionKey);
        if ($showPopup) {
            $_SESSION['gk_stock_popup_last_at'] = time();
        }

        return [
            'notifications'      => $notifications,
            'firstNotification'  => $firstStock,
            'showDashboardNotif' => $showPopup,
        ];
    }

    protected function renderAdmin(string $view, array $data): void
    {
        $data['currentUser'] = $data['currentUser'] ?? $this->currentUserForLayout();
        if (!isset($data['standMeta'])) {
            $roleLabel = 'Staff';
            if (Auth::hasRole('super_admin')) {
                $roleLabel = 'Super Admin';
            } elseif (Auth::hasRole('admin_penjual') || Auth::can('analitik.toko') || Auth::can('stand.kelola')) {
                $roleLabel = 'Admin Stand';
            } elseif (Auth::hasRole('penjual') || Auth::can('produk.kelola') || Auth::can('analitik.produk')) {
                $roleLabel = 'Penjual / Pemasok';
            }
            $stand = $this->standData();
            $jamOps = gk_jam_operasional();
            $jamStand = $jamOps['label'];
            if ($stand) {
                if (!empty($stand['jam'])) {
                    $jamStand = (string) $stand['jam'];
                } elseif (!empty($stand['jam_buka']) && !empty($stand['jam_tutup'])) {
                    $bukaFmt = str_replace(':', '.', substr((string) $stand['jam_buka'], 0, 5));
                    $tutupFmt = str_replace(':', '.', substr((string) $stand['jam_tutup'], 0, 5));
                    $jamStand = $bukaFmt . ' - ' . $tutupFmt . ' WIB';
                }
            }

            $data['standMeta'] = $stand ? [
                'nama'        => $stand['nama_usaha'] ?? 'Stand',
                'lokasi'      => $stand['lokasi'] ?? '',
                'jam'         => $jamStand,
                'status_buka' => !empty($stand['status_buka']),
                'role_label'  => $roleLabel,
            ] : [
                'nama'        => 'Stand',
                'lokasi'      => '',
                'jam'         => $jamOps['label'],
                'status_buka' => $jamOps['status_buka'],
                'role_label'  => $roleLabel,
            ];
        }
        if (isset($data['queueCount'])) {
            $data['queueBadge'] = (int) $data['queueCount'];
        } elseif (Auth::can('pesanan.kelola_toko')) {
            $data['queueBadge'] = Penjual::jumlahAntrian();
        } else {
            $data['queueBadge'] = (int) ($data['queueBadge'] ?? 0);
        }

        if (!isset($data['notifications'])) {
            $bundle = $this->fetchAdminNotificationBundle();
            $data['notifications']      = $bundle['notifications'];
            $data['firstNotification']  = $bundle['firstNotification'];
            $data['showDashboardNotif'] = $bundle['showDashboardNotif'];
        }

        $data['notifCount'] = count($data['notifications']);
        parent::renderAdmin($view, $data);
    }
}