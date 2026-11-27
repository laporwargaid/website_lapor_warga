<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/index.php');
}
csrf_verify();
admin_clear_session();
session_regenerate_id(true);
flash('success', 'Anda telah keluar.');
redirect('admin/login.php');
