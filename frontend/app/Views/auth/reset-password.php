<?php
$token = $token ?? '';
$tokenValid = $tokenValid ?? false;
?>
<div class="gk-auth-card">
  <a href="/index.php" class="gk-auth-brand">
    <img src="/img/ui/logo.svg" alt="Go Kantin">
    <strong>Go Kantin</strong>
  </a>

  <?php if (!$tokenValid): ?>
    <div class="gk-auth-icon gk-auth-icon-warn"><i class="fas fa-exclamation-triangle"></i></div>
    <h1 class="gk-auth-center">Link tidak valid</h1>
    <p class="gk-auth-sub gk-auth-center">
      Link reset ini sudah kedaluwarsa atau pernah dipakai. Minta link baru ya.
    </p>
    <div class="gk-auth-actions">
      <a href="/auth/lupa-password.php" class="sb-btn"><span>Minta link baru</span></a>
    </div>
    <div class="gk-auth-links"><a href="/auth/login.php">Kembali ke login</a></div>

  <?php else: ?>
    <div class="gk-auth-icon"><i class="fas fa-key"></i></div>
    <h1 class="gk-auth-center">Buat password baru</h1>
    <p class="gk-auth-sub gk-auth-center">Pilih password baru yang belum pernah kamu pakai.</p>

    <?php if (!empty($error)): ?>
      <div class="gk-auth-alert gk-auth-alert-error"><?= gk_h($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/auth/reset-password.php">
      <?= gk_csrf_field() ?>
      <input type="hidden" name="token" value="<?= gk_h($token) ?>">

      <div class="gk-auth-field">
        <label for="password">Password baru</label>
        <div class="gk-auth-pass">
          <input type="password" id="password" name="password" minlength="8" maxlength="72"
                 autocomplete="new-password" required autofocus>
          <button type="button" class="gk-auth-eye" data-target="password" aria-label="Tampilkan password">
            <i class="fas fa-eye"></i>
          </button>
        </div>
        <div class="gk-auth-meter" id="gk-meter" data-level="0"><span></span><span></span><span></span><span></span></div>
        <div class="gk-auth-hint" id="gk-strength-text">Minimal 8 karakter.</div>
      </div>

      <div class="gk-auth-field">
        <label for="password_confirm">Konfirmasi password baru</label>
        <div class="gk-auth-pass">
          <input type="password" id="password_confirm" name="password_confirm" minlength="8" maxlength="72"
                 autocomplete="new-password" required>
          <button type="button" class="gk-auth-eye" data-target="password_confirm" aria-label="Tampilkan password">
            <i class="fas fa-eye"></i>
          </button>
        </div>
        <div class="gk-auth-hint" id="gk-match-text"></div>
      </div>

      <div class="gk-auth-actions">
        <button type="submit" class="sb-btn"><span>Simpan password baru</span></button>
      </div>
    </form>
  <?php endif; ?>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    var pw = document.getElementById('password');
    var cf = document.getElementById('password_confirm');
    if (!pw || !cf) return;

    var meter = document.getElementById('gk-meter');
    var strengthText = document.getElementById('gk-strength-text');
    var matchText = document.getElementById('gk-match-text');
    var labels = ['', 'Lemah', 'Cukup', 'Bagus', 'Kuat'];

    function level(v) {
      if (!v) return 0;
      var s = 0;
      if (v.length >= 8) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) s++;
      return Math.max(s, 1);
    }

    function update() {
      var l = level(pw.value);
      meter.dataset.level = l;
      strengthText.textContent = l ? 'Kekuatan: ' + labels[l] : 'Minimal 8 karakter.';

      if (!cf.value) { matchText.textContent = ''; matchText.className = 'gk-auth-hint'; return; }
      var ok = pw.value === cf.value;
      matchText.textContent = ok ? 'Password cocok.' : 'Password belum sama.';
      matchText.className = 'gk-auth-hint ' + (ok ? 'is-ok' : 'is-bad');
    }
    pw.addEventListener('input', update);
    cf.addEventListener('input', update);

    document.querySelectorAll('.gk-auth-eye').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.dataset.target);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye';
      });
    });
  });
</script>