
<?php
$currentUser = $currentUser ?? ['name' => 'Tamu'];
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Go Kantin';
$cartCount = (int) ($cartCount ?? 0);
$readyOrders = $readyOrders ?? [];
$jamOperasional = $jamOperasional ?? gk_jam_operasional()['label'];

// Data notifikasi dari controller
$notifications = $notifications ?? [];

// Fallback notifikasi pembeli jika controller belum mengirim
if ($notifications === []) {
    foreach ($readyOrders as $readyOrder) {
        $notifications[] = [
            'title' => 'Pesanan siap diambil',
            'message' => '#' . ($readyOrder['order_code'] ?? $readyOrder['id'])
                . ' · ' . gk_format_rupiah($readyOrder['total_amount'] ?? 0),
            'href' => '/user/status-pesanan.php?id=' . (int) $readyOrder['id'],
        ];
    }

    if ($cartCount > 0) {
        $notifications[] = [
            'title' => 'Keranjang belum di-checkout',
            'message' => $cartCount . ' item masih ada di keranjang.',
            'href' => '/user/cart.php',
        ];
    }
}

$notifCount = count($notifications);
$hasNotif = $notifCount > 0;
$firstNotification = $notifications[0] ?? null;

$navLabels = [
    'beranda' => 'Beranda',
    'menu' => 'Menu Kantin',
    'cart' => 'Keranjang',
    'status' => 'Pesanan',
    'queue' => 'Antrian',
    'profil' => 'Profil',
];

$crumb = $navLabels[$activeNav]
    ?? trim(preg_replace('/\s*[-—|].*$/u', '', (string) $pageTitle));

if ($crumb === '' || strcasecmp($crumb, 'Go Kantin') === 0) {
    $crumb = 'Beranda';
}
?>

<header class="gk-topbar">
    <div class="gk-topbar-left">
        <button type="button" class="gk-menu-toggle" aria-label="Ciutkan sidebar">
            <i class="fas fa-angle-double-left"></i>
        </button>
    </div>

    <div class="gk-topbar-right">
        <span class="gk-topbar-hours">
            <i class="far fa-clock"></i>
            Jam Operasional:
            <strong><?= gk_h($jamOperasional) ?></strong>
        </span>

        <div class="gk-topbar-notif">
            <button
                type="button"
                class="gk-topbar-icon<?= $hasNotif ? ' has-notif' : '' ?>"
                id="gk-notif-toggle"
                aria-label="Notifikasi"
                aria-expanded="false"
                aria-controls="gk-notif-panel">

                <i class="far fa-bell"></i>

                <?php if ($hasNotif): ?>
                    <em class="gk-dot"></em>
                <?php endif; ?>
            </button>

            <div class="gk-notif-panel" id="gk-notif-panel" hidden>
                <div class="gk-notif-head">
                    Notifikasi
                    <?php if ($hasNotif): ?>
                        <span><?= $notifCount ?></span>
                    <?php endif; ?>
                </div>

                <?php if (!$hasNotif): ?>
                    <p class="gk-notif-empty">
                        Belum ada notifikasi.
                    </p>
                <?php else: ?>
                    <ul class="gk-notif-list">
                        <?php foreach ($notifications as $notif): ?>
                            <li>
                                <a href="<?= gk_h($notif['href'] ?? '#') ?>">
                                    <strong>
                                        <?= gk_h($notif['title'] ?? 'Notifikasi') ?>
                                    </strong>
                                    <span>
                                        <?= gk_h($notif['message'] ?? '') ?>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
