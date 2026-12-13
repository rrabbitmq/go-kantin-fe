<?php
$currentUser = $currentUser ?? ['name' => 'Tamu'];
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Go Kantin';
$cartCount = (int) ($cartCount ?? 0);
$readyOrders = $readyOrders ?? [];
$jamOperasional = $jamOperasional ?? gk_jam_operasional()['label'];

$notifications = $notifications ?? [];

if ($notifications === []) {
    foreach ($readyOrders as $readyOrder) {
        $notifications[] = [
            'key'     => 'buyer_order:' . (int) $readyOrder['id'] . ':siap_diambil',
            'title'   => 'Pesanan Siap Diambil!',
            'message' => '#' . ($readyOrder['order_code'] ?? $readyOrder['id'])
                . ' · ' . gk_format_rupiah($readyOrder['total_amount'] ?? 0),
            'href'    => '/user/status-pesanan.php?id=' . (int) $readyOrder['id'],
        ];
    }
}

$notifCount = count($notifications);
$hasNotif = $notifCount > 0;
?>

<style>
  .gk-topbar-notif { position: relative; display: inline-flex; align-items: center; gap: 8px; }
  .gk-notif-ticker {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #231E41;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 999px;
    white-space: nowrap;
    max-width: 280px;
    overflow: hidden;
    text-overflow: ellipsis;
    box-shadow: 0 6px 18px rgba(35, 30, 65, 0.18);
    animation: gkTickerSlideIn 0.25s ease;
  }
  .gk-notif-ticker[hidden] { display: none !important; }
  .gk-notif-ticker i { color: #F5C332; }
  @keyframes gkTickerSlideIn {
    from { opacity: 0; transform: translateX(8px); }
    to { opacity: 1; transform: translateX(0); }
  }
  .gk-notif-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
  }
  .gk-notif-head-left { display: inline-flex; align-items: center; gap: 6px; }
  .gk-notif-read-all {
    background: none;
    border: none;
    color: #b45309;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    padding: 2px 6px;
    border-radius: 6px;
  }
  .gk-notif-read-all:hover { background: #fef3c7; }
</style>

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
            <span class="gk-notif-ticker" id="gk-notif-ticker" hidden role="status" aria-live="polite">
                <i class="fas fa-bell"></i>
                <span id="gk-notif-ticker-text"></span>
            </span>

            <button
                type="button"
                class="gk-topbar-icon<?= $hasNotif ? ' has-notif' : '' ?>"
                id="gk-notif-toggle"
                aria-label="Notifikasi"
                aria-expanded="false"
                aria-controls="gk-notif-panel">

                <i class="far fa-bell"></i>

                <em class="gk-dot" id="gk-notif-dot"<?= $hasNotif ? '' : ' hidden' ?>></em>
            </button>

            <div class="gk-notif-panel" id="gk-notif-panel" hidden>
                <div class="gk-notif-head">
                    <span class="gk-notif-head-left">
                        Notifikasi
                        <span id="gk-notif-count"<?= $hasNotif ? '' : ' hidden' ?>><?= $notifCount ?></span>
                    </span>
                    <button type="button" class="gk-notif-read-all" id="gk-notif-read-all"<?= $hasNotif ? '' : ' hidden' ?>>
                        Tandai dibaca
                    </button>
                </div>

                <p class="gk-notif-empty" id="gk-notif-empty"<?= $hasNotif ? ' hidden' : '' ?>>
                    Belum ada notifikasi.
                </p>

                <ul class="gk-notif-list" id="gk-notif-list"<?= $hasNotif ? '' : ' hidden' ?>>
                    <?php foreach ($notifications as $notif): ?>
                        <li>
                            <a href="<?= gk_h($notif['href'] ?? '#') ?>"
                               data-notif-key="<?= gk_h((string) ($notif['key'] ?? '')) ?>">
                                <strong><?= gk_h($notif['title'] ?? 'Notifikasi') ?></strong>
                                <span><?= gk_h($notif['message'] ?? '') ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</header>