<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$labels = [
    'login_ok' => 'Login berhasil',
    'login_gagal' => 'Login gagal',
    'status' => 'Ubah status',
    'balas' => 'Balas pelapor',
    'hapus_laporan' => 'Hapus laporan',
    'ganti_password' => 'Ganti password',
    'tambah_admin' => 'Tambah admin',
    'hapus_admin' => 'Hapus admin',
    'aktifkan_2fa' => 'Aktifkan 2FA',
    'nonaktifkan_2fa' => 'Nonaktifkan 2FA',
    'tugaskan' => 'Tugaskan laporan',
    'catatan' => 'Catatan internal',
    'ekspor' => 'Ekspor/cetak laporan',
    'ekspor_csv' => 'Unduh CSV',
    'tambah_templat' => 'Tambah templat',
    'hapus_templat' => 'Hapus templat',
];

$rows = db()->query('SELECT username, action, detail, ip, created_at FROM audit_log ORDER BY id DESC LIMIT 300')->fetchAll();

admin_header('Log aktivitas', 'log');
?>
<p class="hint">300 aktivitas terakhir. Isi laporan dan pesan tidak pernah dicatat di sini. IP hanya dicatat untuk aktivitas login admin.</p>
<div class="table-wrap">
<?php if (!$rows): ?>
  <div class="empty">Belum ada aktivitas tercatat.</div>
<?php else: ?>
  <table class="table">
    <thead><tr><th>Waktu</th><th>Admin</th><th>Aktivitas</th><th>Keterangan</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e(tgl($r['created_at'], true)) ?></td>
        <td><?= e($r['username'] !== '' ? $r['username'] : '-') ?></td>
        <td><?= e($labels[$r['action']] ?? $r['action']) ?></td>
        <td><?= e($r['detail']) ?></td>
        <td><?= e((string)($r['ip'] ?? '')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>
<?php admin_footer();
