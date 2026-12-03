<?php
$old = $old ?? [];
$sent = $sent ?? null;
$intent = $intent ?? 'pembeli';
$backUrl = $intent === 'penjual' ? '/auth/penjual/login.php' : '/auth/login.php';
?>
<div class="gk-auth-card">
  <a href="/index.php" class="gk-auth-brand">
    <img src="/img/ui/logo.svg" alt="Go Kantin">
    <strong>Go Kantin</strong>
  </a>

  <?php if ($sent): ?>
    <div class="gk-auth-icon gk-auth-icon-ok"><i class="fas fa-envelope-open-text"></i></div>
    <h1 class="gk-auth-center">Cek email kamu</h1>
    <p class="gk-auth-sub gk-auth-center">
      Jika <strong><?= gk_h(gk_mask_email($sent)) ?></strong> terdaftar, kami sudah mengirim
      link untuk membuat password baru. Link berlaku 30 menit.
    </p>

    <form method="post" action="/auth/lupa-password.php">
      <?= gk_csrf_field() ?>
      <input type="hidden" name="intent" value="<?= gk_h($intent) ?>">
      <input type="hidden" name="email" value="<?= gk_h($sent) ?>">
      <div class="gk-auth-actions">
        <button type="submit" id="gk-resend" class="sb-btn sb-btn-2 sb-btn-gray" disabled>
          <span>Kirim ulang link</span>
        </button>
      </div>
    </form>

    <div class="gk-auth-note">Belum masuk? Cek folder spam atau promosi.</div>
    <div class="gk-auth-links"><a href="<?= $backUrl ?>">Kembali ke login</a></div>

  <?php else: ?>
    <div class="gk-auth-icon"><i class="fas fa-lock"></i></div>
    <h1 class="gk-auth-center">Lupa password?</h1>
    <p class="gk-auth-sub gk-auth-center">
      Masukkan email akunmu. Kami kirim link untuk membuat password baru.
    </p>

    <?php if (!empty($error)): ?>
      <div class="gk-auth-alert gk-auth-alert-error"><?= gk_h($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/auth/lupa-password.php">
      <?= gk_csrf_field() ?>
      <input type="hidden" name="intent" value="<?= gk_h($intent) ?>">
      <div class="gk-auth-field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" placeholder="nama@email.com"
               value="<?= gk_h($old['email'] ?? '') ?>" autocomplete="email" required autofocus>
      </div>
      <div class="gk-auth-actions">
        <button type="submit" class="sb-btn"><span>Kirim link reset</span></button>
      </div>
    </form>

    <div class="gk-auth-links"><a href="<?= $backUrl ?>">← Kembali ke login</a></div>
  <?php endif; ?>
</div>

<script>
  // Tombol "kirim ulang" aktif lagi setelah 60 detik (sama dengan batas di backend nanti)
  (function () {
    var btn = document.getElementById('gk-resend');
    if (!btn) return;
    var label = btn.querySelector('span'), left = 60;
    (function tick() {
      if (left <= 0) { btn.disabled = false; label.textContent = 'Kirim ulang link'; return; }
      btn.disabled = true;
      label.textContent = 'Kirim ulang (' + left-- + ' dtk)';
      setTimeout(tick, 1000);
    })();
  })();
</script>