<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$pdo = db();

$fs = (string)($_GET['status'] ?? '');
$fc = (string)($_GET['kategori'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$fu = ((string)($_GET['u'] ?? '') === 'mendesak') ? 'mendesak' : '';
$fm = ((string)($_GET['m'] ?? '') === '1') ? '1' : '';

$where = [];
$args = [];
if (isset(statuses()[$fs])) {
    $where[] = 'r.status = ?';
    $args[] = $fs;
} else {
    $fs = '';
}
if (isset(categories()[$fc])) {
    $where[] = 'r.category = ?';
    $args[] = $fc;
} else {
    $fc = '';
}
if ($fu !== '') {
    $where[] = "r.urgency = 'mendesak'";
}
if ($fm !== '') {
    $where[] = 'r.assigned_to = ?';
    $args[] = (int)$_SESSION['admin_id'];
}
if ($q !== '') {
    $where[] = 'r.location LIKE ?';
    $args[] = '%' . addcslashes($q, '%_\\') . '%';
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT COUNT(*) FROM reports r $sqlWhere");
$st->execute($args);
$total = (int)$st->fetchColumn();

$per = 20;
$pages = max(1, (int)ceil($total / $per));
$page = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$offset = ($page - 1) * $per;

$st = $pdo->prepare(
    "SELECT r.*, a.username AS assignee,
        (SELECT COUNT(*) FROM messages m WHERE m.report_id = r.id AND m.sender = 'pelapor' AND m.is_read = 0) AS unread
     FROM reports r LEFT JOIN admins a ON a.id = r.assigned_to $sqlWhere
     ORDER BY (r.urgency = 'mendesak' AND r.status IN ('baru','diproses')) DESC, r.updated_at DESC, r.id DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($args);
$rows = $st->fetchAll();

$counts = array_fill_keys(array_keys(statuses()), 0);
foreach ($pdo->query('SELECT status, COUNT(*) c FROM reports GROUP BY status') as $r) {
    $counts[$r['status']] = (int)$r['c'];
}
$unreadTotal = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE sender='pelapor' AND is_read=0")->fetchColumn();
$allTotal = array_sum($counts);

function qs(array $over): string
{
    $p = array_merge($_GET, $over);
    foreach ($p as $k => $v) {
        if ($v === '' || $v === null) {
            unset($p[$k]);
        }
    }
    return '?' . http_build_query($p);
}

admin_header('Dasbor laporan', 'dasbor');
?>
<div class="stat-cards">
  <a class="stat-card<?= $fs === '' ? ' active' : '' ?>" href="<?= e(qs(['status' => '', 'p' => ''])) ?>">
    <strong><?= $allTotal ?></strong><span>Semua laporan</span>
  </a>
  <?php foreach (statuses() as $k => $label): ?>
    <a class="stat-card<?= $fs === $k ? ' active' : '' ?>" href="<?= e(qs(['status' => $k, 'p' => ''])) ?>">
      <strong><?= $counts[$k] ?></strong><span><?= e($label) ?></span>
    </a>
  <?php endforeach; ?>
  <div class="stat-card">
    <strong><?= $unreadTotal ?></strong><span>Pesan belum dibaca</span>
  </div>
</div>

<form method="get" class="filters">
  <?php if ($fs !== ''): ?><input type="hidden" name="status" value="<?= e($fs) ?>"><?php endif; ?>
  <select name="kategori" aria-label="Filter jenis">
    <option value="">Semua jenis</option>
    <?php foreach (categories() as $k => $label): ?>
      <option value="<?= e($k) ?>"<?= $fc === $k ? ' selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari tempat kejadian…" aria-label="Cari tempat kejadian">
  <label class="check"><input type="checkbox" name="u" value="mendesak"<?= $fu !== '' ? ' checked' : '' ?>> Hanya mendesak</label>
  <label class="check"><input type="checkbox" name="m" value="1"<?= $fm !== '' ? ' checked' : '' ?>> Tugas saya</label>
  <button class="btn btn-primary btn-sm" type="submit">Terapkan</button>
  <?php if ($fs !== '' || $fc !== '' || $q !== '' || $fu !== '' || $fm !== ''): ?>
    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/index.php')) ?>">Reset</a>
  <?php endif; ?>
</form>

<p><a class="btn btn-outline btn-sm" href="<?= e(url('admin/ekspor.php?format=csv')) ?>">Unduh CSV (tanpa isi laporan)</a></p>

<div class="table-wrap">
<?php if (!$rows): ?>
  <div class="empty">Tidak ada laporan yang cocok.</div>
<?php else: ?>
  <table class="table">
    <thead>
      <tr><th>No. ref</th><th>Diperbarui</th><th>Jenis</th><th>Tempat kejadian</th><th>Status</th><th>Petugas</th><th>Pesan</th></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td>
          <a class="row-link" href="<?= e(url('admin/laporan.php?id=' . (int)$r['id'])) ?>"><?= e(ref_no((int)$r['id'])) ?></a>
          <?php if ($r['urgency'] === 'mendesak'): ?><br><span class="badge badge-urgent">Mendesak</span><?php endif; ?>
        </td>
        <td><?= e(tgl($r['updated_at'], true)) ?></td>
        <td><?= e(categories()[$r['category']] ?? $r['category']) ?></td>
        <td><?= e($r['location']) ?></td>
        <td><?= badge($r['status']) ?></td>
        <td><?= e((string)($r['assignee'] ?? '—')) ?></td>
        <td><?= (int)$r['unread'] > 0 ? '<span class="dot">' . (int)$r['unread'] . '</span>' : '—' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Halaman">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
      <?php else: ?><a href="<?= e(qs(['p' => $i])) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
  </nav>
<?php endif; ?>
<?php admin_footer();
