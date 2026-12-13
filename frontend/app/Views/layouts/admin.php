<?php

/** @var string $contentView */

use App\Core\Auth;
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
$standMeta['jam'] = $jamOps['label'];
$standMeta['status_buka'] = $jamOps['status_buka'];
$activeNav = $activeNav ?? '';
$queueBadge = (int) ($queueBadge ?? 0);
$pageTitle = $pageTitle ?? 'Go Kantin POS';
$jamOperasional = $standMeta['jam'] ?? $jamOps['label'];
$notifications = $notifications ?? [];
$notifCount = (int) ($notifCount ?? count($notifications));
$firstNotification = $firstNotification ?? null;
$showDashboardNotif = (bool) ($showDashboardNotif ?? false);
$apiToken = Auth::token() ?? '';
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
  <div id="gk-session-meta"
       hidden
       data-api-base="https://api.go-kantin.id"
       data-api-token="<?= gk_h($apiToken) ?>"
       data-scope="admin"></div>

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
      <?php View::partial('layouts/footer'); ?>
    </div>
  </div>

  <?php
  if ($activeNav !== 'dashboard' && $activeNav !== 'dashboard-super') {
      View::partial('layouts/partials/notif-modal', compact('showDashboardNotif', 'firstNotification'));
  }
  ?>

  <div class="gk-admin-toast" id="gk-admin-toast" hidden></div>

  <?php
  $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
  $gkJsVer = @filemtime($docRoot . '/js/go-kantin.js') ?: '20261213';
  $adminJsVer = @filemtime($docRoot . '/js/admin.js') ?: '20261213';
  ?>
  <script src="/js/plugins/jquery.min.js"></script>
  <script src="/js/plugins/bootstrap.bundle.min.js"></script>
  <script src="/js/plugins/jquery.dataTables.min.js"></script>
  <script src="/js/plugins/dataTables.bootstrap4.min.js"></script>
  <script src="/js/go-kantin.js?v=<?= $gkJsVer ?>"></script>
  <script src="/js/gk-select.js?v=<?= $gkJsVer ?>"></script>
  <script src="/js/admin-datatable.js?v=<?= $adminJsVer ?>"></script>
  <script src="/js/admin.js?v=<?= $adminJsVer ?>"></script>
  <script src="/js/admin-menu.js?v=3"></script>
</body>

</html>