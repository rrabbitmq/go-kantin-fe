<?php
/** @var array $products */
/** @var array $categories */
/** @var bool $canManageMenu */
$canManageMenu = (bool) ($canManageMenu ?? false);

$penjualList = [];
if (!$canManageMenu) {
    foreach ($products as $item) {
        $namaPenjual = trim((string) ($item['pemasok'] ?? ''));
        if ($namaPenjual !== '' && $namaPenjual !== '-' && !in_array($namaPenjual, $penjualList, true)) {
            $penjualList[] = $namaPenjual;
        }
    }
    sort($penjualList);
}
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Manajemen Menu &amp; Stok</h1>
            <p><?= $canManageMenu
              ? 'Kelola katalog produk, varian, harga, stok, dan status tampil di POS / pembeli.'
              : 'Lihat katalog produk seluruh penjual. Anda tidak memiliki izin mengubah menu.' ?></p>
          </div>
          <?php if ($canManageMenu): ?>
          <button type="button" class="gk-btn gk-btn-primary" id="btn-tambah-produk">
            <i class="fas fa-plus"></i> Tambah Menu
          </button>
          <?php endif; ?>
        </div>

        <div class="gk-admin-toolbar">
          <select id="filter-produk-kategori" class="gk-admin-select">
            <option value="all">Semua kategori</option>
            <?php foreach ($categories as $cat): ?>
            <option value="<?= gk_h($cat['name']) ?>"><?= gk_h($cat['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <select id="filter-produk-status" class="gk-admin-select">
            <option value="all">Semua status</option>
            <option value="aktif">Aktif</option>
            <option value="habis">Habis</option>
            <option value="nonaktif">Nonaktif</option>
          </select>
          <?php if (!$canManageMenu && $penjualList !== []): ?>
          <select id="filter-produk-penjual" class="gk-admin-select">
            <option value="all">Semua penjual</option>
            <?php foreach ($penjualList as $pName): ?>
            <option value="<?= gk_h($pName) ?>"><?= gk_h($pName) ?></option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
        </div>

        <div class="gk-admin-table-wrap">
          <table id="dt-produk" class="table table-striped table-hover w-100">
            <thead>
              <tr>
                <th>Foto</th>
                <th>Nama</th>
                <th>Kategori</th>
                <th>Varian</th>
                <th>Harga</th>
                <th>Stok</th>
                <th>Status</th>
                <?php if (!$canManageMenu): ?>
                <th>Penjual</th>
                <?php endif; ?>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($products as $p): ?>
              <?php
                $variants = is_array($p['variants'] ?? null) ? $p['variants'] : [];
                $variantsJson = json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
              ?>
              <tr>
                <td>
                  <img class="gk-admin-thumb" src="<?= gk_h($p['gambar']) ?>" alt="">
                </td>
                <td><?= gk_h($p['nama']) ?></td>
                <td><?= gk_h($p['kategori']) ?></td>
                <td><?= (int) $p['varian'] ?></td>
                <td data-order="<?= (int) $p['harga'] ?>"><?= gk_h(gk_format_rupiah($p['harga'])) ?></td>
                <td data-order="<?= (int) $p['stok'] ?>"><?= (int) $p['stok'] ?></td>
                <td data-search="<?= gk_h($p['status']) ?>">
                  <span class="gk-admin-status-chip is-<?= $p['status'] === 'aktif' ? 'siap_diambil' : ($p['status'] === 'habis' ? 'menunggu_pembayaran' : 'dibatalkan') ?>">
                    <?= gk_h($p['status']) ?>
                  </span>
                </td>
                <?php if (!$canManageMenu): ?>
                <td><?= gk_h($p['pemasok'] ?? '-') ?></td>
                <?php endif; ?>
                <td>
                  <?php if ($canManageMenu): ?>
                  <div class="gk-admin-actions">
                    <button
                      type="button"
                      class="gk-btn gk-btn-ghost gk-btn-sm"
                      data-edit-product
                      data-id="<?= (int) $p['id'] ?>"
                      data-nama="<?= gk_h($p['nama']) ?>"
                      data-kategori-id="<?= (int) ($p['kategori_id'] ?? 0) ?>"
                      data-status="<?= gk_h($p['status']) ?>"
                      data-deskripsi="<?= gk_h($p['deskripsi']) ?>"
                      data-gambar="<?= gk_h($p['gambar']) ?>"
                      data-variants="<?= gk_h((string) $variantsJson) ?>">
                      Edit
                    </button>
                    <?php if ($variants !== []): ?>
                    <button
                      type="button"
                      class="gk-btn gk-btn-outline gk-btn-sm"
                      data-adjust-stock
                      data-nama="<?= gk_h($p['nama']) ?>"
                      data-variants="<?= gk_h((string) $variantsJson) ?>">
                      Stok
                    </button>
                    <?php endif; ?>
                    <?php if ($p['status'] !== 'nonaktif'): ?>
                    <form method="post" action="/admin/menu.php" style="display:inline"
                          onsubmit="return confirm('Nonaktifkan menu ini? Menu tidak akan tampil untuk pembeli.');">
                      <input type="hidden" name="aksi" value="nonaktif">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <button type="submit" class="gk-btn gk-btn-outline gk-btn-sm">Nonaktifkan</button>
                    </form>
                    <?php endif; ?>
                  </div>
                  <?php else: ?>
                  <span class="text-muted">Hanya lihat</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="modal fade" id="modal-produk" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog modal-lg" role="document">
            <form class="modal-content" method="post" action="/admin/menu.php" enctype="multipart/form-data" id="form-produk">
              <input type="hidden" name="aksi" value="simpan">
              <input type="hidden" name="id" id="form-produk-id" value="">
              <input type="hidden" name="varian_json" id="form-produk-varian-json" value="[]">
              <div class="modal-header">
                <h5 class="modal-title" id="modal-produk-title">Tambah Menu</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
              </div>
              <div class="modal-body">
                <div class="gk-admin-form-grid">
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-produk-nama">Nama produk</label>
                    <input type="text" id="form-produk-nama" name="nama" class="gk-admin-input" maxlength="150" required>
                  </div>
                  <div class="gk-admin-field">
                    <label for="form-produk-kategori">Kategori</label>
                    <select id="form-produk-kategori" name="id_kategori" class="gk-admin-select" required>
                      <?php foreach ($categories as $cat): ?>
                      <option value="<?= (int) $cat['id'] ?>"><?= gk_h($cat['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="gk-admin-field">
                    <label for="form-produk-status">Status</label>
                    <select id="form-produk-status" name="status" class="gk-admin-select">
                      <option value="aktif">aktif</option>
                      <option value="habis">habis</option>
                      <option value="nonaktif">nonaktif</option>
                    </select>
                  </div>
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-produk-deskripsi">Deskripsi (opsional)</label>
                    <textarea id="form-produk-deskripsi" name="deskripsi" class="gk-admin-input" rows="2" maxlength="1000"></textarea>
                  </div>
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <div class="gk-admin-varian-head">
                      <label>Varian (nama, harga, stok, foto)</label>
                      <button type="button" class="gk-btn gk-btn-outline gk-btn-sm" id="btn-tambah-varian">
                        <i class="fas fa-plus"></i> Tambah varian
                      </button>
                    </div>
                    <div id="form-produk-varian-list" class="gk-admin-varian-list"></div>
                    <p class="gk-admin-hint">Minimal 1 varian. Hapus dari form = nonaktifkan varian (riwayat transaksi tetap aman).</p>
                  </div>
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-produk-gambar">Gambar Utama Produk opsioanl jika setiap varian diberi foto (JPG/JPEG/PNG/WEBP maks 2 MB)</label>
                    <input type="file" id="form-produk-gambar" name="gambar" class="gk-admin-input" accept="image/jpeg,image/png,image/webp">
                    <img id="form-produk-preview" src="" alt="Pratinjau gambar" style="display:none;margin-top:10px;max-width:140px;border-radius:10px;">
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="gk-btn gk-btn-ghost" data-dismiss="modal">Batal</button>
                <button type="submit" class="gk-btn gk-btn-primary">Simpan</button>
              </div>
            </form>
          </div>
        </div>

        <div class="modal fade" id="modal-stok" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <form class="modal-content" method="post" action="/admin/menu.php">
              <input type="hidden" name="aksi" value="stok">
              <div class="modal-header">
                <h5 class="modal-title">Sesuaikan Stok</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
              </div>
              <div class="modal-body">
                <div class="gk-admin-field" style="margin-bottom:12px;">
                  <label for="form-stok-nama">Produk</label>
                  <input type="text" id="form-stok-nama" class="gk-admin-input" readonly>
                </div>
                <div class="gk-admin-form-grid">
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-stok-varian">Varian</label>
                    <select id="form-stok-varian" name="id_varian" class="gk-admin-select" required></select>
                  </div>
                  <div class="gk-admin-field">
                    <label for="form-stok-jenis">Jenis</label>
                    <select id="form-stok-jenis" name="jenis" class="gk-admin-select">
                      <option value="masuk">masuk (tambah stok)</option>
                      <option value="keluar">keluar (kurangi stok)</option>
                      <option value="penyesuaian">penyesuaian (atur stok menjadi jumlah ini)</option>
                    </select>
                  </div>
                  <div class="gk-admin-field">
                    <label for="form-stok-jumlah">Jumlah</label>
                    <input type="number" id="form-stok-jumlah" name="jumlah" class="gk-admin-input" min="0" value="1" required>
                  </div>
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-stok-keterangan">Keterangan (opsional)</label>
                    <input type="text" id="form-stok-keterangan" name="keterangan" class="gk-admin-input" maxlength="255" placeholder="Contoh: restock pagi, barang rusak">
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="gk-btn gk-btn-ghost" data-dismiss="modal">Batal</button>
                <button type="submit" class="gk-btn gk-btn-primary">Terapkan</button>
              </div>
            </form>
          </div>
        </div>