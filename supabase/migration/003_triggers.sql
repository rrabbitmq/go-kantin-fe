BEGIN;

-- TR1: Otomatis perbarui updated_at pada tabel users
DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at
BEFORE UPDATE ON users
FOR EACH ROW
EXECUTE FUNCTION fn_set_updated_at();

-- TR2: Otomatis perbarui updated_at pada tabel produk
DROP TRIGGER IF EXISTS trg_produk_updated_at ON produk;
CREATE TRIGGER trg_produk_updated_at
BEFORE UPDATE ON produk
FOR EACH ROW
EXECUTE FUNCTION fn_set_updated_at();

-- TR3: Otomatis perbarui updated_at pada tabel keranjang
DROP TRIGGER IF EXISTS trg_keranjang_updated_at ON keranjang;
CREATE TRIGGER trg_keranjang_updated_at
BEFORE UPDATE ON keranjang
FOR EACH ROW
EXECUTE FUNCTION fn_set_updated_at();

-- TR4: Otomatis perbarui updated_at pada tabel pembayaran
DROP TRIGGER IF EXISTS trg_pembayaran_updated_at ON pembayaran;
CREATE TRIGGER trg_pembayaran_updated_at
BEFORE UPDATE ON pembayaran
FOR EACH ROW
EXECUTE FUNCTION fn_set_updated_at();

-- TR5: Otomatis perbarui updated_at pada tabel pengaturan_sistem
DROP TRIGGER IF EXISTS trg_pengaturan_sistem_updated_at ON pengaturan_sistem;
CREATE TRIGGER trg_pengaturan_sistem_updated_at
BEFORE UPDATE ON pengaturan_sistem
FOR EACH ROW
EXECUTE FUNCTION fn_set_updated_at();

-- TR6: Otomatis ubah status_produk menjadi 'habis' / 'aktif' saat stok varian berubah
DROP TRIGGER IF EXISTS trg_varian_sinkron_status_produk ON varian_produk;
CREATE TRIGGER trg_varian_sinkron_status_produk
AFTER INSERT OR UPDATE OF stok, status_aktif ON varian_produk
FOR EACH ROW
EXECUTE FUNCTION fn_sinkron_status_produk_stok();

COMMIT;