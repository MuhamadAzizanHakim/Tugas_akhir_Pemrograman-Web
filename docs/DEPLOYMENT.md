# Panduan deployment produksi

Panduan ini memakai satu server PHP dengan disk persisten dan database MySQL-compatible terkelola seperti TiDB Cloud. Struktur ini cocok dengan aplikasi sekarang: HTML dan API berjalan dari PHP, sedangkan file upload hidup di filesystem server. Jangan gunakan platform serverless seperti Vercel Functions tanpa mengganti penyimpanan lokal dengan object storage; filesystem function bersifat read-only selain area scratch `/tmp` yang tidak persisten ([dokumentasi Vercel](https://vercel.com/docs/functions/runtimes)).

## 1. Siapkan hosting dan domain

Pilih hosting yang mendukung:

- PHP versi stabil yang masih mendapat pembaruan keamanan (gunakan versi patched terbaru yang kompatibel; aplikasi memerlukan PHP 8.1+).
- Ekstensi `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, dan GD.
- HTTPS, serta direktori disk persisten yang dapat ditulis proses PHP.
- Document root yang dapat diarahkan langsung ke folder `public/` di proyek.
- Koneksi keluar ke MySQL pada host dan port database.

Satu VPS atau shared hosting PHP dengan document root khusus sesuai untuk instalasi satu server. Jika nanti menjalankan lebih dari satu instance aplikasi, pindahkan foto ke object storage atau shared filesystem supaya semua instance melihat file yang sama.

Tambahkan domain ke hosting, arahkan DNS domain ke alamat hosting, lalu aktifkan sertifikat HTTPS. Pastikan halaman HTTP diarahkan ke HTTPS.

## 2. Siapkan database MySQL atau TiDB Cloud

Di panel TiDB Cloud, gunakan host, port, user, dan password yang disediakan untuk aplikasi. Buat database khusus `db_tenda_alahan_expression`; jangan gunakan `sys`, karena TiDB mencadangkan `sys` untuk skema dan view sistem. TiDB menganjurkan database aplikasi sendiri ([konsep database TiDB](https://docs.pingcap.com/tidbcloud/database-schema-concepts/)). Jika belum ada, jalankan `CREATE DATABASE IF NOT EXISTS db_tenda_alahan_expression CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` di SQL Editor. Pastikan koneksi dari hosting aplikasi diizinkan oleh aturan jaringan cluster.

TiDB Cloud Starter/Essential mewajibkan TLS. Dokumen resminya menyebut CA Let's Encrypt dan contoh macOS menggunakan `/etc/ssl/cert.pem` ([TLS TiDB Cloud](https://docs.pingcap.com/tidbcloud/secure-connections-to-serverless-clusters/)). Pada Linux, isi `DB_SSL_CA` dengan path bundle CA sistem yang tersedia di server, atau CA resmi dari panel. Koneksi lokal dari laptop belum membuktikan hosting produksi dapat mencapai cluster; uji dari jaringan/server hosting.

Jika database aplikasi masih kosong, impor [database/schema.sql](../database/schema.sql) satu kali melalui SQL Editor TiDB atau klien MySQL. Skema itu membuat tabel dan view, termasuk `tenda.gambar_utama_url` dan `galeri_tenda.url_foto`. TiDB mendukung CHECK constraints tetapi fitur ini perlu diaktifkan; jalankan `SET SESSION tidb_enable_check_constraint = ON;` pada sesi yang sama sebelum impor dan pastikan fitur aktif ([dokumentasi constraints TiDB](https://docs.pingcap.com/tidb/stable/constraints/)). Pilih database aplikasi `db_tenda_alahan_expression` sebelum impor. Jangan mengimpor ulang pada database yang sudah berisi tabel atau data produksi; periksa skema dan buat migrasi terencana.

Untuk database yang sudah digunakan, jalankan [20261213_google_customer_accounts.sql](../database/migrations/20261213_google_customer_accounts.sql) terlebih dahulu jika belum pernah dijalankan, lalu jalankan [20261214_customer_transaction_history.sql](../database/migrations/20261214_customer_transaction_history.sql), [20261214_admin_payment_accounts.sql](../database/migrations/20261214_admin_payment_accounts.sql), dan [20261218_rental_lifecycle.sql](../database/migrations/20261218_rental_lifecycle.sql) masing-masing satu kali. Migrasi riwayat menambahkan hubungan transaksi ke akun Google pelanggan; pesanan yang dibuat sebelum pelanggan masuk dengan Google tidak dapat dikaitkan otomatis. Migrasi rekening membuat tabel beberapa rekening per rental serta menyalin nilai rekening lama sebagai rekening aktif. Migrasi rental menambahkan status pesanan `disewakan` untuk menandai unit yang sudah diserahkan kepada penyewa. Jangan impor ulang skema penuh pada database berisi data.

Gunakan user aplikasi dengan hak minimum yang cukup untuk membaca dan menulis data aplikasi. Hindari memakai akun administrator database untuk koneksi web. Jangan jalankan perintah `CREATE USER` atau `GRANT` dari contoh Docker lokal pada layanan database terkelola.

Untuk mengaktifkan penghapusan tenda pada database lama, cadangkan database dan jalankan [20261219_delete_tent_history.sql](../database/migrations/20261219_delete_tent_history.sql) satu kali saat aplikasi tidak menerima perubahan data. Migrasi memberi setiap detail tenda ID sendiri agar nama dan harga transaksi tetap tersimpan ketika tenda katalog dihapus. Tenda dengan pesanan yang belum berakhir tetap tidak dapat dihapus.

## 3. Siapkan kode dan folder upload

Unggah atau checkout kode ke direktori proyek, misalnya `/var/www/teduhalam`. Struktur yang harus dipertahankan:

```text
/var/www/teduhalam/
  .env                 # rahasia; di luar document root
  backend/
  database/
  public/              # document root domain
  storage/uploads/     # file upload; disk persisten
```

Atur document root domain ke `/var/www/teduhalam/public`. Ini membuat `backend/`, `database/`, `.env`, dan `storage/` berada di luar jalur publik web. Pertahankan `public/.htaccess` jika memakai Apache dan pastikan `mod_rewrite` diaktifkan. Jika memakai Nginx, siapkan rewrite `/api/v1/...` ke `/api/index.php`; routing PHP API memakai path permintaan asli.

Buat `storage/uploads/` jika belum ada dan berikan hak tulis hanya kepada user proses PHP. Contoh pada VPS Linux (ganti `www-data` jika PHP-FPM berjalan sebagai user lain):

```sh
sudo install -d -o www-data -g www-data -m 0750 /var/www/teduhalam/storage/uploads
```

Jangan jadikan folder `storage/` publik. Foto katalog diakses melalui `public/media.php?file=<nama-acak>`, yang membaca berkas dari `storage/uploads/`.

## 4. Atur variabel lingkungan

Buat `.env` di akar proyek, bukan di dalam `public/`. Isi nilai dari panel hosting dan database:

```dotenv
APP_ENV=production
APP_TIMEZONE=Asia/Jakarta
DB_HOST=host-tidbcloud-dari-panel
DB_PORT=4000
DB_NAME=db_tenda_alahan_expression
DB_USER=user-aplikasi
DB_PASSWORD=password-database
DB_SSL_REQUIRED=true
DB_SSL_CA=/path/ke/system-ca-bundle.pem
GOOGLE_CLIENT_ID=client-id-dari-google
GOOGLE_CLIENT_SECRET=client-secret-dari-google
GOOGLE_REDIRECT_URI=https://domain-anda.example/api/v1/auth/google/callback
```

Ganti detail koneksi, password, dan kredensial OAuth. Buat OAuth Client ID tipe **Web application** di Google Cloud Console, atur authorized redirect URI agar sama persis dengan `GOOGLE_REDIRECT_URI`, dan simpan Client ID serta Client Secret hanya di `.env` server. Untuk lokal, redirect URI dapat berupa `http://127.0.0.1:8000/api/v1/auth/google/callback`; tambahkan URI itu pada konfigurasi OAuth Google. Jangan menaruh rahasia OAuth di HTML/JavaScript atau mengirimkannya ke browser. Aplikasi meminta scope `openid email profile`, memverifikasi email Google, dan hanya menyimpan ID akun Google, email, serta nama; access token tidak disimpan.

Untuk TiDB Cloud, TLS wajib digunakan; isi `DB_SSL_CA` dengan CA bundle yang ada pada server aplikasi (misalnya `/etc/ssl/certs/ca-certificates.crt` di banyak Linux) atau CA resmi dari panel. Aplikasi memverifikasi sertifikat server saat nilai ini disetel. Jangan menonaktifkan verifikasi sertifikat untuk mengatasi kegagalan koneksi.

Halaman publik menampilkan tenda dari semua rental yang masih aktif. Pelanggan memilih satu rental sebelum checkout agar stok, opsi pengambilan, dan pembayaran selalu tercatat pada pemilik tenda yang benar.

Batasi akses `.env` ke administrator dan user proses PHP. Jangan commit `.env`, menaruh kredensial di HTML/JavaScript, atau mengirimkannya ke browser. Setelah kredensial database pernah dibagikan di percakapan atau repository, ganti password di panel database dan perbarui secret pada hosting.

Pastikan konfigurasi PHP menerima unggahan JSON sekitar 22 MB atau lebih: hingga empat foto, masing-masing maksimum 4 MiB, dikirim sebagai base64 sehingga request lebih besar dari total ukuran file. Atur `post_max_size` minimal `24M` dan `memory_limit` setidaknya `256M`.

Atur konfigurasi produksi PHP dengan `display_errors=Off` dan `log_errors=On`; simpan log di fasilitas hosting yang hanya dapat diakses operator. Front end saat ini memuat Tailwind, ikon, dan font dari CDN eksternal, jadi pastikan kebijakan jaringan pengunjung tidak memblokir CDN tersebut. Untuk kontrol dan ketersediaan aset lebih baik, jadwalkan bundling/self-host aset front-end.

## 5. Buat akun administrator dan data toko

Jalankan `backend/bin/create-super-admin.php` lewat CLI hosting atau terminal VPS dengan environment `ADMIN_USERNAME`, `ADMIN_EMAIL`, `ADMIN_NAME`, dan `ADMIN_PASSWORD` (minimal 12 karakter). Jangan menggunakan password contoh dari dokumentasi.

Login mitra tersedia di `/admin/login.html`. Halaman `/admin/super-admin.html` meminta kredensial Super Admin melalui formulir yang tertanam di halaman tersebut; setelah masuk, gunakan halaman itu untuk membuat akun mitra. Katalog publik menampilkan tenda aktif dari seluruh rental dan membatasi beranda menjadi sepuluh unit secara merata. Lengkapi kontak toko, opsi pengambilan, serta data awal katalog di dashboard. Jika ingin mengisi katalog demo, `backend/bin/seed-demo.php` ditujukan untuk demo; jangan jalankan pada database produksi tanpa meninjau isinya.

## 6. Hubungkan domain dan aktifkan aplikasi

Atur virtual host supaya file statis dibaca dari `public/`, file PHP dieksekusi oleh PHP-FPM/Apache, dan semua permintaan `/api/v1/...` diteruskan ke `public/api/index.php`. `/media.php` harus dijalankan sebagai PHP, sementara file CSS/JS/HTML di `public/` dapat disajikan langsung.

Setelah DNS aktif dan HTTPS terpasang, aplikasi dapat dibuka di `https://domain-anda.example/`. Login mitra berada di `/admin/login.html`; dashboard mitra berada di `/admin/`. Halaman pengelolaan akun Super Admin berada di `/admin/super-admin.html` dan menampilkan formulir login sendiri.

## 7. Pemeriksaan sebelum go-live

Lakukan pemeriksaan ini dari domain produksi:

1. Buka `https://domain-anda.example/api/v1/health`; respons sukses menunjukkan aplikasi dapat menjalankan query MySQL.
2. Buka halaman booking; pastikan toko, opsi pengambilan, dan katalog dari rental yang dipilih tampil.
3. Login admin, unggah satu foto JPG/PNG/WebP, dan simpan tenda. Pastikan file muncul di `storage/uploads/`, lalu periksa `tenda.gambar_utama_url` dan `galeri_tenda.url_foto` di MySQL.
4. Buka URL foto hasil API di browser dan pastikan gambarnya dapat dimuat. Muat ulang booking dan pastikan foto tenda muncul di kartu/galeri.
5. Buat pemesanan percobaan sesuai proses bisnis, lalu verifikasi transaksi dari dashboard.
6. Uji tombol **Masuk** dengan akun Google uji dan pastikan kembali ke `/booking.html`, nama/email terisi, dan profil tercatat pada `akun_pelanggan_google`.
7. Pastikan HTTP dialihkan ke HTTPS, halaman admin memakai HTTPS, dan log produksi tidak menampilkan password/kredensial.
8. Uji backup dan pemulihan **database dan folder `storage/uploads/` bersama-sama**. Backup database saja tidak menyertakan isi file gambar.

## Catatan desain gambar

File yang diunggah admin disimpan di:

```text
<akar-proyek>/storage/uploads/<40-karakter-acak>.jpg|png|webp
```

Database tidak menyimpan byte gambar. Tabel `tenda.gambar_utama_url` dan `galeri_tenda.url_foto` menyimpan URL publik seperti `/media.php?file=<nama-acak>`. API katalog mengirim URL tersebut ke halaman booking; browser meminta URL ke `media.php`, lalu PHP membaca file dari folder upload dan mengirim isinya sebagai gambar. Karena itu, path di MySQL dan file fisik harus dipindahkan serta dicadangkan bersama. Untuk hosting tanpa disk persisten, ganti mekanisme file lokal dengan object storage persisten sebelum go-live.
