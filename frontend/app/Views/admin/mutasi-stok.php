<?php
/** @var array $logs */
$canManageMenu = \App\Core\Auth::can('produk.kelola') && !\App\Core\Auth::can('user.kelola');
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Mutasi Stok</h1>
            <p>Riwayat perubahan stok: masuk, keluar, penyesuaian, dan pembatalan.</p>
          </div>
          <a href="/admin/menu.php" class="gk-btn gk-btn-outline"><?= $canManageMenu ? 'Kelola Menu' : 'Lihat Menu' ?></a>
        </div>

        <div class="gk-admin-toolbar">
          <input
            type="date"
            id="filter-mutasi-tanggal"
            class="gk-admin-input"
            style="max-width: 190px;"
            aria-label="Filter tanggal mutasi">
          <button
            type="button"
            class="gk-btn gk-btn-outline gk-btn-sm"
            id="reset-mutasi-tanggal"
            hidden>
            Reset Tanggal
          </button>
        </div>

        <div class="gk-admin-table-wrap">
          <table id="dt-mutasi" class="table table-striped table-hover w-100">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Produk / Varian</th>
                <th>Jenis</th>
                <th>Jumlah</th>
                <th>Sebelum</th>
                <th>Sesudah</th>
                <th>User / Petugas</th>
                <th>Keterangan</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($logs as $log): ?>
              <?php
                $waktuRaw = trim((string) ($log['waktu'] ?? ''));
                $tglIso = '';
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $waktuRaw, $m)) {
                    $tglIso = $m[0];
                } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $waktuRaw, $m)) {
                    $tglIso = $m[3] . '-' . $m[2] . '-' . $m[1];
                }
              ?>
              <tr data-tanggal="<?= gk_h($tglIso) ?>">
                <td><?= gk_h($log['waktu']) ?></td>
                <td><?= gk_h($log['produk']) ?></td>
                <td>
                  <span class="gk-admin-status-chip is-<?= $log['jenis'] === 'keluar' ? 'menunggu_pembayaran' : ($log['jenis'] === 'pembatalan' ? 'dibatalkan' : 'siap_diambil') ?>">
                    <?= gk_h($log['jenis']) ?>
                  </span>
                </td>
                <td data-order="<?= (int) $log['jumlah'] ?>"><?= (int) $log['jumlah'] ?></td>
                <td><?= (int) $log['sebelum'] ?></td>
                <td><?= (int) $log['sesudah'] ?></td>
                <td><?= gk_h($log['petugas']) ?></td>
                <td><?= gk_h($log['keterangan']) ?></td>
                <td>
                  <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" data-toggle="modal" data-target="#modal-mutasi" data-mutasi="<?= gk_h(json_encode($log, JSON_UNESCAPED_UNICODE)) ?>">
                    Detail
                  </button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="modal fade" id="modal-mutasi" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="mutasi-detail-title">Detail mutasi</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
              </div>
              <div class="modal-body" id="mutasi-detail-body"></div>
              <div class="modal-footer">
                <button type="button" class="gk-btn gk-btn-outline" data-dismiss="modal">Tutup</button>
              </div>
            </div>
          </div>
        </div>