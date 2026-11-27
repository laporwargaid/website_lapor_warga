<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$errors = [];
$old = ['category' => '', 'reporter_role' => '', 'location' => '', 'incident_date' => '', 'urgency' => 'normal', 'description' => ''];
$createdCode = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Honeypot anti-bot
    if (!empty($_POST['website'])) {
        redirect('');
    }

    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }

    if (!pow_verify((string)($_POST['pow_ch'] ?? ''), (string)($_POST['pow_n'] ?? ''))) {
        $errors[] = 'Verifikasi anti-spam gagal. Muat ulang halaman lalu coba lagi.';
    }
    if (!isset(categories()[$old['category']])) {
        $errors[] = 'Pilih jenis laporan.';
    }
    if (!isset(reporter_roles()[$old['reporter_role']])) {
        $errors[] = 'Pilih posisi Anda dalam kejadian ini (korban, saksi, atau lainnya).';
    }
    $len = mb_strlen($old['location']);
    if ($len < 3 || $len > 160) {
        $errors[] = 'Tempat kejadian (nama sekolah/instansi/lokasi) wajib diisi, 3–160 karakter.';
    }
    $dateVal = null;
    if ($old['incident_date'] !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $old['incident_date']);
        if (!$d || $d->format('Y-m-d') !== $old['incident_date'] || $d > new DateTime('today')) {
            $errors[] = 'Tanggal kejadian tidak valid.';
        } else {
            $dateVal = $old['incident_date'];
        }
    }
    if (!in_array($old['urgency'], ['normal', 'mendesak'], true)) {
        $old['urgency'] = 'normal';
    }
    $dl = mb_strlen($old['description']);
    if ($dl < 30) {
        $errors[] = 'Kronologi minimal 30 karakter agar dapat ditindaklanjuti.';
    } elseif ($dl > 5000) {
        $errors[] = 'Kronologi maksimal 5.000 karakter.';
    }
    if (empty($_POST['agree'])) {
        $errors[] = 'Anda perlu menyatakan bahwa laporan ini benar menurut pengetahuan Anda.';
    }
    if (!$errors && rate_limited('submit', 5, 3600)) {
        $errors[] = 'Terlalu banyak laporan dari jaringan ini dalam satu jam terakhir. Silakan coba lagi nanti.';
    }

    $files = [];
    if (!$errors) {
        try {
            $files = process_uploads($_FILES['bukti'] ?? []);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $id = 0;
            $code = '';
            for ($try = 0; $try < 5; $try++) {
                $code = gen_code();
                try {
                    $st = $pdo->prepare(
                        'INSERT INTO reports (code_hash, category, reporter_role, location, incident_date, description, urgency, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, \'baru\', ?, ?)'
                    );
                    $ts = now_coarse(); // dibulatkan ke jam demi anonimitas
                    $st->execute([hash_code(normalize_code($code)), $old['category'], $old['reporter_role'], $old['location'], $dateVal, enc($old['description']), $old['urgency'], $ts, $ts]);
                    $id = (int)$pdo->lastInsertId();
                    break;
                } catch (PDOException $pe) {
                    if ($pe->getCode() !== '23000') {
                        throw $pe;
                    }
                }
            }
            if ($id === 0) {
                throw new RuntimeException('Gagal membuat kode unik.');
            }
            $ins = $pdo->prepare('INSERT INTO attachments (report_id, stored_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?)');
            foreach ($files as $f) {
                $ins->execute([$id, $f['name'], $f['mime'], $f['size'], now_coarse()]);
            }
            $pdo->commit();
            rate_hit('submit');
            $createdCode = $code;
            notify_admin('Laporan baru ' . ref_no($id) . ($old['urgency'] === 'mendesak' ? ' (MENDESAK)' : '') . '. Buka dasbor admin untuk membaca.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($files as $f) {
                @unlink(upload_dir() . $f['name']);
            }
            error_log('lapor.php: ' . $ex->getMessage());
            $errors[] = 'Terjadi kesalahan pada server. Laporan belum tersimpan, silakan coba lagi.';
        }
    }
}

$powCh = pow_challenge();
render_header($createdCode ? 'Laporan terkirim' : 'Buat laporan', 'lapor', true);
?>
<section class="page-head">
  <div class="wrap">
    <h1><?= $createdCode ? 'Laporan Anda telah diterima' : 'Buat laporan anonim' ?></h1>
    <p><?= $createdCode ? 'Satu langkah terakhir: simpan kode rahasia Anda.' : 'Tidak perlu nama, email, atau nomor telepon.' ?></p>
  </div>
</section>

<section class="section tight">
  <div class="wrap narrow">
<?php if ($createdCode): ?>
    <div class="code-card">
      <p class="code-label">Kode pelacakan Anda</p>
      <div class="code-box" id="trackcode"><?= e($createdCode) ?></div>
      <div class="code-actions">
        <button type="button" class="btn btn-primary" data-copy="#trackcode">Salin kode</button>
        <button type="button" class="btn btn-outline" data-print>Cetak</button>
      </div>
      <div class="alert alert-warn">
        <strong>Simpan sekarang.</strong> Kode ini hanya ditampilkan satu kali dan tidak dapat dipulihkan atau dikirim ulang. Tanpa kode ini Anda tidak bisa melihat status maupun membalas pesan pengelola.
      </div>
      <p>Tips: catat di tempat yang aman dan <em>tidak</em> mudah dilihat orang lain. Hindari mengirimkannya lewat akun yang bisa dikaitkan dengan identitas Anda.</p>
      <a class="btn btn-accent" href="<?= e(url('cek.php')) ?>">Ke halaman Cek Status</a>
    </div>
<?php else: ?>
    <?php if ($errors): ?>
      <div class="alert alert-error" role="alert">
        <strong>Mohon periksa kembali:</strong>
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <div class="alert alert-info">
      <strong>Hindari mencantumkan data pribadi Anda</strong> (nama lengkap, nomor telepon, akun media sosial) di dalam cerita bila Anda ingin tetap anonim.
    </div>

    <form method="post" enctype="multipart/form-data" class="form card" novalidate<?= pow_bits() > 0 ? ' data-pow="' . pow_bits() . '"' : '' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="pow_ch" value="<?= e($powCh) ?>">
      <input type="hidden" name="pow_n" value="">
      <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

      <div class="field">
        <label for="category">Jenis laporan <span class="req">*</span></label>
        <select id="category" name="category" required>
          <option value="">— Pilih —</option>
          <?php foreach (categories() as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $old['category'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="reporter_role">Posisi Anda <span class="req">*</span></label>
        <select id="reporter_role" name="reporter_role" required>
          <option value="">— Pilih —</option>
          <?php foreach (reporter_roles() as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $old['reporter_role'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="location">Tempat kejadian <span class="req">*</span></label>
        <input id="location" name="location" type="text" maxlength="160" required value="<?= e($old['location']) ?>" placeholder="Contoh: SMP Negeri 1 Contoh, kota/kabupaten">
        <p class="hint">Nama sekolah, kampus, instansi, atau lokasi lain beserta daerahnya.</p>
      </div>

      <div class="field-row">
        <div class="field">
          <label for="incident_date">Tanggal kejadian</label>
          <input id="incident_date" name="incident_date" type="date" max="<?= date('Y-m-d') ?>" value="<?= e($old['incident_date']) ?>">
          <p class="hint">Opsional. Perkiraan juga boleh.</p>
        </div>
        <fieldset class="field">
          <legend>Tingkat urgensi</legend>
          <label class="radio"><input type="radio" name="urgency" value="normal"<?= $old['urgency'] === 'normal' ? ' checked' : '' ?>> Biasa</label>
          <label class="radio"><input type="radio" name="urgency" value="mendesak"<?= $old['urgency'] === 'mendesak' ? ' checked' : '' ?>> Mendesak (kejadian masih berlangsung)</label>
        </fieldset>
      </div>

      <div class="field">
        <label for="description">Kronologi kejadian <span class="req">*</span></label>
        <textarea id="description" name="description" rows="9" maxlength="5000" required data-counter="#desc-count" placeholder="Apa yang terjadi, kapan, di mana, dan siapa saja yang terlibat (boleh memakai inisial)..."><?= e($old['description']) ?></textarea>
        <p class="hint"><span id="desc-count">0</span> / 5.000 karakter (minimal 30)</p>
      </div>

      <?php if (uploads_available()): ?>
      <div class="field">
        <label for="bukti">Foto bukti</label>
        <input id="bukti" name="bukti[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-max-files="4" data-max-mb="5">
        <p class="hint">Opsional. Maksimal 4 gambar (JPG/PNG/WEBP), masing-masing 5 MB. Metadata gambar akan dihapus otomatis.</p>
        <ul class="file-list" id="file-list"></ul>
      </div>
      <?php endif; ?>

      <label class="check"><input type="checkbox" name="agree" value="1"> Saya menyatakan bahwa laporan ini benar menurut pengetahuan saya dan tidak dibuat untuk memfitnah. <span class="req">*</span></label>

      <button type="submit" class="btn btn-primary btn-lg btn-block" data-pow-btn>Kirim laporan</button>
      <p class="hint center">Dengan mengirim, Anda menyetujui <a href="<?= e(url('privasi.php')) ?>" target="_blank" rel="noopener">kebijakan privasi</a>.</p>
    </form>
<?php endif; ?>
  </div>
</section>
<?php render_footer();
