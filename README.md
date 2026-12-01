# TeduhAlam / Tenda Alahan

Aplikasi penyewaan perlengkapan camping dengan halaman katalog pelanggan, pemesanan, dashboard mitra, dan pengelolaan akun. Front-end berkomunikasi dengan API PHP; data operasional disimpan di MySQL.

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
  ERD.mmd                Diagram relasi
storage/uploads/         Bukti pembayaran privat; jangan di-commit
docs/prototypes/         Gambar prototipe visual lama
```

`public/` menjadi document root. Konfigurasi dan kode server disimpan di luar web root. Kata sandi akun disimpan memakai hash PHP; rahasia koneksi disimpan di `.env` dan diabaikan Git.

## Menjalankan lokal dengan MySQL Docker

Persyaratan: Docker Desktop aktif dengan container MySQL yang meneruskan port ke Mac (contoh `3306:3306`), PHP 8.1+ dengan PDO MySQL, serta ekstensi `fileinfo` dan GD.

1. Pastikan container dan port tersedia:

   ```sh
   docker ps --format 'table {{.Names}}\t{{.Ports}}'
   ```

2. Salin `.env.example` menjadi `.env`. Sesuaikan `DB_PORT` dengan port host yang terlihat di Docker dan ganti `DB_PASSWORD` dengan kata sandi database lokal yang Anda pilih. Untuk PHP yang berjalan langsung di Mac, gunakan `DB_HOST=127.0.0.1`.

3. Salin skema ke container dan jalankan sebagai administrator database:

   ```sh
   docker cp database/schema.sql <nama-container-mysql>:/tmp/schema.sql
   docker exec -it <nama-container-mysql> mysql -u root -p
   ```

   Di prompt MySQL, jalankan:

   ```sql
   SOURCE /tmp/schema.sql;
   CREATE USER IF NOT EXISTS 'teduhalam_app'@'%' IDENTIFIED BY 'kata-sandi-database-lokal';
   ALTER USER 'teduhalam_app'@'%' IDENTIFIED BY 'kata-sandi-database-lokal';
   GRANT ALL PRIVILEGES ON db_tenda_alahan.* TO 'teduhalam_app'@'%';
   ```

   Gunakan kata sandi yang sama di `DB_PASSWORD` pada `.env`. Aplikasi terhubung memakai user `teduhalam_app`, bukan root.

4. Buat akun super admin:

   ```sh
   ADMIN_USERNAME=owner ADMIN_EMAIL=owner@example.com ADMIN_NAME="Pemilik Sistem" ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/create-super-admin.php
   ```

5. Opsional: isi tenant demo dan katalog awal:

   ```sh
   DEMO_ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/seed-demo.php
   ```

   Seed menampilkan ID tenant. Masukkan ID itu ke `PUBLIC_TENANT_ID` di `.env` agar katalog tenant tersebut tampil di halaman pelanggan.

6. Jalankan server dari folder proyek:

   ```sh
   php -S 127.0.0.1:8000 -t public backend/router.php
   ```

7. Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). Login admin tersedia di `/admin/login.html`; dashboard mitra di `/admin/index.html`; pengelolaan akun super admin di `/admin/accounts.html`.

## Perubahan yang tersimpan

- Pembuatan dan perubahan katalog tenda ditulis melalui API ke MySQL.
- Pemesanan pelanggan membuat pelanggan, detail produk snapshot, dan pembayaran dalam satu transaksi database. Pemeriksaan stok memakai rentang tanggal dan mengunci unit saat transaksi.
- Verifikasi pembayaran dan pelunasan tersimpan sebagai transaksi pembayaran.
- Akun mitra, perpanjangan, penangguhan, perubahan profil, dan penghapusan dikelola lewat API. Penghapusan permanen ikut menghapus katalog dan riwayat perpanjangan, serta ditolak bila akun memiliki pesanan agar riwayat transaksi tetap utuh. Akun yang sebelumnya dinonaktifkan tetap tersedia pada filter `Terhapus` untuk pembersihan permanen.
- Foto bukti pembayaran disimpan di `storage/uploads/`; database hanya menyimpan path berkas.

Endpoint inti berada di `/api/v1`: `auth`, `tents`, `addons`, `pickup-options`, `bookings`, dan `accounts`. Jangan membuka halaman lewat `file://`; gunakan server PHP agar API, sesi, dan cookies berjalan.
