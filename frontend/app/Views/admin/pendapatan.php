<?php
/**
 * @var string $jenis
 * @var string $tanggal
 * @var string $bulan
 * @var array  $rasio
 * @var array  $ringkasan
 * @var array  $periode
 */
$jenis = $jenis ?? 'bulanan';
$tanggal = $tanggal ?? date('Y-m-d');
$bulan = $bulan ?? date('Y-m');
$rasio = $rasio ?? ['persen_pemasok' => 70, 'persen_stand' => 20, 'persen_platform' => 10];
$ringkasan = $ringkasan ?? [
    'omzet' => 0,
    'bagian_pemasok' => 0,
    'bagian_stand' => 0,
    'bagian_platform' => 0,
    'pemasok' => [],
    'mulai' => $tanggal,
    'selesai' => $tanggal,
];
$periode = $periode ?? [];
$statusLabel = [
    'draft' => 'Draft',
    'dikunci' => 'Terkunci',
    'dibayar' => 'Dibayar',
];
?>
<div class="gk-admin-page-head">
  <div>
    <h1>Pendapatan</h1>
    <p>Distribusi omzet harga jual ke pemasok, admin stand, dan platform. Hitung dari transaksi selesai.</p>
  </div>
</div>

<div class="gk-admin-card" style="margin-bottom:18px;">
  <h2 style="margin:0 0 12px;font-size:16px;">Rasio distribusi</h2>
  <form method="post" action="/admin/pendapatan.php" class="gk-admin-toolbar" style="align-items:flex-end;flex-wrap:wrap;gap:12px;">
    <?= gk_csrf_field() ?>
    <input type="hidden" name="action" value="simpan_rasio">
    <input type="hidden" name="jenis_periode" value="<?= gk_h($jenis) ?>">
    <input type="hidden" name="tanggal" value="<?= gk_h($tanggal) ?>">
    <input type="hidden" name="bulan" value="<?= gk_h($bulan) ?>">
    <label style="display:grid;gap:4px;font-size:13px;">
      <span>Pemasok (%)</span>
      <input class="gk-admin-select" type="number" name="persen_pemasok" min="0" max="100" step="0.01"
             value="<?= gk_h((string) $rasio['persen_pemasok']) ?>" required style="width:110px;">
    </label>
    <label style="display:grid;gap:4px;font-size:13px;">
      <span>Admin stand (%)</span>
      <input class="gk-admin-select" type="number" name="persen_stand" min="0" max="100" step="0.01"
             value="<?= gk_h((string) $rasio['persen_stand']) ?>" required style="width:110px;">
    </label>
    <label style="display:grid;gap:4px;font-size:13px;">
      <span>Platform (%)</span>
      <input class="gk-admin-select" type="number" name="persen_platform" min="0" max="100" step="0.01"
             value="<?= gk_h((string) $rasio['persen_platform']) ?>" required style="width:110px;">
    </label>
    <button type="submit" class="gk-btn gk-btn-primary">Simpan rasio</button>
  </form>
  <p class="gk-admin-stat-meta" style="margin-top:8px;">Total harus 100%. Perubahan berlaku untuk hitungan berikutnya.</p>
</div>

<div class="gk-admin-card" style="margin-bottom:18px;">
  <h2 style="margin:0 0 12px;font-size:16px;">Filter periode</h2>
  <form method="get" action="/admin/pendapatan.php" class="gk-admin-toolbar" style="align-items:flex-end;flex-wrap:wrap;gap:12px;">
    <label style="display:grid;gap:4px;font-size:13px;">
      <span>Jenis</span>
      <select name="jenis" id="gk-pendapatan-jenis" class="gk-admin-select" style="min-width:140px;">
        <option value="harian" <?= $jenis === 'harian' ? 'selected' : '' ?>>Harian</option>
        <option value="bulanan" <?= $jenis === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
      </select>
    </label>
    <label id="gk-pendapatan-tanggal-wrap" style="display:grid;gap:4px;font-size:13px;<?= $jenis === 'bulanan' ? 'display:none;' : '' ?>">
      <span>Tanggal</span>
      <input class="gk-admin-select" type="date" name="tanggal" value="<?= gk_h($tanggal) ?>">
    </label>
    <label id="gk-pendapatan-bulan-wrap" style="display:grid;gap:4px;font-size:13px;<?= $jenis === 'harian' ? 'display:none;' : '' ?>">
      <span>Bulan</span>
      <input class="gk-admin-select" type="month" name="bulan" value="<?= gk_h($bulan) ?>">
    </label>
    <button type="submit" class="gk-btn gk-btn-outline">Tampilkan</button>
  </form>
  <p class="gk-admin-stat-meta" style="margin-top:8px;">
    Rentang: <?= gk_h(($ringkasan['mulai'] ?? '') . ' s/d ' . ($ringkasan['selesai'] ?? '')) ?>
  </p>
</div>

<div class="gk-admin-stats">
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Omzet selesai</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['omzet'] ?? 0)) ?></span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Bagian pemasok (<?= gk_h((string) ($rasio['persen_pemasok'] ?? 0)) ?>%)</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['bagian_pemasok'] ?? 0)) ?></span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Bagian admin stand (<?= gk_h((string) ($rasio['persen_stand'] ?? 0)) ?>%)</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['bagian_stand'] ?? 0)) ?></span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Bagian platform (<?= gk_h((string) ($rasio['persen_platform'] ?? 0)) ?>%)</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['bagian_platform'] ?? 0)) ?></span>
  </div>
</div>

<div class="gk-admin-card" style="margin:18px 0;">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
    <h2 style="margin:0;font-size:16px;">Rincian per pemasok</h2>
    <form method="post" action="/admin/pendapatan.php">
      <?= gk_csrf_field() ?>
      <input type="hidden" name="action" value="kunci">
      <input type="hidden" name="jenis_periode" value="<?= gk_h($jenis) ?>">
      <input type="hidden" name="tanggal" value="<?= gk_h($tanggal) ?>">
      <input type="hidden" name="bulan" value="<?= gk_h($bulan) ?>">
      <button type="submit" class="gk-btn gk-btn-primary"
              onclick="return confirm('Kunci periode ini? Data akan disimpan sebagai settlement.');">
        Kunci periode
      </button>
    </form>
  </div>
  <div class="gk-admin-table-wrap">
    <table class="table table-striped table-hover w-100">
      <thead>
        <tr>
          <th>Pemasok</th>
          <th>Omzet</th>
          <th>Bagian</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach (($ringkasan['pemasok'] ?? []) as $row): ?>
          <tr>
            <td><?= gk_h($row['username'] ?? '-') ?></td>
            <td><?= gk_h(gk_format_rupiah($row['omzet_dasar'] ?? 0)) ?></td>
            <td><?= gk_h(gk_format_rupiah($row['nominal'] ?? 0)) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (($ringkasan['pemasok'] ?? []) === []): ?>
          <tr>
            <td colspan="3">Belum ada transaksi selesai pada periode ini.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="gk-admin-card">
  <h2 style="margin:0 0 12px;font-size:16px;">Riwayat periode</h2>
  <div class="gk-admin-table-wrap">
    <table class="table table-striped table-hover w-100">
      <thead>
        <tr>
          <th>Jenis</th>
          <th>Periode</th>
          <th>Omzet</th>
          <th>Pemasok</th>
          <th>Stand</th>
          <th>Platform</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($periode as $p): ?>
          <tr>
            <td><?= gk_h(ucfirst((string) ($p['jenis_periode'] ?? ''))) ?></td>
            <td>
              <?php if (($p['jenis_periode'] ?? '') === 'harian'): ?>
                <?= gk_h((string) ($p['mulai'] ?? '')) ?>
              <?php else: ?>
                <?= gk_h((string) ($p['mulai'] ?? '') . ' s/d ' . ($p['selesai'] ?? '')) ?>
              <?php endif; ?>
            </td>
            <td><?= gk_h(gk_format_rupiah($p['omzet'] ?? 0)) ?></td>
            <td><?= gk_h(gk_format_rupiah($p['bagian_pemasok'] ?? 0)) ?></td>
            <td><?= gk_h(gk_format_rupiah($p['bagian_stand'] ?? 0)) ?></td>
            <td><?= gk_h(gk_format_rupiah($p['bagian_platform'] ?? 0)) ?></td>
            <td>
              <span class="gk-admin-status-chip is-<?= ($p['status'] ?? '') === 'dibayar' ? 'selesai' : 'diproses' ?>">
                <?= gk_h($statusLabel[$p['status'] ?? ''] ?? (string) ($p['status'] ?? '')) ?>
              </span>
            </td>
            <td>
              <?php if (($p['status'] ?? '') === 'dikunci'): ?>
                <form method="post" action="/admin/pendapatan.php" style="display:inline;">
                  <?= gk_csrf_field() ?>
                  <input type="hidden" name="action" value="bayar">
                  <input type="hidden" name="id_periode" value="<?= (int) ($p['id_periode'] ?? 0) ?>">
                  <input type="hidden" name="jenis_periode" value="<?= gk_h($jenis) ?>">
                  <input type="hidden" name="tanggal" value="<?= gk_h($tanggal) ?>">
                  <input type="hidden" name="bulan" value="<?= gk_h($bulan) ?>">
                  <button type="submit" class="gk-btn gk-btn-outline gk-btn-sm"
                          onclick="return confirm('Tandai periode ini sudah dibayar?');">
                    Tandai dibayar
                  </button>
                </form>
              <?php else: ?>
                <span class="gk-admin-stat-meta">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if ($periode === []): ?>
          <tr>
            <td colspan="8">Belum ada periode yang dikunci.</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function () {
  var jenis = document.getElementById('gk-pendapatan-jenis');
  var tanggalWrap = document.getElementById('gk-pendapatan-tanggal-wrap');
  var bulanWrap = document.getElementById('gk-pendapatan-bulan-wrap');
  if (!jenis || !tanggalWrap || !bulanWrap) return;
  function sync() {
    var harian = jenis.value === 'harian';
    tanggalWrap.style.display = harian ? 'grid' : 'none';
    bulanWrap.style.display = harian ? 'none' : 'grid';
  }
  jenis.addEventListener('change', sync);
  sync();
})();
</script>
