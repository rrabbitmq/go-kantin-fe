-- PURPOSE  : Rasio aktif Pemasok + Kantin (stand digabung ke platform)
-- Jalankan: psql -U postgres -d go_kantin -f database/011_pendapatan_rasio_kantin.sql
-- Kolom persen_stand tetap ada (0) agar nanti bisa dipisah lagi.

BEGIN;

INSERT INTO pendapatan_rasio (persen_pemasok, persen_stand, persen_platform)
VALUES (70, 0, 30);

COMMIT;
