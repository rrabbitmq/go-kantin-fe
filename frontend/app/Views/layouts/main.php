<?php

use App\Core\ApiClient;
use App\Core\Auth;
use App\Models\Keranjang;
use App\Models\Transaksi;
use App\Core\View;

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');
}

$contentView = $contentView ?? '';

$currentUser = $currentUser ?? [
    'id' => 0,
    'name' => Auth::user()['username'] ?? 'Tamu',
    'student_id' => Auth::id() ? ('USR-' . Auth::id()) : '-',
];
$userId = (int) (Auth::id() ?: 0);
$cartCount = $cartCount ?? ($userId > 0 ? Keranjang::countForUser($userId) : 0);
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Go Kantin';
$jamOps = gk_jam_operasional();
$jamOperasional = $jamOps['label'];
$apiToken = Auth::token() ?? '';

$readyOrders = [];
$notifications = [];
$firstNotification = null;
$showDashboardNotif = false;

if ($userId > 0) {
    $userOrders = Transaksi::forUser($userId);
    foreach ($userOrders as $historyOrder) {
        if (($historyOrder['status'] ?? '') === 'ready') {
            $readyOrders[] = $historyOrder;
        }
    }

    if ($apiToken !== '') {
        $notifRes = ApiClient::get('/notifikasi', $apiToken);
        if (!empty($notifRes['ok']) && is_array($notifRes['data'] ?? null)) {
            $notifications = $notifRes['data'];
            $raw = $notifRes['raw'] ?? $notifRes;
            if (is_array($raw['buyer_popup'] ?? null)) {
                $firstNotification = $raw['buyer_popup'];
                $popupKey = (string) ($firstNotification['key'] ?? '');
                if ($popupKey !== '' && empty($_SESSION['gk_buyer_popup_seen'][$popupKey])) {
                    $showDashboardNotif = true;
                    $_SESSION['gk_buyer_popup_seen'][$popupKey] = true;
                }
            }
        }
    }
}

View::partial('layouts/head', compact('pageTitle'));
?>
  <div id="gk-session-meta"
       hidden
       data-api-base="https://api.go-kantin.id"
       data-api-token="<?= gk_h($apiToken) ?>"
       data-scope="buyer"></div>

  <div class="sb-app gk-app">
    <div class="sb-click-effect"></div>
    <div class="sb-load"></div>
<?php View::partial('layouts/sidebar', compact('activeNav', 'currentUser', 'cartCount')); ?>
    <div class="gk-main">
<?php View::partial('layouts/topbar', compact(
    'currentUser',
    'activeNav',
    'pageTitle',
    'cartCount',
    'readyOrders',
    'notifications',
    'jamOperasional'
)); ?>
      <div id="sb-dynamic-content" class="sb-transition-fade gk-content">
        <?php $flashOk = gk_flash('success'); $flashErr = gk_flash('error'); ?>
        <?php if ($flashOk): ?>
        <div class="gk-flash gk-flash-success" role="status" style="margin:16px 0;padding:12px 16px;border-radius:12px;background:#e8f7ee;color:#1b6b3a;font-weight:500"><?= gk_h($flashOk) ?></div>
        <?php endif; ?>
        <?php if ($flashErr): ?>
        <div class="gk-flash gk-flash-error" role="alert" style="margin:16px 0;padding:12px 16px;border-radius:12px;background:#fdeaea;color:#a12a2a;font-weight:500"><?= gk_h($flashErr) ?></div>
        <?php endif; ?>
        <?php require $contentView; ?>
      </div>
      <?php View::partial('layouts/footer'); ?>
    </div>
  </div>
  <?php View::partial('layouts/partials/notif-modal', compact('showDashboardNotif', 'firstNotification')); ?>
<?php View::partial('layouts/scripts-public'); ?>