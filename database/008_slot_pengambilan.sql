ALTER TABLE transaksi ADD COLUMN IF NOT EXISTS slot_mulai TIMESTAMPTZ, ADD COLUMN IF NOT EXISTS slot_selesai TIMESTAMPTZ;
CREATE INDEX IF NOT EXISTS idx_transaksi_slot ON transaksi (slot_mulai);
INSERT INTO pengaturan_sistem (kunci, nilai, deskripsi) VALUES
  ('jam_buka', '08:00', 'Jam buka (WIB)'), ('jam_tutup', '15:00', 'Jam tutup (WIB)'),
  ('durasi_slot_menit', '60', 'Lama satu slot pengambilan'), ('batas_antrian_ramai', '10', 'Orang per slot dianggap ramai')
ON CONFLICT (kunci) DO NOTHING;