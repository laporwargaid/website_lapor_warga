<?php
declare(strict_types=1);

/*
 * Installer satu kali. Setelah sukses, file ini terkunci (install.lock)
 * dan SEBAIKNYA DIHAPUS dari server.
 */

define('ROOT', __DIR__);
require ROOT . '/inc/paths.php';
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

if (is_file(ROOT . '/install.lock')) {
    http_response_code(403);
    exit('Aplikasi sudah terpasang. Hapus file install.php dari server.');
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$checks = [
    'PHP 8.1 atau lebih baru (terdeteksi ' . PHP_VERSION . ')' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'Ekstensi pdo_mysql' => extension_loaded('pdo_mysql'),
    'Enkripsi data tersedia (ekstensi sodium, atau openssl dengan AES-GCM)' => extension_loaded('sodium')
        || (extension_loaded('openssl') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)),
];
// Opsional: tidak memblokir instalasi, fitur terkait menyesuaikan diri
$optional = [];
if (!extension_loaded('gd')) {
    $optional[] = 'Ekstensi gd tidak ada: unggah foto bukti DINONAKTIFKAN (laporan teks tetap jalan). Minta hosting mengaktifkan gd untuk fitur ini.';
}
if (!extension_loaded('curl')) {
    $optional[] = 'Ekstensi curl tidak ada: notifikasi Telegram memakai metode cadangan (butuh allow_url_fopen).';
}
// Utamakan folder privat DI LUAR webroot (config.php + bukti unggahan)
$privDir = lw_private_dir();
$usePriv = false;
if ($privDir !== '') {
    if (!is_dir($privDir . '/uploads')) {
        @mkdir($privDir . '/uploads', 0700, true);
    }
    $usePriv = is_dir($privDir . '/uploads') && is_writable($privDir . '/uploads') && is_writable($privDir);
    if ($usePriv && !is_file($privDir . '/.htaccess')) {
        @file_put_contents($privDir . '/.htaccess', "Require all denied\n");
    }
}
if ($usePriv) {
    $checks['Folder privat di luar webroot dapat dibuat dan ditulis'] = true;
} else {
    @mkdir(ROOT . '/storage/uploads', 0755, true);
    $checks['Folder storage/uploads dapat ditulis'] = is_writable(ROOT . '/storage/uploads');
    $checks['Folder inc dapat ditulis (untuk config.php)'] = is_writable(ROOT . '/inc');
}
$allOk = !in_array(false, $checks, true);

$errors = [];
$done = false;
$selfDeleted = false;
$v = ['db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'admin_user' => 'admin', 'site_name' => 'LAPOR WARGA'];

if ($allOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $dbPass = (string)($_POST['db_pass'] ?? '');
    $adminPass = (string)($_POST['admin_pass'] ?? '');

    if ($v['db_name'] === '' || $v['db_user'] === '') {
        $errors[] = 'Nama database dan pengguna database wajib diisi.';
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $v['admin_user'])) {
        $errors[] = 'Username admin 3–30 karakter (huruf, angka, garis bawah).';
    }
    if (strlen($adminPass) < 10) {
        $errors[] = 'Password admin minimal 10 karakter.';
    }
    if ($v['site_name'] === '' || mb_strlen($v['site_name']) > 60) {
        $errors[] = 'Nama situs wajib diisi (maks. 60 karakter).';
    }

    if (!$errors) {
        try {
            $pdo = new PDO(
                "mysql:host={$v['db_host']};dbname={$v['db_name']};charset=utf8mb4",
                $v['db_user'],
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $sql = [
                "CREATE TABLE IF NOT EXISTS admins (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    username VARCHAR(50) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    created_at DATETIME NOT NULL
                ) $opt",
                "CREATE TABLE IF NOT EXISTS reports (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    code_hash CHAR(64) NOT NULL UNIQUE,
                    category VARCHAR(30) NOT NULL,
                    location VARCHAR(160) NOT NULL,
                    incident_date DATE NULL,
                    description MEDIUMTEXT NOT NULL,
                    urgency ENUM('normal','mendesak') NOT NULL DEFAULT 'normal',
                    status ENUM('baru','diproses','ditindaklanjuti','selesai','ditolak') NOT NULL DEFAULT 'baru',
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    KEY idx_status (status),
                    KEY idx_updated (updated_at)
                ) $opt",
                "CREATE TABLE IF NOT EXISTS messages (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    report_id INT UNSIGNED NOT NULL,
                    sender ENUM('pelapor','admin') NOT NULL,
                    body TEXT NOT NULL,
                    is_read TINYINT(1) NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    KEY idx_report (report_id),
                    CONSTRAINT fk_msg_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
                ) $opt",
                "CREATE TABLE IF NOT EXISTS attachments (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    report_id INT UNSIGNED NOT NULL,
                    stored_name VARCHAR(80) NOT NULL,
                    mime VARCHAR(40) NOT NULL,
                    size INT UNSIGNED NOT NULL,
                    created_at DATETIME NOT NULL,
                    KEY idx_report (report_id),
                    CONSTRAINT fk_att_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
                ) $opt",
                "CREATE TABLE IF NOT EXISTS rate_limits (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    bucket CHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL,
                    KEY idx_bucket (bucket, created_at)
                ) $opt",
            ];
            foreach ($sql as $q) {
                $pdo->exec($q);
            }
            require ROOT . '/inc/schema.php';
            lw_schema_apply($pdo); // tabel/kolom tambahan (2FA, audit log, posisi pelapor)

            date_default_timezone_set('Asia/Jakarta');
            $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)')
                ->execute([$v['admin_user'], password_hash($adminPass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);

            $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            $cfg = [
                'db' => ['host' => $v['db_host'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => $dbPass],
                'base_url' => $base,
                'pepper' => bin2hex(random_bytes(32)),
                'enc_key' => bin2hex(random_bytes(32)),
                'site_name' => $v['site_name'],
                'timezone' => 'Asia/Jakarta',
                'upload_dir' => $usePriv ? $privDir . '/uploads' : ROOT . '/storage/uploads',
            ];
            $cfgPath = $usePriv ? $privDir . '/config.php' : ROOT . '/inc/config.php';
            if (file_put_contents($cfgPath, "<?php\nreturn " . var_export($cfg, true) . ";\n") === false) {
                throw new RuntimeException('Gagal menulis ' . ($usePriv ? 'config.php di folder privat' : 'inc/config.php'));
            }
            @chmod($cfgPath, 0600);
            file_put_contents(ROOT . '/install.lock', date('c'));
            $selfDeleted = @unlink(__FILE__); // hapus installer agar tidak bisa direbut
            $done = true;
        } catch (PDOException $e) {
            $errors[] = 'Koneksi/query database gagal: ' . $e->getMessage()
                . ($e->getCode() === '23000' ? ' (username admin sudah ada?)' : '');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Instalasi · LAPOR WARGA</title>
<style>
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f6f8fb;color:#1b2430;margin:0;padding:32px 16px}
  .box{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e3e8ef;border-radius:14px;padding:28px}
  h1{margin:0 0 4px;font-size:1.4rem;color:#0e2a47} p.sub{margin:0 0 20px;color:#5b6777}
  label{display:block;font-weight:600;margin:14px 0 4px;font-size:.92rem}
  input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #cfd7e2;border-radius:8px;font:inherit}
  button{margin-top:22px;width:100%;padding:12px;border:0;border-radius:8px;background:#0e2a47;color:#fff;font:inherit;font-weight:600;cursor:pointer}
  ul.chk{list-style:none;padding:0;margin:0 0 8px} ul.chk li{padding:4px 0;font-size:.92rem}
  .ok{color:#1f7a4d}.bad{color:#b3342b}.opt{color:#9a6a10}
  .err{background:#fdecea;border:1px solid #f3b9b3;color:#8a251d;padding:10px 14px;border-radius:8px;margin-bottom:12px}
  .good{background:#e8f6ee;border:1px solid #b6e0c7;color:#17603b;padding:14px;border-radius:8px}
  h2{font-size:1rem;margin:22px 0 0;color:#0e2a47}
</style>
</head>
<body>
<div class="box">
  <h1>Instalasi LAPOR WARGA</h1>
  <p class="sub">Buat database kosong di cPanel (MySQL® Databases) lebih dulu, lalu isi formulir ini.</p>

  <ul class="chk">
    <?php foreach ($checks as $label => $ok): ?>
      <li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✔' : '✘' ?> <?= h($label) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php if ($optional): ?>
  <ul class="chk">
    <?php foreach ($optional as $note): ?><li class="opt">⚠ <?= h($note) ?></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <?php if ($done): ?>
    <div class="good">
      <strong>Instalasi berhasil.</strong><br>
      <?= $selfDeleted
          ? 'File <code>install.php</code> sudah dihapus otomatis.'
          : 'Sekarang <strong>hapus file <code>install.php</code></strong> dari server secara manual (penghapusan otomatis gagal).' ?>
      <?= $usePriv
          ? 'Config dan bukti disimpan di folder privat di luar webroot.'
          : '<strong>Perhatian:</strong> folder di luar webroot tidak dapat dibuat, jadi config dan bukti tetap di dalam webroot dan hanya dilindungi <code>.htaccess</code>.' ?>
      Lalu buka
      <a href="admin/login.php">halaman login admin</a> atau <a href="./">beranda situs</a>.
    </div>
  <?php elseif (!$allOk): ?>
    <div class="err">Perbaiki persyaratan yang bertanda ✘ terlebih dahulu (hubungi penyedia hosting untuk ekstensi PHP).</div>
  <?php else: ?>
    <?php foreach ($errors as $err): ?><div class="err"><?= h($err) ?></div><?php endforeach; ?>
    <form method="post" autocomplete="off">
      <h2>Database</h2>
      <label>Host</label><input name="db_host" value="<?= h($v['db_host']) ?>" required>
      <label>Nama database</label><input name="db_name" value="<?= h($v['db_name']) ?>" placeholder="cpuser_laporwarga" required>
      <label>Pengguna database</label><input name="db_user" value="<?= h($v['db_user']) ?>" placeholder="cpuser_lwuser" required>
      <label>Password database</label><input name="db_pass" type="password">
      <h2>Situs &amp; admin</h2>
      <label>Nama situs</label><input name="site_name" value="<?= h($v['site_name']) ?>" required>
      <label>Username admin</label><input name="admin_user" value="<?= h($v['admin_user']) ?>" required>
      <label>Password admin (min. 10 karakter)</label><input name="admin_pass" type="password" required minlength="10">
      <button type="submit">Pasang sekarang</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
