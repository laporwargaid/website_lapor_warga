<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$pdo = db();
$error = '';

// Kunci otomatis bila tidak aktif 20 menit (perangkat bisa dipakai bersama)
if (isset($_SESSION['rw_rid'])) {
    if (time() - (int)($_SESSION['rw_last'] ?? 0) > 1200) {
        unset($_SESSION['rw_rid'], $_SESSION['rw_last']);
        flash('warn', 'Laporan dikunci otomatis karena tidak aktif. Masukkan kode pelacakan lagi untuk membukanya.');
    } else {
        $_SESSION['rw_last'] = time();
    }
}

function load_report(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM reports WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'lookup') {
        if (rate_limited('lookup', 10, 900)) {
            $error = 'Terlalu banyak percobaan. Silakan tunggu beberapa menit lalu coba lagi.';
        } else {
            $norm = normalize_code((string)($_POST['code'] ?? ''));
            $row = null;
            if ($norm !== '') {
                $st = $pdo->prepare('SELECT id FROM reports WHERE code_hash = ?');
                $st->execute([hash_code($norm)]);
                $row = $st->fetch();
            }
            if ($row) {
                session_regenerate_id(true);
                $_SESSION['rw_rid'] = (int)$row['id'];
                $_SESSION['rw_last'] = time();
                redirect('cek.php');
            }
            rate_hit('lookup');
            $error = 'Kode tidak ditemukan. Periksa kembali penulisannya (format: LW-XXXX-XXXX-XXXX).';
        }
    } elseif ($action === 'reply' && isset($_SESSION['rw_rid'])) {
        $body = trim((string)($_POST['body'] ?? ''));
        $rid = (int)$_SESSION['rw_rid'];
        if (mb_strlen($body) < 2 || mb_strlen($body) > 2000) {
            flash('error', 'Pesan harus 2–2.000 karakter.');
        } elseif (rate_limited('reply', 20, 3600)) {
            flash('error', 'Terlalu banyak pesan dalam satu jam terakhir. Coba lagi nanti.');
        } elseif (load_report($pdo, $rid)) {
            $ts = now_coarse();
            $pdo->prepare('INSERT INTO messages (report_id, sender, body, is_read, created_at) VALUES (?, \'pelapor\', ?, 0, ?)')
                ->execute([$rid, enc($body), $ts]);
            $pdo->prepare('UPDATE reports SET updated_at = ? WHERE id = ?')->execute([$ts, $rid]);
            rate_hit('reply');
            notify_admin('Pesan baru dari pelapor pada ' . ref_no($rid) . '.');
            flash('success', 'Pesan Anda terkirim.');
        }
        redirect('cek.php');
    } elseif ($action === 'evidence' && isset($_SESSION['rw_rid'])) {
        $rid = (int)$_SESSION['rw_rid'];
        if (rate_limited('evidence', 10, 3600)) {
            flash('error', 'Terlalu banyak unggahan dalam satu jam terakhir. Coba lagi nanti.');
        } else {
            $saved = [];
            try {
                $saved = process_uploads($_FILES['bukti'] ?? []);
                $st = $pdo->prepare('SELECT COUNT(*) FROM attachments WHERE report_id = ?');
                $st->execute([$rid]);
                if (!$saved) {
                    flash('error', 'Pilih minimal satu gambar.');
                } elseif ((int)$st->fetchColumn() + count($saved) > 12) {
                    foreach ($saved as $s) {
                        @unlink(upload_dir() . $s['name']);
                    }
                    flash('error', 'Maksimal 12 gambar bukti per laporan.');
                } else {
                    $ts = now_coarse();
                    $ins = $pdo->prepare('INSERT INTO attachments (report_id, stored_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?)');
                    foreach ($saved as $s) {
                        $ins->execute([$rid, $s['name'], $s['mime'], $s['size'], $ts]);
                    }
                    $pdo->prepare('UPDATE reports SET updated_at = ? WHERE id = ?')->execute([$ts, $rid]);
                    rate_hit('evidence');
                    notify_admin('Bukti tambahan masuk pada ' . ref_no($rid) . '.');
                    flash('success', count($saved) . ' gambar bukti ditambahkan.');
                }
            } catch (RuntimeException $ex) {
                flash('error', $ex->getMessage());
            } catch (Throwable $ex) {
                foreach ($saved as $s) {
                    @unlink(upload_dir() . $s['name']);
                }
                error_log('cek.php evidence: ' . $ex->getMessage());
                flash('error', 'Terjadi kesalahan pada server. Silakan coba lagi.');
            }
        }
        redirect('cek.php');
    } elseif ($action === 'logout') {
        unset($_SESSION['rw_rid'], $_SESSION['rw_last']);
        flash('success', 'Anda telah keluar dari laporan ini.');
        redirect('cek.php');
    }
}

$report = null;
$messages = [];
$fileCount = 0;
if (isset($_SESSION['rw_rid'])) {
    $report = load_report($pdo, (int)$_SESSION['rw_rid']);
    if (!$report) {
        unset($_SESSION['rw_rid']);
    } else {
        $st = $pdo->prepare('SELECT sender, body, created_at FROM messages WHERE report_id = ? ORDER BY id ASC');
        $st->execute([$report['id']]);
        $messages = $st->fetchAll();
        $st = $pdo->prepare('SELECT COUNT(*) FROM attachments WHERE report_id = ?');
        $st->execute([$report['id']]);
        $fileCount = (int)$st->fetchColumn();
    }
}

render_header('Cek status laporan', 'cek', true);
?>
<section class="page-head">
  <div class="wrap">
    <h1>Cek status laporan</h1>
    <p>Masukkan kode pelacakan untuk melihat perkembangan dan membalas pesan pengelola.</p>
  </div>
</section>

<section class="section tight">
  <div class="wrap<?= $report ? '' : ' narrow' ?>">
    <?php render_flashes(); ?>

<?php if (!$report): ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form card">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="lookup">
      <div class="field">
        <label for="code">Kode pelacakan</label>
        <input id="code" name="code" type="text" class="code-input" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="LW-XXXX-XXXX-XXXX" required>
      </div>
      <button type="submit" class="btn btn-primary btn-lg btn-block">Buka laporan</button>
      <p class="hint center">Belum punya kode? <a href="<?= e(url('lapor.php')) ?>">Buat laporan</a></p>
    </form>
<?php else:
    $flow = ['baru', 'diproses', 'ditindaklanjuti', 'selesai'];
    $curIdx = array_search($report['status'], $flow, true);
    ?>
    <div class="case-grid">
      <div class="case-main">
        <div class="card">
          <div class="card-head">
            <h2>Ringkasan laporan</h2>
            <?= badge($report['status']) ?>
          </div>
          <dl class="meta">
            <div><dt>Jenis</dt><dd><?= e(categories()[$report['category']] ?? $report['category']) ?></dd></div>
            <div><dt>Tempat kejadian</dt><dd><?= e($report['location']) ?></dd></div>
            <div><dt>Tanggal kejadian</dt><dd><?= e(tgl($report['incident_date'])) ?></dd></div>
            <div><dt>Dikirim</dt><dd><?= e(tgl($report['created_at'], true)) ?></dd></div>
            <div><dt>Urgensi</dt><dd><?= $report['urgency'] === 'mendesak' ? 'Mendesak' : 'Biasa' ?></dd></div>
            <div><dt>Bukti terlampir</dt><dd><?= $fileCount ?> gambar</dd></div>
          </dl>

          <?php if ($report['status'] === 'ditolak'): ?>
            <div class="alert alert-warn">Laporan ini ditandai <strong>tidak dapat diproses</strong>. Lihat pesan dari pengelola di bawah untuk alasannya.</div>
          <?php else: ?>
            <ol class="progress" aria-label="Tahapan laporan">
              <?php foreach ($flow as $i => $s): ?>
                <li class="<?= $i < $curIdx ? 'done' : ($i === $curIdx ? 'current' : '') ?>"><span><?= e(statuses()[$s]) ?></span></li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>

          <details class="story">
            <summary>Lihat kronologi yang Anda kirim</summary>
            <p><?= nl2br(e(dec((string)$report['description']))) ?></p>
          </details>
        </div>
      </div>

      <div class="case-side">
        <div class="card chat-card">
          <div class="card-head"><h2>Pesan</h2></div>
          <div class="chat" data-chat>
            <?php if (!$messages): ?>
              <p class="chat-empty">Belum ada pesan. Pengelola akan menulis di sini bila membutuhkan keterangan tambahan. Anda juga dapat menambahkan informasi kapan saja.</p>
            <?php endif; ?>
            <?php foreach ($messages as $m): ?>
              <div class="msg <?= $m['sender'] === 'admin' ? 'msg-admin' : 'msg-me' ?>">
                <div class="msg-who"><?= $m['sender'] === 'admin' ? 'Pengelola' : 'Anda' ?> · <?= e(tgl($m['created_at'], true)) ?></div>
                <div class="msg-body"><?= nl2br(e(dec((string)$m['body']))) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
          <form method="post" class="chat-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reply">
            <label class="sr-only" for="body">Tulis pesan</label>
            <textarea id="body" name="body" rows="3" maxlength="2000" required placeholder="Tulis pesan atau informasi tambahan..."></textarea>
            <button type="submit" class="btn btn-primary">Kirim pesan</button>
          </form>
        </div>

        <?php if (uploads_available()): ?>
        <div class="card form">
          <div class="card-head"><h2>Tambah bukti</h2></div>
          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="evidence">
            <div class="field">
              <label for="bukti">Foto bukti tambahan</label>
              <input id="bukti" name="bukti[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-max-files="4" data-max-mb="5">
              <p class="hint">Maks. 4 gambar sekali kirim (JPG/PNG/WEBP, 5 MB per gambar). Metadata dihapus otomatis.</p>
              <ul class="file-list" id="file-list"></ul>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Unggah bukti</button>
          </form>
        </div>
        <?php endif; ?>

        <form method="post" class="center">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="btn btn-outline btn-sm">Keluar dari laporan ini</button>
        </form>
      </div>
    </div>
<?php endif; ?>
  </div>
</section>
<?php render_footer();
