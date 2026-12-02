BEGIN;

-- 1. Master 4 Role Utama Go Kantin
INSERT INTO roles (nama_role, deskripsi) VALUES
    ('pembeli', 'Pembeli / mahasiswa pemesan menu kantin'),
    ('penjual', 'Pemasok / penitip produk menu ke stand kantin'),
    ('admin_penjual', 'Admin pengelola stand utama & kasir POS'),
    ('super_admin', 'Super administrator sistem & hak akses')
ON CONFLICT (nama_role) DO NOTHING;

-- 2. Master Permissions
INSERT INTO permissions (nama_permission, deskripsi) VALUES
    ('katalog.lihat', 'Melihat katalog dan menu'),
    ('keranjang.kelola', 'Mengelola keranjang belanja'),
    ('pesanan.buat', 'Membuat pesanan'),
    ('pesanan.lihat_milik', 'Melihat pesanan milik sendiri'),
    ('produk.kelola', 'Mengelola produk toko'),
    ('pesanan.kelola_toko', 'Mengelola pesanan toko'),
    ('analitik.toko', 'Melihat analitik pendapatan seluruh stand'),
    ('analitik.produk', 'Melihat analitik produk milik penjual'),
    ('pos.kelola', 'Mengoperasikan kasir POS & validasi tiket'),
    ('user.kelola', 'Mengelola pengguna sistem'),
    ('penjual.setujui', 'Menyetujui pendaftaran penjual')
ON CONFLICT (nama_permission) DO NOTHING;

-- 3. Mapping Role -> Permissions
INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
CROSS JOIN permissions p
WHERE r.nama_role = 'pembeli'
  AND p.nama_permission IN ('katalog.lihat', 'keranjang.kelola', 'pesanan.buat', 'pesanan.lihat_milik')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
CROSS JOIN permissions p
WHERE r.nama_role = 'penjual'
  AND p.nama_permission IN ('katalog.lihat', 'produk.kelola', 'analitik.produk')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
CROSS JOIN permissions p
WHERE r.nama_role = 'admin_penjual'
  AND p.nama_permission IN ('katalog.lihat', 'produk.kelola', 'pesanan.kelola_toko', 'analitik.toko', 'pos.kelola')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (id_role, id_permission)
SELECT r.id_role, p.id_permission
FROM roles r
CROSS JOIN permissions p
WHERE r.nama_role = 'super_admin'
ON CONFLICT DO NOTHING;

-- 4. Master Kategori Penjual & Kategori Produk
INSERT INTO kategori_penjual (nama_kategori, deskripsi) VALUES
    ('Makanan', 'Nasi, mie, dan hidangan utama'),
    ('Minuman', 'Aneka minuman dingin dan hangat'),
    ('Snack', 'Makanan ringan dan camilan')
ON CONFLICT (nama_kategori) DO NOTHING;

INSERT INTO kategori_produk (nama_kategori, deskripsi) VALUES
    ('Makanan', 'Nasi, mie, dan lauk pauk'),
    ('Minuman', 'Aneka minuman dingin dan panas'),
    ('Snack', 'Camilan dan kue')
ON CONFLICT (nama_kategori) DO NOTHING;

-- 5. Master Metode Pembayaran (Tunai & Midtrans QRIS)
INSERT INTO metode_pembayaran (kode_metode, nama_metode, tipe_metode) VALUES
    ('tunai', 'Tunai (bayar saat ambil)', 'tunai'),
    ('qris',  'QRIS (Midtrans)', 'payment_gateway')
ON CONFLICT (kode_metode) DO NOTHING;

COMMIT;