BEGIN;

-- VW1: Pengguna dan Role (dipakai di SuperAdminController & User::allWithRoles)
CREATE OR REPLACE VIEW v_user_role AS
SELECT
    u.id_user, u.username, u.email, u.no_hp, u.status_akun,
    r.id_role, r.nama_role, r.deskripsi AS deskripsi_role,
    u.created_at
FROM users u
JOIN user_roles ur ON ur.id_user = u.id_user
JOIN roles r ON r.id_role = ur.id_role;

-- VW2: Role dan Permission (dipakai di Role::permissionMap & izinUser)
CREATE OR REPLACE VIEW v_role_permission AS
SELECT
    r.id_role, r.nama_role, r.deskripsi AS deskripsi_role, 
    p.id_permission,  p.nama_permission, p.deskripsi AS deskripsi_permission
FROM roles r
JOIN role_permissions rp ON rp.id_role = r.id_role
JOIN permissions p ON p.id_permission = rp.id_permission;

-- VW3: Profil Penjual / Stand (dipakai di Penjual::profil & standMeta)
CREATE OR REPLACE VIEW v_profil_penjual AS
SELECT
    pp.id_profil_penjual, pp.id_user,
    u.username, u.email, u.status_akun,
    pp.nama_usaha, pp.id_kategori_penjual,
    kp.nama_kategori AS kategori_usaha,
    pp.no_hp, pp.alamat, pp.lokasi, pp.jam_buka, pp.jam_tutup, pp.status_buka, pp.disetujui_oleh,
    admin.username AS nama_penyetuju,
    pp.tgl_konfirmasi, pp.catatan_penolakan, pp.created_at
FROM profil_penjual pp
JOIN users u ON u.id_user = pp.id_user
LEFT JOIN kategori_penjual kp ON kp.id_kategori_penjual = pp.id_kategori_penjual
LEFT JOIN users admin ON admin.id_user = pp.disetujui_oleh;


-- Update VW4: Tambah gambar_varian & gambar_tampil di akhir kolom
CREATE OR REPLACE VIEW v_katalog_produk AS
SELECT
    p.id_produk, p.nama_produk, p.deskripsi,
    COALESCE(p.gambar, '/img/menu/1.jpg') AS gambar,
    p.status_produk, p.id_penjual,
    kp.id_kategori_produk, kp.nama_kategori,
    lower(replace(kp.nama_kategori, ' ', '-')) AS slug_kategori,
    pp.id_profil_penjual, pp.nama_usaha,
    v.id_varian_produk, v.nama_varian, v.harga_satuan, v.stok, v.batas_stok_minimum, v.status_aktif AS status_varian,
    v.gambar AS gambar_varian,
    COALESCE(NULLIF(v.gambar, ''), p.gambar, '/img/menu/1.jpg') AS gambar_tampil
FROM produk p
JOIN kategori_produk kp ON kp.id_kategori_produk = p.id_kategori_produk
JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
JOIN varian_produk v ON v.id_produk = p.id_produk
WHERE p.status_produk = 'aktif'
  AND kp.status_aktif = TRUE
  AND v.status_aktif = TRUE;

-- Update VW5: Tambah gambar_varian & gambar_tampil pada keranjang
CREATE OR REPLACE VIEW v_detail_keranjang AS
SELECT
    dk.id_detail_keranjang, k.id_keranjang, k.id_user,
    u.username, p.id_produk, p.nama_produk,
    COALESCE(p.gambar, '/img/menu/1.jpg') AS gambar,
    COALESCE(p.deskripsi, '') AS deskripsi,
    pp.id_profil_penjual, pp.nama_usaha,
    kp.nama_kategori,
    v.id_varian_produk, v.nama_varian, v.harga_satuan, v.stok,
    dk.jumlah,
    (v.harga_satuan * dk.jumlah) AS subtotal,
    v.gambar AS gambar_varian,
    COALESCE(NULLIF(v.gambar, ''), p.gambar, '/img/menu/1.jpg') AS gambar_tampil
FROM detail_keranjang dk
JOIN keranjang k ON k.id_keranjang = dk.id_keranjang
JOIN users u ON u.id_user = k.id_user
JOIN varian_produk v ON v.id_varian_produk = dk.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
JOIN kategori_produk kp ON kp.id_kategori_produk = p.id_kategori_produk;

-- VW6: Detail Item Transaksi (dipakai di Transaksi::items & PosService::cariTiket)
CREATE OR REPLACE VIEW v_detail_transaksi AS
SELECT
    dt.id_detail_transaksi,
    t.id_transaksi, t.kode_transaksi, t.tgl_transaksi, t.status_transaksi, t.id_pembeli,
    pembeli.username AS nama_pembeli,
    t.id_profil_penjual,
    pp.nama_usaha,
    dt.id_varian_produk, dt.nama_produk_snapshot AS nama_produk, dt.nama_varian_snapshot AS nama_varian,
    dt.jumlah, dt.harga_satuan, dt.sub_total
FROM detail_transaksi dt
JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
JOIN users pembeli ON pembeli.id_user = t.id_pembeli
JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual;

-- VW7: Ringkasan Transaksi, Slot Jadwal, & Status Pembayaran
-- Dipakai di Transaksi::baseSelect, Penjual::pesanan, & AdminController::laporan
CREATE OR REPLACE VIEW v_ringkasan_transaksi AS
SELECT
    t.id_transaksi, t.kode_transaksi, t.tgl_transaksi, t.id_pembeli,
    pembeli.username AS nama_pembeli, pembeli.no_hp AS no_hp_pembeli,
    t.id_profil_penjual,
    pp.nama_usaha,
    t.total_produk, t.subtotal, t.biaya_layanan, t.total_harga, t.status_transaksi, t.catatan_pembeli, t.slot_mulai, t.slot_selesai, t.waktu_selesai,
    pb.id_pembayaran, pb.provider, pb.referensi_provider, pb.snap_token, pb.jumlah_bayar, pb.status_pembayaran, pb.waktu_bayar,
    mp.kode_metode, mp.nama_metode
FROM transaksi t
JOIN users pembeli ON pembeli.id_user = t.id_pembeli
JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
LEFT JOIN LATERAL (
    SELECT
        p.id_pembayaran,
        p.id_metode_pembayaran,
        p.provider,
        p.referensi_provider,
        p.snap_token,
        p.jumlah_bayar,
        p.status_pembayaran,
        p.waktu_bayar
    FROM pembayaran p
    WHERE p.id_transaksi = t.id_transaksi
    ORDER BY p.created_at DESC, p.id_pembayaran DESC
    LIMIT 1
) pb ON TRUE
LEFT JOIN metode_pembayaran mp ON mp.id_metode_pembayaran = pb.id_metode_pembayaran;


-- Update VW8: Tambah gambar_varian pada monitoring stok penjual
CREATE OR REPLACE VIEW v_stok_produk AS
SELECT
    p.id_produk, p.nama_produk, p.status_produk, p.id_penjual,
    kp.id_kategori_produk, kp.nama_kategori,
    pp.id_profil_penjual, pp.nama_usaha,
    v.id_varian_produk, v.nama_varian, v.harga_satuan, v.stok, v.batas_stok_minimum, v.status_aktif,
    CASE
        WHEN v.stok = 0 THEN 'habis'
        WHEN v.stok <= CASE WHEN v.batas_stok_minimum > 0 THEN v.batas_stok_minimum ELSE 5 END THEN 'menipis'
        ELSE 'tersedia'
    END AS status_stok,
    v.gambar AS gambar_varian
FROM produk p
JOIN kategori_produk kp ON kp.id_kategori_produk = p.id_kategori_produk
JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
JOIN varian_produk v ON v.id_produk = p.id_produk;

-- VW9: Riwayat Mutasi Stok (dipakai di Menu::riwayatStok & AdminController::mutasiStok)
CREATE OR REPLACE VIEW v_riwayat_stok AS
SELECT
    sl.id_stok_log, sl.created_at,
    to_char(sl.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS waktu_wib,
    sl.id_varian_produk,
    v.nama_varian,
    p.id_produk, p.nama_produk, p.id_penjual,
    pp.id_profil_penjual, pp.nama_usaha,
    sl.id_user,
    COALESCE(u.username, 'Sistem') AS nama_petugas,
    sl.jenis_perubahan, sl.jumlah_perubahan, sl.stok_sebelum, sl.stok_sesudah,
    COALESCE(sl.keterangan, '') AS keterangan
FROM stok_log sl
JOIN varian_produk v ON v.id_varian_produk = sl.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
LEFT JOIN users u ON u.id_user = sl.id_user;

-- VW10: Laporan Ringkasan Penjualan per Kategori
CREATE OR REPLACE VIEW v_ringkasan_penjualan_kategori AS
SELECT
    pp.id_profil_penjual, pp.nama_usaha,
    kp.id_kategori_produk, kp.nama_kategori,
    COUNT(DISTINCT p.id_produk) AS jumlah_produk,
    COALESCE(SUM(v.stok), 0) AS total_stok,
    COALESCE(SUM(dt.jumlah), 0) AS total_terjual,
    COALESCE(SUM(dt.sub_total), 0) AS total_omzet
FROM profil_penjual pp
JOIN produk p ON p.id_profil_penjual = pp.id_profil_penjual
JOIN kategori_produk kp ON kp.id_kategori_produk = p.id_kategori_produk
LEFT JOIN varian_produk v ON v.id_produk = p.id_produk AND v.status_aktif = TRUE
LEFT JOIN detail_transaksi dt ON dt.id_varian_produk = v.id_varian_produk
LEFT JOIN transaksi t ON t.id_transaksi = dt.id_transaksi AND t.status_transaksi = 'selesai'
GROUP BY
    pp.id_profil_penjual, pp.nama_usaha,
    kp.id_kategori_produk, kp.nama_kategori;

-- VW11: Laporan Pendapatan Harian Penjual
CREATE OR REPLACE VIEW v_pendapatan_harian_penjual AS
SELECT
    t.id_profil_penjual,
    pp.nama_usaha,
    (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE AS tanggal,
    COUNT(DISTINCT t.id_transaksi) AS jumlah_transaksi,
    SUM(t.subtotal) AS total_subtotal,
    SUM(t.total_harga) AS total_pendapatan
FROM transaksi t
JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
WHERE t.status_transaksi = 'selesai'
GROUP BY
    t.id_profil_penjual,
    pp.nama_usaha,
    (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE;

-- Update VW12: Tambah tipe & tautan pada view notifikasi
CREATE OR REPLACE VIEW v_notifikasi_pengguna AS
SELECT
    n.id_notifikasi, n.id_user,
    u.username, u.email,
    n.judul, n.pesan, n.status_dibaca, n.created_at,
    n.tipe, n.tautan
FROM notifikasi n
JOIN users u ON u.id_user = n.id_user;

COMMIT;

-- Opsional VW6: Ekspos gambar varian pada detail transaksi (untuk halaman riwayat/detail pesanan)
CREATE OR REPLACE VIEW v_detail_transaksi AS
SELECT
    dt.id_detail_transaksi,
    t.id_transaksi, t.kode_transaksi, t.tgl_transaksi, t.status_transaksi, t.id_pembeli,
    pembeli.username AS nama_pembeli,
    t.id_profil_penjual,
    pp.nama_usaha,
    dt.id_varian_produk, dt.nama_produk_snapshot AS nama_produk, dt.nama_varian_snapshot AS nama_varian,
    dt.jumlah, dt.harga_satuan, dt.sub_total,
    COALESCE(NULLIF(dt.gambar_varian_snapshot, ''), NULLIF(v.gambar, ''), p.gambar, '/img/menu/1.jpg') AS gambar_tampil
FROM detail_transaksi dt
JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
JOIN users pembeli ON pembeli.id_user = t.id_pembeli
JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
LEFT JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
LEFT JOIN produk p ON p.id_produk = v.id_produk;

-- Opsional VW7: Ekspos nomor_antrian & eta_minutes pada ringkasan transaksi
CREATE OR REPLACE VIEW v_ringkasan_transaksi AS
SELECT
    t.id_transaksi, t.kode_transaksi, t.tgl_transaksi, t.id_pembeli,
    pembeli.username AS nama_pembeli, pembeli.no_hp AS no_hp_pembeli,
    t.id_profil_penjual,
    pp.nama_usaha,
    t.total_produk, t.subtotal, t.biaya_layanan, t.total_harga, t.status_transaksi, t.catatan_pembeli, t.slot_mulai, t.slot_selesai, t.waktu_selesai,
    pb.id_pembayaran, pb.provider, pb.referensi_provider, pb.snap_token, pb.jumlah_bayar, pb.status_pembayaran, pb.waktu_bayar,
    mp.kode_metode, mp.nama_metode,
    t.nomor_antrian, t.eta_minutes
FROM transaksi t
JOIN users pembeli ON pembeli.id_user = t.id_pembeli
JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
LEFT JOIN LATERAL (
    SELECT
        p.id_pembayaran,
        p.id_metode_pembayaran,
        p.provider,
        p.referensi_provider,
        p.snap_token,
        p.jumlah_bayar,
        p.status_pembayaran,
        p.waktu_bayar
    FROM pembayaran p
    WHERE p.id_transaksi = t.id_transaksi
    ORDER BY p.created_at DESC, p.id_pembayaran DESC
    LIMIT 1
) pb ON TRUE
LEFT JOIN metode_pembayaran mp ON mp.id_metode_pembayaran = pb.id_metode_pembayaran;