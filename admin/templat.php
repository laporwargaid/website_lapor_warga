<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add') {
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 80) {
            flash('error', 'Judul templat 2–80 karakter.');
        } elseif (mb_strlen($body) < 5 || mb_strlen($body) > 2000) {
            flash('error', 'Isi templat 5–2.000 karakter.');
        } else {
            $pdo->prepare('INSERT INTO templates (title, body, created_at) VALUES (?, ?, ?)')
                ->execute([$title, $body, now()]);
            audit('tambah_templat', mb_substr($title, 0, 80));
            flash('success', 'Templat ditambahkan.');
        }
    } elseif ($action === 'delete') {
        $tid = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM templates WHERE id = ?')->execute([$tid]);
        audit('hapus_templat', '#' . $tid);
        flash('success', 'Templat dihapus.');
    }
    redirect('admin/templat.php');
}

$rows = $pdo->query('SELECT id, title, body FROM templates ORDER BY id ASC')->fetchAll();

admin_header('Templat balasan', 'templat');
?>
<div class="case-grid">
  <div>
    <div class="card form">
      <div class="card-head"><h2>Tambah templat</h2></div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="field"><label for="title">Judul</label><input id="title" name="title" type="text" maxlength="80" required></div>
        <div class="field"><label for="tbody">Isi balasan</label><textarea id="tbody" name="body" rows="6" maxlength="2000" required></textarea></div>
        <button type="submit" class="btn btn-primary">Simpan templat</button>
      </form>
      <p class="hint">Templat muncul sebagai pilihan "Sisipkan templat" di kotak balasan pada halaman laporan. Jangan memasukkan data pribadi apa pun.</p>
    </div>
  </div>
  <div class="case-side">
    <div class="card">
      <div class="card-head"><h2>Daftar templat</h2></div>
<?php if (!$rows): ?>
      <p class="hint">Belum ada templat.</p>
<?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Judul</th><th>Isi</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $t): ?>
            <tr>
              <td><?= e($t['title']) ?></td>
              <td><?= e(mb_strimwidth((string)$t['body'], 0, 120, '…')) ?></td>
              <td>
                <form method="post" data-confirm="Hapus templat ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
<?php endif; ?>
    </div>
  </div>
</div>
<?php admin_footer();
