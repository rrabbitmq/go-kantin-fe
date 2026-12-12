<?php
/**
 * Popup notifikasi dashboard (satu komponen untuk semua role).
 *
 * @var array|null $firstNotification
 * @var bool $showDashboardNotif
 */
$showDashboardNotif = (bool) ($showDashboardNotif ?? false);
$firstNotification = $firstNotification ?? null;
if (!$showDashboardNotif || !is_array($firstNotification)) {
    return;
}
$title = (string) ($firstNotification['title'] ?? 'Informasi');
$message = (string) ($firstNotification['message'] ?? '');
$href = (string) ($firstNotification['href'] ?? '#');
?>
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
    <h3><?= gk_h($title) ?></h3>
    <p><?= gk_h($message) ?></p>

    <div class="gk-notif-modal-actions">
      <a href="<?= gk_h($href) ?>" class="gk-btn gk-btn-primary gk-btn-block">
        Lihat detail
      </a>
    </div>
  </div>
</div>
