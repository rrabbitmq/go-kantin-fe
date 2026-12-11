<?php
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Go Kantin';
$jamOperasional = $jamOperasional ?? gk_jam_operasional()['label'];

$navItems = [
    'beranda' => ['label' => 'Beranda', 'href' => '/'],
    'katalog' => ['label' => 'Katalog Menu', 'href' => '/katalog.php'],
    'faq' => ['label' => 'FAQ', 'href' => '/faq.php'],
];
?>

<header class="gk-topbar gk-guest-topbar">
    <div class="gk-topbar-left">
        <a href="/" class="gk-guest-brand">
            <img src="/img/ui/logo.svg" alt="">
            <span>Go Kantin</span>
        </a>

        <nav class="gk-guest-nav justify-content-center" aria-label="Menu landing">
            <?php foreach ($navItems as $key => $item): ?>
                <a
                    href="<?= gk_h($item['href']) ?>"
                    class="gk-guest-nav-link<?= $activeNav === $key ? ' is-active' : '' ?>">
                    <?= gk_h($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="gk-topbar-right">
        <span class="gk-topbar-hours">
            <i class="far fa-clock"></i>
            Jam Operasional:
            <strong><?= gk_h($jamOperasional) ?></strong>
        </span>

        <button
            type="button"
            class="gk-menu-toggle gk-guest-nav-toggle"
            aria-label="Buka menu"
            aria-expanded="false"
            aria-controls="gk-guest-nav-panel">
            <i class="fas fa-bars"></i>
        </button>

        <a href="/auth/login.php" class="gk-topbar-icon" aria-label="Login atau daftar" data-no-swup>
            <i class="fas fa-user"></i>
        </a>
    </div>
</header>

<div class="gk-guest-nav-panel" id="gk-guest-nav-panel" hidden>
    <?php foreach ($navItems as $key => $item): ?>
        <a
            href="<?= gk_h($item['href']) ?>"
            class="gk-guest-nav-panel-link<?= $activeNav === $key ? ' is-active' : '' ?>">
            <?= gk_h($item['label']) ?>
        </a>
    <?php endforeach; ?>
</div>
