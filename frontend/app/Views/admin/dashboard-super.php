<?php
/**
 * @var array $users
 * @var int   $rolesCount
 * @var array $stats
 * @var array $lowStock
 * @var array $categories
 * @var array $weeklyRevenue
 * @var array $bestsellers
 * @var bool  $showDashboardNotif
 * @var array|null $firstNotification
 */
$users = $users ?? ['total' => 0, 'aktif' => 0, 'pending' => 0, 'ditolak' => 0, 'nonaktif' => 0];
$rolesCount = (int) ($rolesCount ?? 0);
$stats = $stats ?? [];
$lowStock = $lowStock ?? [];
$categories = $categories ?? [];
$weeklyRevenue = $weeklyRevenue ?? [];
$bestsellers = $bestsellers ?? [];
$maxRevenue = max(1, max(array_column($weeklyRevenue, 'value') ?: [1]));
?>
<div class="gk-admin-page-head">
  <div>
    <h1>Dashboard Super Admin</h1>
    <p>Ringkasan akun, verifikasi pengguna, dan operasional kantin secara keseluruhan.</p>
  </div>
  <div class="gk-admin-head-actions">
    <a href="/admin/pengguna.php" class="gk-admin-btn"><i class="fas fa-user-check"></i> Kelola pengguna</a>
    <a href="/admin/hak-akses.php" class="gk-admin-btn gk-admin-btn-outline"><i class="fas fa-user-shield"></i> Hak akses</a>
  </div>
</div>

<div class="gk-admin-quicklinks">
  <a href="/admin/pengguna.php" class="gk-admin-quicklink">Manajemen Pengguna</a>
  <a href="/admin/hak-akses.php" class="gk-admin-quicklink">Hak Akses</a>
  <a href="/admin/antrian.php" class="gk-admin-quicklink">Antrian</a>
  <a href="/admin/laporan.php" class="gk-admin-quicklink">Laporan</a>
  <a href="/admin/menu.php" class="gk-admin-quicklink">Menu &amp; Stok</a>
</div>

<div class="gk-admin-stats">
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Total Pengguna</span>
    <span class="gk-admin-stat-value"><?= (int) $users['total'] ?> Akun</span>
    <span class="gk-admin-stat-meta">Aktif <?= (int) $users['aktif'] ?> · Role sistem <?= $rolesCount ?></span>
  </div>
  <div class="gk-admin-card<?= (int) $users['pending'] > 0 ? ' is-warning' : '' ?>">
    <span class="gk-admin-stat-label">Menunggu Persetujuan</span>
    <span class="gk-admin-stat-value"><?= (int) $users['pending'] ?> Pending</span>
    <span class="gk-admin-stat-meta">Ditolak <?= (int) $users['ditolak'] ?> · Nonaktif <?= (int) $users['nonaktif'] ?></span>
    <?php if ((int) $users['pending'] > 0): ?>
      <a href="/admin/pengguna.php" class="gk-admin-btn gk-admin-btn-outline gk-admin-btn-sm" style="margin-top:10px;">Tinjau sekarang</a>
    <?php endif; ?>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Pendapatan Hari Ini</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($stats['pendapatan'] ?? 0)) ?></span>
    <span class="gk-admin-stat-meta">Seluruh transaksi kantin</span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Transaksi Selesai</span>
    <span class="gk-admin-stat-value"><?= (int) ($stats['transaksi'] ?? 0) ?> Pesanan</span>
    <span class="gk-admin-stat-meta">QRIS <?= (int) ($stats['qris'] ?? 0) ?> · Tunai <?= (int) ($stats['tunai'] ?? 0) ?></span>
  </div>
</div>

<div class="gk-admin-stats">
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Antrian Aktif</span>
    <span class="gk-admin-stat-value"><?= (int) ($queueBadge ?? 0) ?> Pesanan</span>
    <a href="/admin/antrian.php" class="gk-admin-btn gk-admin-btn-outline gk-admin-btn-sm" style="margin-top:10px;">Buka antrian</a>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Menu Aktif</span>
    <span class="gk-admin-stat-value"><?= (int) ($stats['menu_aktif'] ?? 0) ?> Menu</span>
    <span class="gk-admin-stat-meta">Makanan <?= (int) ($stats['makanan'] ?? 0) ?> · Minuman <?= (int) ($stats['minuman'] ?? 0) ?> · Snack <?= (int) ($stats['snack'] ?? 0) ?></span>
  </div>
  <div class="gk-admin-card is-danger">
    <span class="gk-admin-stat-label">Stok Menipis</span>
    <span class="gk-admin-stat-value"><?= (int) ($stats['stok_menipis'] ?? 0) ?> Item</span>
    <ul class="gk-admin-lowlist">
      <?php foreach ($lowStock as $item): ?>
        <li>
          <span><?= gk_h($item['nama'] ?? '-') ?></span>
          <strong>Stok <?= (int) ($item['stok'] ?? 0) ?></strong>
        </li>
      <?php endforeach; ?>
      <?php if ($lowStock === []): ?>
        <li><span>Tidak ada peringatan stok.</span></li>
      <?php endif; ?>
    </ul>
    <a href="/admin/menu.php" class="gk-admin-btn gk-admin-btn-outline gk-admin-btn-sm" style="margin-top:10px;">Kelola stok</a>
  </div>
</div>

<?php if ($categories !== []): ?>
<div class="gk-admin-grid-3">
  <?php foreach ($categories as $cat): ?>
    <div class="gk-admin-card">
      <h3><?= gk_h($cat['nama'] ?? '-') ?></h3>
      <div class="gk-admin-cat-row"><span>Terjual hari ini</span><strong><?= (int) ($cat['terjual'] ?? 0) ?></strong></div>
      <div class="gk-admin-cat-row"><span>Sisa stok</span><strong><?= (int) ($cat['sisa'] ?? 0) ?></strong></div>
      <div class="gk-admin-cat-row"><span>Sub-omzet</span><strong><?= gk_h(gk_format_rupiah($cat['omzet'] ?? 0)) ?></strong></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="gk-admin-grid-2">
  <div class="gk-admin-card">
    <h2>Pendapatan Mingguan</h2>
    <?php if ($weeklyRevenue === []): ?>
      <p class="gk-admin-stat-meta">Belum ada data pendapatan.</p>
    <?php else: ?>
      <div class="gk-admin-bars">
        <?php foreach ($weeklyRevenue as $day): ?>
          <?php $pct = max(8, (int) round((((float) ($day['value'] ?? 0)) / $maxRevenue) * 100)); ?>
          <div class="gk-admin-bar">
            <div class="gk-admin-bar-fill" style="height: <?= $pct ?>%;" title="<?= gk_h(gk_format_rupiah($day['value'] ?? 0)) ?>"></div>
            <span><?= gk_h($day['label'] ?? '-') ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="gk-admin-card">
    <h2>Top 5 Menu</h2>
    <?php if ($bestsellers === []): ?>
      <p class="gk-admin-stat-meta">Belum ada data penjualan.</p>
    <?php else: ?>
      <ol class="gk-admin-rank">
        <?php foreach ($bestsellers as $item): ?>
          <li>
            <span class="gk-admin-rank-num"><?= (int) ($item['rank'] ?? 0) ?></span>
            <div>
              <strong><?= gk_h($item['nama'] ?? '-') ?></strong>
              <span><?= gk_h(gk_format_rupiah($item['harga'] ?? 0)) ?> · Stok <?= (int) ($item['stok'] ?? 0) ?></span>
            </div>
            <em><?= (int) ($item['terjual'] ?? 0) ?> terjual</em>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($showDashboardNotif) && !empty($firstNotification)): ?>
  <div class="gk-notif-modal" id="gk-notif-modal">
    <div class="gk-notif-modal-content">
      <button
        type="button"
        class="gk-notif-modal-close"
        id="gk-notif-modal-close"
        aria-label="Tutup notifikasi">&times;</button>

      <div class="gk-notif-modal-icon">
        <i class="far fa-bell"></i>
      </div>

      <h2>Notifikasi</h2>
      <h3><?= gk_h($firstNotification['title'] ?? 'Informasi') ?></h3>
      <p><?= gk_h($firstNotification['message'] ?? '') ?></p>

      <div class="gk-notif-modal-actions">
        <a href="<?= gk_h($firstNotification['href'] ?? '/admin/pengguna.php') ?>" class="gk-btn-primary">
          Lihat detail
        </a>
      </div>
    </div>
  </div>
<?php endif; ?>
