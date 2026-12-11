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

## Menjalankan secara lokal

Persyaratan: PHP 8.1+ dengan PDO MySQL, MySQL 8.0.16+, dan ekstensi `fileinfo`/GD untuk validasi gambar.

1. Salin `.env.example` menjadi `.env`, lalu isi kredensial MySQL.
2. Buat tabel dengan menjalankan `mysql -u root -p < database/schema.sql`.
3. Buat super admin melalui terminal:

   ```sh
   ADMIN_USERNAME=owner ADMIN_EMAIL=owner@example.com ADMIN_NAME="Pemilik Sistem" ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/create-super-admin.php
   ```

4. Buat data mitra dan katalog awal (opsional untuk demo):

   ```sh
   DEMO_ADMIN_PASSWORD='kata-sandi-minimal-12-karakter' php backend/bin/seed-demo.php
   ```

   Perintah ini menampilkan ID mitra; masukkan nilainya ke `PUBLIC_TENANT_ID` di `.env`. Seed hanya menambahkan katalog contoh jika mitra belum memiliki tenda.

5. Jalankan server dari folder proyek:

   ```sh
   php -S 127.0.0.1:8000 -t public backend/router.php
   ```

6. Buka [http://127.0.0.1:8000](http://127.0.0.1:8000). Halaman admin berada di `/admin/login.html`.

Untuk Apache/XAMPP, arahkan `DocumentRoot` ke folder `public/`, aktifkan `mod_rewrite`, dan pasang konfigurasi MySQL lewat `.env`.

## Perubahan yang tersimpan

- Pembuatan dan perubahan katalog tenda ditulis melalui API ke MySQL.
- Pemesanan pelanggan membuat pelanggan, detail produk snapshot, dan pembayaran dalam satu transaksi database. Pemeriksaan stok memakai rentang tanggal dan mengunci unit saat transaksi.
- Verifikasi pembayaran dan pelunasan tersimpan sebagai transaksi pembayaran.
- Akun mitra, perpanjangan, penangguhan, perubahan profil, dan penonaktifan dikelola lewat API. Penghapusan akun bersifat lunak agar riwayat transaksi tetap tersimpan.
- Foto bukti pembayaran disimpan di `storage/uploads/`; database hanya menyimpan path berkas.

Endpoint inti berada di `/api/v1`: `auth`, `tents`, `addons`, `pickup-options`, `bookings`, dan `accounts`. Jangan membuka halaman lewat `file://`; gunakan server PHP agar API, sesi, dan cookies berjalan.
