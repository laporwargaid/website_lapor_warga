<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT stored_name, mime FROM attachments WHERE id = ?');
$st->execute([$id]);
$a = $st->fetch();

$path = $a ? upload_dir() . basename($a['stored_name']) : '';
if (!$a || !is_file($path)) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

header('Content-Type: ' . $a['mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="bukti-' . $id . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
