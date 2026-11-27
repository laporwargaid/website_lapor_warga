<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

render_header('Privasi & keamanan', 'privasi');
?>
<section class="page-head">
  <div class="wrap">
    <h1>Privasi &amp; keamanan</h1>
    <p>Apa yang kami simpan, apa yang tidak, dan batas perlindungannya.</p>
  </div>
</section>

<section class="section tight">
  <div class="wrap narrow prose">
    <h2>Yang kami simpan</h2>
    <ul>
      <li>Isi laporan: jenis, tempat kejadian, tanggal (bila diisi), urgensi, dan kronologi.</li>
      <li>Gambar bukti yang Anda unggah, setelah diproses ulang sehingga metadata (lokasi GPS, tipe perangkat, waktu pemotretan) dibuang.</li>
      <li>Pesan antara Anda dan pengelola. Kronologi dan isi pesan disimpan dalam bentuk terenkripsi di database.</li>
      <li>Kode pelacakan dalam bentuk <em>hash</em> satu arah, bukan kode aslinya.</li>
    </ul>

    <h2>Yang tidak kami minta atau simpan</h2>
    <ul>
      <li>Nama, email, nomor telepon, atau akun apa pun.</li>
      <li>Alamat IP yang dikaitkan dengan laporan.</li>
      <li>Nama asli berkas gambar yang diunggah.</li>
    </ul>

    <h2>Pembatas spam</h2>
    <p>Untuk mencegah penyalahgunaan, sistem membatasi jumlah kiriman per jaringan. Pembatas ini memakai nilai <em>hash</em> yang berubah setiap hari dan terpisah dari tabel laporan; datanya dihapus otomatis dalam 24 jam.</p>

    <h2>Batas perlindungan yang perlu Anda ketahui</h2>
    <ul>
      <li><strong>Isi cerita dapat mengungkap identitas.</strong> Detail yang hanya diketahui segelintir orang (waktu, tempat, kejadian khusus) bisa membuat Anda dikenali.</li>
      <li><strong>Log server hosting.</strong> Penyedia hosting umumnya mencatat akses ke situs di tingkat server. Catatan ini berada di luar aplikasi dan tunduk pada kebijakan penyedia hosting.</li>
      <li><strong>Gambar bukti</strong> tetap bisa memuat identitas dalam isi gambarnya (misalnya tangkapan layar yang menampilkan nama akun Anda). Tutup bagian tersebut sebelum mengunggah.</li>
      <li><strong>Waktu dibulatkan.</strong> Waktu pengiriman laporan dan pesan Anda dicatat dibulatkan ke jam terdekat, agar sulit dicocokkan dengan catatan akses server.</li>
      <li><strong>Kode pelacakan tidak dapat dipulihkan.</strong> Siapa pun yang memegang kode dapat membuka laporan Anda, jadi simpan baik-baik.</li>
    </ul>

    <h2>Tips menjaga anonimitas</h2>
    <ul>
      <li>Gunakan perangkat dan jaringan yang tidak dipantau pihak yang Anda laporkan.</li>
      <li>Gunakan mode penjelajahan pribadi, dan hapus riwayat setelah selesai.</li>
      <li>Gunakan inisial alih-alih nama lengkap bila memungkinkan.</li>
      <li>Gunakan tombol <strong>Keluar cepat</strong> (atau tekan Esc tiga kali) bila Anda perlu meninggalkan situs dengan segera.</li>
      <li>Jangan membagikan kode pelacakan lewat akun atau pesan yang dapat dikaitkan dengan Anda.</li>
    </ul>

    <h2>Siapa yang dapat membaca laporan</h2>
    <p>Hanya pengelola yang memiliki akun admin. Setiap akun dilindungi kata sandi, dan sesi akan berakhir otomatis bila tidak aktif.</p>

    <div class="emergency">
      <h2>Butuh bantuan segera?</h2>
      <p>Hubungi <strong>112</strong> untuk keadaan darurat, atau <strong>SAPA 129</strong> untuk pengaduan kekerasan terhadap perempuan dan anak.</p>
    </div>
  </div>
</section>
<?php render_footer();
