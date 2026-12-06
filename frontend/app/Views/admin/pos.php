<?php
/** @var array $products */
/** @var string $receiptNo */
/** @var bool $canOperatePos */
$canOperatePos = (bool) ($canOperatePos ?? true);
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Kasir POS &amp; Scan QR</h1>
            <p><?= $canOperatePos
              ? 'Transaksi walk-in dan validasi tiket self pick-up mahasiswa.'
              : 'Mode lihat saja: katalog POS seluruh kantin. Transaksi dilakukan oleh admin stand.' ?></p>
          </div>
        </div>

        <?php if (!$canOperatePos): ?>
          <div class="gk-admin-card" style="margin-bottom:16px;border-color:#fde68a;background:#fffbeb;">
            <strong>Super Admin — hanya melihat katalog</strong>
            <p class="sub" style="margin:6px 0 0;">Tombol transaksi, scan tiket, dan simpan nota dinonaktifkan.</p>
          </div>
        <?php endif; ?>

        <?php if ($canOperatePos): ?>
        <div class="gk-admin-card gk-admin-scan-bar">
          <div style="flex:1;min-width:220px;">
            <strong>Validasi Cepat Tiket QR Self Pick-Up</strong>
            <div class="sub" style="font-size:12px;color:#6b7280;">Masukkan nomor tiket / scan QR pesanan online</div>
          </div>
          <input type="text" id="gk-qr-input" class="gk-admin-input" placeholder="Contoh: ABC-123-XYZ atau A-014">
          <button type="button" class="gk-admin-btn" id="gk-scan-qr">
            <i class="fas fa-qrcode"></i> Scan / Verifikasi QR Pick-Up
          </button>
        </div>
        <?php endif; ?>

        <div class="gk-admin-pos">
          <div>
            <div class="gk-admin-toolbar">
              <div class="gk-admin-pills">
                <button type="button" class="gk-admin-pill is-active" data-pos-category="Semua">Semua</button>
                <button type="button" class="gk-admin-pill" data-pos-category="Makanan">Makanan</button>
                <button type="button" class="gk-admin-pill" data-pos-category="Minuman">Minuman</button>
                <button type="button" class="gk-admin-pill" data-pos-category="Snack">Snack</button>
              </div>
              <input type="search" id="gk-pos-search" class="gk-admin-input" placeholder="Cari menu...">
            </div>

            <div class="gk-admin-product-grid">
              <?php if (!$products): ?>
                <p class="sub">Belum ada menu aktif untuk POS.</p>
              <?php endif; ?>
              <?php foreach ($products as $p): ?>
              <?php
                $varianId = (int) ($p['id_varian'] ?? $p['id'] ?? 0);
                $disabled = !$canOperatePos || (int) ($p['stok'] ?? 0) <= 0 || $varianId < 1;
              ?>
              <article
                class="gk-admin-product-card<?= $disabled ? ' is-disabled' : '' ?>"
                data-kategori="<?= gk_h($p['kategori'] ?? '') ?>"
                data-nama="<?= gk_h($p['nama'] ?? '') ?>">
                <img src="<?= gk_h($p['gambar'] ?? '/img/menu/1.jpg') ?>" alt="<?= gk_h($p['nama'] ?? '') ?>">
                <div class="gk-admin-product-body">
                  <strong><?= gk_h($p['nama'] ?? '') ?></strong>
                  <span class="meta"><?= gk_h($p['kategori'] ?? '') ?> · Stok: <?= (int) ($p['stok'] ?? 0) ?></span>
                  <span class="price"><?= gk_h(gk_format_rupiah($p['harga'] ?? 0)) ?></span>
                  <?php if ($canOperatePos): ?>
                  <button
                    type="button"
                    class="gk-admin-btn gk-admin-btn-outline gk-admin-btn-sm"
                    data-add-pos
                    data-id="<?= $varianId ?>"
                    data-nama="<?= gk_h($p['nama'] ?? '') ?>"
                    data-harga="<?= (int) ($p['harga'] ?? 0) ?>"
                    <?= $disabled ? 'disabled' : '' ?>>
                    + Tambah ke Nota POS
                  </button>
                  <?php endif; ?>
                </div>
              </article>
              <?php endforeach; ?>
            </div>
          </div>

          <?php if ($canOperatePos): ?>
          <aside class="gk-admin-receipt">
            <h2>Nota Kasir POS</h2>
            <div class="sub">No. <?= gk_h($receiptNo) ?></div>
            <ul class="gk-admin-cart-list" id="gk-pos-cart"></ul>
            <div id="gk-pos-empty" class="sub">Belum ada item di nota.</div>

            <div class="gk-admin-pay-toggle">
              <button type="button" class="is-active" data-pay="tunai">Tunai (Cash)</button>
              <button type="button" data-pay="qris">QRIS Statis</button>
            </div>

            <div id="gk-cash-fields">
              <label for="gk-uang-diterima" style="font-size:13px;font-weight:600;">Uang Diterima</label>
              <input type="number" id="gk-uang-diterima" class="gk-admin-input" placeholder="0" min="0" step="500">
              <div class="gk-admin-quick-cash">
                <button type="button" data-cash-quick="pas">Uang Pas</button>
                <button type="button" data-cash-quick="20000">Rp20.000</button>
                <button type="button" data-cash-quick="50000">Rp50.000</button>
              </div>
              <div class="gk-admin-change">Kembalian: <span id="gk-pos-change">Rp0</span></div>
            </div>

            <div class="gk-admin-bill-total">Total: <span id="gk-pos-total">Rp0</span></div>
            <button type="button" class="gk-admin-btn gk-admin-btn-block" id="gk-pos-save">
              Simpan Transaksi POS &amp; Cetak Nota
            </button>
          </aside>
          <?php endif; ?>
        </div>

        <div class="modal fade" id="gk-qr-modal" tabindex="-1" role="dialog" aria-labelledby="gk-qr-title" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="gk-qr-title">Hasil Pemindai Tiket QR</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                  <span aria-hidden="true">&times;</span>
                </button>
              </div>
              <div class="modal-body">
                <div id="gk-qr-status" class="gk-admin-status is-open" style="margin-bottom:12px;">
                  <strong id="gk-qr-heading">Memuat tiket…</strong>
                  <span id="gk-qr-meta"></span>
                </div>
                <div class="gk-admin-order-items" id="gk-qr-items"></div>
              </div>
              <div class="modal-footer">
                <button type="button" class="gk-admin-btn gk-admin-btn-ghost" data-dismiss="modal">Batal</button>
                <button type="button" class="gk-admin-btn" id="gk-qr-handover" hidden>Serahkan / Selesai</button>
              </div>
            </div>
          </div>
        </div>
