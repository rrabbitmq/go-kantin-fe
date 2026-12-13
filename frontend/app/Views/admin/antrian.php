<?php
/** @var array $orders */
/** @var bool $canManageOrders */
$canManageOrders = (bool) ($canManageOrders ?? true);
$statusLabels = [
    'dibayar' => 'Diterima',
    'diproses' => 'Dibuat',
    'siap_diambil' => 'Siap Ambil',
    'selesai' => 'Selesai',
    'dibatalkan' => 'Dibatalkan',
    'menunggu_pembayaran' => 'Menunggu Konfirmasi',
];
$nextAction = [
    'menunggu_pembayaran' => ['label' => 'Konfirmasi Pesanan', 'aksi' => 'konfirmasi'],
    'dibayar' => ['label' => 'Mulai Siapkan Makanan', 'aksi' => 'proses'],
    'diproses' => ['label' => 'Tandai Siap Ambil', 'aksi' => 'siap'],
    'siap_diambil' => ['label' => 'Serahkan & Selesai', 'aksi' => 'selesai'],
];
$slots = array_values(array_unique(array_map(static fn ($o) => $o['slot'], $orders)));
$penjualList = [];
foreach ($orders as $o) {
    $itemsPenjual = is_array($o['penjual_list'] ?? null) ? $o['penjual_list'] : [];
    foreach ($itemsPenjual as $namaPenjual) {
        $namaPenjual = trim((string) $namaPenjual);
        if ($namaPenjual !== '' && !in_array($namaPenjual, $penjualList, true)) {
            $penjualList[] = $namaPenjual;
        }
    }
}
sort($penjualList);
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Manajemen Antrean Digital &amp; Pesanan Masuk</h1>
            <p><?= $canManageOrders
              ? 'Kelola pesanan mahasiswa, verifikasi QRIS, dan maju status sampai siap diambil.'
              : 'Mode lihat saja: pantau seluruh antrian kantin tanpa mengubah status.' ?></p>
          </div>
        </div>

        <div class="gk-admin-toolbar">
          <div class="gk-admin-pills" role="tablist">
            <button type="button" class="gk-admin-pill is-active" data-filter="all">Semua</button>
            <button type="button" class="gk-admin-pill" data-filter="menunggu_pembayaran">Menunggu</button>
            <button type="button" class="gk-admin-pill" data-filter="dibayar">Diterima</button>
            <button type="button" class="gk-admin-pill" data-filter="diproses">Dibuat</button>
            <button type="button" class="gk-admin-pill" data-filter="siap_diambil">Siap Ambil</button>
          </div>
          <select id="gk-antrian-slot" class="gk-admin-select" aria-label="Filter slot">
            <option value="">Semua slot jam</option>
            <?php foreach ($slots as $slot): ?>
            <option value="<?= gk_h($slot) ?>"><?= gk_h($slot) ?> WIB</option>
            <?php endforeach; ?>
          </select>
          <?php if ($penjualList !== []): ?>
          <select id="gk-antrian-penjual" class="gk-admin-select" aria-label="Filter penjual">
            <option value="">Semua penjual</option>
            <?php foreach ($penjualList as $pName): ?>
            <option value="<?= gk_h($pName) ?>"><?= gk_h($pName) ?></option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
        </div>

        <div class="gk-admin-order-list">
          <?php if (!$orders): ?>
          <p class="gk-admin-empty">Belum ada pesanan masuk.</p>
          <?php endif; ?>
          <?php foreach ($orders as $order): ?>
          <?php
            $status = $order['status'];
            $action = $nextAction[$status] ?? null;
            $metodeBayar = $order['metode'] ?? 'tunai';
            if ($action && $status === 'menunggu_pembayaran') {
              $action['label'] = $metodeBayar === 'qris' ? 'Verifikasi Pembayaran QRIS' : 'Terima Pesanan';
            }
            if ($action && $status === 'siap_diambil' && $metodeBayar !== 'qris') {
              $action['label'] = 'Terima Tunai & selesai';
            }
            $penjualOrder = is_array($order['penjual_list'] ?? null)
              ? implode('|', $order['penjual_list'])
              : '';
          ?>
          <article
            class="gk-admin-order-card"
            data-status="<?= gk_h($status) ?>"
            data-slot="<?= gk_h($order['slot']) ?>"
            data-penjual="<?= gk_h($penjualOrder) ?>"
            data-queue="<?= gk_h($order['queue']) ?>"
            data-order-id="<?= (int) ($order['id'] ?? 0) ?>">
            <div>
              <div class="gk-admin-order-top">
                <span class="gk-admin-queue"><?= gk_h($order['queue']) ?></span>
                <strong><?= gk_h($order['kode']) ?></strong>
                <?php if (!empty($order['penjual']) && $order['penjual'] !== 'Stand Utama'): ?>
                <span class="gk-admin-status-chip" style="background:#f3f4f6;color:#374151;">
                  Penjual: <?= gk_h($order['penjual']) ?>
                </span>
                <?php endif; ?>
                <span class="gk-admin-status-chip is-<?= gk_h($status) ?>">
                  <?= gk_h($statusLabels[$status] ?? $status) ?>
                </span>
                <span>Ambil: <?= gk_h($order['slot']) ?><?= preg_match('/\d/', $order['slot']) ? ' WIB' : '' ?></span>
                <span><?= gk_h($order['pembayar']) ?></span>
              </div>
              <div class="gk-admin-order-meta">
                <span><strong><?= gk_h($order['pembeli']) ?></strong> · <?= gk_h($order['nim']) ?></span>
                <span>Dipesan <?= gk_h($order['tanggal'] ?? $order['waktu']) ?> WIB</span>
              </div>
              <div class="gk-admin-order-items">
                <?php foreach ($order['items'] as $item): ?>
                  <div><?= (int) $item['qty'] ?>x <?= gk_h($item['nama']) ?> (<?= gk_h(gk_format_rupiah($item['harga'])) ?>)</div>
                <?php endforeach; ?>
                <?php if ($order['catatan'] !== ''): ?>
                  <div class="gk-admin-order-note">Catatan: <?= gk_h($order['catatan']) ?></div>
                <?php endif; ?>
              </div>
            </div>
            <div class="gk-admin-order-actions">
              <div class="gk-admin-order-total"><?= gk_h(gk_format_rupiah($order['total'])) ?></div>
              <?php if ($canManageOrders && $action): ?>
              <form method="post" action="/admin/antrian.php">
                <input type="hidden" name="id" value="<?= (int) ($order['id'] ?? 0) ?>">
                <input type="hidden" name="aksi" value="<?= gk_h($action['aksi']) ?>">
                <button type="submit" class="gk-btn gk-btn-primary"><?= gk_h($action['label']) ?></button>
              </form>
              <?php endif; ?>
              <?php if ($canManageOrders && in_array($status, ['menunggu_pembayaran', 'dibayar', 'diproses'], true)): ?>
              <form method="post" action="/admin/antrian.php" onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.');">
                <input type="hidden" name="id" value="<?= (int) ($order['id'] ?? 0) ?>">
                <input type="hidden" name="aksi" value="batal">
                <button type="submit" class="gk-btn gk-btn-outline gk-btn-sm">Batalkan</button>
              </form>
              <?php endif; ?>
            </div>
          </article>
          <?php endforeach; ?>
        </div>