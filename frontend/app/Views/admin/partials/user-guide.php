<?php
/**
 * @var string[] $roles
 * @var bool     $isSuperAdmin
 */
$roles = array_map('strval', $roles ?? []);
$isSuperAdmin = (bool) ($isSuperAdmin ?? false);
$isAdminPenjual = in_array('admin_penjual', $roles, true);
$isPenjual = in_array('penjual', $roles, true);

$guides = [];
$passwordGuide = [
    'title' => 'Lupa Password',
    'items' => [
        'Klik menu Lupa Password pada halaman login.',
        'Masukkan alamat email yang telah terdaftar pada akun. Pastikan alamat email benar karena sistem hanya mengirimkan satu password sementara.',
        'Periksa email untuk mendapatkan password sementara. Password tersebut memiliki masa berlaku selama 30 menit.',
        'Login menggunakan username yang terdaftar dan password sementara yang diterima melalui email.',
        'Setelah berhasil login, pengguna akan diarahkan secara otomatis ke halaman Profil untuk mengganti password.',
        'Masukkan dan simpan password baru melalui halaman Profil.',
        'Gunakan password baru tersebut untuk login pada kesempatan berikutnya.',
    ],
];

if ($isSuperAdmin) {
    $guides[] = [
        'title' => 'Panduan Super Admin',
        'intro' => 'Kelola akun, hak akses, dan pengawasan operasional kantin.',
        'steps' => [
            [
                'title' => 'Masuk',
                'items' => [
                    'Akun Super Admin dibuat oleh sistem/pengelola yang punya hak kelola pengguna (tidak ada daftar publik).',
                    'Login lewat halaman login staf dengan username dan password.',
                    'Setelah masuk, kamu diarahkan ke Dashboard Super Admin.',
                ],
            ],
            [
                'title' => 'Dashboard',
                'items' => [
                    'Lihat ringkasan akun (pending/aktif/ditolak/nonaktif), pendapatan, transaksi, antrian, dan stok menipis.',
                    'Gunakan pintasan ke Manajemen Pengguna, Hak Akses, Antrian, Laporan, dan Menu & Stok.',
                ],
            ],
            [
                'title' => 'Verifikasi akun',
                'items' => [
                    'Cek pendaftar role Penjual yang berstatus pending di Manajemen Pengguna.',
                    'Setujui (aktif) atau tolak (ditolak/nonaktif) sesuai data yang valid.',
                    'Tetapkan atau ubah role pengguna lewat menu Pengguna dan Hak Akses.',
                ],
            ],
            [
                'title' => 'Pengawasan transaksi & stok',
                'items' => [
                    'Pantau metrik operasional dari Dashboard Super Admin dan laporan transaksi.',
                    'Buka Antrian, Menu & Stok, Mutasi, dan katalog POS untuk melihat data seluruh kantin (mode lihat saja).',
                    'Ubah status pesanan, transaksi POS, serta tambah/hapus menu dilakukan oleh Admin Penjual atau Penjual.',
                    'Tidak ada modul persetujuan titipan barang terpisah; produk milik penjual langsung dikelola lewat menu/stok.',
                ],
            ],
            [
                'title' => 'Kelola akun & keluar',
                'items' => [
                    'Nonaktifkan, ubah status, atau atur role akun dari daftar pengguna.',
                    'Logout mengakhiri sesi dan kembali ke halaman login.',
                ],
            ],
            $passwordGuide,
        ],
        
    ];
}

if ($isAdminPenjual) {
    $guides[] = [
        'title' => 'Panduan Admin Penjual',
        'intro' => 'Fokus melayani kasir/POS, antrian pesanan, laporan stand, dan pengaturan stand.',
        'steps' => [
            [
                'title' => 'Masuk',
                'items' => [
                    'Akun Admin Penjual dibuat/ditetapkan oleh Super Admin (tidak ada daftar publik khusus admin).',
                    'Login lewat halaman login staf.',
                    'Pastikan profil stand sudah terhubung agar POS dan antrian berjalan.',
                ],
            ],
            [
                'title' => 'Lihat menu & stok',
                'items' => [
                    'Menu bisa dilihat untuk operasional kasir.',
                    'Penambahan/pengubahan/penghapusan menu serta penyesuaian stok dilakukan oleh role Penjual atau Super Admin yang punya hak kelola produk.',
                ],
            ],
            [
                'title' => 'Terima dan proses pesanan',
                'items' => [
                    'Pantau pesanan masuk di Antrian.',
                    'Konfirmasi pembayaran tunai atau QRIS.',
                    'Ubah status berurutan: Menunggu Konfirmasi → Diterima → Dibuat/Diproses → Siap Ambil → Selesai. Batalkan bila pembayaran tidak sesuai.',
                ],
            ],
            [
                'title' => 'POS & serahkan pesanan',
                'items' => [
                    'Gunakan POS untuk penjualan walk-in atau validasi tiket.',
                    'Saat pembeli datang, cocokkan kode/nomor pesanan lalu serahkan dan selesaikan status.',
                    'Pantau laporan stand dan atur pengaturan stand bila perlu.',
                ],
            ],
            [
                'title' => 'Keluar',
                'items' => [
                    'Logout mengakhiri sesi dan kembali ke halaman login.',
                ],
            ],
            $passwordGuide,
        ],
    ];
}

if ($isPenjual) {
    $guides[] = [
        'title' => 'Panduan Penjual',
        'intro' => 'Kelola menu dan stok produk milikmu yang dititipkan di stand kantin.',
        'steps' => [
            [
                'title' => 'Daftar dan login',
                'items' => [
                    'Daftar lewat formulir pendaftaran penjual (username, email, password, no HP).',
                    'Akun berstatus pending sampai disetujui Super Admin.',
                    'Setelah aktif, login lewat halaman login staf dan masuk ke dashboard produk.',
                ],
            ],
            [
                'title' => 'Kelola menu',
                'items' => [
                    'Tambah menu baru: isi nama, kategori, harga, foto, dan stok awal.',
                    'Ubah data atau harga menu milikmu.',
                    'Nonaktifkan/hapus menu yang sudah tidak dijual.',
                    'Produk tersimpan di stand utama dengan kepemilikan penjual (titipan lewat data produk, tanpa alur persetujuan terpisah).',
                ],
            ],
            [
                'title' => 'Update stok',
                'items' => [
                    'Catat mutasi stok (masuk/keluar/penyesuaian) per varian/menu.',
                    'Stok 0 otomatis tidak bisa dipesan pembeli (ditandai Habis).',
                    'Perubahan stok terlihat di sisi pembeli setelah tersimpan.',
                ],
            ],
            [
                'title' => 'Pantau & keluar',
                'items' => [
                    'Pantau analitik produk milikmu di dashboard.',
                    'Logout mengakhiri sesi dan kembali ke halaman login.',
                ],
            ],
            $passwordGuide,
        ],
    ];
}

if ($guides === []):
    $guides[] = [
        'title' => 'Panduan Akun Staf',
        'intro' => 'Gunakan menu sidebar sesuai role yang diberikan Super Admin.',
        'steps' => [
            [
                'title' => 'Umum',
                'items' => [
                    'Login dengan akun staf yang sudah aktif.',
                    'Akses fitur mengikuti permission role kamu.',
                    'Logout mengakhiri sesi dan kembali ke halaman login.',
                ],
            ],
            $passwordGuide,
        ],
    ];
endif;
?>

<?php foreach ($guides as $guide): ?>
  <section class="gk-admin-card gk-user-guide">
    <h2><?= gk_h($guide['title']) ?></h2>
    <p class="gk-user-guide-intro"><?= gk_h($guide['intro']) ?></p>
    <ol class="gk-user-guide-list">
      <?php foreach ($guide['steps'] as $step): ?>
        <li>
          <h3><?= gk_h($step['title']) ?></h3>
          <ul>
            <?php foreach ($step['items'] as $item): ?>
              <li><?= gk_h($item) ?></li>
            <?php endforeach; ?>
          </ul>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
<?php endforeach; ?>
