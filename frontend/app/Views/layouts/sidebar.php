<?php
use App\Core\Auth;

$activeNav = $activeNav ?? '';
$currentUser = $currentUser ?? ['name' => 'Tamu', 'student_id' => '-'];
$cartCount = (int) ($cartCount ?? 0);
$avatar = gk_avatar_letter($currentUser['name'] ?? 'T');

$canKatalog = Auth::can('katalog.lihat');
$canKeranjang = Auth::can('keranjang.kelola');
$canPesanan = Auth::can('pesanan.lihat_milik');
$canAntrian = Auth::canAny('katalog.lihat', 'pesanan.lihat_milik');
?>
    <aside class="gk-sidebar" aria-label="Menu utama">
      <a href="/user/beranda.php" class="gk-sidebar-brand">
        <img class="gk-sidebar-logo" src="/img/ui/logo.svg?v=2" alt="Go Kantin">
        <img class="gk-sidebar-icon" src="/img/ui/icon.svg" alt="Go Kantin">
      </a>
      <ul class="gk-sidebar-nav">
        <?php if ($canKatalog): ?>
        <li>
          <a href="/user/beranda.php" class="<?= $activeNav === 'beranda' ? 'gk-active' : '' ?>">
            <i class="fas fa-home"></i><span>Beranda</span>
          </a>
        </li>
        <li>
          <a href="/user/menu.php" class="<?= $activeNav === 'menu' ? 'gk-active' : '' ?>">
            <i class="fas fa-utensils"></i><span>Menu Kantin</span>
          </a>
        </li>
        <?php endif; ?>
        <?php if ($canKeranjang): ?>
        <li>
          <a href="/user/cart.php" class="<?= $activeNav === 'cart' ? 'gk-active' : '' ?>">
            <i class="fas fa-shopping-bag"></i><span>Keranjang</span>
            <?php if ($cartCount > 0): ?>
              <span class="gk-nav-badge"><?= (int) $cartCount ?></span>
            <?php endif; ?>
          </a>
        </li>
        <?php endif; ?>
        <?php if ($canPesanan): ?>
        <li>
          <a href="/user/status-pesanan.php" class="<?= $activeNav === 'status' ? 'gk-active' : '' ?>">
            <i class="fas fa-clock"></i><span>Pesanan</span>
          </a>
        </li>
        <?php endif; ?>
        <?php if ($canAntrian): ?>
        <li>
          <a href="/user/queue.php" class="<?= $activeNav === 'queue' ? 'gk-active' : '' ?>">
            <i class="fas fa-users"></i><span>Antrian</span>
          </a>
        </li>
        <?php endif; ?>
        <li>
          <a href="/auth/logout.php"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
        </li>
      </ul>
      <div class="gk-sidebar-footer">
        <a href="/user/profil.php" class="gk-user-chip">
          <div class="gk-user-avatar"><?= gk_h($avatar) ?></div>
          <div class="gk-user-meta">
            <strong><?= gk_h($currentUser['name'] ?? 'Tamu') ?></strong>
            <span>ID <?= gk_h($currentUser['student_id'] ?? '-') ?></span>
          </div>
          <i class="fas fa-chevron-right" style="color:#6F6F87;font-size:12px;"></i>
        </a>
      </div>
    </aside>
    <div class="gk-sidebar-backdrop" aria-hidden="true"></div>
