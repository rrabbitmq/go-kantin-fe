-- ============================================================================
-- DOKUMENTASI SKEMA TAMBAHAN & MIGRASI SUPABASE POSTGRESQL — GO KANTIN
-- ============================================================================

-- 1. Penambahan Kolom Keamanan Akun & Lupa Password (SMTP) pada Tabel Users
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS temp_password_hash VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS temp_password_expires_at TIMESTAMPTZ NULL,
  ADD COLUMN IF NOT EXISTS wajib_ganti_password BOOLEAN NOT NULL DEFAULT FALSE,
  ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

-- 2. Penambahan Kolom Jadwal Pengambilan & Antrean pada Tabel Transaksi
ALTER TABLE transaksi
  ADD COLUMN IF NOT EXISTS slot_mulai TIME NULL,
  ADD COLUMN IF NOT EXISTS slot_selesai TIME NULL,
  ADD COLUMN IF NOT EXISTS nomor_antrian VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS eta_minutes INT DEFAULT 15,
  ADD COLUMN IF NOT EXISTS catatan TEXT NULL;

-- 3. Penambahan Kolom Integrasi Midtrans QRIS & Pengingat pada Tabel Pembayaran
ALTER TABLE pembayaran
  ADD COLUMN IF NOT EXISTS snap_token TEXT NULL,
  ADD COLUMN IF NOT EXISTS is_qris_reminded BOOLEAN NOT NULL DEFAULT FALSE,
  ADD COLUMN IF NOT EXISTS paid_at TIMESTAMPTZ NULL;

-- 4. Penambahan Foto Varian & Relasi Varian pada Keranjang dan Detail Transaksi
ALTER TABLE varian_produk
  ADD COLUMN IF NOT EXISTS gambar TEXT NULL;

ALTER TABLE keranjang
  ADD COLUMN IF NOT EXISTS id_varian_produk INT NULL
    REFERENCES varian_produk(id) ON DELETE SET NULL;

ALTER TABLE detail_transaksi
  ADD COLUMN IF NOT EXISTS id_varian_produk INT NULL
    REFERENCES varian_produk(id) ON DELETE SET NULL;

-- 5. Tabel Notifikasi Lintas Peran (In-App Notification)
CREATE TABLE IF NOT EXISTS notifikasi (
  id SERIAL PRIMARY KEY,
  id_user INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  judul VARCHAR(150) NOT NULL,
  pesan TEXT NOT NULL,
  tipe VARCHAR(30) NOT NULL DEFAULT 'order',
  tautan VARCHAR(255) NULL,
  status_dibaca BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 6. Trigger Otomatisasi Sinkronisasi Stok Induk Produk dari Stok Varian
CREATE OR REPLACE FUNCTION fn_sync_stok_produk_dari_varian()
RETURNS TRIGGER AS $$
DECLARE
  v_id_produk INT;
  v_total_stok INT;
BEGIN
  v_id_produk := COALESCE(NEW.id_produk, OLD.id_produk);

  SELECT COALESCE(SUM(stok), 0)
    INTO v_total_stok
    FROM varian_produk
   WHERE id_produk = v_id_produk;

  UPDATE produk
     SET stok = v_total_stok,
         status_tersedia = (v_total_stok > 0)
   WHERE id = v_id_produk;

  RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_sync_stok_varian ON varian_produk;
CREATE TRIGGER trg_sync_stok_varian
AFTER INSERT OR UPDATE OF stok OR DELETE ON varian_produk
FOR EACH ROW
EXECUTE FUNCTION fn_sync_stok_produk_dari_varian();

-- 7. Indeks Optimasi Performa Query (Hasil Evaluasi EXPLAIN ANALYZE)
CREATE INDEX IF NOT EXISTS idx_transaksi_user_created
  ON transaksi(id_user, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_transaksi_status
  ON transaksi(status_transaksi);

CREATE INDEX IF NOT EXISTS idx_detail_transaksi_id_transaksi
  ON detail_transaksi(id_transaksi);

CREATE INDEX IF NOT EXISTS idx_varian_produk_id_produk
  ON varian_produk(id_produk);

CREATE INDEX IF NOT EXISTS idx_notifikasi_user_unread
  ON notifikasi(id_user, status_dibaca, created_at DESC);