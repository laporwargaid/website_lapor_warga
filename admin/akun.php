<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$pdo = db();
$uid = (int)$_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'password') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $conf = (string)($_POST['confirm'] ?? '');
        $st = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $st->execute([$uid]);
        $row = $st->fetch();
        if (!$row || !password_verify($cur, $row['password_hash'])) {
            flash('error', 'Password saat ini salah.');
        } elseif (strlen($new) < 10) {
            flash('error', 'Password baru minimal 10 karakter.');
        } elseif ($new !== $conf) {
            flash('error', 'Konfirmasi password tidak cocok.');
        } else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
                ->execute([$newHash, $uid]);
            $_SESSION['admin_fp'] = admin_fp($newHash); // sesi lain milik akun ini otomatis tidak valid
            session_regenerate_id(true);
            audit('ganti_password');
            flash('success', 'Password berhasil diganti.');
        }
    } elseif ($action === 'add') {
        $user = trim((string)($_POST['username'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $user)) {
            flash('error', 'Username 3–30 karakter (huruf, angka, garis bawah).');
        } elseif (strlen($pass) < 10) {
            flash('error', 'Password minimal 10 karakter.');
        } else {
            try {
                $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)')
                    ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), now()]);
                flash('success', 'Admin “' . $user . '” ditambahkan.');
                audit('tambah_admin', $user);
            } catch (PDOException $e) {
                flash('error', $e->getCode() === '23000' ? 'Username sudah dipakai.' : 'Gagal menambah admin.');
            }
        }
    } elseif ($action === 'totp_start') {
        $_SESSION['totp_pending'] = b32_encode(random_bytes(20));
    } elseif ($action === 'totp_cancel') {
        unset($_SESSION['totp_pending']);
    } elseif ($action === 'totp_confirm') {
        $pendingSecret = (string)($_SESSION['totp_pending'] ?? '');
        if ($pendingSecret !== '' && totp_verify($pendingSecret, (string)($_POST['code'] ?? ''))) {
            $pdo->prepare('UPDATE admins SET totp_secret = ? WHERE id = ?')->execute([enc($pendingSecret), $uid]);
            unset($_SESSION['totp_pending']);
            audit('aktifkan_2fa');
            flash('success', 'Verifikasi dua langkah aktif.');
        } else {
            flash('error', 'Kode salah. Pastikan jam ponsel akurat lalu coba lagi.');
        }
    } elseif ($action === 'totp_disable') {
        $st = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
        $st->execute([$uid]);
        $row = $st->fetch();
        if ($row && password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) {
            $pdo->prepare('UPDATE admins SET totp_secret = NULL WHERE id = ?')->execute([$uid]);
            audit('nonaktifkan_2fa');
            flash('success', 'Verifikasi dua langkah dinonaktifkan.');
        } else {
            flash('error', 'Password salah.');
        }
    } elseif ($action === 'remove') {
        $rid = (int)($_POST['id'] ?? 0);
        $n = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($rid === $uid) {
            flash('error', 'Anda tidak dapat menghapus akun yang sedang dipakai.');
        } elseif ($n <= 1) {
            flash('error', 'Minimal harus ada satu admin.');
        } else {
            $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$rid]);
            audit('hapus_admin', '#' . $rid);
            flash('success', 'Admin dihapus.');
        }
    }
    redirect('admin/akun.php');
}

$admins = $pdo->query('SELECT id, username, created_at FROM admins ORDER BY id ASC')->fetchAll();
$st = $pdo->prepare('SELECT totp_secret FROM admins WHERE id = ?');
$st->execute([$uid]);
$totpOn = (string)($st->fetchColumn() ?: '') !== '';
$pendingSecret = (string)($_SESSION['totp_pending'] ?? '');
$siteName = (string)cfg('site_name', 'LAPOR WARGA');

admin_header('Akun admin', 'akun');
?>
<div class="case-grid">
  <div>
    <div class="card form">
      <div class="card-head"><h2>Ganti password</h2></div>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="field"><label for="current">Password saat ini</label><input id="current" name="current" type="password" required autocomplete="current-password"></div>
        <div class="field"><label for="new">Password baru (min. 10 karakter)</label><input id="new" name="new" type="password" required minlength="10" autocomplete="new-password"></div>
        <div class="field"><label for="confirm">Ulangi password baru</label><input id="confirm" name="confirm" type="password" required minlength="10" autocomplete="new-password"></div>
        <button type="submit" class="btn btn-primary">Simpan password</button>
      </form>
    </div>

    <div class="card form">
      <div class="card-head"><h2>Verifikasi dua langkah (2FA)</h2></div>
<?php if ($totpOn): ?>
      <p>2FA <strong>aktif</strong> untuk akun ini. Saat login Anda akan diminta kode dari aplikasi autentikator.</p>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_disable">
        <div class="field"><label for="totp-pw">Password saat ini (untuk menonaktifkan)</label><input id="totp-pw" name="current" type="password" required autocomplete="current-password"></div>
        <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan 2FA</button>
      </form>
<?php elseif ($pendingSecret !== ''): ?>
      <p>Di aplikasi autentikator (Google Authenticator, Aegis, dll.) pilih <em>tambah akun → masukkan kunci setup</em>, lalu isi kunci berikut:</p>
      <p><code><?= e(trim(chunk_split($pendingSecret, 4, ' '))) ?></code></p>
      <p class="hint">Atau URI: <code><?= e('otpauth://totp/' . rawurlencode($siteName . ':' . (string)($_SESSION['admin_user'] ?? '')) . '?secret=' . $pendingSecret . '&issuer=' . rawurlencode($siteName)) ?></code></p>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_confirm">
        <div class="field"><label for="totp-code">Kode 6 digit dari aplikasi</label><input id="totp-code" name="code" type="text" inputmode="numeric" maxlength="7" required autocomplete="one-time-code"></div>
        <button type="submit" class="btn btn-primary">Aktifkan</button>
      </form>
      <form method="post" class="mt">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_cancel">
        <button type="submit" class="btn btn-outline btn-sm">Batal</button>
      </form>
<?php else: ?>
      <p>Tambahkan lapisan keamanan kedua. Sangat disarankan karena panel ini memuat laporan sensitif.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="totp_start">
        <button type="submit" class="btn btn-primary">Mulai aktifkan 2FA</button>
      </form>
<?php endif; ?>
    </div>
  </div>

  <div class="case-side">
    <div class="card">
      <div class="card-head"><h2>Daftar admin</h2></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Username</th><th>Dibuat</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($admins as $a): ?>
            <tr>
              <td><?= e($a['username']) ?><?= (int)$a['id'] === $uid ? ' <span class="badge badge-baru">Anda</span>' : '' ?></td>
              <td><?= e(tgl($a['created_at'])) ?></td>
              <td>
                <?php if ((int)$a['id'] !== $uid): ?>
                  <form method="post" data-confirm="Hapus admin ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card form">
      <div class="card-head"><h2>Tambah admin</h2></div>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="field"><label for="username">Username</label><input id="username" name="username" type="text" required></div>
        <div class="field"><label for="password">Password (min. 10 karakter)</label><input id="password" name="password" type="password" required minlength="10" autocomplete="new-password"></div>
        <button type="submit" class="btn btn-primary">Tambah admin</button>
      </form>
    </div>
  </div>
</div>
<?php admin_footer();
