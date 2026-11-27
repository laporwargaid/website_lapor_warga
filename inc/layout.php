<?php
declare(strict_types=1);

function render_header(string $title, string $active = '', bool $noindex = false): void
{
    $site = (string)cfg('site_name', 'LAPOR WARGA');
    $nav = [
        'beranda' => ['', 'Beranda'],
        'lapor' => ['lapor.php', 'Buat Laporan'],
        'cek' => ['cek.php', 'Cek Status'],
        'privasi' => ['privasi.php', 'Privasi & Keamanan'],
    ];
    ?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($site) ?></title>
<meta name="description" content="<?= e($site) ?> — saluran pelaporan anonim untuk perundungan, kekerasan, dan penyalahgunaan wewenang. Tanpa akun, identitas terlindungi.">
<meta name="theme-color" content="#0e2a47">
<?php if ($noindex): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<link rel="icon" href="<?= e(logo_url()) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<a href="https://www.google.com" class="quick-exit" data-quick-exit rel="noopener noreferrer" title="Tinggalkan situs ini segera (atau tekan Esc tiga kali)">Keluar cepat ✕</a>
<div class="topbar"><div class="wrap">
  <span>Platform pelaporan independen</span>
  <span class="topbar-r">Identitas pelapor dilindungi</span>
</div></div>
<header class="site-header">
  <div class="wrap nav-row">
    <a class="brand" href="<?= e(url()) ?>">
      <img src="<?= e(logo_url()) ?>" alt="" width="40" height="40">
      <span class="brand-text"><strong><?= e($site) ?></strong><small>Suara aman, identitas terlindungi</small></span>
    </a>
    <button class="nav-toggle" type="button" aria-label="Buka menu" aria-expanded="false" data-nav-toggle>
      <span></span><span></span><span></span>
    </button>
    <nav class="main-nav" data-nav>
      <?php foreach ($nav as $key => [$href, $label]): ?>
        <a href="<?= e(url($href)) ?>"<?= $active === $key ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<main>
<?php
}

function render_footer(): void
{
    $site = (string)cfg('site_name', 'LAPOR WARGA');
    ?>
</main>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <div class="footer-brand"><?= e($site) ?></div>
      <p>Saluran pelaporan anonim bagi korban dan saksi perundungan, kekerasan, dan penyalahgunaan wewenang.</p>
    </div>
    <div>
      <h4>Tautan</h4>
      <ul>
        <li><a href="<?= e(url('lapor.php')) ?>">Buat laporan</a></li>
        <li><a href="<?= e(url('cek.php')) ?>">Cek status laporan</a></li>
        <li><a href="<?= e(url('privasi.php')) ?>">Privasi &amp; keamanan</a></li>
      </ul>
    </div>
    <div>
      <h4>Keadaan darurat</h4>
      <p>Bila ada bahaya langsung, hubungi <strong>112</strong>. Pengaduan kekerasan terhadap perempuan dan anak: <strong>SAPA 129</strong>.</p>
    </div>
  </div>
  <div class="wrap footer-note">
    <p><?= e($site) ?> adalah platform independen dan bukan layanan resmi pemerintah. &copy; <?= date('Y') ?> <?= e($site) ?>.</p>
  </div>
</footer>
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
<?php
}

function render_flashes(): void
{
    foreach (flashes() as $f) {
        echo '<div class="alert alert-' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>';
    }
}

/* ---------- Admin ---------- */

function admin_header(string $title, string $active = ''): void
{
    $site = (string)cfg('site_name', 'LAPOR WARGA');
    $nav = [
        'dasbor' => ['admin/index.php', 'Dasbor'],
        'templat' => ['admin/templat.php', 'Templat balasan'],
        'log' => ['admin/log.php', 'Log aktivitas'],
        'akun' => ['admin/akun.php', 'Akun'],
    ];
    ?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Admin <?= e($site) ?></title>
<link rel="icon" href="<?= e(logo_url()) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="admin">
<div class="admin-shell">
  <aside class="admin-side">
    <a class="brand brand-light" href="<?= e(url('admin/index.php')) ?>">
      <img src="<?= e(logo_url()) ?>" alt="" width="36" height="36">
      <span class="brand-text"><strong><?= e($site) ?></strong><small>Panel Admin</small></span>
    </a>
    <nav>
      <?php foreach ($nav as $key => [$href, $label]): ?>
        <a href="<?= e(url($href)) ?>"<?= $active === $key ? ' class="active"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="<?= e(url()) ?>" target="_blank" rel="noopener">Lihat situs</a>
    </nav>
    <form method="post" action="<?= e(url('admin/logout.php')) ?>" class="side-logout">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-ghost-light btn-sm">Keluar (<?= e((string)($_SESSION['admin_user'] ?? '')) ?>)</button>
    </form>
  </aside>
  <section class="admin-main">
    <h1 class="admin-title"><?= e($title) ?></h1>
    <?php render_flashes(); ?>
<?php
}

function admin_footer(): void
{
    ?>
  </section>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
<?php
}
