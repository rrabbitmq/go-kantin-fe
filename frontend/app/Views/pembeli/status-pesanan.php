<?php
/**
 * @var array|null $order
 * @var array $items
 * @var array $statusSteps
 * @var array $statusOrder
 * @var int $currentIndex
 */
?>
        <section class="gk-page-head">
          <h1>Status Pesanan</h1>
          <p>Pantau proses pesanan dan informasi pengambilan kamu.</p>
        </section>

        <?php if (!$order): ?>
        <div class="gk-panel">
          <h2>Pesanan tidak ditemukan</h2>
          <p>ID pesanan tidak valid.</p>
          <a href="/user/riwayat-pesanan.php" class="gk-btn gk-btn-primary gk-btn-inline">Lihat Riwayat</a>
        </div>
        <?php else: ?>
        <?php
          $rawStatus = strtolower(trim((string) ($order['status'] ?? '')));
          $payStatus = strtolower(trim((string) ($order['payment_status'] ?? 'pending')));

          $isUnpaidQris = !empty($order['snap_token'])
              && (($order['payment_method'] ?? '') === 'qris')
              && in_array($payStatus, ['pending', 'belum_bayar', 'menunggu_pembayaran'], true)
              && !in_array($rawStatus, ['dibayar', 'diproses', 'processing', 'siap_diambil', 'ready', 'selesai', 'done', 'dibatalkan', 'cancelled'], true);

          if ($isUnpaidQris || $rawStatus === '' || $rawStatus === 'menunggu_pembayaran' || $rawStatus === 'pending') {
              $orderStatus  = 'menunggu_pembayaran';
              $currentIndex = 0;
              $badgeClass   = 'gk-badge-danger';
              $badgeLabel   = 'Belum Dibayar';
              $badgeStyle   = 'background:#fee2e2;color:#b91c1c;';
          } else {
              $orderStatus  = gk_normalize_order_status($rawStatus);
              $currentIndex = gk_order_step_index($orderStatus);
              $badgeClass   = gk_order_badge_class($orderStatus);
              $badgeLabel   = gk_order_status_label($orderStatus);
              $badgeStyle   = '';
          }

          $autoSnapToken = $_SESSION['auto_snap_token'] ?? (!empty($_GET['pay']) ? ($order['snap_token'] ?? '') : '');
          if (!empty($_SESSION['auto_snap_token'])) {
              unset($_SESSION['auto_snap_token']);
          }
        ?>
        <?php if ($isUnpaidQris && $autoSnapToken !== ''): ?>
          <div data-auto-snap-token="<?= gk_h($autoSnapToken) ?>"
               data-order-id="<?= gk_h($order['order_code']) ?>"
               data-snap-redirect="/user/status-pesanan.php?id=<?= (int) $order['id'] ?>" hidden></div>
        <?php endif; ?>

        <div class="gk-panel gk-order-hero">
          <div class="gk-order-hero-left">
            <span class="gk-label">Nomor Pesanan</span>
            <strong class="gk-order-id">#<?= gk_h($order['order_code']) ?></strong>
            <span class="gk-badge <?= gk_h($badgeClass) ?>"<?= $badgeStyle !== '' ? ' style="' . $badgeStyle . '"' : '' ?>>
              <?= gk_h($badgeLabel) ?>
            </span>
          </div>
          <div class="gk-order-eta-box">
            <div class="gk-order-eta-icon"><i class="far fa-clock"></i></div>
            <div>
              <span class="gk-label">Estimasi Siap Ambil</span>
              <strong>
                <?php if ($orderStatus === 'cancelled'): ?>
                  Dibatalkan
                <?php elseif ($orderStatus === 'done'): ?>
                  Selesai
                <?php elseif ($orderStatus === 'ready'): ?>
                  Siap diambil
                <?php elseif ($orderStatus === 'menunggu_pembayaran'): ?>
                  Menunggu pembayaran
                <?php else: ?>
                  <?= (int) ($order['eta_minutes'] ?? 15) ?> Menit lagi
                <?php endif; ?>
              </strong>
            </div>
          </div>
        </div>

        <div class="gk-panel gk-stepper-card">
          <ol class="gk-stepper">
            <?php foreach ($statusOrder as $i => $key): ?>
            <?php
              $step = $statusSteps[$key];
              $class = '';
              if ($currentIndex < 0) {
                  $step['desc'] = 'Dibatalkan';
              } elseif ($i < $currentIndex) {
                  $class = 'gk-done';
                  $step['desc'] = match ($key) {
                      'received'   => 'Pesanan diterima',
                      'processing' => 'Selesai diproses',
                      'ready'      => 'Siap diambil',
                      default      => 'Selesai',
                  };
              } elseif ($i === $currentIndex) {
                  $class = 'gk-current';
                  $step['desc'] = match ($key) {
                      'received'   => $orderStatus === 'menunggu_pembayaran' ? 'Menunggu pembayaran' : 'Pesanan diterima',
                      'processing' => 'Sedang diproses',
                      'ready'      => 'Siap diambil',
                      'done'       => 'Pesanan selesai',
                      default      => $step['desc'],
                  };
              }
            ?>
            <li class="gk-step <?= $class ?>">
              <span class="gk-step-dot"><i class="<?= gk_h($step['icon']) ?>"></i></span>
              <span class="gk-step-title"><?= gk_h($step['title']) ?></span>
              <span class="gk-step-desc"><?= gk_h($step['desc']) ?></span>
            </li>
            <?php endforeach; ?>
          </ol>
        </div>

        <div class="gk-status-grid">
          <div class="gk-status-main">
            <div class="gk-panel">
              <div class="gk-panel-head">
                <h2>Detail Item</h2>
              </div>
              <div class="gk-order-items">
                <?php foreach ($items as $item): ?>
                <div class="gk-order-item">
                  <div class="gk-order-item-thumb">
                    <img src="<?= gk_h($item['image_path']) ?>" alt="<?= gk_h($item['product_name']) ?>">
                  </div>
                  <div class="gk-order-item-body">
                    <strong><?= gk_h($item['product_name']) ?></strong>
                    <span>
                      <?= (int) $item['quantity'] ?> item
                      <?php if (!empty($item['note'])): ?>
                        • <?= gk_h($item['note']) ?>
                      <?php endif; ?>
                    </span>
                  </div>
                  <div class="gk-order-item-price"><?= gk_h(gk_format_rupiah($item['unit_price'] * $item['quantity'])) ?></div>
                </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="gk-panel">
              <div class="gk-panel-head">
                <h2>Metode Pengambilan</h2>
              </div>
              <div class="gk-pickup-row">
                <div class="gk-pickup-icon"><i class="fas fa-store"></i></div>
                <div class="gk-pickup-meta">
                  <strong><?= gk_h($order['pickup_label']) ?></strong>
                  <span><?= gk_h($order['pickup_location']) ?></span>
                </div>
                <span class="gk-badge gk-badge-accent">Pengambilan</span>
              </div>
            </div>
          </div>

          <aside class="gk-panel gk-status-summary">
            <div class="gk-panel-head">
              <h2>Ringkasan Pesanan</h2>
            </div>
            <div class="gk-summary-line">
              <span><?= (int) $order['menu_count'] ?> menu • <?= (int) $order['item_count'] ?> item</span>
              <span></span>
            </div>
            <div class="gk-summary-line">
              <span>Subtotal</span>
              <span><?= gk_h(gk_format_rupiah($order['total_amount'])) ?></span>
            </div>
            <div class="gk-summary-total gk-summary-total-accent">
              <span>Total Pembayaran</span>
              <span><?= gk_h(gk_format_rupiah($order['total_amount'])) ?></span>
            </div>
            <?php if ($isUnpaidQris): ?>
            <button type="button"
                    class="gk-btn gk-btn-primary gk-btn-lg btn-bayar-snap"
                    data-order-id="<?= gk_h($order['order_code']) ?>"
                    data-snap-token="<?= gk_h($order['snap_token']) ?>"
                    data-snap-redirect="/user/status-pesanan.php?id=<?= (int) $order['id'] ?>"
                    style="margin-bottom: 10px; width: 100%;">
              Bayar Sekarang
            </button>
            <?php endif; ?>
            <a href="/user/riwayat-pesanan.php" class="gk-btn gk-btn-primary gk-btn-lg">Lihat Riwayat Pesanan</a>
          </aside>
        </div>
        <?php endif; ?>