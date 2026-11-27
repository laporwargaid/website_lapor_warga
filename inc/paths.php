<?php
declare(strict_types=1);

/*
 * Lokasi folder privat DI LUAR webroot (untuk config.php dan bukti unggahan).
 * Tidak punya efek samping, dipakai oleh bootstrap.php dan install.php.
 * Mengembalikan '' bila lokasi aman tidak dapat ditentukan.
 */
function lw_private_dir(): string
{
    $root = defined('ROOT') ? (string)ROOT : dirname(__DIR__);
    $doc = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($doc === false || $doc === '' || $doc === '/') {
        return '';
    }
    $p = dirname($doc);
    // addon domain/subdomain: naik terus sampai keluar dari folder web utama
    while (preg_match('#/(public_html|www|htdocs|httpdocs)(/|$)#', $p)) {
        $np = dirname($p);
        if ($np === $p) {
            return '';
        }
        $p = $np;
    }
    if ($p === '/' || $p === '.' || $p === '') {
        return '';
    }
    return $p . '/lw_private_' . substr(hash('sha256', $root), 0, 8);
}
