<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';

if (!empty($_SESSION['admin_id'])) {
    redirect('admin/index.php');
}

function finish_login(int $id, string $username, string $finalHash): never
{
    session_regenerate_id(true);
    unset($_SESSION['pending_2fa']);
    $_SESSION['admin_id'] = $id;
    $_SESSION['admin_user'] = $username;
    $_SESSION['admin_last'] = time();
    $_SESSION['admin_since'] = time();
    $_SESSION['admin_fp'] = admin_fp($finalHash);
    audit('login_ok');
    redirect('admin/index.php');
}

$error = '';
$pending = $_SESSION['pending_2fa'] ?? null;
if (is_array($pending) && time() - (int)($pending['t'] ?? 0) > 300) {
    unset($_SESSION['pending_2fa']);
    $pending = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (rate_limited('login', 5, 900)) {
        $error = 'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.';
    } elseif (is_array($pending) && ($_POST['step'] ?? '') === 'totp') {
        $st = db()->prepare('SELECT id, username, password_hash, totp_secret FROM admins WHERE id = ?');
        $st->execute([(int)$pending['id']]);
        $row = $st->fetch();
        $ok = $row
            && (string)($row['totp_secret'] ?? '') !== ''
            && hash_equals(admin_fp((string)$row['password_hash']), (string)($pending['fp'] ?? ''))
            && totp_verify(dec((string)$row['totp_secret']), (string)($_POST['code'] ?? ''));
        if ($ok) {
            finish_login((int)$row['id'], (string)$row['username'], (string)$row['password_hash']);
        }
        rate_hit('login');
        audit('login_gagal', '2FA salah', $row ? (string)$row['username'] : '?');
        $error = 'Kode verifikasi salah atau kedaluwarsa.';
    } else {
        $user = trim((string)($_POST['username'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');

        $st = db()->prepare('SELECT id, username, password_hash, totp_secret FROM admins WHERE username = ?');
        $st->execute([$user]);
        $row = $st->fetch();
        // Hash tiruan agar waktu respons tidak membocorkan keberadaan username
        $hash = $row['password_hash'] ?? '$2y$10$g0yKIbJV7MltpBhTbxfczuF4YS.U2CHyWqjim3aCSeU7Fi3vIKk4.';
        $ok = password_verify($pass, $hash);
        if ($row && $ok) {
            $finalHash = (string)$row['password_hash'];
            if (password_needs_rehash($finalHash, PASSWORD_DEFAULT)) {
                $finalHash = password_hash($pass, PASSWORD_DEFAULT);
                db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
                    ->execute([$finalHash, $row['id']]);
            }
            if ((string)($row['totp_secret'] ?? '') !== '') {
                // Password benar, tinggal kode 2FA
                $_SESSION['pending_2fa'] = ['id' => (int)$row['id'], 't' => time(), 'fp' => admin_fp($finalHash)];
                redirect('admin/login.php');
            }
            finish_login((int)$row['id'], (string)$row['username'], $finalHash);
        }
        rate_hit('login');
        audit('login_gagal', '', preg_match('/^[A-Za-z0-9_]{3,30}$/', $user) ? $user : '?');
        $error = 'Username atau password salah.';
    }
}

$site = (string)cfg('site_name', 'LAPOR WARGA');
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Masuk · Admin <?= e($site) ?></title>
<link rel="icon" href="<?= e(logo_url()) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <a class="brand" href="<?= e(url()) ?>">
      <img src="<?= e(logo_url()) ?>" alt="" width="40" height="40">
      <span class="brand-text"><strong><?= e($site) ?></strong><small>Panel Admin</small></span>
    </a>
    <?php render_flashes(); ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (is_array($pending)): ?>
    <form method="post" class="form" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="step" value="totp">
      <div class="field">
        <label for="code">Kode verifikasi (aplikasi autentikator)</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" required autofocus autocomplete="one-time-code">
      </div>
      <button type="submit" class="btn btn-primary btn-lg btn-block">Verifikasi</button>
    </form>
<?php else: ?>
    <form method="post" class="form" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" required autofocus autocomplete="username">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn btn-primary btn-lg btn-block">Masuk</button>
    </form>
<?php endif; ?>
  </div>
</div>
</body>
</html>
