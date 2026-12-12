<?php
/**
 * @var array       $account
 * @var array       $summary
 * @var array       $old
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */
$old = $old ?: [];
$username = $old['username'] ?? ($account['username'] ?? '');
$email = $old['email'] ?? ($account['email'] ?? '');
$statusAkun = $account['status_akun'] ?? 'aktif';
$joinedAt = !empty($account['created_at']) ? gk_format_date($account['created_at']) : '-';
$lastOrder = !empty($summary['pesanan_terakhir']) ? gk_format_order_datetime($summary['pesanan_terakhir']) : 'Belum ada pesanan';
$wajibGanti = !empty($_GET['ganti_password']) || !empty($account['wajib_ganti_password']) || !empty($_SESSION['gk_wajib_ganti_password']);
?>
        <section class="gk-page-head">
          <h1>Profil &amp; Pengaturan</h1>
          <p>Kelola data akun dan keamanan login kamu.</p>
        </section>

        <?php if ($wajibGanti): ?>
          <div class="gk-account-alert is-error" role="alert" style="background:#fef3c7; border:1px solid #f59e0b; color:#92400e;">
            <strong>Perhatian:</strong> Anda masuk menggunakan kata sandi sementara. Silakan segera buat kata sandi baru pada formulir <strong>Ganti Password</strong> di bawah ini.
          </div>
        <?php endif; ?>

        <?php if (!empty($flashSuccess)): ?>
          <div class="gk-account-alert is-success" role="status"><?= gk_h($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
          <div class="gk-account-alert is-error" role="alert"><?= gk_h($flashError) ?></div>
        <?php endif; ?>

        <section class="gk-panel gk-account-hero">
          <div class="gk-user-avatar gk-account-avatar"><?= gk_h(gk_avatar_letter($account['username'] ?? '')) ?></div>
          <div class="gk-account-identity">
            <strong><?= gk_h($account['username'] ?? '') ?></strong>
            <span><?= gk_h(($account['email'] ?? '') !== '' ? $account['email'] : 'Email belum diisi') ?></span>
          </div>
          <span class="gk-badge <?= $statusAkun === 'aktif' ? 'gk-badge-done' : 'gk-badge-warn' ?>">
            Akun <?= gk_h($statusAkun) ?>
          </span>
        </section>

        <section class="gk-account-stats">
          <div class="gk-panel gk-account-stat">
            <span class="gk-label">Bergabung sejak</span>
            <strong><?= gk_h($joinedAt) ?></strong>
            <small>Tanggal akun dibuat</small>
          </div>
          <div class="gk-panel gk-account-stat">
            <span class="gk-label">Jumlah pesanan</span>
            <strong><?= (int) $summary['jumlah_pesanan'] ?> pesanan</strong>
            <small>Terakhir: <?= gk_h($lastOrder) ?></small>
          </div>
          <div class="gk-panel gk-account-stat">
            <span class="gk-label">Total belanja</span>
            <strong><?= gk_h(gk_format_rupiah($summary['total_belanja'])) ?></strong>
            <a href="/user/riwayat-pesanan.php">Lihat riwayat pesanan <i class="fas fa-chevron-right"></i></a>
          </div>
        </section>

        <?php \App\Core\View::partial('pembeli/partials/user-guide'); ?>

        <div class="gk-account-forms">
          <section class="gk-panel">
            <div class="gk-panel-head">
              <h2>Data Akun</h2>
            </div>
            <form method="post" action="/user/profil.php">
              <?= gk_csrf_field() ?>
              <input type="hidden" name="action" value="account">
              <div class="gk-account-fields">
                <div class="gk-account-field">
                  <label for="profil-username">Username</label>
                  <input type="text" id="profil-username" name="username" value="<?= gk_h($username) ?>"
                         required minlength="3" maxlength="50" pattern="[a-zA-Z0-9._\-]+" autocomplete="username">
                  <small class="gk-account-hint">Huruf, angka, titik, underscore, atau strip.</small>
                </div>
                <div class="gk-account-field">
                  <label for="profil-email">Email</label>
                  <input type="email" id="profil-email" name="email" value="<?= gk_h($email) ?>" pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$"
                         title="Wajib menggunakan alamat @gmail.com aktif" maxlength="100" required autocomplete="email">
                  <small class="gk-account-hint">Wajib menggunakan @gmail.com untuk notifikasi pesanan &amp; pemulihan akun.</small>
                </div>
              </div>
              <button type="submit" class="gk-btn gk-btn-primary gk-btn-inline">Simpan Data Akun</button>
            </form>
          </section>

          <section class="gk-panel">
            <div class="gk-panel-head">
              <h2>Ganti Password</h2>
            </div>
            <form method="post" action="/user/profil.php">
              <?= gk_csrf_field() ?>
              <input type="hidden" name="action" value="password">
              <div class="gk-account-fields">
                <?php if (!$wajibGanti): ?>
                <div class="gk-account-field">
                  <label for="profil-current-password">Password saat ini</label>
                  <div class="gk-password">
                    <input type="password" id="profil-current-password" name="current_password" required autocomplete="current-password">
                    <button type="button" class="gk-password-toggle" aria-label="Tampilkan password">
                      <i class="far fa-eye" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
                <?php endif; ?>
                <div class="gk-account-field">
                  <label for="profil-new-password">Password baru</label>
                  <div class="gk-password">
                    <input type="password" id="profil-new-password" name="new_password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="gk-password-toggle" aria-label="Tampilkan password">
                      <i class="far fa-eye" aria-hidden="true"></i>
                    </button>
                  </div>
                  <small class="gk-account-hint">Minimal 8 karakter.</small>
                </div>
                <div class="gk-account-field">
                  <label for="profil-new-password-confirm">Konfirmasi password baru</label>
                  <div class="gk-password">
                    <input type="password" id="profil-new-password-confirm" name="new_password_confirm" required minlength="8" autocomplete="new-password">
                    <button type="button" class="gk-password-toggle" aria-label="Tampilkan password">
                      <i class="far fa-eye" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
              </div>
              <button type="submit" class="gk-btn gk-btn-primary gk-btn-inline">Ganti Password</button>
            </form>
          </section>
        </div>
