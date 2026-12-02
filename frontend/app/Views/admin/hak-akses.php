<?php
/** @var array $roles */
/** @var array $permissions */
/** @var array<int, int[]> $permissionMap */
/** @var array $builtInRoles */

$totalUsers = array_sum(array_map(
    static fn (array $r): int => (int) ($r['jumlah_user'] ?? 0),
    $roles
));
?>
        <div class="gk-admin-page-head">
          <div>
            <h1>Manajemen Hak Akses</h1>
            <p>Kelola izin dan batasan akses untuk setiap role pengguna dalam sistem Go Kantin.</p>
          </div>
          <button type="button" class="gk-admin-btn" data-toggle="modal" data-target="#modal-role">
            <i class="fas fa-plus"></i> Tambah Role
          </button>
        </div>

        <div class="gk-admin-stats gk-access-stats">
          <div class="gk-admin-card">
            <span class="gk-admin-stat-label">Total Role</span>
            <strong class="gk-admin-stat-value"><?= count($roles) ?></strong>
          </div>
          <div class="gk-admin-card">
            <span class="gk-admin-stat-label">Total Permission</span>
            <strong class="gk-admin-stat-value"><?= count($permissions) ?></strong>
          </div>
          <div class="gk-admin-card">
            <span class="gk-admin-stat-label">Total Pengguna</span>
            <strong class="gk-admin-stat-value"><?= (int) $totalUsers ?></strong>
          </div>
        </div>

        <div class="gk-admin-page-head" style="margin-bottom:12px;">
          <div>
            <h1 style="font-size:18px;">Daftar Role &amp; Permission</h1>
            <p>Pilih role untuk mengatur permission yang dimilikinya.</p>
          </div>
          <span class="gk-admin-role-tag"><?= count($roles) ?> role tersedia</span>
        </div>

        <div class="gk-access-role-list">
          <?php foreach ($roles as $r): ?>
            <?php
            $idRole = (int) $r['id_role'];
            $assigned = $permissionMap[$idRole] ?? [];
            $isBuiltIn = in_array($r['nama_role'], $builtInRoles, true);
            $userCount = (int) ($r['jumlah_user'] ?? 0);
            $assignedCount = count($assigned);
            $totalPermissions = count($permissions);
            $progress = $totalPermissions > 0 ? ($assignedCount / $totalPermissions) * 100 : 0;
            ?>
            <section class="gk-admin-card gk-access-role" id="role-<?= $idRole ?>">
              <div class="gk-access-role-head">
                <div>
                  <div class="gk-access-role-title">
                    <h2><?= gk_h($r['nama_role']) ?></h2>
                    <?php if ($isBuiltIn): ?>
                      <span class="gk-admin-status-chip is-selesai">Role Bawaan</span>
                    <?php else: ?>
                      <span class="gk-admin-status-chip is-diproses">Custom Role</span>
                    <?php endif; ?>
                  </div>
                  <p class="gk-access-role-desc"><?= gk_h($r['deskripsi'] ?: 'Tidak ada deskripsi role.') ?></p>
                  <div class="gk-access-role-meta">
                    <span><i class="fas fa-users"></i> <?= $userCount ?> pengguna</span>
                    <span><i class="fas fa-check-circle"></i> <?= $assignedCount ?> permission aktif</span>
                  </div>
                </div>

                <?php if (!$isBuiltIn): ?>
                  <form
                    method="post"
                    action="/admin/hak-akses.php"
                    data-confirm="Hapus role <?= gk_h($r['nama_role']) ?>?"
                  >
                    <?= gk_csrf_field() ?>
                    <input type="hidden" name="action" value="delete_role">
                    <input type="hidden" name="id_role" value="<?= $idRole ?>">
                    <button
                      type="submit"
                      class="gk-admin-btn gk-admin-btn-ghost gk-admin-btn-sm"
                      <?= $userCount > 0 ? 'disabled title="Masih digunakan pengguna"' : '' ?>
                    >
                      <i class="fas fa-trash-alt"></i> Hapus Role
                    </button>
                  </form>
                <?php endif; ?>
              </div>

              <form method="post" action="/admin/hak-akses.php" class="gk-access-form">
                <?= gk_csrf_field() ?>
                <input type="hidden" name="action" value="permissions">
                <input type="hidden" name="id_role" value="<?= $idRole ?>">

                <div class="gk-admin-toolbar">
                  <input
                    type="search"
                    class="gk-admin-input gk-access-search"
                    placeholder="Cari permission..."
                    autocomplete="off"
                  >
                  <button type="button" class="gk-admin-btn gk-admin-btn-ghost gk-admin-btn-sm gk-access-select-all">
                    Pilih Semua
                  </button>
                  <button type="button" class="gk-admin-btn gk-admin-btn-ghost gk-admin-btn-sm gk-access-clear-all">
                    Hapus Semua
                  </button>
                </div>

                <div class="gk-access-progress">
                  <div class="gk-access-progress-info">
                    <span>Permission terpilih</span>
                    <strong class="gk-access-counter"><?= $assignedCount ?>/<?= $totalPermissions ?></strong>
                  </div>
                  <div class="gk-access-progress-track">
                    <div class="gk-access-progress-bar" style="width: <?= $progress ?>%;"></div>
                  </div>
                </div>

                <div class="gk-admin-checklist gk-access-permission-grid">
                  <?php foreach ($permissions as $p): ?>
                    <?php
                    $idPerm = (int) $p['id_permission'];
                    $isChecked = in_array($idPerm, $assigned, true);
                    $permName = (string) ($p['nama_permission'] ?? '');
                    ?>
                    <label
                      class="gk-access-permission <?= $isChecked ? 'is-active' : '' ?>"
                      data-permission="<?= gk_h(strtolower($permName)) ?>"
                    >
                      <input
                        type="checkbox"
                        name="permissions[]"
                        value="<?= $idPerm ?>"
                        <?= $isChecked ? 'checked' : '' ?>
                      >
                      <span>
                        <?= gk_h($permName) ?>
                        <small><?= gk_h($p['deskripsi'] ?? 'Tidak ada deskripsi') ?></small>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>

                <p class="gk-access-empty" hidden>Permission tidak ditemukan.</p>

                <div class="gk-access-form-footer">
                  <span class="text-muted">
                    <i class="fas fa-info-circle"></i>
                    Perubahan langsung berlaku pada request berikutnya.
                  </span>
                  <button type="submit" class="gk-admin-btn">
                    <i class="fas fa-save"></i> Simpan Hak Akses
                  </button>
                </div>
              </form>
            </section>
          <?php endforeach; ?>
        </div>

        <div class="modal fade" id="modal-role" tabindex="-1" role="dialog" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <form class="modal-content" method="post" action="/admin/hak-akses.php">
              <?= gk_csrf_field() ?>
              <input type="hidden" name="action" value="create_role">
              <div class="modal-header">
                <h5 class="modal-title">Tambah Role Baru</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span>&times;</span></button>
              </div>
              <div class="modal-body">
                <div class="gk-admin-form-grid">
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-role-nama">Nama Role</label>
                    <input
                      type="text"
                      name="nama_role"
                      id="form-role-nama"
                      class="gk-admin-input"
                      required
                      minlength="3"
                      maxlength="50"
                      pattern="[a-z0-9_]+"
                      placeholder="contoh: auditor"
                    >
                    <small class="text-muted">Gunakan huruf kecil, angka, dan underscore.</small>
                  </div>
                  <div class="gk-admin-field" style="grid-column:1 / -1;">
                    <label for="form-role-deskripsi">Deskripsi Role</label>
                    <input
                      type="text"
                      name="deskripsi"
                      id="form-role-deskripsi"
                      class="gk-admin-input"
                      maxlength="255"
                      placeholder="Contoh: Pengguna yang mengelola audit"
                    >
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="gk-admin-btn gk-admin-btn-ghost" data-dismiss="modal">Batal</button>
                <button type="submit" class="gk-admin-btn">
                  <i class="fas fa-plus"></i> Buat Role
                </button>
              </div>
            </form>
          </div>
        </div>
