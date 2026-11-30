-- PURPOSE  : Pemisahan role admin_penjual & penjual, asal-usul produk,
--            dan sinkronisasi kategori registrasi penjual

BEGIN;
ALTER TABLE profil_penjual
    ADD COLUMN IF NOT EXISTS jam_buka TIME DEFAULT TIME '08:00',
    ADD COLUMN IF NOT EXISTS jam_tutup TIME DEFAULT TIME '15:00',
    ADD COLUMN IF NOT EXISTS status_buka BOOLEAN NOT NULL DEFAULT TRUE;

-- 1. Tambah role admin_penjual & perbarui deskripsi role penjual
INSERT INTO roles (nama_role, deskripsi) VALUES
    ('admin_penjual', 'Pengelola stand utama, POS kasir, approval pesanan, dan analitik seluruh produk')
ON CONFLICT (nama_role) DO NOTHING;

UPDATE roles
SET deskripsi = 'Distributor/pemasok produk (CRUD produk & analitik khusus produk sendiri)'
WHERE nama_role = 'penjual';

-- 2. Lengkapi permissions untuk pemisahan kewenangan
INSERT INTO permissions (nama_permission, deskripsi) VALUES
    ('pos.kelola', 'Mengoperasikan kasir POS'),
    ('analitik.toko', 'Melihat analitik seluruh penjualan stand'),
    ('analitik.produk', 'Melihat analitik khusus produk milik sendiri'),
    ('stand.kelola', 'Mengatur operasional stand utama')
ON CONFLICT (nama_permission) DO NOTHING;

-- Mapping permissions: admin_penjual
INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
JOIN permissions p ON p.nama_permission IN (
    'katalog.lihat',
    'pesanan.kelola_toko',
    'pos.kelola',
    'analitik.toko',
    'stand.kelola'
)
WHERE r.nama_role = 'admin_penjual'
ON CONFLICT DO NOTHING;

-- Mapping permissions: penjual (cabut pesanan.kelola_toko agar tidak bisa approve pesanan/POS)
DELETE FROM role_permissions
WHERE id_role = (SELECT id_role FROM roles WHERE nama_role = 'penjual')
  AND id_permission = (SELECT id_permission FROM permissions WHERE nama_permission = 'pesanan.kelola_toko');

INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
JOIN permissions p ON p.nama_permission IN (
    'katalog.lihat',
    'produk.kelola',
    'analitik.produk'
)
WHERE r.nama_role = 'penjual'
ON CONFLICT DO NOTHING;

-- Mapping permissions: super_admin (semua permission)
INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
CROSS JOIN permissions p
WHERE r.nama_role = 'super_admin'
ON CONFLICT DO NOTHING;

-- 3. Rapikan duplikasi kategori ('Makanan' -> 'Makanan Berat') di kategori_penjual & kategori_produk
UPDATE profil_penjual
SET id_kategori_penjual = (SELECT id_kategori_penjual FROM kategori_penjual WHERE nama_kategori = 'Makanan Berat' LIMIT 1)
WHERE id_kategori_penjual = (SELECT id_kategori_penjual FROM kategori_penjual WHERE nama_kategori = 'Makanan' LIMIT 1)
  AND EXISTS (SELECT 1 FROM kategori_penjual WHERE nama_kategori = 'Makanan Berat');

DELETE FROM kategori_penjual
WHERE nama_kategori = 'Makanan'
  AND EXISTS (SELECT 1 FROM kategori_penjual WHERE nama_kategori = 'Makanan Berat');

UPDATE kategori_penjual SET nama_kategori = 'Makanan Berat' WHERE nama_kategori = 'Makanan';
UPDATE kategori_produk  SET nama_kategori = 'Makanan Berat' WHERE nama_kategori = 'Makanan';

-- Hubungkan kategori_penjual -> kategori_produk agar pilihan saat registrasi penjual langsung mengunci kategori produk
ALTER TABLE kategori_penjual
    ADD COLUMN IF NOT EXISTS id_kategori_produk BIGINT REFERENCES kategori_produk(id_kategori_produk) ON DELETE RESTRICT;

UPDATE kategori_penjual kp
SET id_kategori_produk = kpr.id_kategori_produk
FROM kategori_produk kpr
WHERE LOWER(kp.nama_kategori) = LOWER(kpr.nama_kategori)
  AND kp.id_kategori_produk IS NULL;

-- 4. Buat akun demo 'admin_penjual' (password: password123) sebagai pemilik Stand Utama
INSERT INTO users (username, email, password_hash, status_akun)
VALUES (
    'admin_penjual',
    'stand@gokantin.local',
    '$2y$10$8TRYd0RIxDHkRBCEbB3NzeZ7bb1nVi.lsNSJCAdYzLPxoML0jAxsG',
    'aktif'
)
ON CONFLICT (username) DO NOTHING;

INSERT INTO user_roles (id_user, id_role)
SELECT u.id_user, r.id_role
FROM users u
JOIN roles r ON r.nama_role = 'admin_penjual'
WHERE u.username = 'admin_penjual'
ON CONFLICT DO NOTHING;

INSERT INTO profil_penjual (id_user, nama_usaha, no_hp, alamat, jam_buka, jam_tutup, status_buka, disetujui_oleh, tgl_konfirmasi)
SELECT u.id_user,
       'Stand Utama Go Kantin',
       '081200000001',
       'Kantin Pusat',
       TIME '08:00',
       TIME '15:00',
       TRUE,
       a.id_user,
       CURRENT_TIMESTAMP
FROM users u
CROSS JOIN users a
WHERE u.username = 'admin_penjual' AND a.username = 'admin'
ON CONFLICT (id_user) DO NOTHING;

-- 5. Tambah kolom asal-usul pemasok (id_penjual) di tabel produk
ALTER TABLE produk
    ADD COLUMN IF NOT EXISTS id_penjual BIGINT REFERENCES users(id_user) ON DELETE RESTRICT;

-- Backfill produk yang sudah ada (dari 005_seed_produk.sql):
-- id_penjual diisi pembuat aslinya ('penjual'), sedangkan id_profil_penjual diarahkan ke Stand Utama ('admin_penjual')
UPDATE produk p
SET id_penjual = pp.id_user
FROM profil_penjual pp
WHERE p.id_profil_penjual = pp.id_profil_penjual
  AND p.id_penjual IS NULL;

UPDATE produk
SET id_profil_penjual = (
    SELECT pp.id_profil_penjual
    FROM profil_penjual pp
    JOIN users u ON u.id_user = pp.id_user
    WHERE u.username = 'admin_penjual'
    LIMIT 1
)
WHERE EXISTS (
    SELECT 1 FROM users u WHERE u.username = 'admin_penjual'
);

ALTER TABLE produk
    ALTER COLUMN id_penjual SET NOT NULL;

CREATE INDEX IF NOT EXISTS idx_produk_penjual_user ON produk(id_penjual);

COMMIT;