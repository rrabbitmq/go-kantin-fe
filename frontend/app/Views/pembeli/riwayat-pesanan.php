<?php
/**
 * @var array $orders
 */
?>
        <section class="gk-page-head">
          <h1>Riwayat Pesanan</h1>
          <p>Lihat pesanan aktif dan riwayat pengambilan kamu di kantin.</p>
        </section>

        <div class="gk-history-filters" id="gk-history-filters">
          <button type="button" class="gk-chip gk-active" data-filter="all">Semua</button>
          <button type="button" class="gk-chip" data-filter="unpaid">Belum Dibayar</button>
          <button type="button" class="gk-chip" data-filter="processing">Diproses</button>
          <button type="button" class="gk-chip" data-filter="ready">Siap Ambil</button>
          <button type="button" class="gk-chip" data-filter="done">Selesai</button>
        </div>

        <div class="gk-history-list">
          <?php foreach ($orders as $order): ?>
          <?php
            $rawStatus = strtolower(trim((string) ($order['status'] ?? '')));
            $payStatus = strtolower(trim((string) ($order['payment_status'] ?? 'pending')));

            $isUnpaidQris = !empty($order['snap_token'])
                && (($order['payment_method'] ?? '') === 'qris')
                && in_array($payStatus, ['pending', 'belum_bayar', 'menunggu_pembayaran'], true)
                && !in_array($rawStatus, ['dibayar', 'diproses', 'processing', 'siap_diambil', 'ready', 'selesai', 'done', 'dibatalkan', 'cancelled'], true);

            if ($isUnpaidQris || $rawStatus === '' || $rawStatus === 'menunggu_pembayaran' || $rawStatus === 'pending') {
                $status      = 'menunggu_pembayaran';
                $badgeClass  = 'gk-badge-danger';
                $badgeLabel  = 'Belum Dibayar';
                $badgeStyle  = 'background:#fee2e2;color:#b91c1c;';
                $filterGroup = 'unpaid';
            } else {
                $status      = gk_normalize_order_status($rawStatus);
                $badgeClass  = gk_order_badge_class($status);
                $badgeLabel  = gk_order_status_label($status);
                $badgeStyle  = '';
                $filterGroup = match ($status) {
                    'ready'             => 'ready',
                    'done', 'cancelled' => 'done',
                    default             => 'processing',
                };
            }

            $isFinished = in_array($status, ['done', 'cancelled'], true);
            $btnClass   = $isFinished ? 'gk-btn gk-btn-ghost' : 'gk-btn gk-btn-primary';
            $btnLabel   = $isFinished ? 'Lihat Detail' : 'Lihat Status';
          ?>
          <article class="gk-panel gk-history-card"
                   data-order-id="<?= gk_h($order['order_code']) ?>"
                   data-filter-group="<?= gk_h($filterGroup) ?>">
            <div class="gk-history-card-top">
              <div>
                <span class="gk-label">Nomor Pesanan</span>
                <strong class="gk-order-id gk-order-id-sm">#<?= gk_h($order['order_code']) ?></strong>
              </div>
              <span class="gk-badge <?= gk_h($badgeClass) ?>"<?= $badgeStyle !== '' ? ' style="' . $badgeStyle . '"' : '' ?>>
                <?= gk_h($badgeLabel) ?>
              </span>
            </div>
            <div class="gk-history-card-meta">
              <span><i class="far fa-calendar"></i> <?= gk_h(gk_format_order_datetime($order['created_at'])) ?></span>
              <span><i class="fas fa-utensils"></i> <?= (int) $order['menu_count'] ?> menu • <?= (int) $order['item_count'] ?> item</span>
            </div>
            <div class="gk-history-thumbs">
              <?php foreach ($order['thumbs'] as $thumb): ?>
              <img src="<?= gk_h($thumb) ?>" alt="">
              <?php endforeach; ?>
            </div>
            <div class="gk-history-card-foot">
              <div>
                <span class="gk-label">Total Pembayaran</span>
                <strong class="gk-history-total"><?= gk_h(gk_format_rupiah($order['total_amount'])) ?></strong>
              </div>
              <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <?php if ($isUnpaidQris): ?>
                  <button type="button"
                          class="gk-btn gk-btn-primary gk-btn-inline btn-bayar-snap"
                          data-order-id="<?= gk_h($order['order_code']) ?>"
                          data-snap-token="<?= gk_h($order['snap_token']) ?>"
                          data-snap-redirect="/user/status-pesanan.php?id=<?= (int) $order['id'] ?>">
                    Bayar Sekarang
                  </button>
                <?php endif; ?>
                <a href="/user/status-pesanan.php?id=<?= (int) $order['id'] ?>" class="<?= $isUnpaidQris ? 'gk-btn gk-btn-ghost' : $btnClass ?> gk-btn-inline"><?= gk_h($btnLabel) ?></a>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        </div>

        <script>
        (function () {
          var filterBar = document.getElementById('gk-history-filters');
          if (!filterBar) return;
          filterBar.addEventListener('click', function (e) {
            var chip = e.target.closest('.gk-chip');
            if (!chip) return;
            var target = chip.getAttribute('data-filter') || 'all';
            filterBar.querySelectorAll('.gk-chip').forEach(function (btn) {
              btn.classList.toggle('gk-active', btn === chip);
            });
            document.querySelectorAll('.gk-history-card').forEach(function (card) {
              var group = card.getAttribute('data-filter-group') || '';
              card.style.display = (target === 'all' || group === target) ? '' : 'none';
            });
          });
        })();
        </script>