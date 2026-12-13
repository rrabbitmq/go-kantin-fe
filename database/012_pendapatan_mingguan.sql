-- PURPOSE  : Izinkan jenis_periode mingguan pada settlement pendapatan
BEGIN;

ALTER TABLE pendapatan_periode
  DROP CONSTRAINT IF EXISTS pendapatan_periode_jenis_periode_check;

ALTER TABLE pendapatan_periode
  ADD CONSTRAINT pendapatan_periode_jenis_periode_check
  CHECK (jenis_periode IN ('harian', 'mingguan', 'bulanan'));

COMMIT;
