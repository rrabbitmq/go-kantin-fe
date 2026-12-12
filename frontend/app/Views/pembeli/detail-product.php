<?php
/**
 * @var array|null $product
 * @var array      $related
 * @var int        $cartCount
 */

use App\Core\View;

$product = $product ?? null;
$related = $related ?? [];
$cartCount = (int) ($cartCount ?? 0);
$rawVariants = is_array($product['variants'] ?? null) ? $product['variants'] : [];
$defaultImg = (string) ($product['image_path'] ?? '');
$variants = array_map(static function (array $v) use ($defaultImg): array {
    $varImg = (string) ($v['gambar'] ?? $v['image'] ?? $v['image_path'] ?? '');
    $resolvedImg = $varImg !== '' ? $varImg : $defaultImg;
    $v['gambar'] = $resolvedImg;
    $v['image'] = $resolvedImg;
    return $v;
}, $rawVariants);
$firstVariant = $variants[0] ?? null;
$initialImg = $firstVariant ? (string) ($firstVariant['gambar'] ?? $defaultImg) : $defaultImg;
$stockTotal = (int) ($product['stock_total'] ?? 0);
$initialStock = $firstVariant ? (int) ($firstVariant['stock'] ?? $firstVariant['stok'] ?? $stockTotal) : $stockTotal;
$modalPayload = $product ? [
    'id' => (int) $product['id'],
    'name' => (string) $product['name'],
    'image' => $initialImg,
    'price' => (float) $product['price'],
    'variants' => $variants,
] : null;
$priceInt = $firstVariant
    ? (int) round((float) ($firstVariant['price'] ?? $firstVariant['harga'] ?? $product['price']))
    : ($product ? (int) round((float) $product['price']) : 0);
$priceFmt = number_format($priceInt, 0, ',', '.');
?>
<?php if (!$product): ?>
<section class="sb-p-90-90">
  <div class="container">
    <div class="gk-panel">
      <h2>Produk tidak ditemukan</h2>
      <p>ID produk tidak valid atau belum tersedia.</p>
      <a href="/user/menu.php" class="gk-btn-primary gk-btn-inline">Kembali ke Menu</a>
    </div>
  </div>
</section>
<?php else: ?>
<section class="sb-p-90-0 gk-product-detail">
  <div class="container">
    <div class="gk-product-detail-layout">
      <div class="gk-product-media">
        <img id="gk-detail-product-img" src="<?= gk_h($initialImg) ?>" alt="<?= gk_h($product['name']) ?>">
        <?php if (!empty($product['is_vegan'])): ?>
          <div class="gk-product-badge"><i class="fas fa-leaf"></i> Nabati</div>
        <?php endif; ?>
      </div>
      <div class="gk-product-info">
        <div class="gk-product-price-frame">
          <h1><?= gk_h($product['name']) ?></h1>
          <div class="gk-product-price"><sub>Rp</sub> <?= gk_h($priceFmt) ?></div>
        </div>

        <?php if (count($variants) > 1): ?>
          <div class="gk-detail-variants" style="margin:14px 0 18px;">
            <div style="font-size:13px;font-weight:700;color:#231e41;margin-bottom:8px;">Pilihan Varian:</div>
            <div style="display:flex;flex-wrap:wrap;gap:8px;">
              <?php foreach ($variants as $idx => $v): ?>
                <?php
                  $vHarga = (int) round((float) ($v['price'] ?? $v['harga'] ?? $priceInt));
                  $vStok = (int) ($v['stock'] ?? $v['stok'] ?? 0);
                  $vNama = (string) ($v['name'] ?? $v['nama'] ?? 'Varian');
                  $vImg = (string) ($v['gambar'] ?? $defaultImg);
                ?>
                <button
                  type="button"
                  class="gk-detail-variant-pill<?= $idx === 0 ? ' is-active' : '' ?>"
                  data-variant-img="<?= gk_h($vImg) ?>"
                  data-variant-price="<?= number_format($vHarga, 0, ',', '.') ?>"
                  data-variant-stock="<?= $vStok ?>"
                  style="padding:7px 14px;border-radius:999px;border:1.5px solid <?= $idx === 0 ? '#f5c332' : '#e5e6ec' ?>;background:<?= $idx === 0 ? '#fff9e6' : '#fff' ?>;font-size:13px;font-weight:600;color:#231e41;cursor:pointer;">
                  <?= gk_h($vNama) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <p class="gk-product-desc">
          <?= !empty($product['description'])
            ? gk_h((string) $product['description'])
            : 'Tidak ada deskripsi.' ?>
        </p>
        <div class="gk-product-actions">
          <p class="gk-stock-text<?= $initialStock <= 0 ? ' is-empty' : '' ?>">
            <i class="fas fa-box"></i>
            <?php if ($initialStock > 0): ?>
              Stok tersedia: <?= $initialStock ?>
            <?php else: ?>
              Stok habis
            <?php endif; ?>
          </p>
          <div class="gk-product-actions-right">
            <button
              type="button"
              class="gk-product-cart-btn"
              data-open-variant-modal
              data-product="<?= gk_h(json_encode($modalPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
              <?= $initialStock <= 0 ? 'disabled' : '' ?>>
              <span class="gk-product-cart-icon">
                <i class="fas fa-plus"></i>
              </span>
              <span>Tambahkan</span>
            </button>
            <a href="/user/cart.php" class="gk-product-cart-link" aria-label="Buka keranjang">
              <i class="fas fa-shopping-cart"></i>
              <?php if ($cartCount > 0): ?>
                <span class="gk-product-cart-badge"><?= $cartCount ?></span>
              <?php endif; ?>
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="sb-short-menu sb-p-0-90">
  <div class="container">
    <div class="sb-group-title sb-mb-30">
      <div class="sb-left sb-mb-30">
        <h2 class="sb-cate-title sb-mb-30">Menu Lainnya</h2>
        <p class="sb-text">Rekomendasi menu lain untukmu</p>
      </div>
      <div class="sb-right sb-mb-30">
        <div class="sb-slider-nav">
          <div class="sb-prev-btn sb-short-menu-prev"><i class="fas fa-arrow-left"></i></div>
          <div class="sb-next-btn sb-short-menu-next"><i class="fas fa-arrow-right"></i></div>
        </div>
      </div>
    </div>
    <div class="swiper-container sb-short-menu-slider-4i">
      <div class="swiper-wrapper">
        <?php foreach ($related as $item): ?>
          <div class="swiper-slide">
            <a href="/user/detail-product.php?id=<?= (int) $item['id'] ?>" class="gk-product-card">
              <div class="gk-thumb"><img src="<?= gk_h($item['image_path']) ?>" alt="<?= gk_h($item['name']) ?>"></div>
              <div class="gk-body">
                <h3><?= gk_h($item['name']) ?></h3>
                <div class="gk-cat"><?= gk_h($item['category_name']) ?></div>
                <div class="gk-row">
                  <div class="gk-price"><?= gk_h(gk_format_rupiah($item['price'])) ?></div>
                  <span class="gk-add-btn"><i class="fas fa-plus"></i> <span>Tambah</span></span>
                </div>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php View::partial('pembeli/partials/variant-modal'); ?>
<script>
document.addEventListener('click', function (e) {
  var pill = e.target.closest('.gk-detail-variant-pill');
  if (!pill) return;

  document.querySelectorAll('.gk-detail-variant-pill').forEach(function (el) {
    el.classList.remove('is-active');
    el.style.borderColor = '#e5e6ec';
    el.style.background = '#fff';
  });
  pill.classList.add('is-active');
  pill.style.borderColor = '#f5c332';
  pill.style.background = '#fff9e6';

  var mainImg = document.getElementById('gk-detail-product-img');
  var newImg = pill.getAttribute('data-variant-img');
  if (mainImg && newImg) {
    mainImg.src = newImg;
  }

  var priceEl = document.querySelector('.gk-product-price');
  var newPrice = pill.getAttribute('data-variant-price');
  if (priceEl && newPrice) {
    priceEl.innerHTML = '<sub>Rp</sub> ' + newPrice;
  }

  var stockEl = document.querySelector('.gk-stock-text');
  var addBtn = document.querySelector('[data-open-variant-modal]');
  var newStock = parseInt(pill.getAttribute('data-variant-stock') || '0', 10);
  if (stockEl) {
    if (newStock > 0) {
      stockEl.classList.remove('is-empty');
      stockEl.innerHTML = '<i class="fas fa-box"></i> Stok tersedia: ' + newStock;
    } else {
      stockEl.classList.add('is-empty');
      stockEl.innerHTML = '<i class="fas fa-box"></i> Stok habis';
    }
  }
  if (addBtn) {
    addBtn.disabled = newStock <= 0;
  }
});
</script>
<?php endif; ?>