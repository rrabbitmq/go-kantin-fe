BEGIN;

-- FN1: Fungsi pembantu trigger untuk memperbarui kolom updated_at otomatis
CREATE OR REPLACE FUNCTION fn_set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- FN2: Fungsi sinkronisasi status_produk otomatis saat stok varian berubah
-- Dipanggil oleh Trigger pada tabel varian_produk (menggantikan MenuService::sinkronStatusDariStok)
CREATE OR REPLACE FUNCTION fn_sinkron_status_produk_stok()
RETURNS TRIGGER AS $$
DECLARE
    v_total_stok INTEGER;
    v_status_saat_ini VARCHAR(20);
BEGIN
    SELECT status_produk INTO v_status_saat_ini
    FROM produk
    WHERE id_produk = NEW.id_produk;

    -- Jangan ubah produk yang sengaja dinonaktifkan oleh penjual
    IF v_status_saat_ini IS NULL OR v_status_saat_ini = 'nonaktif' THEN
        RETURN NEW;
    END IF;

    SELECT COALESCE(SUM(stok), 0) INTO v_total_stok
    FROM varian_produk
    WHERE id_produk = NEW.id_produk
      AND status_aktif = TRUE;

    IF v_total_stok = 0 AND v_status_saat_ini <> 'habis' THEN
        UPDATE produk SET status_produk = 'habis' WHERE id_produk = NEW.id_produk;
    ELSIF v_total_stok > 0 AND v_status_saat_ini = 'habis' THEN
        UPDATE produk SET status_produk = 'aktif' WHERE id_produk = NEW.id_produk;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- FN3: Generator kode pesanan berbasis waktu WIB (PREFIX-YYMMDD-HHMMSS) anti-duplikat
-- Dapat dipanggil dari CheckoutService::generateKodePesanan() & PosService::jual()
CREATE OR REPLACE FUNCTION fn_generate_kode_pesanan(p_prefix VARCHAR DEFAULT 'GK')
RETURNS VARCHAR AS $$
DECLARE
    v_ts TIMESTAMPTZ := CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta';
    v_kode VARCHAR(40);
BEGIN
    LOOP
        v_kode := UPPER(COALESCE(NULLIF(TRIM(p_prefix), ''), 'GK'))
                  || '-' || TO_CHAR(v_ts, 'YYMMDD-HH24MISS');

        EXIT WHEN NOT EXISTS (
            SELECT 1 FROM transaksi WHERE kode_transaksi = v_kode
        );

        v_ts := v_ts + INTERVAL '1 second';
    END LOOP;

    RETURN v_kode;
END;
$$ LANGUAGE plpgsql;

-- FN4: Fungsi agregasi statistik dashboard harian penjual/stand utama
-- Dipanggil dari backend/app/Models/Penjual.php -> Penjual::dashboard()
CREATE OR REPLACE FUNCTION fn_ringkasan_dashboard_penjual(
    p_profil_id BIGINT,
    p_tanggal DATE DEFAULT (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::DATE
)
RETURNS TABLE (
    pendapatan NUMERIC,
    transaksi_selesai BIGINT,
    transaksi_qris BIGINT,
    transaksi_tunai BIGINT,
    menu_aktif BIGINT,
    stok_menipis BIGINT,
    antrian_aktif BIGINT
) AS $$
BEGIN
    RETURN QUERY
    SELECT
        COALESCE((
            SELECT SUM(t.subtotal)
            FROM transaksi t
            WHERE t.id_profil_penjual = p_profil_id
              AND t.status_transaksi IN ('dibayar', 'diproses', 'siap_diambil', 'selesai')
              AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = p_tanggal
        ), 0)::NUMERIC AS pendapatan,

        COALESCE((
            SELECT COUNT(*)
            FROM transaksi t
            WHERE t.id_profil_penjual = p_profil_id
              AND t.status_transaksi = 'selesai'
              AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = p_tanggal
        ), 0)::BIGINT AS transaksi_selesai,

        COALESCE((
            SELECT COUNT(*)
            FROM transaksi t
            JOIN pembayaran pb ON pb.id_transaksi = t.id_transaksi
            JOIN metode_pembayaran mp ON mp.id_metode_pembayaran = pb.id_metode_pembayaran
            WHERE t.id_profil_penjual = p_profil_id
              AND t.status_transaksi = 'selesai'
              AND mp.kode_metode = 'qris'
              AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = p_tanggal
        ), 0)::BIGINT AS transaksi_qris,

        COALESCE((
            SELECT COUNT(*)
            FROM transaksi t
            JOIN pembayaran pb ON pb.id_transaksi = t.id_transaksi
            JOIN metode_pembayaran mp ON mp.id_metode_pembayaran = pb.id_metode_pembayaran
            WHERE t.id_profil_penjual = p_profil_id
              AND t.status_transaksi = 'selesai'
              AND mp.kode_metode = 'tunai'
              AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE = p_tanggal
        ), 0)::BIGINT AS transaksi_tunai,

        COALESCE((
            SELECT COUNT(*)
            FROM produk p
            WHERE p.id_profil_penjual = p_profil_id
              AND p.status_produk = 'aktif'
        ), 0)::BIGINT AS menu_aktif,

        COALESCE((
            SELECT COUNT(*)
            FROM varian_produk v
            JOIN produk p ON p.id_produk = v.id_produk
            WHERE p.id_profil_penjual = p_profil_id
              AND p.status_produk = 'aktif'
              AND v.status_aktif = TRUE
              AND v.stok <= CASE WHEN v.batas_stok_minimum > 0 THEN v.batas_stok_minimum ELSE 5 END
        ), 0)::BIGINT AS stok_menipis,

        COALESCE((
            SELECT COUNT(*)
            FROM transaksi t
            WHERE t.id_profil_penjual = p_profil_id
              AND t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
        ), 0)::BIGINT AS antrian_aktif;
END;
$$ LANGUAGE plpgsql;

-- FN5: Fungsi hitung kepadatan antrian kantin secara real-time
-- Dipanggil dari KepadatanService::saatIni() & frontend/app/Models/Antrian.php
CREATE OR REPLACE FUNCTION fn_kepadatan_antrian(p_profil_id BIGINT DEFAULT NULL)
RETURNS TABLE (
    jumlah_antrian BIGINT,
    kapasitas_maks INTEGER,
    persentase INTEGER,
    status_kepadatan VARCHAR
) AS $$
DECLARE
    v_aktif BIGINT;
    v_kapasitas INTEGER := 20;
    v_persen INTEGER;
    v_label VARCHAR(20);
BEGIN
    SELECT COUNT(*) INTO v_aktif
    FROM transaksi t
    WHERE t.status_transaksi IN ('menunggu_pembayaran', 'dibayar', 'diproses', 'siap_diambil')
      AND (p_profil_id IS NULL OR t.id_profil_penjual = p_profil_id);

    v_persen := LEAST(100, ROUND((v_aktif::NUMERIC / v_kapasitas) * 100)::INTEGER);

    IF v_aktif <= 5 THEN
        v_label := 'Sepi';
    ELSIF v_aktif <= 12 THEN
        v_label := 'Normal';
    ELSE
        v_label := 'Ramai';
    END IF;

    RETURN QUERY SELECT v_aktif, v_kapasitas, v_persen, v_label;
END;
$$ LANGUAGE plpgsql;

-- FN6: Fungsi laporan rekap penjualan per rentang tanggal
-- Dipanggil dari AdminController::laporan() & kebutuhan ekspor laporan BDL/PBL
CREATE OR REPLACE FUNCTION fn_rekap_penjualan_periode(
    p_profil_id BIGINT,
    p_tgl_mulai DATE,
    p_tgl_selesai DATE
)
RETURNS TABLE (
    tanggal DATE,
    jumlah_transaksi BIGINT,
    total_item BIGINT,
    total_subtotal NUMERIC,
    total_biaya_layanan NUMERIC,
    total_pendapatan NUMERIC
) AS $$
BEGIN
    RETURN QUERY
    SELECT
        (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE AS tanggal,
        COUNT(t.id_transaksi)::BIGINT AS jumlah_transaksi,
        COALESCE(SUM(t.total_produk), 0)::BIGINT AS total_item,
        COALESCE(SUM(t.subtotal), 0)::NUMERIC AS total_subtotal,
        COALESCE(SUM(t.biaya_layanan), 0)::NUMERIC AS total_biaya_layanan,
        COALESCE(SUM(t.total_harga), 0)::NUMERIC AS total_pendapatan
    FROM transaksi t
    WHERE t.id_profil_penjual = p_profil_id
      AND t.status_transaksi = 'selesai'
      AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN p_tgl_mulai AND p_tgl_selesai
    GROUP BY 1
    ORDER BY 1 DESC;
END;
$$ LANGUAGE plpgsql;

COMMIT;