# Menyiapkan TeduhAlam di Vercel

Proyek memakai Container Runtime Vercel (masih beta) untuk menjalankan PHP dengan FrankenPHP. `vercel.json` memilih runtime, `Dockerfile.vercel` membangun aplikasi, dan `Caddyfile` mengarahkan `/api/v1/...` ke `public/vercel.php`.

## Impor proyek

1. Simpan perubahan proyek di repositori Git, lalu impor repositori tersebut ke Vercel.
2. Gunakan direktori akar proyek dan pilih preset **Container** jika tidak terpilih otomatis.
3. Di **Settings → Environment Variables**, masukkan variabel berikut untuk lingkungan yang akan digunakan:

   | Variabel | Isi |
   | --- | --- |
   | `DB_HOST` | Host dari panel TiDB Cloud |
   | `DB_PORT` | Port dari panel TiDB Cloud |
   | `DB_USERNAME` | Nama pengguna database |
   | `DB_PASSWORD` | Kata sandi database |
   | `DB_DATABASE` | Nama database, misalnya `db_tenda_alahan` |
   | `APP_BASE_URL` | URL lengkap situs setelah tersedia |

   `DB_USER` dan `DB_NAME` juga didukung; jika keduanya diisi, keduanya didahulukan. Jangan unggah `.env` lokal ke repositori.
4. Pilih **Deploy**. Setelah URL diketahui, isi atau perbarui `APP_BASE_URL`, lalu deploy ulang.

Pastikan skema aplikasi tersedia pada database yang dipilih. Untuk database yang sudah berisi data, ikuti urutan migrasi di [panduan deployment](DEPLOYMENT.md); jangan impor ulang skema penuh.

## Penyimpanan sebelum produksi

Container Vercel dapat berhenti atau berganti dan disk lokalnya tidak dibagikan antar instance. Aplikasi saat ini menyimpan foto di `storage/uploads/` dan memakai sesi PHP lokal. Agar foto dan sesi tetap tersedia, siapkan penyimpanan foto persisten serta penyimpanan sesi bersama dan hubungkan keduanya ke aplikasi sebelum digunakan oleh pelanggan. Konfigurasi deployment ini belum memindahkan foto atau sesi yang sudah ada.

Referensi: [PHP di Vercel dengan Docker](https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker) dan [Container Runtime](https://vercel.com/docs/functions/runtimes/container).
