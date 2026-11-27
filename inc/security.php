<?php
declare(strict_types=1);

/* ---------- Waktu kasar untuk tindakan pelapor ---------- */

/** Dibulatkan ke jam, supaya tidak bisa dicocokkan sampai detik dengan access log hosting. */
function now_coarse(): string
{
    return date('Y-m-d H:00:00');
}

/* ---------- Enkripsi data sensitif di database ---------- */

function enc_key(): string
{
    static $k = null;
    if ($k === null) {
        $raw = (string)cfg('enc_key', '');
        if ($raw !== '') {
            $k = hash('sha256', $raw, true);
        } elseif (function_exists('sodium_crypto_generichash')) {
            // Instalasi lama tanpa enc_key: turunkan dari pepper
            $k = sodium_crypto_generichash('lw-enc-v1|' . (string)cfg('pepper'), '', 32);
        } else {
            $k = hash('sha256', 'lw-enc-v1|' . (string)cfg('pepper'), true);
        }
    }
    return $k;
}

/** Memakai sodium bila ada, selain itu OpenSSL AES-256-GCM. Keduanya bisa dibaca bergantian oleh dec(). */
function enc(string $plain): string
{
    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'enc1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, enc_key()));
    }
    if (function_exists('openssl_encrypt')) {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', enc_key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false || strlen($tag) !== 16) {
            throw new RuntimeException('Enkripsi gagal.');
        }
        return 'enc2:' . base64_encode($iv . $tag . $ct);
    }
    throw new RuntimeException('Tidak ada ekstensi enkripsi (sodium atau openssl).');
}

/** Teks lama yang belum terenkripsi dikembalikan apa adanya. */
function dec(string $s): string
{
    if (str_starts_with($s, 'enc1:')) {
        if (!function_exists('sodium_crypto_secretbox_open')) {
            return '[butuh ekstensi sodium untuk membaca data ini]';
        }
        $raw = base64_decode(substr($s, 5), true);
        $nb = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($raw === false || strlen($raw) < $nb + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '[data rusak]';
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, $nb), substr($raw, 0, $nb), enc_key());
        return $plain === false ? '[tidak dapat didekripsi]' : $plain;
    }
    if (str_starts_with($s, 'enc2:')) {
        if (!function_exists('openssl_decrypt')) {
            return '[butuh ekstensi openssl untuk membaca data ini]';
        }
        $raw = base64_decode(substr($s, 5), true);
        if ($raw === false || strlen($raw) < 28) {
            return '[data rusak]';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', enc_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '[tidak dapat didekripsi]' : $plain;
    }
    return $s;
}

/* ---------- TOTP (RFC 6238) untuk 2FA admin ---------- */

const B32_ALPHA = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function b32_encode(string $bin): string
{
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= B32_ALPHA[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function b32_decode(string $s): string
{
    $s = strtoupper((string)preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bits = '';
    foreach (str_split($s) as $c) {
        $bits .= str_pad(decbin((int)strpos(B32_ALPHA, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $b) {
        if (strlen($b) === 8) {
            $out .= chr(bindec($b));
        }
    }
    return $out;
}

function totp_at(string $secretB32, int $counter): string
{
    $h = hash_hmac('sha1', pack('J', $counter), b32_decode($secretB32), true);
    $o = ord($h[19]) & 0x0F;
    $v = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($v % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify(string $secretB32, string $code): bool
{
    $code = (string)preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code) || $secretB32 === '') {
        return false;
    }
    $c = intdiv(time(), 30);
    $ok = false;
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(totp_at($secretB32, $c + $i), $code)) {
            $ok = true;
        }
    }
    return $ok;
}

/* ---------- Log aktivitas admin ---------- */

/** Jangan pernah memasukkan isi laporan/pesan ke $detail; cukup nomor referensi. */
function audit(string $action, string $detail = '', ?string $user = null): void
{
    try {
        $u = $user ?? (string)($_SESSION['admin_user'] ?? '');
        $ip = str_starts_with($action, 'login') ? client_ip() : null;
        db()->prepare('INSERT INTO audit_log (admin_id, username, action, detail, ip, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([
                isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null,
                mb_substr($u, 0, 50),
                mb_substr($action, 0, 40),
                mb_substr($detail, 0, 255),
                $ip,
                now(),
            ]);
    } catch (Throwable $e) {
        error_log('audit: ' . $e->getMessage());
    }
}

/* ---------- Notifikasi admin (Telegram), tanpa isi laporan ---------- */

function notify_admin(string $text): void
{
    $token = (string)cfg('tg_token', '');
    $chat = (string)cfg('tg_chat', '');
    if ($token === '' || $chat === '') {
        return;
    }
    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $fields = ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => 'true'];
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $fields,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
            ]);
            curl_exec($ch);
            curl_close($ch);
        } elseif (ini_get('allow_url_fopen')) {
            // cadangan bila ekstensi curl tidak ada
            $ctx = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/x-www-form-urlencoded',
                'content' => http_build_query($fields),
                'timeout' => 3,
                'ignore_errors' => true,
            ]]);
            @file_get_contents($url, false, $ctx);
        }
    } catch (Throwable $e) {
        error_log('notify_admin: ' . $e->getMessage());
    }
}

/* ---------- Anti-spam proof-of-work (tanpa pihak ketiga, tanpa menyimpan IP) ---------- */

function pow_bits(): int
{
    $b = cfg('pow_bits');
    return $b === null ? 16 : max(0, min(24, (int)$b));
}

function pow_challenge(): string
{
    $rand = bin2hex(random_bytes(8));
    $ts = time();
    $sig = substr(hash_hmac('sha256', $rand . '.' . $ts, (string)cfg('pepper')), 0, 32);
    return $rand . '.' . $ts . '.' . $sig;
}

function pow_leading_zero_bits(string $bin): int
{
    $n = 0;
    foreach (str_split($bin) as $ch) {
        $b = ord($ch);
        if ($b === 0) {
            $n += 8;
            continue;
        }
        for ($i = 7; $i >= 0; $i--) {
            if (($b >> $i) & 1) {
                return $n;
            }
            $n++;
        }
    }
    return $n;
}

/** Benar bila tantangan asli, belum kedaluwarsa, belum pernah dipakai, dan nonce memenuhi tingkat kesulitan. */
function pow_verify(string $challenge, string $nonce): bool
{
    $bits = pow_bits();
    if ($bits === 0) {
        return true;
    }
    $parts = explode('.', $challenge);
    if (count($parts) !== 3 || !preg_match('/^[0-9a-f]{16}$/', $parts[0]) || !ctype_digit($parts[1])) {
        return false;
    }
    [$rand, $ts, $sig] = $parts;
    $expect = substr(hash_hmac('sha256', $rand . '.' . $ts, (string)cfg('pepper')), 0, 32);
    if (!hash_equals($expect, $sig)) {
        return false;
    }
    $age = time() - (int)$ts;
    if ($age < 0 || $age > 3600) {
        return false;
    }
    if (!preg_match('/^\d{1,12}$/', $nonce)) {
        return false;
    }
    if (pow_leading_zero_bits(hash('sha256', $challenge . ':' . $nonce, true)) < $bits) {
        return false;
    }
    // cegah pemakaian ulang tantangan yang sama
    $bucket = hash_hmac('sha256', 'pow|' . $rand, (string)cfg('pepper'));
    $st = db()->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ?');
    $st->execute([$bucket]);
    if ((int)$st->fetchColumn() > 0) {
        return false;
    }
    db()->prepare('INSERT INTO rate_limits (bucket, created_at) VALUES (?, ?)')->execute([$bucket, now()]);
    return true;
}
