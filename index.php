<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$stats = ['total' => 0, 'tindak' => 0];
try {
    $stats['total'] = (int)db()->query('SELECT COUNT(*) FROM reports')->fetchColumn();
    $stats['tindak'] = (int)db()->query("SELECT COUNT(*) FROM reports WHERE status IN ('ditindaklanjuti','selesai')")->fetchColumn();
} catch (Throwable $e) {
    // abaikan; statistik bersifat opsional
}

render_header('Lapor dengan aman dan anonim', 'beranda');
?>
<section class="hero">
  <div class="wrap hero-grid">
    <div>
      <p class="eyebrow">Platform pelaporan anonim</p>
      <h1>Bersuara tanpa harus menyebutkan nama.</h1>
      <p class="lead">Saluran aman bagi korban dan saksi perundungan, kekerasan, serta penyalahgunaan wewenang. Tanpa akun, tanpa menyimpan identitas, dan Anda tetap bisa berkomunikasi dengan pengelola melalui kode rahasia.</p>
      <div class="hero-cta">
        <a class="btn btn-accent btn-lg" href="<?= e(url('lapor.php')) ?>">Buat laporan</a>
        <a class="btn btn-outline-light btn-lg" href="<?= e(url('cek.php')) ?>">Cek status laporan</a>
      </div>
    </div>
    <aside class="hero-card" aria-label="Ringkasan perlindungan">
      <h2>Perlindungan bawaan</h2>
      <ul class="tick">
        <li>Tidak ada akun, email, atau nomor telepon yang diminta</li>
        <li>Kode pelacakan disimpan dalam bentuk hash</li>
        <li>Metadata foto bukti (lokasi, perangkat) dihapus otomatis</li>
        <li>Alamat IP tidak disimpan bersama laporan</li>
      </ul>
    </aside>
  </div>
</section>

<?php if ($stats['total'] >= 10): ?>
<section class="stats">
  <div class="wrap stats-row">
    <div><strong><?= number_format($stats['total'], 0, ',', '.') ?></strong><span>laporan diterima</span></div>
    <div><strong><?= number_format($stats['tindak'], 0, ',', '.') ?></strong><span>ditindaklanjuti / selesai</span></div>
  </div>
</section>
<?php endif; ?>

<section class="section" id="cara-kerja">
  <div class="wrap">
    <h2 class="section-title">Cara kerja</h2>
    <p class="section-sub">Tiga langkah sederhana, tanpa registrasi.</p>
    <ol class="steps">
      <li>
        <span class="step-no">1</span>
        <h3>Tulis laporan</h3>
        <p>Ceritakan kejadian sejelas yang Anda mampu. Lampirkan foto bukti bila ada. Anda tidak perlu menulis nama.</p>
      </li>
      <li>
        <span class="step-no">2</span>
        <h3>Simpan kode rahasia</h3>
        <p>Setelah terkirim, Anda menerima kode pelacakan. Kode ini <strong>hanya tampil sekali</strong> dan tidak dapat dipulihkan.</p>
      </li>
      <li>
        <span class="step-no">3</span>
        <h3>Pantau &amp; berkomunikasi</h3>
        <p>Gunakan kode untuk melihat status dan membalas pertanyaan pengelola secara anonim.</p>
      </li>
    </ol>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <h2 class="section-title">Jenis laporan yang diterima</h2>
    <p class="section-sub">Jika kasus Anda tidak tercantum, pilih “Lainnya”.</p>
    <ul class="cat-grid">
      <?php foreach (categories() as $label): ?>
        <li><?= e($label) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<section class="section">
  <div class="wrap two-col">
    <div class="emergency">
      <h2>Dalam bahaya sekarang?</h2>
      <p>Laporan di sini ditinjau oleh pengelola dan <strong>tidak bersifat darurat seketika</strong>. Bila ada ancaman langsung terhadap keselamatan, segera hubungi <strong>112</strong> atau minta bantuan orang dewasa tepercaya di dekat Anda.</p>
      <p>Untuk pengaduan kekerasan terhadap perempuan dan anak, tersedia layanan <strong>SAPA 129</strong>.</p>
    </div>
    <div>
      <h2 class="section-title small">Pertanyaan umum</h2>
      <details>
        <summary>Apakah identitas saya benar-benar tidak diketahui?</summary>
        <p>Sistem tidak meminta maupun menyimpan nama, kontak, atau akun Anda. Namun isi cerita bisa saja membuat Anda dikenali (misalnya detail yang hanya diketahui sedikit orang). Baca <a href="<?= e(url('privasi.php')) ?>">Privasi &amp; Keamanan</a> untuk tips menjaga anonimitas.</p>
      </details>
      <details>
        <summary>Bagaimana jika kode pelacakan hilang?</summary>
        <p>Kode tidak dapat dipulihkan karena kami sengaja tidak menyimpannya dalam bentuk asli. Anda dapat membuat laporan baru dan menyebutkan bahwa laporan sebelumnya telah dikirim.</p>
      </details>
      <details>
        <summary>Berapa lama laporan ditanggapi?</summary>
        <p>Tiap laporan ditinjau secara manual oleh pengelola. Pantau status dan pesan melalui halaman <a href="<?= e(url('cek.php')) ?>">Cek Status</a>.</p>
      </details>
      <details>
        <summary>Apakah laporan palsu diperbolehkan?</summary>
        <p>Tidak. Laporan yang sengaja dibuat untuk memfitnah atau menjatuhkan orang lain akan ditolak.</p>
      </details>
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="wrap cta-row">
    <div>
      <h2>Anda tidak sendirian.</h2>
      <p>Satu laporan bisa membantu menghentikan masalah bagi banyak orang.</p>
    </div>
    <a class="btn btn-accent btn-lg" href="<?= e(url('lapor.php')) ?>">Mulai laporan</a>
  </div>
</section>
<?php render_footer();
