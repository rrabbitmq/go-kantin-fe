<?php
use App\Core\Auth;
use App\Core\Rbac;

$activeNav = $activeNav ?? '';
$currentUser = $currentUser ?? ['name' => 'Tamu'];
$standMeta = $standMeta ?? [];
$queueBadge = (int) ($queueBadge ?? 0);
$avatar = gk_avatar_letter($currentUser['name'] ?? 'T');
$statusBuka = !empty($standMeta['status_buka']);

$canUsers = Auth::can('user.kelola');
$canPendapatan = Auth::can('keuangan.pendapatan');
$canDashboardToko = Auth::can('analitik.toko');
$canDashboardProduk = Auth::can('analitik.produk');
$canPos = Auth::can('pos.kelola');
$canAntrian = Auth::can('pesanan.kelola_toko');
$canMenu = Auth::canAny('produk.kelola', 'analitik.toko');
$canMutasi = Auth::canAny('produk.kelola', 'analitik.toko');
$canLaporan = Auth::canAny('pesanan.kelola_toko', 'analitik.toko');
$canStand = Auth::can('stand.kelola');
$showStandStatus = Auth::canAny('stand.kelola', 'analitik.toko', 'produk.kelola', 'pos.kelola', 'pesanan.kelola_toko');

$brandHref = Rbac::homePathForPermissions(Auth::permissions());
if (!str_starts_with($brandHref, '/admin/')) {
    $brandHref = $canUsers ? '/admin/dashboard-super.php' : '/admin/dashboard.php';
}

$dashboardLabel = $canDashboardToko ? 'Dashboard Analitik' : 'Analitik Produk Saya';
$roleLabel = $standMeta['role_label']
    ?? ($canUsers ? 'Super Admin' : ($canDashboardToko || $canStand ? 'Admin Stand' : 'Penjual / Pemasok'));
?>
<aside class="gk-sidebar" aria-label="Menu admin">
  <a href="<?= gk_h($brandHref) ?>" class="gk-sidebar-brand">
    <img class="gk-sidebar-logo" src="/img/ui/logo.svg?v=2" alt="Go Kantin">
    <img class="gk-sidebar-icon" src="/img/ui/icon.svg" alt="Go Kantin">
  </a>
  <ul class="gk-sidebar-nav">
    <?php if ($canUsers): ?>
      <li>
        <a href="/admin/dashboard-super.php" class="<?= $activeNav === 'dashboard-super' ? 'gk-active' : '' ?>">
          <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
        </a>
      </li>
      <li>
        <a href="/admin/pengguna.php" class="<?= $activeNav === 'pengguna' ? 'gk-active' : '' ?>">
          <i class="fas fa-users"></i><span>Manajemen Pengguna</span>
        </a>
      </li>
      <li>
        <a href="/admin/hak-akses.php" class="<?= $activeNav === 'hak-akses' ? 'gk-active' : '' ?>">
          <i class="fas fa-user-shield"></i><span>Hak Akses</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canPendapatan): ?>
      <li>
        <a href="/admin/pendapatan.php" class="<?= $activeNav === 'pendapatan' ? 'gk-active' : '' ?>">
          <i class="fas fa-coins"></i><span>Pendapatan</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if (!$canUsers && ($canDashboardToko || $canDashboardProduk)): ?>
      <li>
        <a href="/admin/dashboard.php" class="<?= $activeNav === 'dashboard' ? 'gk-active' : '' ?>">
          <i class="fas fa-chart-pie"></i><span><?= gk_h($dashboardLabel) ?></span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canPos): ?>
      <li>
        <a href="/admin/pos.php" class="<?= $activeNav === 'pos' ? 'gk-active' : '' ?>">
          <i class="fas fa-cash-register"></i><span>Kasir POS &amp; Scan QR</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canAntrian): ?>
      <li>
        <a href="/admin/antrian.php" class="<?= $activeNav === 'antrian' ? 'gk-active' : '' ?>">
          <i class="fas fa-clipboard-list"></i><span>Antrean Pesanan</span>
          <?php if ($queueBadge > 0): ?>
            <span class="gk-nav-badge"><?= $queueBadge ?></span>
          <?php endif; ?>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canMenu): ?>
      <li>
        <a href="/admin/menu.php" class="<?= $activeNav === 'menu' ? 'gk-active' : '' ?>">
          <i class="fas fa-utensils"></i><span>Manajemen Menu &amp; Stok</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canMutasi): ?>
      <li>
        <a href="/admin/mutasi-stok.php" class="<?= $activeNav === 'mutasi' ? 'gk-active' : '' ?>">
          <i class="fas fa-exchange-alt"></i><span>Mutasi Stok</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canLaporan): ?>
      <li>
        <a href="/admin/laporan.php" class="<?= $activeNav === 'laporan' ? 'gk-active' : '' ?>">
          <i class="fas fa-file-invoice-dollar"></i><span>Laporan Transaksi</span>
        </a>
      </li>
    <?php endif; ?>

    <?php if ($canStand): ?>
      <li>
        <a href="/admin/pengaturan.php" class="<?= $activeNav === 'pengaturan' ? 'gk-active' : '' ?>">
          <i class="fas fa-cog"></i><span>Pengaturan Stand</span>
        </a>
      </li>
    <?php endif; ?>

    <li>
      <a href="/auth/logout.php"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
    </li>
  </ul>

  <div class="gk-sidebar-footer">
    <?php if ($showStandStatus): ?>
      <div class="gk-loc-card gk-admin-status <?= $statusBuka ? 'is-open' : 'is-closed' ?>">
        <i class="fas <?= $statusBuka ? 'fa-store' : 'fa-store-slash' ?>"></i>
        <div>
          <strong>Stand: <?= $statusBuka ? 'Buka' : 'Tutup' ?></strong>
          <span><?= gk_h($standMeta['jam'] ?? gk_jam_operasional()['label']) ?></span>
        </div>
      </div>
    <?php endif; ?>
    <a href="/admin/profil.php" class="gk-user-chip">
      <div class="gk-user-avatar"><?= gk_h($avatar) ?></div>
      <div class="gk-user-meta">
        <strong><?= gk_h($currentUser['name'] ?? 'Tamu') ?></strong>
        <span><?= gk_h($roleLabel) ?></span>
      </div>
      <i class="fas fa-chevron-right" style="color:#6F6F87;font-size:12px;"></i>
    </a>
  </div>
</aside>
<div class="gk-sidebar-backdrop" aria-hidden="true"></div>