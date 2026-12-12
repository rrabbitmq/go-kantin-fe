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
$rasio = $rasio ?? ['persen_pemasok' => 70, 'persen_kantin' => 30, 'persen_stand' => 0, 'persen_platform' => 30];
$ringkasan = $ringkasan ?? [
    'omzet' => 0,
    'bagian_pemasok' => 0,
    'bagian_kantin' => 0,
    'bagian_stand' => 0,
    'bagian_platform' => 0,
    'pemasok' => [],
    'mulai' => $tanggal,
    'selesai' => $tanggal,
];
$persenPemasok = (float) ($rasio['persen_pemasok'] ?? 70);
$persenKantin = (float) ($rasio['persen_kantin'] ?? ((float) ($rasio['persen_stand'] ?? 0) + (float) ($rasio['persen_platform'] ?? 30)));
$bagianKantin = (float) ($ringkasan['bagian_kantin'] ?? ((float) ($ringkasan['bagian_stand'] ?? 0) + (float) ($ringkasan['bagian_platform'] ?? 0)));
$periode = $periode ?? [];
$pemasokRows = $ringkasan['pemasok'] ?? [];
$jumlahPemasok = count($pemasokRows);
$statusLabel = [
    'draft' => 'Draft',
    'dikunci' => 'Terkunci',
    'dibayar' => 'Dibayar',
];

$bulanNama = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$bulanPendek = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
    7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

$mulai = (string) ($ringkasan['mulai'] ?? $tanggal);
$selesai = (string) ($ringkasan['selesai'] ?? $tanggal);
$mulaiTs = strtotime($mulai) ?: time();
$selesaiTs = strtotime($selesai) ?: time();

if ($jenis === 'bulanan') {
    $labelPeriode = ($bulanNama[(int) date('n', $mulaiTs)] ?? '') . ' ' . date('Y', $mulaiTs);
    $labelRentang = date('d', $mulaiTs) . '–' . date('d', $selesaiTs) . ' ' . ($bulanPendek[(int) date('n', $mulaiTs)] ?? '') . ' ' . date('Y', $mulaiTs);
    $prevBulan = date('Y-m', strtotime($bulan . '-01 -1 month') ?: time());
    $nextBulan = date('Y-m', strtotime($bulan . '-01 +1 month') ?: time());
    $prevUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'bulanan', 'bulan' => $prevBulan]);
    $nextUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'bulanan', 'bulan' => $nextBulan]);
} elseif ($jenis === 'mingguan') {
    $labelPeriode = 'Minggu ' . date('d', $mulaiTs) . '–' . date('d', $selesaiTs) . ' ' . ($bulanPendek[(int) date('n', $selesaiTs)] ?? '');
    $labelRentang = date('d', $mulaiTs) . ' ' . ($bulanPendek[(int) date('n', $mulaiTs)] ?? '') . ' – ' . date('d', $selesaiTs) . ' ' . ($bulanPendek[(int) date('n', $selesaiTs)] ?? '') . ' ' . date('Y', $selesaiTs);
    $prevTanggal = date('Y-m-d', strtotime($tanggal . ' -7 days') ?: time());
    $nextTanggal = date('Y-m-d', strtotime($tanggal . ' +7 days') ?: time());
    $prevUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'mingguan', 'tanggal' => $prevTanggal]);
    $nextUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'mingguan', 'tanggal' => $nextTanggal]);
} else {
    $labelPeriode = date('d', $mulaiTs) . ' ' . ($bulanNama[(int) date('n', $mulaiTs)] ?? '') . ' ' . date('Y', $mulaiTs);
    $labelRentang = date('d', $mulaiTs) . ' ' . ($bulanPendek[(int) date('n', $mulaiTs)] ?? '') . ' ' . date('Y', $mulaiTs);
    $prevTanggal = date('Y-m-d', strtotime($tanggal . ' -1 day') ?: time());
    $nextTanggal = date('Y-m-d', strtotime($tanggal . ' +1 day') ?: time());
    $prevUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'harian', 'tanggal' => $prevTanggal]);
    $nextUrl = '/admin/pendapatan.php?' . http_build_query(['jenis' => 'harian', 'tanggal' => $nextTanggal]);
}
?>
<div class="gk-pendapatan-page">
<div class="gk-admin-page-head">
  <div>
    <h1>Pendapatan</h1>
    <p>Distribusi omzet harga jual ke pemasok dan kantin.</p>
  </div>
</div>

<div class="gk-pendapatan-bar">
  <div class="gk-pendapatan-bar-left">
    <button type="button" class="gk-pendapatan-settings" data-toggle="modal" data-target="#modal-rasio" title="Atur rasio" aria-label="Atur rasio">
      <i class="fas fa-cog"></i>
      <span>Rasio</span>
    </button>
  </div>
  <div class="gk-pendapatan-bar-right">
    <div class="gk-pendapatan-tabs" role="tablist">
      <a href="/admin/pendapatan.php?<?= gk_h(http_build_query(['jenis' => 'harian', 'tanggal' => $tanggal])) ?>"
         class="gk-pendapatan-tab<?= $jenis === 'harian' ? ' is-active' : '' ?>">Harian</a>
      <a href="/admin/pendapatan.php?<?= gk_h(http_build_query(['jenis' => 'mingguan', 'tanggal' => $tanggal])) ?>"
         class="gk-pendapatan-tab<?= $jenis === 'mingguan' ? ' is-active' : '' ?>">Mingguan</a>
      <a href="/admin/pendapatan.php?<?= gk_h(http_build_query(['jenis' => 'bulanan', 'bulan' => $bulan])) ?>"
         class="gk-pendapatan-tab<?= $jenis === 'bulanan' ? ' is-active' : '' ?>">Bulanan</a>
    </div>
    <div class="gk-pendapatan-nav">
      <?php if ($jenis === 'bulanan'): ?>
        <input type="month" id="gk-pendapatan-periode" class="gk-admin-input gk-pendapatan-date"
               value="<?= gk_h($bulan) ?>" aria-label="Pilih bulan">
      <?php else: ?>
        <input type="date" id="gk-pendapatan-periode" class="gk-admin-input gk-pendapatan-date"
               value="<?= gk_h($tanggal) ?>" aria-label="Pilih tanggal">
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function () {
  var input = document.getElementById('gk-pendapatan-periode');
  if (!input) return;
  var jenis = <?= json_encode($jenis, JSON_UNESCAPED_UNICODE) ?>;
  input.addEventListener('change', function () {
    var value = (input.value || '').trim();
    if (!value) return;
    var params = new URLSearchParams();
    params.set('jenis', jenis);
    if (jenis === 'bulanan') {
      params.set('bulan', value);
    } else {
      params.set('tanggal', value);
    }
    window.location.href = '/admin/pendapatan.php?' + params.toString();
  });
})();
</script>

<div class="gk-admin-stats gk-pendapatan-stats">
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Total omzet</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['omzet'] ?? 0)) ?></span>
    <span class="gk-admin-stat-meta"><?= (int) $jumlahPemasok ?> pemasok aktif · 100%</span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Bagian pemasok</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($ringkasan['bagian_pemasok'] ?? 0)) ?></span>
    <span class="gk-admin-stat-meta"><?= gk_h((string) $persenPemasok) ?>%</span>
  </div>
  <div class="gk-admin-card">
    <span class="gk-admin-stat-label">Bagian kantin</span>
    <span class="gk-admin-stat-value"><?= gk_h(gk_format_rupiah($bagianKantin)) ?></span>
    <span class="gk-admin-stat-meta"><?= gk_h((string) $persenKantin) ?>%</span>
  </div>
</div>

<div class="gk-admin-card" style="margin-bottom:18px;">
  <div class="gk-pendapatan-table-head">
    <h2 style="margin:0;font-size:16px;">Rincian per pemasok</h2>
    <div class="gk-pendapatan-table-actions">
      <form method="post" action="/admin/pendapatan.php" style="margin:0;">
        <?= gk_csrf_field() ?>
        <input type="hidden" name="action" value="kunci">
        <input type="hidden" name="jenis_periode" value="<?= gk_h($jenis) ?>">
        <input type="hidden" name="tanggal" value="<?= gk_h($tanggal) ?>">
        <input type="hidden" name="bulan" value="<?= gk_h($bulan) ?>">
        <button type="submit" class="gk-btn gk-btn-primary gk-btn-sm"
                onclick="return confirm('Kunci periode ini? Snapshot akan disimpan ke riwayat.');">
          <i class="fas fa-lock"></i> Kunci periode
        </button>
      </form>
    </div>
  </div>
  <div class="gk-admin-table-wrap">
    <table id="dt-pendapatan" class="table table-striped table-hover w-100">
      <thead>
        <tr>
          <th>Pemasok</th>
          <th>Omzet</th>
          <th>Pemasok (<?= (int) $persenPemasok ?>%)</th>
          <th>Kantin (<?= (int) $persenKantin ?>%)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pemasokRows as $row): ?>
          <?php
            $omzet = (float) ($row['omzet_dasar'] ?? 0);
            $bagPemasok = (float) ($row['nominal'] ?? 0);
            $bagKantinRow = round($omzet - $bagPemasok, 2);
          ?>
          <tr>
            <td><?= gk_h($row['username'] ?? '-') ?></td>
            <td data-order="<?= gk_h((string) $omzet) ?>"><?= gk_h(gk_format_rupiah($omzet)) ?></td>
            <td data-order="<?= gk_h((string) $bagPemasok) ?>"><?= gk_h(gk_format_rupiah($bagPemasok)) ?></td>
            <td data-order="<?= gk_h((string) $bagKantinRow) ?>"><?= gk_h(gk_format_rupiah($bagKantinRow)) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if ($pemasokRows !== []): ?>
      <tfoot>
        <tr class="gk-pendapatan-total">
          <th>Total</th>
          <th><?= gk_h(gk_format_rupiah($ringkasan['omzet'] ?? 0)) ?></th>
          <th><?= gk_h(gk_format_rupiah($ringkasan['bagian_pemasok'] ?? 0)) ?></th>
          <th><?= gk_h(gk_format_rupiah($bagianKantin)) ?></th>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<div class="gk-admin-card">
  <h2 style="margin:0 0 12px;font-size:16px;">Riwayat periode</h2>
  <div class="gk-admin-table-wrap">
    <table id="dt-pendapatan-riwayat" class="table table-striped table-hover w-100">
      <thead>
        <tr>
          <th>Periode</th>
          <th>Jenis</th>
          <th>Rasio</th>
          <th>Omzet</th>
          <th>Pemasok</th>
          <th>Kantin</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($periode as $p): ?>
          <?php
            $rowKantin = (float) ($p['bagian_kantin'] ?? ((float) ($p['bagian_stand'] ?? 0) + (float) ($p['bagian_platform'] ?? 0)));
            $rasioHist = (int) ($p['persen_pemasok'] ?? 0) . '/' . (int) (($p['persen_kantin'] ?? ((float) ($p['persen_stand'] ?? 0) + (float) ($p['persen_platform'] ?? 0))));
            $periodeOrder = (string) ($p['mulai'] ?? '');
          ?>
          <tr>
            <td data-order="<?= gk_h($periodeOrder) ?>">
              <?php if (($p['jenis_periode'] ?? '') === 'harian'): ?>
                <?= gk_h((string) ($p['mulai'] ?? '')) ?>
              <?php else: ?>
                <?= gk_h((string) ($p['mulai'] ?? '') . ' s/d ' . ($p['selesai'] ?? '')) ?>
              <?php endif; ?>
            </td>
            <td><?= gk_h(ucfirst((string) ($p['jenis_periode'] ?? ''))) ?></td>
            <td><?= gk_h($rasioHist) ?></td>
            <td data-order="<?= gk_h((string) ((float) ($p['omzet'] ?? 0))) ?>"><?= gk_h(gk_format_rupiah($p['omzet'] ?? 0)) ?></td>
            <td data-order="<?= gk_h((string) ((float) ($p['bagian_pemasok'] ?? 0))) ?>"><?= gk_h(gk_format_rupiah($p['bagian_pemasok'] ?? 0)) ?></td>
            <td data-order="<?= gk_h((string) $rowKantin) ?>"><?= gk_h(gk_format_rupiah($rowKantin)) ?></td>
            <td data-search="<?= gk_h((string) ($p['status'] ?? '')) ?>">
              <span class="gk-admin-status-chip is-<?= ($p['status'] ?? '') === 'dibayar' ? 'selesai' : 'diproses' ?>">
                <?php if (($p['status'] ?? '') === 'dikunci'): ?><i class="fas fa-lock" style="margin-right:4px;font-size:10px;"></i><?php endif; ?>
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
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="modal-rasio" tabindex="-1" role="dialog" aria-labelledby="modal-rasio-title" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <form class="modal-content" method="post" action="/admin/pendapatan.php">
      <?= gk_csrf_field() ?>
      <input type="hidden" name="action" value="simpan_rasio">
      <input type="hidden" name="jenis_periode" value="<?= gk_h($jenis) ?>">
      <input type="hidden" name="tanggal" value="<?= gk_h($tanggal) ?>">
      <input type="hidden" name="bulan" value="<?= gk_h($bulan) ?>">
      <div class="modal-header">
        <h5 class="modal-title" id="modal-rasio-title">Atur rasio distribusi</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="gk-admin-stat-meta" style="margin-bottom:14px;">Total harus 100%. Kantin mencakup bagian platform (stand digabung).</p>
        <div class="gk-admin-form-grid">
          <div class="gk-admin-field">
            <label for="form-rasio-pemasok">Pemasok (%)</label>
            <input type="number" name="persen_pemasok" id="form-rasio-pemasok" class="gk-admin-input"
                   min="0" max="100" step="0.01" value="<?= gk_h((string) $persenPemasok) ?>" required>
          </div>
          <div class="gk-admin-field">
            <label for="form-rasio-kantin">Kantin (%)</label>
            <input type="number" name="persen_kantin" id="form-rasio-kantin" class="gk-admin-input"
                   min="0" max="100" step="0.01" value="<?= gk_h((string) $persenKantin) ?>" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="gk-btn gk-btn-outline" data-dismiss="modal">Batal</button>
        <button type="submit" class="gk-btn gk-btn-primary">Simpan rasio</button>
      </div>
    </form>
  </div>
</div>

</div>
