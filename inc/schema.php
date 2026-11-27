<?php
declare(strict_types=1);

const LW_SCHEMA_VERSION = 3;

/*
 * Migrasi skema ringan. Aman dijalankan berulang: satu query SELECT per request
 * bila skema sudah mutakhir. Dipakai installer (instalasi baru) dan bootstrap (instalasi lama).
 */
function lw_schema_apply(PDO $pdo): void
{
    try {
        $cur = (int)$pdo->query("SELECT v FROM meta WHERE k = 'schema'")->fetchColumn();
    } catch (PDOException $e) {
        $cur = 0; // tabel meta belum ada
    }
    if ($cur >= LW_SCHEMA_VERSION) {
        return;
    }

    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (k VARCHAR(30) NOT NULL PRIMARY KEY, v VARCHAR(30) NOT NULL) $opt");

    $steps = [
        'ALTER TABLE admins ADD COLUMN totp_secret VARCHAR(255) NULL',
        'ALTER TABLE reports ADD COLUMN reporter_role VARCHAR(10) NULL',
        'ALTER TABLE reports ADD COLUMN assigned_to INT UNSIGNED NULL',
        "CREATE TABLE IF NOT EXISTS notes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            report_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NULL,
            author VARCHAR(50) NOT NULL DEFAULT '',
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_report (report_id),
            CONSTRAINT fk_note_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE
        ) $opt",
        "CREATE TABLE IF NOT EXISTS templates (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(80) NOT NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL
        ) $opt",
        "CREATE TABLE IF NOT EXISTS audit_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            admin_id INT UNSIGNED NULL,
            username VARCHAR(50) NOT NULL DEFAULT '',
            action VARCHAR(40) NOT NULL,
            detail VARCHAR(255) NOT NULL DEFAULT '',
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_created (created_at)
        ) $opt",
    ];
    foreach ($steps as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // 42S21 = kolom sudah ada, 42S01 = tabel sudah ada
            if (!in_array((string)$e->getCode(), ['42S21', '42S01'], true)) {
                throw $e;
            }
        }
    }
    // Templat balasan bawaan (hanya bila tabel masih kosong)
    if ((int)$pdo->query('SELECT COUNT(*) FROM templates')->fetchColumn() === 0) {
        $defaults = [
            ['Laporan diterima', 'Terima kasih telah melapor. Laporan Anda sudah kami terima dan sedang ditinjau. Kami tidak akan meminta identitas Anda.'],
            ['Minta keterangan tambahan', 'Agar laporan dapat ditindaklanjuti, mohon tambahkan keterangan: kapan kejadian terakhir, apakah masih berlangsung, dan apakah ada saksi lain (cukup inisial). Anda dapat membalas pesan ini kapan saja.'],
            ['Sedang ditindaklanjuti', 'Laporan Anda sedang ditindaklanjuti. Perkembangannya akan kami kabarkan di halaman ini.'],
            ['Belum dapat diproses', 'Mohon maaf, laporan ini belum dapat kami proses karena informasinya belum cukup. Anda dapat menambahkan keterangan atau bukti di halaman ini, atau membuat laporan baru.'],
            ['Keselamatan', 'Bila Anda sedang dalam bahaya, hubungi 112 atau minta bantuan orang dewasa tepercaya di dekat Anda.'],
        ];
        $ins = $pdo->prepare('INSERT INTO templates (title, body, created_at) VALUES (?, ?, ?)');
        foreach ($defaults as $d) {
            $ins->execute([$d[0], $d[1], date('Y-m-d H:i:s')]);
        }
    }
    $pdo->prepare("REPLACE INTO meta (k, v) VALUES ('schema', ?)")->execute([(string)LW_SCHEMA_VERSION]);
}
