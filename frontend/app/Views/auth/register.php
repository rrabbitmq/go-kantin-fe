<?php $old = $old ?? []; ?>
<div class="gk-auth-card">
  <a href="/index.php" class="gk-auth-brand">
    <img src="/img/ui/logo.svg" alt="Go Kantin">
  </a>

  <h1>Daftar Pembeli</h1>
  <p class="gk-auth-sub">Buat akun untuk mulai memesan di kantin.</p>

  <?php if (!empty($error)): ?>
    <div class="gk-auth-alert gk-auth-alert-error"><?= gk_h($error) ?></div>
  <?php endif; ?>

  <form method="post" action="/auth/register.php">
    <div class="gk-auth-field">
      <label for="username">Username</label>
      <input type="text" id="username" name="username" value="<?= gk_h($old['username'] ?? '') ?>" required autofocus>
    </div>
    <div class="gk-auth-field">
      <label for="no_hp">Nomor Hp</label>
      <input type="tel" id="no_hp" name="no_hp" placeholder="08xxxxxxxxxx" value="<?= gk_h($old['no_hp'] ?? '') ?>" required>
    </div>
    <div class="gk-auth-field">
      <label for="email">Email <span style="color: #dc2626;">*</span></label>
      <input type="email" id="email" name="email" placeholder="contoh: namaanda@gmail.com"
        pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$" title="Wajib menggunakan alamat @gmail.com yang valid"
        value="<?= gk_h($old['email'] ?? '') ?>" required>
      <small style="display: block; margin-top: 6px; color: #6f6f87; font-size: 0.82rem;">
        Wajib menggunakan akun <strong>@gmail.com</strong> aktif untuk notifikasi pesanan dan pemulihan kata sandi.
      </small>
    </div>
    <div class="gk-auth-field">
      <label for="password">Password</label>
      <div class="gk-password">
        <input type="password" id="password" name="password" minlength="8" required>
        <button type="button" class="gk-password-toggle" aria-label="Tampilkan password">
          <i class="far fa-eye" aria-hidden="true"></i>
        </button>
      </div>
    </div>
    <div class="gk-auth-field">
      <label for="password_confirm">Konfirmasi Password</label>
      <div class="gk-password">
        <input type="password" id="password_confirm" name="password_confirm" minlength="8" required>
        <button type="button" class="gk-password-toggle" aria-label="Tampilkan password">
          <i class="far fa-eye" aria-hidden="true"></i>
        </button>
      </div>
    </div>
    <div class="gk-auth-actions">
      <button type="submit" class="gk-btn gk-btn-primary gk-btn-block">
        <span>Daftar</span>
      </button>
    </div>
  </form>

  <div class="gk-auth-links">
    Sudah punya akun? <a href="/auth/login.php">Login</a>
  </div>
</div>
