# LAPOR WARGA — Platform Laporan Anonim

Aplikasi PHP 8.1+ dan MySQL/MariaDB, siap dipasang di cPanel tanpa Composer atau Node.

## Fitur

- Laporan anonim (tanpa akun, email, atau nomor telepon)
- Kode pelacakan acak (format `LW-XXXX-XXXX-XXXX`), disimpan hanya sebagai hash HMAC
- Upload bukti gambar (JPG/PNG/WEBP, maks. 4 berkas × 5 MB), metadata dibuang lewat proses ulang GD
- Cek status + chat anonim dua arah memakai kode pelacakan
- Panel admin: daftar + filter + pencarian, ubah status, balas pelapor, lihat bukti, hapus laporan, kelola akun admin
- Keamanan: CSRF, CSP ketat tanpa pihak ketiga (font memakai font sistem, tidak ada permintaan ke Google), password hash, batas percobaan login, pembatas spam tanpa menyimpan IP mentah, honeypot, sesi admin divalidasi ke database + batas sesi 8 jam, penolakan gambar berresolusi raksasa, config dan bukti disimpan di luar webroot

## Panduan lengkap

Lihat **PANDUAN.md** untuk langkah pasang, setelah-pasang, Telegram, Cloudflare, upgrade, backup, uji, dan pemecahan masalah.

## Fitur v4

- **Tambah bukti** dari halaman Cek Status (maks. 12 gambar per laporan).
- **Penugasan petugas** dan **catatan internal** (terenkripsi, tak terlihat pelapor); filter *Tugas saya* dan *Hanya mendesak*.
- **Templat balasan** yang bisa diatur admin.
- **Ekspor**: ringkasan laporan siap cetak/PDF (opsional dengan percakapan) dan CSV metadata (aman dari formula injection).
- **Anti-spam proof-of-work** dihitung di browser, tanpa layanan pihak ketiga. Atur tingkat kesulitan lewat `pow_bits` di `config.php`.

## Keamanan tambahan (v3)

- **Enkripsi data**: kronologi laporan dan isi pesan dienkripsi (libsodium `secretbox`) sebelum masuk database. Kunci `enc_key` dibuat installer dan tersimpan di `config.php`. **Cadangkan `config.php` (folder privat) bersama backup database. Tanpa berkas itu, data laporan tidak bisa dibaca lagi.** Instalasi lama tanpa `enc_key` memakai kunci turunan `pepper`; jangan menambahkan `enc_key` belakangan karena data lama menjadi tidak terbaca. Laporan lama yang belum terenkripsi tetap terbaca dan hanya laporan baru yang dienkripsi.
- **2FA TOTP** untuk admin: aktifkan di *Akun → Verifikasi dua langkah* (aplikasi autentikator, masukkan kunci setup manual; belum ada QR).
- **Log aktivitas** admin (`admin/log.php`): login (dengan IP), ubah status, balas, hapus, kelola akun. Isi laporan tidak pernah dicatat.
- **Waktu dibulatkan ke jam** untuk laporan dan pesan dari pelapor, supaya sulit dicocokkan dengan access log hosting.
- **Sesi terpisah**: cookie admin (`lw_adm`) dan pelapor (`lw_sess`) berbeda; prefix `__Host-` otomatis bila HTTPS. HSTS aktif bila HTTPS. Sesi pelapor terkunci otomatis setelah 20 menit tidak aktif.
- **Tombol Keluar cepat** (juga Esc tiga kali) di semua halaman publik. Catatan: riwayat tombol Back browser tetap ada; sarankan pengguna memakai mode pribadi.
- **Notifikasi Telegram** (opsional, tanpa isi laporan): tambahkan `'tg_token' => '123:ABC...'` dan `'tg_chat' => '-100...'` ke `config.php`. Butuh ekstensi `curl`. Telegram akan melihat nomor referensi dan waktu notifikasi.
- **Migrasi otomatis**: instalasi lama otomatis mendapat kolom/tabel baru saat halaman pertama dibuka (butuh hak `ALTER`/`CREATE` pada pengguna database).

## Cara pasang di cPanel

1. **Buat database**: cPanel → *MySQL® Databases* → buat database dan pengguna, lalu tambahkan pengguna ke database dengan *ALL PRIVILEGES*.
2. **Unggah**: zip proyek ini → cPanel *File Manager* → *Upload* ke `public_html` (atau subfolder/subdomain) → *Extract*.
3. **Pastikan PHP 8.1+**: cPanel → *MultiPHP Manager*. Pastikan ekstensi `pdo_mysql` dan `gd` aktif (*Select PHP Version → Extensions*). Wajib: `pdo_mysql` dan `sodium` *atau* `openssl`. Opsional: `gd` (unggah foto bukti; dimatikan otomatis bila tidak ada) dan `curl` (notifikasi). Ekstensi `fileinfo` tidak diperlukan.
4. **Jalankan installer**: buka `https://domainanda.com/install.php`, isi data database, nama situs, username dan password admin (min. 10 karakter).
5. Installer **menghapus dirinya sendiri** setelah sukses (cek bahwa `install.php` memang sudah hilang; bila gagal, hapus manual). Installer juga membuat folder privat `lw_private_xxxxxxxx/` di luar `public_html` untuk `config.php` dan `uploads/`. Bila folder itu tidak bisa dibuat, installer menampilkan peringatan dan memakai `inc/` + `storage/` di dalam webroot (dilindungi `.htaccess`).
6. **Aktifkan SSL** (AutoSSL / Let's Encrypt di cPanel), lalu buka komentar aturan redirect HTTPS di `.htaccess`.
7. Login admin di `https://domainanda.com/admin/login.php`.

## Logo

Taruh logo Anda di `assets/logo.png` (disarankan persegi, mis. 256×256). Bila ada, file ini otomatis dipakai menggantikan `assets/logo.svg` (placeholder).

## Struktur

```
index.php, lapor.php, cek.php, privasi.php   halaman publik
admin/                                       panel admin (login, dasbor, detail, akun, bukti)
inc/                                         bootstrap, paths, db, helpers, layout (config.php dibuat installer)
storage/uploads/                             cadangan lokasi bukti bila folder privat tidak bisa dibuat
../lw_private_xxxxxxxx/                      config.php + uploads/ (di luar webroot)
assets/                                      css, js, logo
```

## Catatan penting

- **Batas upload PHP**: bila upload gagal, naikkan `upload_max_filesize` dan `post_max_size` (min. 24M) di *MultiPHP INI Editor*.
- **Cadangan**: backup rutin database dan folder `storage/uploads/` dari cPanel *Backup*.
- **Di belakang Cloudflare**: `CF-Connecting-IP` hanya dipercaya bila koneksi datang dari rentang IP Cloudflare (`trusted_proxy_ranges()` di `inc/helpers.php`). Periksa daftar terbaru di cloudflare.com/ips dan perbarui bila berubah; bisa juga diganti lewat kunci `trusted_proxies` (array CIDR) di `config.php`. Di belakang proxy lain, isi `trusted_proxies` dengan rentang IP proxy tersebut.
- **Font**: situs memakai font sistem. Untuk Inter / Source Serif 4, unduh berkas woff2, taruh di `assets/fonts/`, lalu tambahkan `@font-face` di `assets/css/style.css` (CSP sudah mengizinkan `font-src 'self'`). Jangan memuat dari CDN pihak ketiga karena membocorkan IP pengunjung.
- **Log server**: hosting biasanya mencatat IP pengunjung di access log. Ini di luar aplikasi; pertimbangkan kebijakan hosting dan sampaikan jujur ke pengguna (sudah dijelaskan di halaman Privasi).
- **Nomor layanan darurat** (112, SAPA 129) di footer dan beranda: cek berkala bahwa masih berlaku, ubah di `inc/layout.php`, `index.php`, dan `privasi.php`.
- **Aspek hukum & operasional**: tentukan siapa yang mengelola laporan, prosedur tindak lanjut, dan kebijakan retensi data. Laporan menyangkut anak/kekerasan seksual sebaiknya diteruskan ke lembaga berwenang. Konsultasikan dengan pihak hukum bila platform dipakai publik.
- Situs ini mencantumkan bahwa ia **platform independen, bukan layanan pemerintah**. Jangan memakai lambang negara atau nama instansi tanpa izin resmi.
