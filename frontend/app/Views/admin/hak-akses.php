
<?php
/** @var array $roles */
/** @var array $permissions */
/** @var array<int, int[]> $permissionMap */
/** @var array $builtInRoles */
?>

<div class="gk-access-page">

    <!-- PAGE HEADER -->
    <div class="gk-access-header">
        <div>
            <span class="gk-access-eyebrow">ADMINISTRATION</span>
            <h1>Manajemen Hak Akses</h1>
            <p>
                Kelola izin dan batasan akses untuk setiap role pengguna
                dalam sistem Go Kantin.
            </p>
        </div>

        <button type="button"
                class="gk-access-add-btn"
                data-toggle="modal"
                data-target="#modal-role">
            <i class="fas fa-plus"></i>
            Tambah Role
        </button>
    </div>

    <!-- SUMMARY -->
    <div class="gk-access-summary">
        <div class="gk-access-summary-card">
            <div class="gk-access-summary-icon purple">
                <i class="fas fa-user-shield"></i>
            </div>
            <div>
                <span>Total Role</span>
                <strong><?= count($roles) ?></strong>
            </div>
        </div>

        <div class="gk-access-summary-card">
            <div class="gk-access-summary-icon blue">
                <i class="fas fa-key"></i>
            </div>
            <div>
                <span>Total Permission</span>
                <strong><?= count($permissions) ?></strong>
            </div>
        </div>

        <div class="gk-access-summary-card">
            <div class="gk-access-summary-icon green">
                <i class="fas fa-users"></i>
            </div>
            <div>
                <span>Total Pengguna</span>
                <strong>
                    <?= array_sum(array_map(
                        static fn($r) => (int) $r['jumlah_user'],
                        $roles
                    )) ?>
                </strong>
            </div>
        </div>
    </div>

    <!-- ROLE LIST -->
    <div class="gk-access-section-heading">
        <div>
            <h2>Daftar Role & Permission</h2>
            <p>Pilih role untuk mengatur permission yang dimilikinya.</p>
        </div>
        <span class="gk-access-role-count">
            <?= count($roles) ?> Role tersedia
        </span>
    </div>

    <?php foreach ($roles as $r): ?>
        <?php
        $idRole = (int) $r['id_role'];
        $assigned = $permissionMap[$idRole] ?? [];
        $isBuiltIn = in_array($r['nama_role'], $builtInRoles, true);
        $userCount = (int) $r['jumlah_user'];
        $assignedCount = count($assigned);
        $totalPermissions = count($permissions);
        ?>

        <section class="gk-access-role-card" id="role-<?= $idRole ?>">

            <!-- ROLE HEADER -->
            <div class="gk-access-role-header">

                <div class="gk-access-role-info">
                    <div class="gk-access-role-icon">
                        <i class="fas fa-user-tag"></i>
                    </div>

                    <div>
                        <div class="gk-access-role-title">
                            <h3><?= gk_h($r['nama_role']) ?></h3>

                            <?php if ($isBuiltIn): ?>
                                <span class="gk-access-builtin">
                                    <i class="fas fa-lock"></i>
                                    Role Bawaan
                                </span>
                            <?php else: ?>
                                <span class="gk-access-custom">
                                    Custom Role
                                </span>
                            <?php endif; ?>
                        </div>

                        <p>
                            <?= gk_h($r['deskripsi'] ?: 'Tidak ada deskripsi role.') ?>
                        </p>

                        <div class="gk-access-role-meta">
                            <span>
                                <i class="fas fa-users"></i>
                                <?= $userCount ?> Pengguna
                            </span>
                            <span>
                                <i class="fas fa-check-circle"></i>
                                <?= $assignedCount ?> Permission Aktif
                            </span>
                        </div>
                    </div>
                </div>

                <?php if (!$isBuiltIn): ?>
                    <form method="post"
                          action="/admin/hak-akses.php"
                          data-confirm="Hapus role <?= gk_h($r['nama_role']) ?>?">

                        <?= gk_csrf_field() ?>

                        <input type="hidden" name="action" value="delete_role">
                        <input type="hidden" name="id_role" value="<?= $idRole ?>">

                        <button type="submit"
                                class="gk-access-delete-btn"
                                <?= $userCount > 0 ? 'disabled title="Masih digunakan pengguna"' : '' ?>>
                            <i class="fas fa-trash-alt"></i>
                            Hapus Role
                        </button>
                    </form>
                <?php endif; ?>

            </div>

            <!-- PERMISSION FORM -->
            <form method="post" action="/admin/hak-akses.php"
                  class="gk-access-form">

                <?= gk_csrf_field() ?>

                <input type="hidden" name="action" value="permissions">
                <input type="hidden" name="id_role" value="<?= $idRole ?>">

                <!-- PERMISSION TOOLBAR -->
                <div class="gk-access-toolbar">
                    <div>
                        <h4>Pengaturan Permission</h4>
                        <span>
                            Aktifkan atau nonaktifkan izin akses role ini.
                        </span>
                    </div>

                    <div class="gk-access-tools">
                        <div class="gk-access-search">
                            <i class="fas fa-search"></i>
                            <input type="text"
                                   class="gk-access-search-input"
                                   placeholder="Cari permission..."
                                   autocomplete="off">
                        </div>

                        <button type="button"
                                class="gk-access-select-all">
                            Pilih Semua
                        </button>

                        <button type="button"
                                class="gk-access-clear-all">
                            Hapus Semua
                        </button>
                    </div>
                </div>

                <!-- PERMISSION COUNTER -->
                <div class="gk-access-progress">
                    <div class="gk-access-progress-info">
                        <span>Permission terpilih</span>
                        <strong class="gk-access-counter">
                            <?= $assignedCount ?>/<?= $totalPermissions ?>
                        </strong>
                    </div>

                    <div class="gk-access-progress-track">
                        <div class="gk-access-progress-bar"
                             style="width: <?= $totalPermissions > 0 ? ($assignedCount / $totalPermissions) * 100 : 0 ?>%">
                        </div>
                    </div>
                </div>

                <!-- CHECKBOX GRID -->
                <div class="gk-access-permission-grid">

                    <?php foreach ($permissions as $p): ?>
                        <?php
                        $idPerm = (int) $p['id_permission'];
                        $isChecked = in_array($idPerm, $assigned, true);
                        ?>

                        <label class="gk-access-permission <?= $isChecked ? 'is-active' : '' ?>"
                               data-permission="<?= strtolower(gk_h($p['nama_permission'])) ?>">

                            <input type="checkbox"
                                   name="permissions[]"
                                   value="<?= $idPerm ?>"
                                   <?= $isChecked ? 'checked' : '' ?>>

                            <span class="gk-access-checkbox">
                                <i class="fas fa-check"></i>
                            </span>

                            <span class="gk-access-permission-content">
                                <strong>
                                    <?= gk_h($p['nama_permission']) ?>
                                </strong>

                                <small>
                                    <?= gk_h($p['deskripsi'] ?? 'Tidak ada deskripsi') ?>
                                </small>
                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>

                <div class="gk-access-empty" hidden>
                    Permission tidak ditemukan.
                </div>

                <!-- FOOTER -->
                <div class="gk-access-form-footer">
                    <span>
                        <i class="fas fa-info-circle"></i>
                        Perubahan berlaku saat pengguna login berikutnya.
                    </span>

                    <button type="submit" class="gk-access-save-btn">
                        <i class="fas fa-save"></i>
                        Simpan Hak Akses
                    </button>
                </div>

            </form>
        </section>

    <?php endforeach; ?>

</div>


<!-- MODAL TAMBAH ROLE -->
<div class="modal fade" id="modal-role" tabindex="-1"
     role="dialog" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered" role="document">

        <form class="modal-content"
              method="post"
              action="/admin/hak-akses.php">

            <?= gk_csrf_field() ?>

            <input type="hidden" name="action" value="create_role">

            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Tambah Role Baru</h5>
                    <small>Buat role dengan hak akses khusus.</small>
                </div>

                <button type="button" class="close"
                        data-dismiss="modal" aria-label="Tutup">
                    <span>&times;</span>
                </button>
            </div>

            <div class="modal-body">

                <div class="gk-access-modal-field">
                    <label for="form-role-nama">Nama Role</label>
                    <input type="text"
                           name="nama_role"
                           id="form-role-nama"
                           class="gk-access-modal-input"
                           required
                           minlength="3"
                           maxlength="50"
                           pattern="[a-z0-9_]+"
                           placeholder="contoh: auditor">

                    <small>Gunakan huruf kecil, angka, dan underscore.</small>
                </div>

                <div class="gk-access-modal-field">
                    <label for="form-role-deskripsi">Deskripsi Role</label>
                    <input type="text"
                           name="deskripsi"
                           id="form-role-deskripsi"
                           class="gk-access-modal-input"
                           maxlength="255"
                           placeholder="Contoh: Pengguna yang mengelola audit">
                </div>

            </div>

            <div class="modal-footer">
                <button type="button"
                        class="gk-access-cancel-btn"
                        data-dismiss="modal">
                    Batal
                </button>

                <button type="submit" class="gk-access-save-btn">
                    <i class="fas fa-plus"></i>
                    Buat Role
                </button>
            </div>

        </form>

    </div>
</div>
