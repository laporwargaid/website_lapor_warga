<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/bootstrap.php';

const ADMIN_IDLE_MAX = 7200;     // 2 jam tanpa aktivitas
const ADMIN_ABSOLUTE_MAX = 28800; // 8 jam sejak login, seaktif apa pun

/** Sidik jari sesi: berubah bila password admin diganti, sehingga sesi lama otomatis mati. */
function admin_fp(string $passwordHash): string
{
    return hash_hmac('sha256', $passwordHash, (string)cfg('pepper'));
}

function admin_clear_session(): void
{
    unset(
        $_SESSION['admin_id'], $_SESSION['admin_user'], $_SESSION['admin_last'],
        $_SESSION['admin_since'], $_SESSION['admin_fp']
    );
}

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        redirect('admin/login.php');
    }
    $now = time();
    if ($now - (int)($_SESSION['admin_last'] ?? 0) > ADMIN_IDLE_MAX
        || $now - (int)($_SESSION['admin_since'] ?? 0) > ADMIN_ABSOLUTE_MAX) {
        admin_clear_session();
        flash('warn', 'Sesi berakhir. Silakan masuk kembali.');
        redirect('admin/login.php');
    }

    // Akun harus masih ada di database dan password-nya belum berubah sejak login
    $st = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $st->execute([(int)$_SESSION['admin_id']]);
    $row = $st->fetch();
    if (!$row || !hash_equals(admin_fp((string)$row['password_hash']), (string)($_SESSION['admin_fp'] ?? ''))) {
        admin_clear_session();
        flash('warn', 'Sesi tidak lagi valid. Silakan masuk kembali.');
        redirect('admin/login.php');
    }

    $_SESSION['admin_last'] = $now;
}
