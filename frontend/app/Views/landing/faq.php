<div class="gk-home-greeting">
  <h1>FAQ</h1>
  <p>Pertanyaan yang sering ditanyakan tentang Go Kantin.</p>
</div>

<div class="gk-faq">
  <ul class="sb-faq gk-faq-list">
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Apakah saya harus login untuk melihat menu?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
        Tidak. Katalog dan beranda publik bisa dilihat tanpa login. Login diperlukan untuk memesan,
        mengelola keranjang, dan melihat status pesanan.
      </div>
    </li>
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Bagaimana cara memesan makanan?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
        Login sebagai pembeli, buka Menu Kantin, pilih produk, tambahkan ke keranjang, lalu checkout.
        Setelah itu pantau status pesanan sampai siap diambil.
      </div>
    </li>
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Di mana saya mengambil pesanan?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
        Ambil pesanan langsung di kantin sesuai informasi pada detail pesanan. Datang saat status
        pesanan menunjukkan siap diambil agar antrean lebih lancar.
      </div>
    </li>
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Apa arti indikator antrian di beranda?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
        Indikator menampilkan perkiraan kepadatan antrian kantin pada slot waktu saat ini
        (misalnya Sepi, Ramai, atau Penuh) agar kamu bisa memilih waktu ambil yang lebih nyaman.
      </div>
    </li>
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Kapan jam operasional kantin?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
        Umumnya Senin–Jumat pukul <?= gk_h(gk_jam_operasional()['label']) ?>. Jam operasional juga ditampilkan di bagian atas halaman.
      </div>
    </li>
    <li>
      <div class="sb-question">
        <span class="gk-faq-q">Bagaimana jika saya lupa password?</span>
        <span class="sb-plus-minus-toggle sb-collapsed"></span>
      </div>
      <div class="sb-answer">
      Jika pengguna lupa password, ikuti langkah-langkah berikut untuk mendapatkan password sementara dan mengatur ulang password:
      <div class="sb-answer-ul">
        <ul>
        <li>Klik text "Lupa Password" pada halaman login.</li>
        <li>Masukkan alamat email yang telah terdaftar pada akun. Pastikan alamat email benar karena sistem hanya mengirimkan satu password sementara..</li>
        <li>Periksa email untuk mendapatkan password sementara yang dikirimkan oleh sistem. Password sementara memiliki masa berlaku selama 30 menit.</li>
        <li>Login menggunakan username yang terdaftar dan password sementara yang diterima melalui email.</li>
        <li>Setelah berhasil login, pengguna akan diarahkan secara otomatis ke halaman Profil untuk mengganti password.</li>
        <li>Masukkan dan simpan password baru melalui halaman Profil.</li>
      </ul>
      </div>
      </div>
    </li>
  </ul>
</div>