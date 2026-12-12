<?php

use App\Core\View;

$contentView = $contentView ?? '';
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Go Kantin';
$jamOps = gk_jam_operasional();
$jamOperasional = $jamOps['label'];

View::partial('layouts/head', compact('pageTitle'));
?>
  <div class="sb-app gk-app gk-guest">
    <div class="sb-click-effect"></div>
    <div class="sb-load"></div>
    <div class="gk-main">
<?php View::partial('layouts/guest-topbar', compact(
    'activeNav',
    'pageTitle',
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
<?php View::partial('layouts/scripts-public'); ?>
