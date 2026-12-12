<?php
/**
 * @var array      $account
 * @var string[]   $roles
 * @var bool       $isSuperAdmin
 * @var array|null $systemStats
 * @var array      $old
 */
$old = $old ?: [];
$username = $old['username'] ?? ($account['username'] ?? '');
$email = $old['email'] ?? ($account['email'] ?? '');
$statusAkun = $account['status_akun'] ?? 'aktif';
$joinedAt = !empty($account['created_at']) ? gk_format_date($account['created_at']) : '-';
$wajibGanti = !empty($_GET['ganti_password'])
    || !empty($account['wajib_ganti_password'])
    || !empty($_SESSION['gk_wajib_ganti_password']);
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Profil &amp; Pengaturan Akun</h1>
            <p>Kelola data akun dan keamanan login <?= $isSuperAdmin ? 'super admin' : 'admin stand' ?> kamu.</p>
          </div>
        </div>

        <?php if ($wajibGanti): ?>
          <div style="background:#fef3c7; border:1px solid #f59e0b; color:#92400e; padding:14px 16px; border-radius:12px; margin-bottom:16px; font-size:0.92rem;">
            <strong>Perhatian:</strong> Anda masuk menggunakan kata sandi sementara. Silakan segera buat kata sandi baru pada formulir <strong>Ganti Password</strong> di bawah ini.
          </div>
        <?php endif; ?>

        <section class="gk-admin-card gk-account-hero">
          <div class="gk-user-avatar gk-account-avatar"><?= gk_h(gk_avatar_letter($account['username'] ?? '')) ?></div>
          <div class="gk-account-identity">
            <strong><?= gk_h($account['username'] ?? '') ?></strong>
            <span><?= gk_h(($account['email'] ?? '') !== '' ? $account['email'] : 'Email belum diisi') ?></span>
            <div class="gk-account-roles">
              <?php foreach ($roles as $roleName): ?>
                <span class="gk-account-role"><?= gk_h($roleName) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
          <span class="gk-admin-status-chip is-<?= $statusAkun === 'aktif' ? 'siap_diambil' : 'menunggu_pembayaran' ?>">
            Akun <?= gk_h($statusAkun) ?>
          </span>
        </section>

        <div class="gk-admin-stats">
          <div class="gk-admin-card gk-account-stat">
            <span class="gk-admin-stat-label">Bergabung sejak</span>
            <strong><?= gk_h($joinedAt) ?></strong>
            <small>Tanggal akun dibuat</small>
          </div>
          <div class="gk-admin-card gk-account-stat">
            <span class="gk-admin-stat-label">Role aktif</span>
            <strong><?= count($roles) ?> Role</strong>
            <small><?= gk_h($roles ? implode(', ', $roles) : '-') ?></small>
          </div>
          <?php if ($isSuperAdmin && $systemStats): ?>
            <div class="gk-admin-card gk-account-stat">
              <span class="gk-admin-stat-label">Total pengguna</span>
              <strong><?= (int) $systemStats['users'] ?> Akun</strong>
              <a href="/admin/pengguna.php">Kelola pengguna <i class="fas fa-chevron-right"></i></a>
            </div>
            <div class="gk-admin-card gk-account-stat">
              <span class="gk-admin-stat-label">Total role</span>
              <strong><?= (int) $systemStats['roles'] ?> Role</strong>
              <a href="/admin/hak-akses.php">Kelola hak akses <i class="fas fa-chevron-right"></i></a>
            </div>
          <?php else: ?>
            <div class="gk-admin-card gk-account-stat">
              <span class="gk-admin-stat-label">Status akun</span>
              <strong><?= gk_h(ucfirst($statusAkun)) ?></strong>
              <small>Akun dapat mengakses panel admin</small>
            </div>
            <div class="gk-admin-card gk-account-stat">
              <span class="gk-admin-stat-label">Data usaha</span>
              <strong>Stand</strong>
              <a href="/admin/pengaturan.php">Buka pengaturan stand <i class="fas fa-chevron-right"></i></a>
            </div>
          <?php endif; ?>
        </div>

        <?php \App\Core\View::partial('admin/partials/user-guide', [
            'roles' => $roles ?? [],
            'isSuperAdmin' => (bool) ($isSuperAdmin ?? false),
        ]); ?>

        <div class="gk-account-forms">
          <section class="gk-admin-card">
            <h2>Data Akun</h2>
            <form method="post" action="/admin/profil.php">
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
                  <label for="profil-email">Email <?= $isSuperAdmin ? '<span class="gk-account-hint">(opsional)</span>' : '' ?></label>
                  <input type="email" id="profil-email" name="email" value="<?= gk_h($email) ?>"
                         <?= !$isSuperAdmin ? 'pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$" title="Wajib menggunakan alamat @gmail.com aktif" required' : '' ?>
                         maxlength="100" autocomplete="email">
                  <?php if (!$isSuperAdmin): ?>
                    <small class="gk-account-hint">Wajib menggunakan @gmail.com untuk notifikasi pesanan &amp; pemulihan akun.</small>
                  <?php endif; ?>
                </div>
              </div>
              <button type="submit" class="gk-btn gk-btn-primary">Simpan Data Akun</button>
            </form>
          </section>

          <section class="gk-admin-card">
            <h2>Ganti Password</h2>
            <form method="post" action="/admin/profil.php">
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
              <button type="submit" class="gk-btn gk-btn-primary">Ganti Password</button>
            </form>
          </section>
        </div>
