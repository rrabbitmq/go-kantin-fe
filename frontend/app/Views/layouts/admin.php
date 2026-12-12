<?php

/** @var string $contentView */

use App\Core\View;

$jamOps = gk_jam_operasional();
$currentUser = $currentUser ?? ['name' => 'Tamu', 'avatar_letter' => 'T'];
$standMeta = $standMeta ?? [
  'nama' => 'Stand Kantin JTI',
  'lokasi' => 'Kantin JTI • Lantai 8',
  'jam' => $jamOps['label'],
  'status_buka' => $jamOps['status_buka'],
  'role_label' => 'Admin Stand',
];
$activeNav = $activeNav ?? '';
$queueBadge = (int) ($queueBadge ?? 0);
$pageTitle = $pageTitle ?? 'Go Kantin POS';
$jamOperasional = $standMeta['jam'] ?? $jamOps['label'];
$notifications = $notifications ?? [];
$notifCount = (int) ($notifCount ?? count($notifications));
$firstNotification = $firstNotification ?? ($notifications[0] ?? null);
$showDashboardNotif = (bool) ($showDashboardNotif ?? false);
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#F5C332">
  <link rel="shortcut icon" href="/img/ui/logo.ico" type="image/x-icon">
  <link rel="stylesheet" href="/css/plugins/font-awesome.min.css">
  <link rel="stylesheet" href="/css/plugins/bootstrap.min.css">
  <link rel="stylesheet" href="/css/plugins/dataTables.bootstrap4.min.css">
  <link rel="stylesheet" href="/css/style.css">
  <title><?= gk_h($pageTitle) ?></title>
</head>

<body>
  <div class="sb-app gk-app">
    <div class="sb-click-effect"></div>
    <div class="sb-load"></div>
    <?php View::partial('layouts/admin-sidebar', compact('activeNav', 'currentUser', 'standMeta', 'queueBadge')); ?>
    <div class="gk-main">
      <?php View::partial('layouts/admin-topbar', compact('currentUser', 'standMeta', 'jamOperasional', 'notifications', 'notifCount')); ?>
      <div class="gk-content">
        <?php
        $flashOk = $flashSuccess ?? gk_flash('success');
        $flashErr = $flashError ?? gk_flash('error');
        ?>
        <?php if ($flashOk): ?>
          <div class="gk-flash gk-flash-success" role="status" style="margin:0 0 16px;padding:12px 16px;border-radius:12px;background:#e8f7ee;color:#1b6b3a;font-weight:500"><?= gk_h($flashOk) ?></div>
        <?php endif; ?>
        <?php if ($flashErr): ?>
          <div class="gk-flash gk-flash-error" role="alert" style="margin:0 0 16px;padding:12px 16px;border-radius:12px;background:#fdeaea;color:#a12a2a;font-weight:500"><?= gk_h($flashErr) ?></div>
        <?php endif; ?>
        <?php require $contentView; ?>
      </div>
    </div>
  </div>

  <?php if ($showDashboardNotif && $firstNotification !== null && $activeNav !== 'dashboard'): ?>
    <div class="modal fade" id="gkLoginNotifModal" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered" role="document" style="max-width:420px;">
        <div class="modal-content" style="border-radius:20px;border:none;padding:24px;text-align:center;box-shadow:0 20px 45px rgba(0,0,0,.15);">
          <button type="button" class="close" data-dismiss="modal" aria-label="Tutup" style="position:absolute;right:18px;top:14px;">
            <span aria-hidden="true">&times;</span>
          </button>
          <div style="width:52px;height:52px;border-radius:50%;background:#fff7df;color:#f5a623;display:flex;align-items:center;justify-content:center;margin:4px auto 14px;font-size:22px;">
            <i class="far fa-bell"></i>
          </div>
          <h4 style="font-weight:800;margin-bottom:8px;">Notifikasi</h4>
          <p style="font-weight:700;margin-bottom:4px;color:#231e41;"><?= gk_h((string) ($firstNotification['title'] ?? '')) ?></p>
          <p style="color:#6f6f87;font-size:14px;margin-bottom:20px;"><?= gk_h((string) ($firstNotification['message'] ?? '')) ?></p>
          <a href="<?= gk_h((string) ($firstNotification['href'] ?? '#')) ?>" class="btn btn-block" style="background:#f5c332;color:#231e41;font-weight:700;border-radius:12px;padding:12px;">
            Lihat detail
          </a>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="gk-admin-toast" id="gk-admin-toast" hidden></div>

  <?php $gkJsVer = @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/js/go-kantin.js') ?: '20261212'; ?>
  <script src="/js/plugins/jquery.min.js"></script>
  <script src="/js/plugins/bootstrap.bundle.min.js"></script>
  <script src="/js/plugins/jquery.dataTables.min.js"></script>
  <script src="/js/plugins/dataTables.bootstrap4.min.js"></script>
  <script src="/js/go-kantin.js?v=<?= $gkJsVer ?>"></script>
  <script src="/js/gk-select.js?v=<?= $gkJsVer ?>"></script>
  <script src="/js/admin-datatable.js"></script>
  <script src="/js/admin.js"></script>
  <script src="/js/admin-menu.js?v=3"></script>
  <?php if ($showDashboardNotif && $firstNotification !== null && $activeNav !== 'dashboard'): ?>
    <script>
      $(function () { $('#gkLoginNotifModal').modal('show'); });
    </script>
  <?php endif; ?>
</body>

</html>