<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cfg(string $key, $default = null)
{
    global $CONFIG;
    return $CONFIG[$key] ?? $default;
}

function url(string $path = ''): string
{
    return rtrim((string)cfg('base_url', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------- Proxy tepercaya (Cloudflare) & IP pengunjung ---------- */

function trusted_proxy_ranges(): array
{
    $custom = cfg('trusted_proxies');
    if (is_array($custom)) {
        return $custom;
    }
    // Rentang IP Cloudflare. Periksa berkala di https://www.cloudflare.com/ips/
    return [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];
}

function ip_in_cidr(string $ip, string $cidr): bool
{
    $parts = explode('/', $cidr, 2);
    $ipBin = @inet_pton($ip);
    $subBin = @inet_pton($parts[0]);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }
    $bits = isset($parts[1]) ? (int)$parts[1] : strlen($subBin) * 8;
    if ($bits < 0 || $bits > strlen($subBin) * 8) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    $rem = $bits % 8;
    if ($rem === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $rem)) & 0xFF;
    return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
}

function from_trusted_proxy(): bool
{
    $ra = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($ra === '') {
        return false;
    }
    foreach (trusted_proxy_ranges() as $cidr) {
        if (ip_in_cidr($ra, (string)$cidr)) {
            return true;
        }
    }
    return false;
}

/** IP pengunjung. CF-Connecting-IP hanya dipercaya bila koneksi benar-benar datang dari Cloudflare. */
function client_ip(): string
{
    $ra = (string)($_SERVER['REMOTE_ADDR'] ?? '0');
    if (from_trusted_proxy()) {
        $cf = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }
    }
    return $ra;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && from_trusted_proxy());
}

/** Unggah bukti butuh ekstensi gd (untuk membuang metadata). Tanpa gd, fitur unggah dimatikan. */
function uploads_available(): bool
{
    return extension_loaded('gd') && function_exists('imagecreatetruecolor');
}

/** Folder bukti unggahan (di luar webroot bila installer berhasil membuatnya). */
function upload_dir(): string
{
    $d = cfg('upload_dir');
    return rtrim($d ? (string)$d : ROOT . '/storage/uploads', '/') . '/';
}

/** Sisa memori PHP dalam byte, atau null bila tanpa batas. */
function memory_available(): ?int
{
    $v = trim((string)ini_get('memory_limit'));
    if ($v === '' || $v === '-1') {
        return null;
    }
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        // no break
        case 'm': $n *= 1024;
        // no break
        case 'k': $n *= 1024;
    }
    return max(0, $n - memory_get_usage(true));
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Cookie sesi admin dan pelapor dipisah; prefix __Host- bila HTTPS
    $isAdmin = str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/admin/');
    session_name((is_https() ? '__Host-' : '') . ($isAdmin ? 'lw_adm' : 'lw_sess'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
        . "style-src 'self'; font-src 'self'; object-src 'none'; "
        . "script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=15552000');
    }
    header('Cache-Control: no-store');
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals((string)($_SESSION['csrf'] ?? ''), $t)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa atau berkas terlalu besar. Silakan kembali dan coba lagi.');
    }
}

/* ---------- Flash ---------- */

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Kode pelacakan ---------- */

function gen_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $raw = '';
    for ($i = 0; $i < 12; $i++) {
        $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'LW-' . implode('-', str_split($raw, 4));
}

function normalize_code(string $in): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $in) ?? '');
    if (strlen($s) === 14 && str_starts_with($s, 'LW')) {
        $s = substr($s, 2);
    }
    return strlen($s) === 12 ? $s : '';
}

function hash_code(string $normalized): string
{
    return hash_hmac('sha256', $normalized, (string)cfg('pepper'));
}

/* ---------- Pembatas laju (tanpa menyimpan IP mentah) ---------- */

function bucket(string $name): string
{
    return hash_hmac('sha256', $name . '|' . client_ip() . '|' . date('Y-m-d'), (string)cfg('pepper'));
}

function rate_limited(string $name, int $max, int $windowSec): bool
{
    $pdo = db();
    $pdo->prepare('DELETE FROM rate_limits WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at >= ?');
    $st->execute([bucket($name), date('Y-m-d H:i:s', time() - $windowSec)]);
    return (int)$st->fetchColumn() >= $max;
}

function rate_hit(string $name): void
{
    db()->prepare('INSERT INTO rate_limits (bucket, created_at) VALUES (?, ?)')->execute([bucket($name), now()]);
}

/* ---------- Data referensi ---------- */

function categories(): array
{
    return [
        'perundungan' => 'Perundungan (bullying)',
        'perundungan_siber' => 'Perundungan siber (cyberbullying)',
        'kekerasan_fisik' => 'Kekerasan fisik',
        'kekerasan_seksual' => 'Pelecehan / kekerasan seksual',
        'diskriminasi' => 'Diskriminasi',
        'pungli' => 'Pungli / penyalahgunaan wewenang',
        'lainnya' => 'Lainnya',
    ];
}

function reporter_roles(): array
{
    return [
        'korban' => 'Saya korban',
        'saksi' => 'Saya saksi',
        'lainnya' => 'Lainnya (mis. mewakili korban)',
    ];
}

function statuses(): array
{
    return [
        'baru' => 'Diterima',
        'diproses' => 'Sedang ditinjau',
        'ditindaklanjuti' => 'Ditindaklanjuti',
        'selesai' => 'Selesai',
        'ditolak' => 'Tidak dapat diproses',
    ];
}

function badge(string $status): string
{
    $label = statuses()[$status] ?? $status;
    return '<span class="badge badge-' . e($status) . '">' . e($label) . '</span>';
}

function tgl(?string $dt, bool $time = false): string
{
    if (!$dt) {
        return '-';
    }
    $t = strtotime($dt);
    if (!$t) {
        return '-';
    }
    $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $s = date('j', $t) . ' ' . $bln[(int)date('n', $t)] . ' ' . date('Y', $t);
    return $time ? $s . ', ' . date('H:i', $t) . ' WIB' : $s;
}

function ref_no(int $id): string
{
    return 'LW-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function logo_url(): string
{
    return is_file(ROOT . '/assets/logo.png') ? url('assets/logo.png') : url('assets/logo.svg');
}

/* ---------- Unggah bukti (gambar saja, metadata dibuang) ---------- */

function process_uploads(array $f, int $maxFiles = 4): array
{
    if (empty($f['name']) || !is_array($f['name'])) {
        return [];
    }
    $n = count($f['name']);
    $present = 0;
    for ($i = 0; $i < $n; $i++) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $present++;
        }
    }
    if ($present === 0) {
        return [];
    }
    if ($present > $maxFiles) {
        throw new RuntimeException("Maksimal $maxFiles berkas bukti per laporan.");
    }

    $dir = upload_dir();
    $out = [];

    try {
        for ($i = 0; $i < $n; $i++) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($f['error'][$i] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Salah satu berkas gagal diunggah. Pastikan ukurannya tidak melebihi 5 MB.');
            }
            if ($f['size'][$i] > 5 * 1024 * 1024) {
                throw new RuntimeException('Ukuran tiap berkas maksimal 5 MB.');
            }
            $tmp = $f['tmp_name'][$i];
            $info = @getimagesize($tmp);
            $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
            if ($ext === null) {
                throw new RuntimeException('Hanya foto/gambar (JPG, PNG, atau WEBP) yang dapat diterima sebagai bukti.');
            }

            // Tolak gambar berdimensi raksasa SEBELUM didekode (mencegah kehabisan memori)
            $pw = (int)($info[0] ?? 0);
            $ph = (int)($info[1] ?? 0);
            $avail = memory_available();
            $need = $pw * $ph * 5 + 8 * 1024 * 1024; // truecolor 4 B/piksel + overhead
            if ($pw < 1 || $ph < 1 || $pw * $ph > 100000000 || ($avail !== null && $need > $avail)) {
                throw new RuntimeException('Resolusi salah satu gambar terlalu besar. Perkecil ukuran gambarnya lalu unggah kembali.');
            }

            $img = match ($mime) {
                'image/jpeg' => @imagecreatefromjpeg($tmp),
                'image/png' => @imagecreatefrompng($tmp),
                default => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            };
            if (!$img) {
                throw new RuntimeException('Salah satu gambar tidak dapat dibaca. Coba simpan ulang gambarnya lalu unggah kembali.');
            }

            $w = imagesx($img);
            $h = imagesy($img);
            $max = 2000;
            if (max($w, $h) > $max) {
                $r = $max / max($w, $h);
                $nw = max(1, (int)round($w * $r));
                $nh = max(1, (int)round($h * $r));
                $res = imagecreatetruecolor($nw, $nh);
                imagealphablending($res, false);
                imagesavealpha($res, true);
                imagecopyresampled($res, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($img);
                $img = $res;
            }

            $name = bin2hex(random_bytes(16)) . '.' . $ext;
            $path = $dir . $name;
            $ok = match ($ext) {
                'jpg' => imagejpeg($img, $path, 85),
                'png' => imagepng($img, $path, 6),
                default => imagewebp($img, $path, 85),
            };
            imagedestroy($img);
            if (!$ok) {
                throw new RuntimeException('Gagal menyimpan berkas bukti. Silakan coba lagi.');
            }
            $out[] = ['name' => $name, 'mime' => $mime, 'size' => (int)filesize($path)];
        }
    } catch (Throwable $e) {
        foreach ($out as $o) {
            @unlink($dir . $o['name']);
        }
        throw $e;
    }
    return $out;
}
