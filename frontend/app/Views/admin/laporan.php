<?php
/** @var array $rows */
/** @var bool $canFilterTanggal */
$canFilterTanggal = (bool) ($canFilterTanggal ?? false);
$statusLabels = [
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'dibayar' => 'Dibayar',
    'diproses' => 'Diproses',
    'siap_diambil' => 'Siap Ambil',
    'selesai' => 'Selesai',
    'dibatalkan' => 'Dibatalkan',
];
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Laporan Transaksi</h1>
            <p>Riwayat pesanan online dan walk-in POS.</p>
          </div>
        </div>

        <div class="gk-admin-toolbar">
          <select id="filter-laporan-status" class="gk-admin-select">
            <option value="all">Semua status</option>
            <?php foreach ($statusLabels as $key => $label): ?>
            <option value="<?= gk_h($key) ?>"><?= gk_h($label) ?></option>
            <?php endforeach; ?>
          </select>
          <select id="filter-laporan-sumber" class="gk-admin-select">
            <option value="all">Semua sumber</option>
            <option value="online">online</option>
            <option value="pos">pos</option>
          </select>
          <?php if ($canFilterTanggal): ?>
          <div style="display:inline-flex;align-items:center;gap:6px;">
            <input
              type="date"
              id="filter-laporan-tanggal"
              class="gk-admin-input"
              aria-label="Filter tanggal transaksi"
              title="Pilih tanggal, bulan, dan tahun"
              style="width:auto;min-width:165px;height:40px;">
            <button
              type="button"
              id="reset-laporan-tanggal"
              class="gk-btn gk-btn-ghost gk-btn-sm"
              title="Tampilkan semua tanggal"
              hidden>
              Reset
            </button>
          </div>
          <?php endif; ?>
        </div>

        <div class="gk-admin-table-wrap">
          <table id="dt-laporan" class="table table-striped table-hover w-100">
            <thead>
              <tr>
                <th>Kode</th>
                <th>Waktu</th>
                <th>Pembeli</th>
                <th>Slot Ambil</th>
                <th>Sumber</th>
                <th>Metode</th>
                <th>Total</th>
                <th>Status</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $row): ?>
              <?php $tglTransaksi = substr((string) ($row['waktu'] ?? ''), 0, 10); ?>
              <tr data-tanggal="<?= gk_h($tglTransaksi) ?>">
                <td><?= gk_h($row['kode']) ?></td>
                <td><?= gk_h($row['waktu']) ?></td>
                <td><?= gk_h($row['pembeli']) ?></td>
                <td><?= gk_h($row['slot']) ?></td>
                <td><?= gk_h($row['sumber']) ?></td>
                <td><?= gk_h($row['metode']) ?></td>
                <td data-order="<?= (int) $row['total'] ?>"><?= gk_h(gk_format_rupiah($row['total'])) ?></td>
                <td data-search="<?= gk_h($row['status']) ?>">
                  <span class="gk-admin-status-chip is-<?= gk_h($row['status']) ?>">
                    <?= gk_h($statusLabels[$row['status']] ?? $row['status']) ?>
                  </span>
                </td>
                <td>
                  <?php
                    $detail = [
                        'kode' => $row['kode'],
                        'waktu' => $row['waktu'],
                        'pembeli' => $row['pembeli'],
                        'kontak' => $row['kontak'],
                        'slot' => $row['slot'],
                        'sumber' => $row['sumber'],
                        'metode' => $row['metode'],
                        'pembayaran' => $row['pembayaran'],
                        'total' => gk_format_rupiah($row['total']),
                        'status' => $statusLabels[$row['status']] ?? $row['status'],
                        'catatan' => $row['catatan'],
                        'items' => array_map(static fn (array $item): array => [
                            'qty' => (int) ($item['qty'] ?? 0),
                            'nama' => (string) ($item['nama'] ?? ''),
                            'harga' => gk_format_rupiah($item['harga'] ?? 0),
                        ], $row['items']),
                    ];
                  ?>
                  <button type="button" class="gk-btn gk-btn-ghost gk-btn-sm" data-toggle="modal" data-target="#modal-laporan" data-laporan="<?= gk_h(json_encode($detail, JSON_UNESCAPED_UNICODE)) ?>">
                    Detail
                  </button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="modal fade" id="modal-laporan" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="laporan-detail-title">Detail transaksi</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
              </div>
              <div class="modal-body">
                <p class="gk-admin-stat-meta" id="laporan-detail-meta"></p>
                <div class="gk-admin-order-items" id="laporan-detail-items"></div>
                <p class="gk-admin-order-note" id="laporan-detail-note" hidden></p>
                <div class="gk-admin-bill-total" id="laporan-detail-total"></div>
              </div>
              <div class="modal-footer">
                <button type="button" class="gk-btn gk-btn-outline" data-dismiss="modal">Tutup</button>
              </div>
            </div>
          </div>
        </div>