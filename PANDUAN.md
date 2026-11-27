# Panduan LAPOR WARGA (pasang, pakai, rawat)

Panduan ini untuk pengelola situs. Semua langkah memakai cPanel biasa, tanpa Composer atau Node.

---

## 1. Gambaran singkat

**Pelapor** (korban atau saksi) membuka situs, mengisi laporan tanpa akun, lalu mendapat **kode pelacakan** `LW-XXXX-XXXX-XXXX` yang hanya tampil sekali. Dengan kode itu pelapor bisa melihat status, membalas pesan, dan menambah bukti.

**Admin** masuk di `/admin/login.php`, membaca laporan, mengubah status, membalas, menugaskan petugas, menulis catatan internal, dan mengekspor ringkasan untuk diteruskan ke pihak berwenang.

---

## 2. Yang perlu disiapkan

- Hosting cPanel dengan **PHP 8.1+** (cek di *MultiPHP Manager*).
- Ekstensi PHP: **wajib** hanya `pdo_mysql` dan salah satu dari `sodium` atau `openssl` (untuk enkripsi; hampir semua hosting punya `openssl`).
  **Opsional**: `gd` (tanpa ini unggah foto bukti dimatikan, laporan teks tetap jalan) dan `curl` (notifikasi Telegram; ada cadangan lewat `allow_url_fopen`).
  Tidak perlu tahu dulu mana yang ada: buka `install.php`, ia menampilkan mana yang kurang. Bila ada yang kurang dan Anda tidak punya menu *Select PHP Version*, cukup ganti versi di *MultiPHP Manager* ke 8.1+ atau minta support hosting mengaktifkannya.
- Domain atau subdomain dengan **SSL aktif** (AutoSSL / Let's Encrypt). Verifikasi anti-spam memerlukan HTTPS.
- Satu database MySQL/MariaDB kosong.

---

## 3. Pasang (instalasi baru)

1. **Buat database**: cPanel → *MySQL® Databases* → buat database + pengguna → tambahkan pengguna ke database dengan *ALL PRIVILEGES* (perlu hak `ALTER`/`CREATE` untuk migrasi otomatis).
2. **Unggah**: zip proyek → *File Manager* → buka `public_html` (atau folder subdomain) → *Upload* → *Extract*. Pastikan `index.php` berada langsung di folder situs, bukan di dalam subfolder `laporwarga/`.
3. **Buka installer**: `https://domain-anda/install.php`. Semua centang harus hijau. Isi data database, nama situs, username admin, dan password admin (min. 10 karakter, pakai password manager).
4. **Selesai**: installer
   - membuat folder privat `lw_private_xxxxxxxx/` **di luar `public_html`** (berisi `config.php` dan `uploads/`),
   - menghapus dirinya sendiri (`install.php`).
   Bila muncul peringatan "folder di luar webroot tidak dapat dibuat", config dan bukti tetap di dalam webroot (dilindungi `.htaccess`). Itu masih jalan, tapi lebih baik minta hosting mengizinkan folder di luar `public_html`.
5. **Pastikan** `install.php` benar-benar sudah tidak ada di File Manager. Bila masih ada, hapus manual.

---

## 4. Setelah pasang: wajib dilakukan

1. **Paksa HTTPS**: buka `.htaccess` di folder situs, hapus tanda `#` pada tiga baris aturan redirect HTTPS.
2. **Aktifkan 2FA admin**: login → *Akun* → *Verifikasi dua langkah* → *Mulai aktifkan 2FA*. Di Google Authenticator / Aegis pilih tambah akun lalu *masukkan kunci setup* (belum ada QR), isi kunci yang tampil, lalu masukkan kode 6 digit.
3. **Tambah admin kedua** (*Akun → Tambah admin*), supaya tidak terkunci bila satu akun bermasalah. Hapus akun yang tidak dipakai.
4. **Edit templat balasan** di menu *Templat balasan* agar sesuai prosedur lembaga Anda.
5. **Logo**: taruh `assets/logo.png` (persegi, mis. 256×256) bila ada.
6. **Cek nomor darurat** (112, SAPA 129) di `inc/layout.php`, `index.php`, `privasi.php`. Pastikan masih berlaku.
7. **Uji dari ujung ke ujung** (lihat bagian 12).
8. **Cadangkan** folder `lw_private_xxxxxxxx/config.php` ke tempat aman **terpisah** dari backup database (lihat bagian 9).

---

## 5. Notifikasi Telegram (opsional)

Notifikasi hanya berisi nomor referensi, misalnya "Laporan baru LW-00012 (MENDESAK)". Isi laporan tidak pernah dikirim.

1. Di Telegram, chat **@BotFather** → `/newbot` → catat **token** (`123456:ABC...`).
2. Buat grup tertutup untuk petugas, tambahkan bot, kirim satu pesan di grup.
3. Buka `https://api.telegram.org/bot<TOKEN>/getUpdates` di browser, cari `"chat":{"id":-100...}`. Itu `chat_id`.
4. Edit `config.php` (di folder privat), tambahkan sebelum `);` terakhir:
   ```php
   'tg_token' => '123456:ABC...',
   'tg_chat'  => '-1001234567890',
   ```
5. Kirim laporan uji. Bila tidak ada notifikasi, cek ekstensi `curl` dan error log hosting.

Perlu diingat: Telegram dapat melihat nomor referensi dan waktu notifikasi. Jangan tulis isi laporan di grup.

---

## 6. Memakai Cloudflare (opsional)

- Mode SSL/TLS: **Full (strict)**.
- IP pengunjung dibaca dari `CF-Connecting-IP`, hanya bila koneksi memang datang dari rentang IP Cloudflare (`trusted_proxy_ranges()` di `inc/helpers.php`). Periksa daftar terbaru di cloudflare.com/ips sesekali. Untuk proxy lain, isi `'trusted_proxies' => ['IP/CIDR', ...]` di `config.php`.
- Cloudflare sebagai perantara tetap bisa melihat lalu lintas. Sampaikan ini bila kebijakan privasi Anda menjanjikan anonimitas ketat.

---

## 7. Upgrade dari versi sebelumnya

1. **Backup dulu**: ekspor database (phpMyAdmin) dan salin folder situs + folder privat.
2. Unggah file versi baru **menimpa** yang lama. **Jangan** menimpa/menghapus `inc/config.php` atau folder `lw_private_*`.
3. Buka salah satu halaman situs. Migrasi skema berjalan otomatis (kolom/tabel baru). Bila gagal, lihat error log; biasanya karena pengguna database tidak punya hak `ALTER`/`CREATE`.
4. Instalasi lama tetap memakai `inc/config.php` dan `storage/uploads/`; itu normal. Bukti lama tidak dipindahkan otomatis.
5. Laporan lama yang belum terenkripsi tetap terbaca. Hanya laporan dan pesan baru yang dienkripsi.
6. **Jangan menambahkan `enc_key`** ke config lama: data yang sudah terenkripsi dengan kunci turunan menjadi tidak terbaca.

---

## 8. Pemakaian harian (admin)

**Dasbor**: kartu status di atas bisa diklik untuk memfilter. Filter tambahan: jenis, kata kunci tempat, *Hanya mendesak*, *Tugas saya*. Laporan mendesak yang belum selesai selalu di urutan teratas. Tombol *Unduh CSV* mengekspor metadata (tanpa kronologi).

**Halaman laporan**
- *Penugasan & ekspor*: pilih petugas; link *Ekspor / cetak* membuka ringkasan siap cetak (pakai *Simpan PDF* di dialog cetak browser). Ada opsi menyertakan percakapan.
- *Catatan internal*: hanya terlihat admin.
- *Ubah status*: pelapor melihat perubahan ini di Cek Status.
- *Balas pelapor*: pilih *Sisipkan templat…* lalu ubah seperlunya. **Jangan meminta identitas pelapor.**
- *Hapus laporan permanen*: menghapus laporan, pesan, catatan, dan berkas bukti.

**Log aktivitas**: melihat siapa melakukan apa (isi laporan tidak dicatat).

**Akun**: ganti password, kelola admin, 2FA.

### Alur kerja yang disarankan
1. Laporan masuk → status *Diterima*, tugaskan petugas.
2. Balas cepat dengan templat "Laporan diterima".
3. Tinjau → *Sedang ditinjau*; minta keterangan tambahan bila perlu.
4. Teruskan ke pihak berwenang bila kasus menyangkut anak atau kekerasan seksual (gunakan ekspor), catat di catatan internal.
5. *Ditindaklanjuti* → *Selesai* (atau *Tidak dapat diproses* dengan alasan di pesan).

---

## 9. Backup dan pemulihan

Yang harus dicadangkan, **semuanya**:
1. Database (phpMyAdmin → Export, atau cPanel *Backup*).
2. Folder bukti: `lw_private_xxxxxxxx/uploads/` (atau `storage/uploads/`).
3. **`config.php`** (folder privat atau `inc/config.php`): berisi kunci enkripsi dan pepper.

> **Tanpa `config.php`, kronologi dan pesan terenkripsi tidak dapat dibaca lagi, dan kode pelacakan pelapor tidak lagi cocok.** Simpan salinannya terpisah dari backup database, supaya pencurian satu backup saja tidak cukup untuk membaca data.

Pemulihan: pasang file situs, kembalikan `config.php` ke lokasi semula, impor database, kembalikan folder `uploads/`.

---

## 10. Konfigurasi opsional (`config.php`)

| Kunci | Fungsi |
|---|---|
| `tg_token`, `tg_chat` | Notifikasi Telegram |
| `pow_bits` | Kesulitan anti-spam (default 16, `0` = mati, maks 24). Naikkan bila spam tinggi; 18 butuh beberapa detik di HP lama |
| `trusted_proxies` | Daftar CIDR proxy tepercaya (ganti daftar Cloudflare) |
| `upload_dir` | Lokasi bukti (diisi installer) |
| `timezone` | Zona waktu (default Asia/Jakarta) |
| `enc_key`, `pepper` | **Jangan diubah** setelah ada data |

---

## 11. Kebijakan dan hukum (perlu keputusan Anda)

- Tentukan **siapa pengelola**, SLA balasan, dan prosedur eskalasi. Tulis di halaman Privasi atau FAQ.
- Tentukan **masa simpan** data. Belum ada penghapusan otomatis; hapus manual lewat dasbor sesuai kebijakan.
- Laporan kekerasan seksual atau yang melibatkan anak sebaiknya diteruskan ke lembaga berwenang.
- Data ini termasuk data pribadi sensitif. Pelajari kewajiban pengendali data (mis. UU PDP No. 27/2022) dan konsultasikan dengan pihak hukum. Panduan ini bukan nasihat hukum.
- Situs ini mencantumkan diri sebagai platform independen. Jangan memakai lambang negara atau nama instansi tanpa izin resmi.
- Access log hosting tetap mencatat IP pengunjung di luar aplikasi. Hal ini sudah dijelaskan di halaman Privasi; sesuaikan dengan kebijakan hosting Anda.

---

## 12. Daftar uji sebelum dipublikasikan

1. Buka beranda dari HP; tombol **Keluar cepat** muncul; Esc ×3 berfungsi di desktop.
2. Kirim laporan dengan foto 12 MP: sukses, kode tampil sekali. Coba foto sangat besar: harus ditolak dengan pesan jelas.
3. Kirim laporan tanpa memilih "Posisi Anda": harus ditolak.
4. Buka **Cek Status** dengan kode tadi; kirim pesan; tambah bukti.
5. Login admin: laporan muncul dengan label mendesak (bila dipilih); balas memakai templat; pelapor melihat balasan.
6. Tugaskan, tulis catatan, ekspor/cetak, unduh CSV (buka di Excel; sel tidak boleh dieksekusi sebagai rumus).
7. Aktifkan 2FA, logout, login ulang dengan kode. Ganti password dari browser A; browser B yang sedang login harus otomatis keluar.
8. Hapus admin kedua saat ia sedang login di browser lain: browser itu harus langsung keluar.
9. Cek *Log aktivitas* mencatat semua langkah di atas.
10. `https://domain/install.php`, `/inc/config.php`, `/storage/` dan `/README.md` harus 403/404.
11. Periksa di phpMyAdmin: kolom `description` dan `body` berisi teks berawalan `enc1:` (bukan teks asli).

---

## 13. Pemecahan masalah

| Gejala | Penyebab / solusi |
|---|---|
| Halaman putih | Lihat `error_log` di cPanel. Biasanya versi PHP < 8.1 atau `pdo_mysql` belum aktif |
| Kolom unggah foto tidak muncul | Ekstensi `gd` tidak aktif di hosting; fitur unggah dimatikan otomatis |
| Teks laporan tampil `[butuh ekstensi sodium…]` | Data ditulis di server yang punya sodium lalu dibaca di server tanpa sodium (mis. pindah hosting). Aktifkan sodium di server baru |
| Upload gagal | Naikkan `upload_max_filesize` dan `post_max_size` (min. 24M) di *MultiPHP INI Editor* |
| "Verifikasi anti-spam gagal" | Halaman terlalu lama terbuka (> 1 jam), JavaScript mati, atau akses lewat HTTP. Muat ulang; pastikan HTTPS |
| Semua pengunjung terkena batas laju | Di belakang proxy tanpa `trusted_proxies` yang benar |
| Migrasi gagal | Pengguna database butuh hak `ALTER` dan `CREATE`; lihat error log |
| Notifikasi Telegram tidak datang | Cek `curl`, token, chat id; bot harus anggota grup dan sudah ada satu pesan di grup |
| Teks laporan tampil `[tidak dapat didekripsi]` | `config.php` berbeda dari yang dipakai saat laporan dibuat (kunci hilang/berubah). Kembalikan config asli dari backup |
| Lupa password admin | Lihat di bawah |
| Ponsel 2FA hilang | Lihat di bawah |

**Reset password admin** (perlu akses Terminal cPanel atau PHP CLI):
```bash
php -r 'echo password_hash("PasswordBaruYangKuat!", PASSWORD_DEFAULT), PHP_EOL;'
```
Salin hasilnya, lalu di phpMyAdmin jalankan:
```sql
UPDATE admins SET password_hash = '<HASH_DI_ATAS>', totp_secret = NULL WHERE username = 'admin';
```
Login, ganti password lagi dari menu Akun, aktifkan 2FA ulang. Hapus riwayat terminal setelahnya.

**2FA hilang** (password masih ada):
```sql
UPDATE admins SET totp_secret = NULL WHERE username = 'admin';
```

---

## 14. Keterbatasan yang jujur

- Anonimitas tidak mutlak: isi cerita bisa mengungkap identitas, hosting mencatat IP di log server, dan bukti foto bisa memuat identitas dalam isi gambarnya.
- Tombol Keluar cepat tidak menghapus riwayat tombol Back; sarankan mode pribadi.
- 2FA belum punya kode pemulihan dan perlindungan replay dalam jendela 30 detik.
- Belum ada penghapusan otomatis berdasarkan masa simpan.
- Kode ini belum melalui audit keamanan independen. Lakukan uji penetrasi atau tinjauan sebelum dipakai untuk kasus berisiko tinggi.
