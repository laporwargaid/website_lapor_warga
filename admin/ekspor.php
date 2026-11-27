<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$pdo = db();

/** Cegah CSV/formula injection di Excel/Sheets. */
function csv_cell(string $v): string
{
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
        $v = "'" . $v;
    }
    return '"' . str_replace('"', '""', $v) . '"';
}

/* ---------- CSV metadata (tanpa kronologi dan pesan) ---------- */
if (($_GET['format'] ?? '') === 'csv') {
    $rows = $pdo->query(
        'SELECT r.id, r.created_at, r.updated_at, r.category, r.reporter_role, r.urgency, r.status, r.location, r.incident_date, a.username AS assignee
         FROM reports r LEFT JOIN admins a ON a.id = r.assigned_to ORDER BY r.id ASC'
    )->fetchAll();
    audit('ekspor_csv', count($rows) . ' laporan');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    echo implode(',', array_map('csv_cell', [
        'No. ref', 'Diterima', 'Diperbarui', 'Jenis', 'Posisi pelapor', 'Urgensi', 'Status', 'Tempat kejadian', 'Tanggal kejadian', 'Petugas',
    ])) . "\r\n";
    foreach ($rows as $r) {
        echo implode(',', array_map('csv_cell', [
            ref_no((int)$r['id']),
            (string)$r['created_at'],
            (string)$r['updated_at'],
            categories()[$r['category']] ?? (string)$r['category'],
            reporter_roles()[$r['reporter_role'] ?? ''] ?? '',
            (string)$r['urgency'],
            statuses()[$r['status']] ?? (string)$r['status'],
            (string)$r['location'],
            (string)($r['incident_date'] ?? ''),
            (string)($r['assignee'] ?? ''),
        ])) . "\r\n";
    }
    exit;
}

/* ---------- Ringkasan satu laporan (cetak / simpan PDF dari browser) ---------- */
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM reports WHERE id = ?');
$st->execute([$id]);
$report = $st->fetch();
if (!$report) {
    http_response_code(404);
    exit('Laporan tidak ditemukan.');
}
$withMsg = !empty($_GET['pesan']);

$st = $pdo->prepare('SELECT id FROM attachments WHERE report_id = ? ORDER BY id ASC');
$st->execute([$id]);
$files = $st->fetchAll();

$messages = [];
if ($withMsg) {
    $st = $pdo->prepare('SELECT sender, body, created_at FROM messages WHERE report_id = ? ORDER BY id ASC');
    $st->execute([$id]);
    $messages = $st->fetchAll();
}

audit('ekspor', ref_no($id) . ($withMsg ? ' + percakapan' : ''));
$site = (string)cfg('site_name', 'LAPOR WARGA');
$self = 'admin/ekspor.php?id=' . $id;
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Ringkasan <?= e(ref_no($id)) ?> · <?= e($site) ?></title>
<link rel="icon" href="<?= e(logo_url()) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<div class="export">
  <div class="toolbar no-print">
    <button type="button" class="btn btn-primary btn-sm" data-print>Cetak / Simpan PDF</button>
    <?php if ($withMsg): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url($self)) ?>">Tanpa percakapan</a>
    <?php else: ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url($self . '&pesan=1')) ?>">Sertakan percakapan</a>
    <?php endif; ?>
    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/laporan.php?id=' . $id)) ?>">&larr; Kembali</a>
  </div>

  <h1>Ringkasan laporan <?= e(ref_no($id)) ?></h1>
  <p><?= e($site) ?> · dicetak <?= e(tgl(now(), true)) ?></p>

  <div class="warn">Dokumen ini memuat data sensitif. Teruskan hanya kepada pihak berwenang yang sah, jangan menyebarluaskan, dan musnahkan salinan yang tidak lagi diperlukan. Identitas pelapor tidak diketahui oleh pengelola.</div>

  <table>
    <tr><th>Jenis</th><td><?= e(categories()[$report['category']] ?? $report['category']) ?></td></tr>
    <tr><th>Posisi pelapor</th><td><?= e(reporter_roles()[$report['reporter_role'] ?? ''] ?? '-') ?></td></tr>
    <tr><th>Tempat kejadian</th><td><?= e($report['location']) ?></td></tr>
    <tr><th>Tanggal kejadian</th><td><?= e(tgl($report['incident_date'])) ?></td></tr>
    <tr><th>Urgensi</th><td><?= $report['urgency'] === 'mendesak' ? 'Mendesak' : 'Biasa' ?></td></tr>
    <tr><th>Status</th><td><?= e(statuses()[$report['status']] ?? $report['status']) ?></td></tr>
    <tr><th>Diterima</th><td><?= e(tgl($report['created_at'], true)) ?></td></tr>
  </table>

  <h2>Kronologi</h2>
  <div class="story"><?= e(dec((string)$report['description'])) ?></div>

  <h2>Bukti (<?= count($files) ?>)</h2>
<?php if (!$files): ?>
  <p>Tidak ada bukti terlampir.</p>
<?php else: ?>
  <div>
    <?php foreach ($files as $f): ?>
      <img class="export-img" src="<?= e(url('admin/bukti.php?id=' . (int)$f['id'])) ?>" alt="Bukti <?= (int)$f['id'] ?>">
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($withMsg): ?>
  <h2>Percakapan</h2>
  <?php if (!$messages): ?>
    <p>Belum ada pesan.</p>
  <?php else: ?>
    <table>
      <?php foreach ($messages as $m): ?>
        <tr>
          <th><?= $m['sender'] === 'admin' ? 'Pengelola' : 'Pelapor (anonim)' ?><br><small><?= e(tgl($m['created_at'], true)) ?></small></th>
          <td><?= nl2br(e(dec((string)$m['body']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
<?php endif; ?>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
