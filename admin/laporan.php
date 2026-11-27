<?php
declare(strict_types=1);
require __DIR__ . '/_auth.php';
require_admin();

$pdo = db();
$id = (int)($_GET['id'] ?? 0);

$st = $pdo->prepare('SELECT * FROM reports WHERE id = ?');
$st->execute([$id]);
$report = $st->fetch();
if (!$report) {
    http_response_code(404);
    flash('error', 'Laporan tidak ditemukan.');
    redirect('admin/index.php');
}
$self = 'admin/laporan.php?id=' . $id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'status') {
        $new = (string)($_POST['status'] ?? '');
        if (isset(statuses()[$new])) {
            $pdo->prepare('UPDATE reports SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, now(), $id]);
            audit('status', ref_no($id) . ' → ' . $new);
            flash('success', 'Status diperbarui menjadi “' . statuses()[$new] . '”.');
        }
    } elseif ($action === 'reply') {
        $body = trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($body) < 2 || mb_strlen($body) > 2000) {
            flash('error', 'Pesan harus 2–2.000 karakter.');
        } else {
            $pdo->prepare('INSERT INTO messages (report_id, sender, body, is_read, created_at) VALUES (?, \'admin\', ?, 1, ?)')
                ->execute([$id, enc($body), now()]);
            $pdo->prepare('UPDATE reports SET updated_at = ? WHERE id = ?')->execute([now(), $id]);
            audit('balas', ref_no($id));
            flash('success', 'Balasan terkirim ke pelapor.');
        }
    } elseif ($action === 'assign') {
        $to = (int)($_POST['assignee'] ?? 0);
        if ($to === 0) {
            $pdo->prepare('UPDATE reports SET assigned_to = NULL WHERE id = ?')->execute([$id]);
            audit('tugaskan', ref_no($id) . ' → (tanpa petugas)');
            flash('success', 'Penugasan dihapus.');
        } else {
            $st = $pdo->prepare('SELECT username FROM admins WHERE id = ?');
            $st->execute([$to]);
            $uname = $st->fetchColumn();
            if ($uname === false) {
                flash('error', 'Admin tidak ditemukan.');
            } else {
                $pdo->prepare('UPDATE reports SET assigned_to = ? WHERE id = ?')->execute([$to, $id]);
                audit('tugaskan', ref_no($id) . ' → ' . $uname);
                flash('success', 'Laporan ditugaskan ke ' . $uname . '.');
            }
        }
    } elseif ($action === 'note') {
        $nb = trim((string)($_POST['note'] ?? ''));
        if (mb_strlen($nb) < 2 || mb_strlen($nb) > 2000) {
            flash('error', 'Catatan harus 2–2.000 karakter.');
        } else {
            $pdo->prepare('INSERT INTO notes (report_id, admin_id, author, body, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, (int)$_SESSION['admin_id'], (string)($_SESSION['admin_user'] ?? ''), enc($nb), now()]);
            audit('catatan', ref_no($id));
            flash('success', 'Catatan internal disimpan.');
        }
    } elseif ($action === 'delete') {
        $st = $pdo->prepare('SELECT stored_name FROM attachments WHERE report_id = ?');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $a) {
            @unlink(upload_dir() . basename($a['stored_name']));
        }
        $pdo->prepare('DELETE FROM reports WHERE id = ?')->execute([$id]);
        audit('hapus_laporan', ref_no($id));
        flash('success', 'Laporan ' . ref_no($id) . ' beserta bukti dan pesannya telah dihapus permanen.');
        redirect('admin/index.php');
    }
    redirect($self);
}

// tandai pesan pelapor sebagai sudah dibaca
$pdo->prepare("UPDATE messages SET is_read = 1 WHERE report_id = ? AND sender = 'pelapor'")->execute([$id]);

$st = $pdo->prepare('SELECT sender, body, created_at FROM messages WHERE report_id = ? ORDER BY id ASC');
$st->execute([$id]);
$messages = $st->fetchAll();

$st = $pdo->prepare('SELECT id FROM attachments WHERE report_id = ? ORDER BY id ASC');
$st->execute([$id]);
$files = $st->fetchAll();

$adminsList = $pdo->query('SELECT id, username FROM admins ORDER BY username ASC')->fetchAll();
$st = $pdo->prepare('SELECT author, body, created_at FROM notes WHERE report_id = ? ORDER BY id ASC');
$st->execute([$id]);
$notes = $st->fetchAll();
$tpl = $pdo->query('SELECT title, body FROM templates ORDER BY id ASC')->fetchAll();

admin_header('Laporan ' . ref_no($id), 'dasbor');
?>
<p><a href="<?= e(url('admin/index.php')) ?>">&larr; Kembali ke daftar</a></p>

<div class="case-grid">
  <div class="case-main">
    <div class="card">
      <div class="card-head">
        <h2>Detail laporan</h2>
        <span>
          <?php if ($report['urgency'] === 'mendesak'): ?><span class="badge badge-urgent">Mendesak</span> <?php endif; ?>
          <?= badge($report['status']) ?>
        </span>
      </div>
      <dl class="meta">
        <div><dt>Jenis</dt><dd><?= e(categories()[$report['category']] ?? $report['category']) ?></dd></div>
        <div><dt>Posisi pelapor</dt><dd><?= e(reporter_roles()[$report['reporter_role'] ?? ''] ?? '-') ?></dd></div>
        <div><dt>Tempat kejadian</dt><dd><?= e($report['location']) ?></dd></div>
        <div><dt>Tanggal kejadian</dt><dd><?= e(tgl($report['incident_date'])) ?></dd></div>
        <div><dt>Diterima</dt><dd><?= e(tgl($report['created_at'], true)) ?></dd></div>
      </dl>

      <h3>Kronologi</h3>
      <div class="story-text"><?= e(dec((string)$report['description'])) ?></div>

      <h3 class="mt">Bukti (<?= count($files) ?>)</h3>
      <?php if (!$files): ?>
        <p class="hint">Tidak ada bukti terlampir.</p>
      <?php else: ?>
        <div class="thumbs">
          <?php foreach ($files as $f): ?>
            <a href="<?= e(url('admin/bukti.php?id=' . (int)$f['id'])) ?>" target="_blank" rel="noopener">
              <img src="<?= e(url('admin/bukti.php?id=' . (int)$f['id'])) ?>" alt="Bukti <?= (int)$f['id'] ?>" loading="lazy">
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><h2>Penugasan &amp; ekspor</h2></div>
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="assign">
        <label class="sr-only" for="assignee">Petugas</label>
        <select id="assignee" name="assignee">
          <option value="0">— Belum ditugaskan —</option>
          <?php foreach ($adminsList as $a): ?>
            <option value="<?= (int)$a['id'] ?>"<?= (int)($report['assigned_to'] ?? 0) === (int)$a['id'] ? ' selected' : '' ?>><?= e($a['username']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Tugaskan</button>
      </form>
      <p class="hint"><a href="<?= e(url('admin/ekspor.php?id=' . $id)) ?>" target="_blank" rel="noopener">Ekspor / cetak ringkasan laporan</a> (untuk diteruskan ke pihak berwenang).</p>
    </div>

    <div class="card">
      <div class="card-head"><h2>Catatan internal</h2></div>
      <p class="hint">Hanya terlihat oleh admin. Pelapor tidak pernah melihat catatan ini.</p>
      <?php foreach ($notes as $n): ?>
        <div class="msg msg-admin">
          <div class="msg-who"><?= e($n['author'] !== '' ? $n['author'] : '(admin dihapus)') ?> · <?= e(tgl($n['created_at'], true)) ?></div>
          <div class="msg-body"><?= nl2br(e(dec((string)$n['body']))) ?></div>
        </div>
      <?php endforeach; ?>
      <form method="post" class="chat-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="note">
        <label class="sr-only" for="note">Catatan</label>
        <textarea id="note" name="note" rows="3" maxlength="2000" required placeholder="Tulis catatan internal…"></textarea>
        <button type="submit" class="btn btn-primary btn-sm">Simpan catatan</button>
      </form>
    </div>

    <div class="card">
      <div class="card-head"><h2>Ubah status</h2></div>
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <label class="sr-only" for="status">Status</label>
        <select id="status" name="status">
          <?php foreach (statuses() as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $report['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Simpan status</button>
      </form>
      <p class="hint">Pelapor melihat perubahan status ini di halaman Cek Status mereka.</p>

      <div class="danger-zone">
        <form method="post" data-confirm="Hapus laporan ini beserta semua bukti dan pesannya secara permanen? Tindakan ini tidak dapat dibatalkan.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <button type="submit" class="btn btn-danger btn-sm">Hapus laporan permanen</button>
        </form>
      </div>
    </div>
  </div>

  <div class="case-side">
    <div class="card chat-card">
      <div class="card-head"><h2>Percakapan dengan pelapor</h2></div>
      <div class="chat" data-chat>
        <?php if (!$messages): ?>
          <p class="chat-empty">Belum ada pesan. Tulis pertanyaan atau kabar tindak lanjut untuk pelapor di bawah.</p>
        <?php endif; ?>
        <?php foreach ($messages as $m): ?>
          <div class="msg <?= $m['sender'] === 'admin' ? 'msg-me' : 'msg-admin' ?>">
            <div class="msg-who"><?= $m['sender'] === 'admin' ? 'Pengelola' : 'Pelapor (anonim)' ?> · <?= e(tgl($m['created_at'], true)) ?></div>
            <div class="msg-body"><?= nl2br(e(dec((string)$m['body']))) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <form method="post" class="chat-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reply">
        <?php if ($tpl): ?>
          <label class="sr-only" for="tpl">Templat</label>
          <select id="tpl" data-template-select data-target="body">
            <option value="">Sisipkan templat…</option>
            <?php foreach ($tpl as $t): ?>
              <option value="x" data-body="<?= e($t['body']) ?>"><?= e($t['title']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <label class="sr-only" for="body">Balasan</label>
        <textarea id="body" name="body" rows="3" maxlength="2000" required placeholder="Tulis balasan untuk pelapor…"></textarea>
        <button type="submit" class="btn btn-primary">Kirim balasan</button>
      </form>
      <p class="hint">Jangan meminta identitas pelapor. Pesan hanya dibaca pelapor yang memegang kode pelacakan.</p>
    </div>
  </div>
</div>
<?php admin_footer();
