<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

require __DIR__ . '/paths.php';

// Config dicari lebih dulu di folder privat (di luar webroot), lalu di inc/ (cadangan)
$privDir = lw_private_dir();
$cfgFile = ($privDir !== '' && is_file($privDir . '/config.php')) ? $privDir . '/config.php' : ROOT . '/inc/config.php';
if (!is_file($cfgFile)) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    $base = preg_replace('#/admin$#', '', $base);
    header('Location: ' . $base . '/install.php');
    exit;
}

$CONFIG = require $cfgFile;

date_default_timezone_set($CONFIG['timezone'] ?? 'Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/security.php';
require __DIR__ . '/schema.php';

try {
    lw_schema_apply(db());
} catch (Throwable $e) {
    error_log('schema: ' . $e->getMessage());
}

send_security_headers();
start_session();
