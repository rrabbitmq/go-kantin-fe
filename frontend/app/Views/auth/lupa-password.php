<?php
$intent = $intent ?? 'pembeli';
$isPenjual = $intent === 'penjual';
$old = $old ?? [];
$backLoginUrl = $isPenjual ? '/auth/penjual/login.php' : '/auth/login.php';
?>
<div class="gk-auth-card">
  <a href="/index.php" class="gk-auth-brand">
    <img src="/img/ui/logo.svg" alt="Go Kantin">
    <strong>Go Kantin</strong>
  </a>

  <h1>Lupa Password</h1>
  <p class="gk-auth-sub">
    Masukkan alamat <strong>@gmail.com</strong> yang terdaftar. Kami akan mengirimkan kata sandi sementara (1 kali pakai) ke Gmail Anda.
  </p>

  <?php if (!empty($error)): ?>
    <div class="gk-auth-alert gk-auth-alert-error"><?= gk_h($error) ?></div>
  <?php endif; ?>
  <?php if (!empty($success)): ?>
    <div class="gk-auth-alert gk-auth-alert-success"><?= gk_h($success) ?></div>
  <?php endif; ?>

  <form method="post" action="/auth/lupa-password.php<?= $isPenjual ? '?intent=penjual' : '' ?>">
    <input type="hidden" name="intent" value="<?= $isPenjual ? 'penjual' : 'pembeli' ?>">
    <div class="gk-auth-field">
      <label for="email">Alamat Gmail Terdaftar</label>
      <input type="email" id="email" name="email" placeholder="nama@gmail.com"
        pattern="^[a-zA-Z0-9._%+-]+@gmail\.com$" title="Wajib menggunakan alamat @gmail.com yang terdaftar"
        value="<?= gk_h($old['email'] ?? '') ?>" required autofocus>
    </div>

    <div class="gk-auth-actions">
      <button type="submit" class="sb-btn">
        <span>Kirim Password Sementara</span>
      </button>
    </div>
  </form>

  <div class="gk-auth-links">
    Sudah menerima kode? <a href="<?= $backLoginUrl ?>">Kembali ke halaman login</a>
  </div>
</div>