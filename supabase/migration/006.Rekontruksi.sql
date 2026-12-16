BEGIN;

-- 1. Penambahan Kolom Keamanan Akun & Lupa Password (SMTP) pada Tabel users
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS temp_password_hash VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS temp_password_expires_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS wajib_ganti_password BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE;

-- 2. Penambahan Kolom Antrean & Estimasi Waktu pada Tabel transaksi
-- (slot_mulai, slot_selesai, dan catatan_pembeli sudah ada di 001_DDL)
ALTER TABLE transaksi
    ADD COLUMN IF NOT EXISTS nomor_antrian VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS eta_minutes INTEGER NOT NULL DEFAULT 15;

-- 3. Penambahan Kolom Integrasi Midtrans QRIS & Pengingat pada Tabel pembayaran
-- (snap_token dan waktu_bayar sudah ada di 001_DDL)
ALTER TABLE pembayaran
    ADD COLUMN IF NOT EXISTS is_qris_reminded BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS paid_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS metode_midtrans VARCHAR(50) NULL;

-- 4. Penambahan Foto per Varian & Snapshot Gambar pada Detail Transaksi
ALTER TABLE varian_produk
    ADD COLUMN IF NOT EXISTS gambar VARCHAR(255) NULL;

ALTER TABLE detail_transaksi
    ADD COLUMN IF NOT EXISTS gambar_varian_snapshot VARCHAR(255) NULL;

-- 5. Penambahan Kolom Tipe & Tautan pada Tabel notifikasi yang Sudah Ada
ALTER TABLE notifikasi
    ADD COLUMN IF NOT EXISTS tipe VARCHAR(30) NOT NULL DEFAULT 'order',
    ADD COLUMN IF NOT EXISTS tautan VARCHAR(255) NULL;

-- 6. Bersihkan Trigger Lama jika Terlanjur Dibuat dari Versi Sebelumnya
DROP TRIGGER IF EXISTS trg_sync_stok_varian ON varian_produk;
DROP FUNCTION IF EXISTS fn_sync_stok_produk_dari_varian();

-- 7. Seed Default Pengaturan Sistem
INSERT INTO pengaturan_sistem (kunci, nilai, deskripsi) VALUES
    ('biaya_layanan', '0', 'Biaya layanan platform per transaksi (Rupiah)'),
    ('jam_buka_default', '08:00', 'Jam buka default stand kantin'),
    ('jam_tutup_default', '15:00', 'Jam tutup default stand kantin')
ON CONFLICT (kunci) DO NOTHING;

COMMIT;

BEGIN;

-- Indeks baru untuk mempercepat pengambilan varian aktif per produk pada katalog & modal varian
CREATE INDEX IF NOT EXISTS idx_varian_produk_id_aktif
    ON varian_produk(id_produk, status_aktif);

-- Indeks baru untuk mempercepat pencarian tiket & antrean pesanan
CREATE INDEX IF NOT EXISTS idx_transaksi_nomor_antrian
    ON transaksi(nomor_antrian)
    WHERE nomor_antrian IS NOT NULL;

-- Indeks baru untuk mempercepat lookup webhook & sinkronisasi status Midtrans QRIS
CREATE INDEX IF NOT EXISTS idx_pembayaran_nomor_pesanan_provider
    ON pembayaran(nomor_pesanan_provider)
    WHERE nomor_pesanan_provider IS NOT NULL;

COMMIT;