<?php

/**
 * @var int         $menuCount
 * @var array       $queueDensity
 * @var array       $carousels
 */
use App\Core\View;

$queueDensity = $queueDensity ?? [
    'aktif' => 0,
    'kapasitas' => 20,
    'persen' => 0,
    'label' => 'Sepi',
    'slot_label' => '-',
];
$carousels = $carousels ?? [];
$queueTone = gk_queue_density_tone((string) $queueDensity['label']);
$queueBusy = in_array($queueTone, ['ramai', 'penuh'], true);

$heroSlides = [
    [
        'image' => '/img/gallery/1.jpg',
        'title' => 'Pesan makan tanpa antre panjang',
        'text' => 'Lihat menu, pantau antrian, lalu ambil saat pesanan siap.',
    ],
    [
        'image' => '/img/illustrations/interior.jpg',
        'title' => 'Katalog kantin selalu update',
        'text' => 'Jelajahi makanan, minuman, dan snack pilihan hari ini.',
    ],
    [
        'image' => '/img/gallery/4.jpg',
        'title' => 'Siap diambil di kantin',
        'text' => 'Login untuk pesan, checkout cepat, dan pantau status secara real-time.',
    ],
];
?>

<section class="gk-hero">
  <div class="swiper-container gk-hero-slider">
    <div class="swiper-wrapper">
      <?php foreach ($heroSlides as $slide): ?>
        <div class="swiper-slide">
          <div class="gk-hero-slide">
            <img src="<?= gk_h($slide['image']) ?>" alt="<?= gk_h($slide['title']) ?>">
            <div class="gk-hero-overlay">
              <div class="gk-hero-copy">
                <p class="gk-hero-eyebrow">Go Kantin</p>
                <h1><?= gk_h($slide['title']) ?></h1>
                <p><?= gk_h($slide['text']) ?></p>
                <div class="gk-hero-actions">
                  <a href="/katalog.php" class="gk-btn-primary">Lihat katalog</a>
                  <a href="/auth/login.php" class="gk-btn-ghost" data-no-swup>Login untuk pesan</a>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="gk-hero-nav">
      <button type="button" class="gk-hero-prev" aria-label="Slide sebelumnya">
        <i class="fas fa-arrow-left"></i>
      </button>
      <button type="button" class="gk-hero-next" aria-label="Slide berikutnya">
        <i class="fas fa-arrow-right"></i>
      </button>
    </div>
    <div class="swiper-pagination gk-hero-pagination"></div>
  </div>
</section>

<?php foreach ($carousels as $carousel): ?>
  <?php
  View::partial('landing/partials/menu-carousel', [
      'title' => (string) ($carousel['title'] ?? 'Menu'),
      'subtitle' => (string) ($carousel['subtitle'] ?? ''),
      'products' => $carousel['products'] ?? [],
      'moreHref' => (string) ($carousel['more_href'] ?? '/katalog.php'),
      'moreLabel' => (string) ($carousel['more_label'] ?? 'Selengkapnya'),
  ]);
  ?>
<?php endforeach; ?>
