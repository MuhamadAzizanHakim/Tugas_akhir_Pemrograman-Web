# TeduhAlam 

Aplikasi penyewaan perlengkapan camping dengan halaman katalog pelanggan, pemesanan, dashboard mitra, dan pengelolaan akun. Front-end berkomunikasi dengan API PHP; data operasional disimpan di MySQL.

## Akun 
domain    = https://teduh-alam-id.vercel.app

### akun super admin
.seper admin berfungsi mungelolah akun admin sehingga ketika ada mitra yang menyewa atau menggunakan jasa website penyewahan tenda ini, maka pengelola akunadmin lebih mudah

link      = https://teduh-alam-id.vercel.app/admin/super-admin.html

username  = superadmin@gmail.com

pw        = sahabatselamanya123


### akun admin

username  = hakim

pw        = hakim123456789


## Susunan proyek

```text
public/                 Web root: halaman pelanggan, admin, aset, API, dan media
  admin/                Login, dashboard mitra, pengelolaan akun
  api/index.php          Router API /api/v1
  assets/                CSS dan JavaScript browser
backend/
  src/bootstrap.php      Konfigurasi PDO, sesi, validasi, dan transaksi
  bin/                   Perintah setup super admin dan data awal
  router.php             Router untuk server PHP lokal
database/
  schema.sql             Struktur tabel dan view MySQL
  migrations/            Migrasi untuk database yang sudah digunakan
  ERD.mmd                Diagram relasi
storage/uploads/         Bukti pembayaran privat; jangan di-commit
docs/prototypes/         Gambar prototipe visual lama
```

`public/` menjadi document root. Konfigurasi dan kode server disimpan di luar web root. Kata sandi akun disimpan memakai hash PHP; rahasia koneksi disimpan di `.env` dan diabaikan Git.

## Deploy produksi

Gunakan hosting PHP yang menyediakan PHP-FPM/Apache, PDO MySQL, ekstensi `fileinfo`, dan direktori persisten yang dapat ditulis. Atur document root ke folder `public/`; jangan mengunggah `.env` ke Git. Ikuti [panduan deployment produksi](docs/DEPLOYMENT.md) untuk urutan konfigurasi domain, database, upload gambar, HTTPS, dan pemeriksaan sebelum go-live.

## Menjalankan lokal dengan MySQL Docker

Persyaratan: Docker Desktop aktif dengan container MySQL yang meneruskan port ke Mac (contoh `3306:3306`), PHP 8.1+ dengan PDO MySQL, serta ekstensi `fileinfo` dan GD.

1. Pastikan container dan port tersedia:

   ```sh
   docker ps --format 'table {{.Names}}\t{{.Ports}}'
   ```

2. Buat `.env` di akar proyek. Untuk MySQL Docker lokal yang diakses dari Mac, atur `DB_HOST=127.0.0.1`, nama database/user lokal, kata sandi lokal, dan `DB_SSL_REQUIRED=false`. Untuk MySQL/TiDB terkelola, gunakan host, port, nama database aplikasi, user, kata sandi, serta konfigurasi TLS dari penyedia.

3. Salin skema ke container dan jalankan sebagai administrator database:

   ```sh
   docker cp database/schema.sql <nama-container-mysql>:/tmp/schema.sql
   docker exec -it <nama-container-mysql> mysql -u root -p
   ```

   Di prompt MySQL, jalankan (khusus Docker lokal; sesuaikan kata sandi lokal):

   ```sql
   SOURCE /tmp/schema.sql;
   CREATE USER IF NOT EXISTS 'db_tenda_alahan_expression'@'%' IDENTIFIED BY 'kata-sandi-database-lokal';
   GRANT ALL PRIVILEGES ON db_tenda_alahan_expression.* TO 'db_tenda_alahan_expression'@'%';
   ```

   Gunakan user dan kata sandi database aplikasi di `.env`. Jika penyedia hosting sudah membuat database dan user, isi host, port, nama database, user, dan kata sandi dari panel penyedia; jangan jalankan perintah `CREATE USER`/`GRANT` Docker.

4. Buat akun super admin:

   ```sh
   ADMIN_USERNAME=owner ADMIN_EMAIL=owner@example.com ADMIN_NAME="Pemilik Sistem" ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/create-super-admin.php
   ```

5. Opsional: isi tenant demo dan katalog awal:

   ```sh
   DEMO_ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/seed-demo.php
   ```

   Seed menampilkan ID tenant. Katalog pelanggan akan menampilkan tenda aktif dari seluruh rental tanpa perlu memilih satu tenant publik.

6. Jalankan server dari folder proyek:

   ```sh
   php -d post_max_size=24M -d memory_limit=256M -S 127.0.0.1:8000 -t public backend/router.php
   ```

   Untuk login Google lokal, Docker hanya menjalankan MySQL; web app tetap berjalan pada PHP di komputer ini. Buat OAuth Client bertipe **Web application** di Google Cloud dan daftarkan redirect URI `http://127.0.0.1:8000/api/v1/auth/google/callback`. Isi `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` di `.env`, dengan redirect URI yang sama. Jika web app dijalankan di host/port berbeda, daftarkan alamat callback yang benar-benar dibuka di browser. Client Secret hanya disimpan di `.env`. Google mensyaratkan redirect URI sama persis dengan yang terdaftar di Cloud Console. [Panduan OAuth Web Server Google](https://developers.google.com/identity/protocols/oauth2/web-server)

7. Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). Login mitra tersedia di `/admin/login.html`; dashboard mitra berada di `/admin/index.html`. Halaman `/admin/super-admin.html` memiliki formulir login Super Admin sendiri sebelum menampilkan pengelolaan akun. Setiap membuka ulang halaman admin, masukkan username dan kata sandi terlebih dahulu.

## Perubahan yang tersimpan

- Pembuatan dan perubahan katalog tenda ditulis melalui API ke MySQL.
- Pemesanan pelanggan membuat pelanggan, detail produk snapshot, dan pembayaran dalam satu transaksi database. Pemeriksaan stok memakai rentang tanggal dan mengunci unit saat transaksi.
- Tombol **Masuk** memakai Google OAuth sebelum membuka checkout. Profil Google yang terverifikasi (ID akun, email, dan nama) disimpan di `akun_pelanggan_google`; access token Google tidak disimpan. Atur `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI` di `.env` sesuai [panduan deployment](docs/DEPLOYMENT.md).
- Verifikasi pembayaran dan pelunasan tersimpan sebagai transaksi pembayaran.
- Akun mitra, perpanjangan, penangguhan, perubahan profil, dan penghapusan dikelola lewat API. Penghapusan permanen ikut menghapus katalog dan riwayat perpanjangan, serta ditolak bila akun memiliki pesanan agar riwayat transaksi tetap utuh. Akun yang sebelumnya dinonaktifkan tetap tersedia pada filter `Terhapus` untuk pembersihan permanen.
- Foto bukti pembayaran dan foto katalog tenda disimpan di `storage/uploads/`; database menyimpan path berkas pada `pembayaran.bukti_transfer_url` dan `tenda.gambar_utama_url` serta galeri tenda. Pastikan folder `storage/uploads/` dapat ditulis PHP dan tetap tersedia di hosting.

Endpoint inti berada di `/api/v1`: `auth`, `tents`, `addons`, `pickup-options`, `bookings`, dan `accounts`. Jangan membuka halaman lewat `file://`; gunakan server PHP agar API, sesi, dan cookies berjalan.
