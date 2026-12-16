----------- 1. sp_konfirmasi_pembayaran_midtrans -------------

CREATE OR REPLACE PROCEDURE sp_konfirmasi_pembayaran_midtrans(
    IN p_nomor_pesanan_provider VARCHAR,
    IN p_referensi_provider VARCHAR,
    IN p_metode_midtrans VARCHAR DEFAULT 'qris',
    INOUT p_jumlah_transaksi_terupdate INTEGER DEFAULT 0,
    INOUT p_pesan TEXT DEFAULT ''
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_rec RECORD;
    v_count INTEGER := 0;
BEGIN
    -- Kunci baris pembayaran yang masih pending untuk mencegah race condition webhook vs sync
    FOR v_rec IN
        SELECT
            pb.id_pembayaran,
            t.id_transaksi,
            t.kode_transaksi,
            t.id_pembeli,
            t.total_harga,
            pp.id_user AS id_user_penjual,
            pp.nama_usaha
        FROM pembayaran pb
        JOIN transaksi t ON t.id_transaksi = pb.id_transaksi
        JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
        WHERE pb.nomor_pesanan_provider = p_nomor_pesanan_provider
          AND pb.status_pembayaran = 'pending'
        FOR UPDATE OF pb, t
    LOOP
        -- 1. Update status pembayaran menjadi dibayar
        UPDATE pembayaran
        SET status_pembayaran = 'dibayar',
            referensi_provider = COALESCE(NULLIF(p_referensi_provider, ''), referensi_provider),
            metode_midtrans = COALESCE(NULLIF(p_metode_midtrans, ''), 'qris'),
            waktu_bayar = CURRENT_TIMESTAMP,
            paid_at = CURRENT_TIMESTAMP
        WHERE id_pembayaran = v_rec.id_pembayaran;

        -- 2. Majukan status transaksi dari menunggu_pembayaran ke dibayar
        UPDATE transaksi
        SET status_transaksi = 'dibayar'
        WHERE id_transaksi = v_rec.id_transaksi
          AND status_transaksi = 'menunggu_pembayaran';

        -- 3. Kirim notifikasi ke pembeli
        INSERT INTO notifikasi (id_user, judul, pesan, tipe, tautan)
        VALUES (
            v_rec.id_pembeli,
            'Pembayaran QRIS Berhasil',
            'Pesanan ' || v_rec.kode_transaksi || ' di ' || v_rec.nama_usaha || ' telah lunas dan diteruskan ke penjual.',
            'payment',
            '/pesanan?kode=' || v_rec.kode_transaksi
        );

        -- 4. Kirim notifikasi ke akun penjual / stand
        INSERT INTO notifikasi (id_user, judul, pesan, tipe, tautan)
        VALUES (
            v_rec.id_user_penjual,
            'Pesanan Baru Lunas (' || v_rec.kode_transaksi || ')',
            'Pembayaran QRIS sebesar Rp ' || TO_CHAR(v_rec.total_harga, 'FM999,999,999') || ' telah diterima. Segera proses pesanan.',
            'order',
            '/admin/pesanan?kode=' || v_rec.kode_transaksi
        );

        -- 5. Catat ke log aktivitas sistem
        INSERT INTO log_aktivitas (id_user, aksi, entitas, id_entitas, detail)
        VALUES (
            v_rec.id_pembeli,
            'MIDTRANS_SETTLEMENT',
            'transaksi',
            v_rec.id_transaksi::VARCHAR,
            jsonb_build_object(
                'kode_transaksi', v_rec.kode_transaksi,
                'nomor_pesanan_provider', p_nomor_pesanan_provider,
                'referensi_provider', p_referensi_provider,
                'metode_midtrans', p_metode_midtrans
            )
        );

        v_count := v_count + 1;
    END LOOP;

    p_jumlah_transaksi_terupdate := v_count;

    IF v_count = 0 THEN
        p_pesan := 'Tidak ada pembayaran pending untuk order_id ' || p_nomor_pesanan_provider || ' (sudah lunas atau tidak ditemukan).';
    ELSE
        p_pesan := 'Berhasil mengonfirmasi ' || v_count || ' transaksi untuk order_id ' || p_nomor_pesanan_provider || '.';
    END IF;
END;
$$;

----------- 2. sp_sesuaikan_stok_varian -------------

CREATE OR REPLACE PROCEDURE sp_sesuaikan_stok_varian(
    IN p_id_varian_produk BIGINT,
    IN p_id_user_petugas BIGINT,
    IN p_jenis_perubahan VARCHAR, -- 'masuk', 'keluar', 'penyesuaian'
    IN p_nilai INTEGER,           -- jumlah tambah/kurang, atau nilai stok baru jika 'penyesuaian'
    IN p_keterangan VARCHAR DEFAULT '',
    INOUT p_stok_akhir INTEGER DEFAULT 0,
    INOUT p_pesan TEXT DEFAULT ''
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_stok_lama INTEGER;
    v_stok_baru INTEGER;
    v_selisih INTEGER;
    v_batas_min INTEGER;
    v_ambang_min INTEGER;
    v_nama_varian VARCHAR(100);
    v_nama_produk VARCHAR(150);
    v_id_pemilik BIGINT;
BEGIN
    IF p_jenis_perubahan NOT IN ('masuk', 'keluar', 'penyesuaian') THEN
        RAISE EXCEPTION 'Jenis perubahan tidak valid: %. Gunakan masuk, keluar, atau penyesuaian.', p_jenis_perubahan;
    END IF;

    -- Ambil dan kunci baris varian produk
    SELECT
        v.stok,
        v.batas_stok_minimum,
        v.nama_varian,
        p.nama_produk,
        COALESCE(p.id_penjual, pp.id_user)
    INTO
        v_stok_lama,
        v_batas_min,
        v_nama_varian,
        v_nama_produk,
        v_id_pemilik
    FROM varian_produk v
    JOIN produk p ON p.id_produk = v.id_produk
    JOIN profil_penjual pp ON pp.id_profil_penjual = p.id_profil_penjual
    WHERE v.id_varian_produk = p_id_varian_produk
    FOR UPDATE OF v;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Varian produk dengan ID % tidak ditemukan.', p_id_varian_produk;
    END IF;

    -- Hitung stok baru sesuai jenis mutasi
    IF p_jenis_perubahan = 'masuk' THEN
        IF p_nilai <= 0 THEN
            RAISE EXCEPTION 'Jumlah stok masuk harus lebih dari 0.';
        END IF;
        v_stok_baru := v_stok_lama + p_nilai;
        v_selisih := p_nilai;
    ELSIF p_jenis_perubahan = 'keluar' THEN
        IF p_nilai <= 0 THEN
            RAISE EXCEPTION 'Jumlah stok keluar harus lebih dari 0.';
        END IF;
        v_stok_baru := v_stok_lama - p_nilai;
        v_selisih := -p_nilai;
    ELSE
        -- Mode 'penyesuaian' (stock opname langsung ke angka fisik terbaru)
        IF p_nilai < 0 THEN
            RAISE EXCEPTION 'Stok penyesuaian tidak boleh bernilai negatif.';
        END IF;
        v_stok_baru := p_nilai;
        v_selisih := v_stok_baru - v_stok_lama;
    END IF;

    IF v_stok_baru < 0 THEN
        RAISE EXCEPTION 'Stok tidak mencukupi. Stok saat ini: %, diminta keluar: %.', v_stok_lama, p_nilai;
    END IF;

    -- 1. Update stok varian (otomatis memicu trg_varian_sinkron_status_produk)
    UPDATE varian_produk
    SET stok = v_stok_baru
    WHERE id_varian_produk = p_id_varian_produk;

    -- 2. Simpan catatan mutasi ke tabel stok_log
    INSERT INTO stok_log (
        id_varian_produk, id_user, jenis_perubahan,
        jumlah_perubahan, stok_sebelum, stok_sesudah, keterangan
    )
    VALUES (
        p_id_varian_produk, p_id_user_petugas, p_jenis_perubahan,
        v_selisih, v_stok_lama, v_stok_baru,
        COALESCE(NULLIF(p_keterangan, ''), 'Mutasi stok (' || p_jenis_perubahan || ')')
    );

    -- 3. Hitung ambang batas stok minimum lalu kirim notifikasi jika stok habis/menipis
    v_ambang_min := CASE WHEN COALESCE(v_batas_min, 0) > 0 THEN v_batas_min ELSE 5 END;

    IF v_stok_baru <= v_ambang_min AND v_id_pemilik IS NOT NULL THEN
        INSERT INTO notifikasi (id_user, judul, pesan, tipe, tautan)
        VALUES (
            v_id_pemilik,
            CASE WHEN v_stok_baru = 0 THEN 'Stok Varian Habis' ELSE 'Stok Varian Menipis' END,
            'Varian "' || v_nama_varian || '" pada menu ' || v_nama_produk || ' tersisa ' || v_stok_baru || ' porsi.',
            'stok',
            '/admin/menu'
        );
    END IF;

    p_stok_akhir := v_stok_baru;
    p_pesan := 'Stok ' || v_nama_produk || ' (' || v_nama_varian || ') diperbarui dari ' || v_stok_lama || ' menjadi ' || v_stok_baru || '.';
END;
$$;


----------- 3. sp_batalkan_pesanan -------------

CREATE OR REPLACE PROCEDURE sp_batalkan_pesanan(
    IN p_id_transaksi BIGINT,
    IN p_id_user_pelaku BIGINT,
    IN p_alasan VARCHAR DEFAULT 'Dibatalkan oleh pengguna',
    INOUT p_pesan TEXT DEFAULT ''
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_trx RECORD;
    v_item RECORD;
    v_stok_sebelum INTEGER;
BEGIN
    SELECT
        t.id_transaksi,
        t.kode_transaksi,
        t.id_pembeli,
        t.status_transaksi,
        pp.id_user AS id_user_penjual,
        pp.nama_usaha
    INTO v_trx
    FROM transaksi t
    JOIN profil_penjual pp ON pp.id_profil_penjual = t.id_profil_penjual
    WHERE t.id_transaksi = p_id_transaksi
    FOR UPDATE OF t;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Transaksi dengan ID % tidak ditemukan.', p_id_transaksi;
    END IF;

    IF v_trx.status_transaksi NOT IN ('menunggu_pembayaran', 'dibayar') THEN
        RAISE EXCEPTION 'Pesanan % tidak dapat dibatalkan karena statusnya sudah "%".', v_trx.kode_transaksi, v_trx.status_transaksi;
    END IF;

    -- 1. Ubah status transaksi menjadi dibatalkan
    UPDATE transaksi
    SET status_transaksi = 'dibatalkan'
    WHERE id_transaksi = p_id_transaksi;

    -- 2. Batalkan pembayaran yang masih pending
    UPDATE pembayaran
    SET status_pembayaran = 'dibatalkan'
    WHERE id_transaksi = p_id_transaksi
      AND status_pembayaran = 'pending';

    -- 3. Kembalikan stok setiap varian pada detail_transaksi & catat ke stok_log
    FOR v_item IN
        SELECT id_varian_produk, jumlah
        FROM detail_transaksi
        WHERE id_transaksi = p_id_transaksi
    LOOP
        SELECT stok INTO v_stok_sebelum
        FROM varian_produk
        WHERE id_varian_produk = v_item.id_varian_produk
        FOR UPDATE;

        UPDATE varian_produk
        SET stok = stok + v_item.jumlah
        WHERE id_varian_produk = v_item.id_varian_produk;

        INSERT INTO stok_log (
            id_varian_produk, id_user, jenis_perubahan,
            jumlah_perubahan, stok_sebelum, stok_sesudah, keterangan
        )
        VALUES (
            v_item.id_varian_produk, p_id_user_pelaku, 'pembatalan',
            v_item.jumlah, v_stok_sebelum, v_stok_sebelum + v_item.jumlah,
            'Restorasi stok pembatalan pesanan ' || v_trx.kode_transaksi || ': ' || p_alasan
        );
    END LOOP;

    -- 4. Kirim notifikasi pembatalan ke penjual
    INSERT INTO notifikasi (id_user, judul, pesan, tipe, tautan)
    VALUES (
        v_trx.id_user_penjual,
        'Pesanan Dibatalkan (' || v_trx.kode_transaksi || ')',
        'Pesanan ' || v_trx.kode_transaksi || ' dibatalkan (' || p_alasan || '). Stok varian telah dikembalikan.',
        'order',
        '/admin/pesanan'
    );

    p_pesan := 'Pesanan ' || v_trx.kode_transaksi || ' berhasil dibatalkan dan seluruh stok varian telah dikembalikan.';
END;
$$;

----------- 4. sp_generate_settlement_pendapatan -------------

CREATE OR REPLACE PROCEDURE sp_generate_settlement_pendapatan(
    IN p_jenis_periode VARCHAR, -- 'harian', 'mingguan', 'bulanan'
    IN p_mulai DATE,
    IN p_selesai DATE,
    IN p_created_by BIGINT,
    INOUT p_id_periode_hasil BIGINT DEFAULT NULL,
    INOUT p_pesan TEXT DEFAULT ''
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_rasio RECORD;
    v_omzet NUMERIC(14,2) := 0;
    v_bagian_pemasok NUMERIC(14,2) := 0;
    v_bagian_stand NUMERIC(14,2) := 0;
    v_bagian_platform NUMERIC(14,2) := 0;
BEGIN
    IF p_jenis_periode NOT IN ('harian', 'mingguan', 'bulanan') THEN
        RAISE EXCEPTION 'Jenis periode tidak valid: %. Pilih harian, mingguan, atau bulanan.', p_jenis_periode;
    END IF;

    IF p_selesai < p_mulai THEN
        RAISE EXCEPTION 'Tanggal selesai (%) tidak boleh lebih kecil dari tanggal mulai (%).', p_selesai, p_mulai;
    END IF;

    -- Cegah duplikasi periode yang sama
    IF EXISTS (
        SELECT 1 FROM pendapatan_periode
        WHERE jenis_periode = p_jenis_periode AND mulai = p_mulai AND selesai = p_selesai
    ) THEN
        RAISE EXCEPTION 'Settlement periode % (% s/d %) sudah pernah dibuat.', p_jenis_periode, p_mulai, p_selesai;
    END IF;

    -- 1. Ambil rasio distribusi terbaru yang berlaku
    SELECT persen_pemasok, persen_stand, persen_platform
    INTO v_rasio
    FROM pendapatan_rasio
    ORDER BY berlaku_dari DESC, id_rasio DESC
    LIMIT 1;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Konfigurasi rasio pada tabel pendapatan_rasio belum tersedia.';
    END IF;

    -- 2. Hitung total omzet dari transaksi selesai pada rentang tanggal WIB
    SELECT COALESCE(SUM(t.subtotal), 0)::NUMERIC(14,2)
    INTO v_omzet
    FROM transaksi t
    WHERE t.status_transaksi = 'selesai'
      AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN p_mulai AND p_selesai;

    v_bagian_pemasok := ROUND(v_omzet * (v_rasio.persen_pemasok / 100.0), 2);
    v_bagian_stand := ROUND(v_omzet * (v_rasio.persen_stand / 100.0), 2);
    v_bagian_platform := v_omzet - v_bagian_pemasok - v_bagian_stand;

    -- 3. Simpan header periode ke pendapatan_periode
    INSERT INTO pendapatan_periode (
        jenis_periode, mulai, selesai, omzet,
        bagian_pemasok, bagian_stand, bagian_platform,
        persen_pemasok, persen_stand, persen_platform,
        status, created_by
    )
    VALUES (
        p_jenis_periode, p_mulai, p_selesai, v_omzet,
        v_bagian_pemasok, v_bagian_stand, v_bagian_platform,
        v_rasio.persen_pemasok, v_rasio.persen_stand, v_rasio.persen_platform,
        'dikunci', p_created_by
    )
    RETURNING id_periode INTO p_id_periode_hasil;

    -- 4. Simpan rincian bagian masing-masing pemasok (berdasarkan produk.id_penjual)
    INSERT INTO pendapatan_rincian (id_periode, jenis, id_user, omzet_dasar, nominal)
    SELECT
        p_id_periode_hasil,
        'pemasok',
        p.id_penjual,
        COALESCE(SUM(dt.sub_total), 0)::NUMERIC(14,2) AS omzet_pemasok,
        ROUND(COALESCE(SUM(dt.sub_total), 0) * (v_rasio.persen_pemasok / 100.0), 2) AS nominal_pemasok
    FROM detail_transaksi dt
    JOIN transaksi t ON t.id_transaksi = dt.id_transaksi
    JOIN varian_produk v ON v.id_varian_produk = dt.id_varian_produk
    JOIN produk p ON p.id_produk = v.id_produk
    WHERE t.status_transaksi = 'selesai'
      AND (t.tgl_transaksi AT TIME ZONE 'Asia/Jakarta')::DATE BETWEEN p_mulai AND p_selesai
      AND p.id_penjual IS NOT NULL
    GROUP BY p.id_penjual;

    -- 5. Simpan rincian bagian platform/kantin
    INSERT INTO pendapatan_rincian (id_periode, jenis, id_user, omzet_dasar, nominal)
    VALUES (p_id_periode_hasil, 'platform', NULL, v_omzet, v_bagian_platform);

    p_pesan := 'Settlement periode #' || p_id_periode_hasil || ' berhasil dibuat dengan total omzet Rp ' || TO_CHAR(v_omzet, 'FM999,999,999') || '.';
END;
$$;


-- Contoh 1: Uji konfirmasi pembayaran Midtrans QRIS
CALL sp_konfirmasi_pembayaran_midtrans('GK-261212-145018', 'MID-REF-001', 'qris', 0, '');

-- Contoh 2: Uji penambahan stok masuk (+10 porsi) pada varian ID 1 oleh user ID 1
CALL sp_sesuaikan_stok_varian(1, 1, 'masuk', 5, 'Uji restock prosedur', 0, '');

-- Contoh 3: Uji pembatalan pesanan ID 5 oleh pembeli ID 3
CALL sp_batalkan_pesanan(5, 3, 'Salah pilih varian', '');

-- Contoh 4: Uji generate settlement pendapatan mingguan oleh super_admin ID 1
CALL sp_generate_settlement_pendapatan('mingguan', '2026-12-08', '2026-12-14', 1, NULL, '');


--- Cek Daftar Stored Procedure yang Tersimpan ----

SELECT
    p.proname AS nama_procedure,
    pg_get_function_arguments(p.oid) AS parameter
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'
  AND p.prokind = 'p'
ORDER BY p.proname;