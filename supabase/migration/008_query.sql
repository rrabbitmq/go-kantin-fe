-- ============================================================================
-- KUMPULAN QUERY OPERASIONAL & LAPORAN GO-KANTIN (VERSI MURNI POSTGRESQL)
-- Catatan: Nilai ID (1) pada klausa WHERE adalah data uji; sesuaikan dengan ID
--          yang tersedia di tabel users, profil_penjual, atau produk Anda.
-- ============================================================================

-- Q1: Menampilkan daftar kategori penjual ---
SELECT
    id_kategori_penjual AS id,
    nama_kategori AS name,
    COALESCE(deskripsi, '') AS description
FROM kategori_penjual
ORDER BY id_kategori_penjual;

-- Q2: Menampilkan kategori produk yang aktif beserta slug dan deskripsinya ---
SELECT
    id_kategori_produk AS id,
    nama_kategori AS name,
    lower(replace(nama_kategori, ' ', '-')) AS slug,
    COALESCE(deskripsi, '') AS description
FROM kategori_produk
WHERE status_aktif = TRUE
ORDER BY id_kategori_produk;

-- Q3: Mengambil daftar item keranjang milik pengguna beserta informasi produk, varian, harga, stok, gambar, deskripsi, dan subtotal ---
SELECT
    dk.id_detail_keranjang AS id,
    k.id_user AS user_id,
    p.id_produk AS product_id,
    dk.id_varian_produk AS variant_id,
    p.id_profil_penjual AS seller_id,
    dk.jumlah AS quantity,
    '' AS note,
    p.nama_produk AS name,
    v.nama_varian AS variant_name,
    v.harga_satuan AS price,
    v.stok AS stock,
    COALESCE(NULLIF(v.gambar, ''), p.gambar, '/img/menu/1.jpg') AS image_path,
    COALESCE(p.deskripsi, '') AS description,
    (v.harga_satuan * dk.jumlah) AS line_total
FROM keranjang k
JOIN detail_keranjang dk ON dk.id_keranjang = k.id_keranjang
JOIN varian_produk v ON v.id_varian_produk = dk.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
WHERE k.id_user = 1
ORDER BY dk.id_detail_keranjang;

-- Q4: Menghitung total kuantitas item dalam keranjang milik pengguna ---
SELECT COALESCE(SUM(dk.jumlah), 0) AS total_item
FROM keranjang k
JOIN detail_keranjang dk ON dk.id_keranjang = k.id_keranjang
WHERE k.id_user = 1;

-- Q5: Memilih varian produk aktif yang memiliki stok dengan harga terendah sebagai varian default ---
SELECT v.id_varian_produk
FROM varian_produk v
JOIN produk p ON p.id_produk = v.id_produk
WHERE p.id_produk = 2
  AND p.status_produk = 'aktif'
  AND v.status_aktif = TRUE
  AND v.stok > 0
ORDER BY v.harga_satuan, v.id_varian_produk
LIMIT 10;

-- Q6: Mengambil stok dan nama produk untuk validasi perubahan jumlah item keranjang milik pengguna ---
SELECT v.stok, p.nama_produk
FROM detail_keranjang dk
JOIN keranjang k ON k.id_keranjang = dk.id_keranjang
JOIN varian_produk v ON v.id_varian_produk = dk.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
WHERE dk.id_detail_keranjang = 1
  AND k.id_user = 1;

-- Q7: Menghapus item keranjang berdasarkan ID item dan memastikan item tersebut milik pengguna terkait (Hati-hati: query ini menghapus baris data jika ID ditemukan)--
DELETE FROM detail_keranjang dk
USING keranjang k
WHERE dk.id_keranjang = k.id_keranjang
  AND k.id_user = 1
  AND dk.id_detail_keranjang = 1;

-- Q8: Menampilkan daftar menu dan ringkasan stok milik penjual beserta kategori, harga terendah, stok total, dan varian produk ---
SELECT
    p.id_produk AS id,
    p.nama_produk AS nama,
    p.id_kategori_produk AS kategori_id,
    k.nama_kategori AS kategori,
    COALESCE(p.deskripsi, '') AS deskripsi,
    p.gambar,
    p.status_produk AS status,
    COALESCE(vc.n, 0) AS varian,
    COALESCE(vc.id_varian, 0) AS id_varian,
    COALESCE(vc.harga_min, 0) AS harga,
    COALESCE(vc.stok_total, 0) AS stok,
    COALESCE(vc.items, '[]'::json) AS variants_json
FROM produk p
JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
LEFT JOIN LATERAL (
    SELECT
        COUNT(*)::int AS n,
        MIN(v.harga_satuan) AS harga_min,
        SUM(v.stok)::int AS stok_total,
        (ARRAY_AGG(v.id_varian_produk ORDER BY v.id_varian_produk))[1] AS id_varian,
        json_agg(
            json_build_object(
                'id', v.id_varian_produk,
                'nama', v.nama_varian,
                'harga', v.harga_satuan,
                'stok', v.stok,
                'gambar', v.gambar
            )
            ORDER BY v.id_varian_produk
        ) AS items
    FROM varian_produk v
    WHERE v.id_produk = p.id_produk
      AND v.status_aktif = TRUE
) vc ON TRUE
WHERE p.id_profil_penjual = 1
ORDER BY p.id_produk;

-- Q9: Menampilkan riwayat perubahan stok produk milik penjual ---
SELECT
    to_char(l.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI') AS waktu,
    p.nama_produk,
    v.nama_varian,
    l.jenis_perubahan AS jenis,
    l.jumlah_perubahan AS jumlah,
    l.stok_sebelum AS sebelum,
    l.stok_sesudah AS sesudah,
    COALESCE(u.username, 'Sistem') AS petugas,
    COALESCE(l.keterangan, '') AS keterangan
FROM stok_log l
JOIN varian_produk v ON v.id_varian_produk = l.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
LEFT JOIN users u ON u.id_user = l.id_user
WHERE p.id_profil_penjual = 1
ORDER BY l.created_at DESC, l.id_stok_log DESC
LIMIT 50;

-- Q10: Menghitung pendapatan dan jumlah transaksi selesai pada periode harian tertentu milik penjual ----
SELECT
    COALESCE(SUM(t.subtotal) FILTER (
        WHERE t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
          AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::DATE
    ), 0) AS pendapatan,
    COUNT(*) FILTER (WHERE t.status_transaksi = 'selesai') AS transaksi
FROM transaksi t
WHERE t.id_profil_penjual = 1;

-- Q11: Menghitung jumlah menu aktif berdasarkan kategori produk
SELECT
    lower(k.nama_kategori) AS kategori,
    COUNT(*) AS jumlah
FROM produk p
JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
WHERE p.id_profil_penjual = 1
  AND p.status_produk = 'aktif'
GROUP BY lower(k.nama_kategori);

-- Q12: Menampilkan produk yang stoknya mencapai atau berada di bawah batas stok minimum ----
SELECT
    p.nama_produk,
    v.nama_varian,
    v.stok
FROM varian_produk v
JOIN produk p ON p.id_produk = v.id_produk
WHERE p.id_profil_penjual = 1
  AND p.status_produk = 'aktif'
  AND v.status_aktif = TRUE
  AND v.stok <= CASE WHEN v.batas_stok_minimum > 0 THEN v.batas_stok_minimum ELSE 5 END
ORDER BY v.stok, p.nama_produk;

-- Q13: Menghitung total sisa stok produk aktif berdasarkan kategori produk ---
SELECT
    k.nama_kategori AS nama,
    COALESCE(SUM(v.stok), 0) AS sisa
FROM kategori_produk k
JOIN produk p ON p.id_kategori_produk = k.id_kategori_produk
    AND p.id_profil_penjual = 1
    AND p.status_produk = 'aktif'
JOIN varian_produk v ON v.id_produk = p.id_produk
    AND v.status_aktif = TRUE
WHERE k.status_aktif = TRUE
GROUP BY k.id_kategori_produk, k.nama_kategori
ORDER BY k.id_kategori_produk;

-- Q14: Menghitung jumlah produk terjual dan omzet berdasarkan kategori pada hari ini ---
SELECT
    k.nama_kategori AS nama,
    SUM(dt.jumlah) AS terjual,
    SUM(dt.sub_total) AS omzet
FROM transaksi t
JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
WHERE t.id_profil_penjual = 1
  AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
  AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::DATE
GROUP BY k.nama_kategori;

-- Q15: Menghitung pendapatan penjual selama 7 hari terakhir  ---
SELECT
    (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE AS hari,
    SUM(t.subtotal) AS total
FROM transaksi t
WHERE t.id_profil_penjual = 1
  AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
  AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE >= ((CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::DATE - 6)
GROUP BY 1
ORDER BY 1;

-- Q16: Menu terlaris / best seller (hanya yang sudah pernah terjual) ---
SELECT
    p.nama_produk AS nama,
    COALESCE(MIN(v.harga_satuan), 0) AS harga,
    COALESCE(SUM(v.stok), 0) AS stok,
    COALESCE(s.terjual, 0) AS terjual
FROM produk p
JOIN varian_produk v ON v.id_produk = p.id_produk
    AND v.status_aktif = TRUE
LEFT JOIN (
    SELECT
        vp.id_produk,
        SUM(dt.jumlah) AS terjual
    FROM detail_transaksi dt
    JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
        AND t.id_profil_penjual = 1
        AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
    JOIN varian_produk vp ON vp.id_varian_produk = dt.id_varian_produk
    GROUP BY vp.id_produk
) s ON s.id_produk = p.id_produk
WHERE p.id_profil_penjual = 1
  AND p.status_produk = 'aktif'
GROUP BY p.id_produk, s.terjual
HAVING COALESCE(s.terjual, 0) > 0
ORDER BY COALESCE(s.terjual, 0) DESC, p.id_produk
LIMIT 5;

-- Q17: Transaksi selesai berdasarkan metode pembayaran yang digunakan ----
SELECT
    COALESCE(pb.kode_metode, 'tunai') AS metode,
    COUNT(*) AS jumlah
FROM transaksi t
LEFT JOIN LATERAL (
    SELECT m.kode_metode
    FROM pembayaran p
    JOIN metode_pembayaran m ON m.id_metode_pembayaran = p.id_metode_pembayaran
    WHERE p.id_transaksi = t.id_transaksi
    ORDER BY p.id_pembayaran DESC
    LIMIT 1
) pb ON TRUE
WHERE t.id_profil_penjual = 1
  AND t.status_transaksi = 'selesai'
GROUP BY 1;

-- Q18: Mengambil daftar isi keranjang pengguna ----
SELECT
    dk.id_detail_keranjang AS id,
    dk.id_varian_produk,
    dk.jumlah,
    vp.nama_varian,
    vp.harga_satuan,
    vp.stok AS stok_tersedia,
    p.id_produk,
    p.nama_produk,
    COALESCE(NULLIF(vp.gambar, ''), p.gambar) AS gambar,
    (dk.jumlah * vp.harga_satuan) AS line_total
FROM detail_keranjang dk
JOIN keranjang k ON k.id_keranjang = dk.id_keranjang
JOIN varian_produk vp ON vp.id_varian_produk = dk.id_varian_produk
JOIN produk p ON p.id_produk = vp.id_produk
WHERE k.id_user = 1
ORDER BY dk.id_detail_keranjang DESC;

-- Q19: Mengunci baris item keranjang sebelum penghapusan dan pengembalian stok ---
SELECT
    dk.id_detail_keranjang,
    dk.id_varian_produk,
    dk.jumlah
FROM detail_keranjang dk
JOIN keranjang k ON k.id_keranjang = dk.id_keranjang
WHERE dk.id_detail_keranjang = 1
  AND k.id_user = 1
FOR UPDATE;

-- Q20: Menonaktifkan produk milik penjual tanpa menghapus data produk dari database  (Hati-hati: query ini mengubah status_produk menjadi 'nonaktif' jika dijalankan)--
UPDATE produk
SET status_produk = 'nonaktif'
WHERE id_produk = 1
  AND id_profil_penjual = 1;

-- ============================================================================
-- QUERY TAMBAHAN: REKAP BDL, FULL-TEXT SEARCH, & METADATA DATABASE
-- ============================================================================

-- Q21 (BDL): Rekap total penjualan per produk dan kategori dalam rentang tanggal bulanan ---
SELECT
    p.id_produk,
    p.nama_produk AS nama_produk,
    k.nama_kategori AS nama_kategori,
    SUM(dt.jumlah) AS terjual,
    SUM(dt.sub_total) AS omzet
FROM transaksi t
JOIN detail_transaksi dt ON dt.id_transaksi = t.id_transaksi
JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
JOIN produk p ON p.id_produk = v.id_produk
JOIN kategori_produk k ON k.id_kategori_produk = p.id_kategori_produk
WHERE t.id_profil_penjual = 1
  AND t.status_transaksi = 'selesai'
  AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN '2026-11-01' AND '2026-11-30'
GROUP BY k.nama_kategori, p.id_produk, p.nama_produk
ORDER BY omzet DESC;

-- Q22: Pencarian Full-Text Search (Prefix 'na:*') ---
SELECT id_produk, nama_produk, deskripsi
FROM produk
WHERE to_tsvector('simple', nama_produk) @@ to_tsquery('simple', 'na:*');

-- Q23: Pencarian Full-Text Search (Kata kunci 'ayam') ---
SELECT id_produk, nama_produk, deskripsi
FROM produk
WHERE to_tsvector('simple', nama_produk) @@ plainto_tsquery('simple', 'ayam');

-- Q24: Pencarian Substring Case-Insensitive (ILIKE) ---
SELECT id_produk, nama_produk, deskripsi
FROM produk
WHERE nama_produk ILIKE '%na%';

-- Q25: Cek Informasi Koneksi Server & Database Aktif ---
SELECT
    current_database() AS nama_database,
    current_user AS pengguna,
    inet_server_addr() AS alamat_server,
    inet_server_port() AS port_server;

-- Q26: Cek Daftar Seluruh Tabel pada Schema public ---
SELECT
    schemaname,
    tablename
FROM pg_tables
WHERE schemaname = 'public'
ORDER BY tablename;