-- Skema untuk aplikasi penyewaan perlengkapan camping TeduhAlam.
-- Target: MySQL 8.0.16+ atau TiDB Cloud (aktifkan CHECK constraint), InnoDB, utf8mb4.
-- Jalankan pada database baru. Harga pada tabel transaksi adalah snapshot.

CREATE DATABASE IF NOT EXISTS db_tenda_alahan
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_tenda_alahan;

-- 1. Akun dan masa aktif mitra
CREATE TABLE super_admin (
  id_super_admin INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE akun_admin_mitra (
  id_admin INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_admin VARCHAR(20) NOT NULL UNIQUE,
  nama_lengkap VARCHAR(100) NOT NULL,
  nama_camp VARCHAR(120) NOT NULL,
  tagline_usaha VARCHAR(160) NOT NULL DEFAULT 'Penyewaan Perlengkapan Camping & Outdoor',
  lokasi_camp VARCHAR(180) NOT NULL,
  alamat_basecamp TEXT NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  email VARCHAR(254) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  no_whatsapp VARCHAR(25) NOT NULL,
  username_instagram VARCHAR(60) NULL,
  rekening_bank VARCHAR(120) NULL,
  kuota_maks_tenda INT UNSIGNED NOT NULL DEFAULT 20,
  is_suspended BOOLEAN NOT NULL DEFAULT FALSE,
  is_deleted BOOLEAN NOT NULL DEFAULT FALSE,
  tanggal_dibuat DATE NOT NULL DEFAULT (CURRENT_DATE),
  tanggal_kedaluwarsa DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_kuota_tenda CHECK (kuota_maks_tenda > 0),
  CONSTRAINT chk_masa_aktif CHECK (tanggal_kedaluwarsa >= tanggal_dibuat),
  INDEX idx_masa_aktif (is_suspended, tanggal_kedaluwarsa)
) ENGINE=InnoDB;

CREATE TABLE rekening_admin (
  id_rekening INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  nama_bank VARCHAR(80) NOT NULL,
  nama_pemilik VARCHAR(120) NOT NULL,
  nomor_rekening VARCHAR(80) NOT NULL,
  is_aktif BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_rekening_admin FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE CASCADE,
  UNIQUE KEY uq_rekening_mitra_id (id_admin, id_rekening),
  INDEX idx_rekening_admin_active (id_admin, is_aktif)
) ENGINE=InnoDB;

CREATE TABLE riwayat_perpanjangan_akun (
  id_perpanjangan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  id_super_admin INT UNSIGNED NULL,
  nilai_durasi SMALLINT UNSIGNED NOT NULL,
  satuan_durasi ENUM('hari', 'bulan', 'tahun') NOT NULL DEFAULT 'hari',
  kedaluwarsa_sebelum DATE NOT NULL,
  kedaluwarsa_sesudah DATE NOT NULL,
  waktu_perpanjangan TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_durasi_perpanjangan CHECK (nilai_durasi > 0),
  CONSTRAINT chk_hasil_perpanjangan CHECK (kedaluwarsa_sesudah > kedaluwarsa_sebelum),
  CONSTRAINT fk_perpanjangan_admin FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_perpanjangan_super_admin FOREIGN KEY (id_super_admin)
    REFERENCES super_admin(id_super_admin) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_perpanjangan_admin_waktu (id_admin, waktu_perpanjangan)
) ENGINE=InnoDB;

-- 2. Katalog mitra. Kode produk unik di dalam satu mitra.
CREATE TABLE tenda (
  id_tenda INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  kode_tenda VARCHAR(20) NOT NULL,
  nama_tenda VARCHAR(120) NOT NULL,
  kategori VARCHAR(60) NOT NULL DEFAULT 'Dome Double Layer',
  kapasitas ENUM('1-2 Orang', '2 Orang', '4 Orang', '4-6 Orang', '6-8 Orang', '8-10 Orang', 'Glamping') NOT NULL,
  harga_per_malam DECIMAL(12,2) NOT NULL,
  gambar_utama_url VARCHAR(500) NULL,
  stok_total INT UNSIGNED NOT NULL DEFAULT 1,
  status_operasional ENUM('tersedia', 'perawatan') NOT NULL DEFAULT 'tersedia',
  deskripsi TEXT NOT NULL,
  is_aktif BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_harga_tenda CHECK (harga_per_malam >= 0),
  CONSTRAINT chk_stok_tenda CHECK (stok_total > 0),
  CONSTRAINT fk_tenda_mitra FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_tenda_kode_mitra (id_admin, kode_tenda),
  UNIQUE KEY uq_tenda_mitra_id (id_admin, id_tenda),
  INDEX idx_katalog_mitra_aktif (id_admin, is_aktif, kapasitas)
) ENGINE=InnoDB;

CREATE TABLE galeri_tenda (
  id_tenda INT UNSIGNED NOT NULL,
  urutan SMALLINT UNSIGNED NOT NULL,
  label_slide VARCHAR(60) NULL,
  url_foto VARCHAR(500) NOT NULL,
  is_utama BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (id_tenda, urutan),
  CONSTRAINT chk_urutan_foto CHECK (urutan > 0),
  CONSTRAINT fk_galeri_tenda FOREIGN KEY (id_tenda)
    REFERENCES tenda(id_tenda) ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_galeri_utama (id_tenda, is_utama)
) ENGINE=InnoDB;

CREATE TABLE kelengkapan_tenda (
  id_tenda INT UNSIGNED NOT NULL,
  nama_kelengkapan VARCHAR(80) NOT NULL,
  PRIMARY KEY (id_tenda, nama_kelengkapan),
  CONSTRAINT fk_kelengkapan_tenda FOREIGN KEY (id_tenda)
    REFERENCES tenda(id_tenda) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE addon_perlengkapan (
  id_addon INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  kode_addon VARCHAR(30) NOT NULL,
  nama_addon VARCHAR(100) NOT NULL,
  harga_per_malam DECIMAL(12,2) NOT NULL,
  stok_total INT UNSIGNED NOT NULL DEFAULT 0,
  is_aktif BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_harga_addon CHECK (harga_per_malam >= 0),
  CONSTRAINT fk_addon_mitra FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_addon_kode_mitra (id_admin, kode_addon),
  UNIQUE KEY uq_addon_mitra_id (id_admin, id_addon),
  INDEX idx_addon_mitra_aktif (id_admin, is_aktif)
) ENGINE=InnoDB;

-- Opsi pengambilan dan biayanya dapat berbeda untuk setiap mitra.
CREATE TABLE opsi_pengambilan (
  id_opsi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  kode_opsi VARCHAR(30) NOT NULL,
  nama_opsi VARCHAR(150) NOT NULL,
  biaya_tambahan DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_aktif BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT chk_biaya_pengambilan CHECK (biaya_tambahan >= 0),
  CONSTRAINT fk_opsi_mitra FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_opsi_kode_mitra (id_admin, kode_opsi),
  UNIQUE KEY uq_opsi_mitra_id (id_admin, id_opsi)
) ENGINE=InnoDB;

-- 3. Pelanggan dan status pesanan
CREATE TABLE akun_pelanggan_google (
  google_sub VARCHAR(255) PRIMARY KEY,
  email VARCHAR(254) NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_akun_pelanggan_google_email (email)
) ENGINE=InnoDB;

CREATE TABLE pelanggan (
  id_pelanggan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(100) NOT NULL,
  no_whatsapp VARCHAR(25) NOT NULL,
  email VARCHAR(254) NULL,
  google_sub VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pelanggan_google_account FOREIGN KEY (google_sub)
    REFERENCES akun_pelanggan_google(google_sub) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_pelanggan_wa (no_whatsapp),
  INDEX idx_pelanggan_google_sub (google_sub)
) ENGINE=InnoDB;

CREATE TABLE referensi_status_pesanan (
  kode_status VARCHAR(24) PRIMARY KEY,
  nama_status VARCHAR(40) NOT NULL UNIQUE,
  menahan_stok BOOLEAN NOT NULL DEFAULT FALSE,
  status_akhir BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB;

-- 4. Transaksi. Satu transaksi hanya dapat berisi produk milik mitra yang sama.
CREATE TABLE pemesanan (
  id_pemesanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_booking VARCHAR(35) NOT NULL UNIQUE,
  id_admin INT UNSIGNED NOT NULL,
  id_pelanggan INT UNSIGNED NOT NULL,
  id_opsi_pengambilan INT UNSIGNED NOT NULL,
  nama_opsi_snapshot VARCHAR(150) NOT NULL,
  biaya_pengambilan_snapshot DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  kode_status VARCHAR(24) NOT NULL DEFAULT 'menunggu_verifikasi',
  sumber_pesanan ENUM('website_pelanggan', 'manual_admin') NOT NULL DEFAULT 'website_pelanggan',
  tanggal_checkin DATE NOT NULL,
  tanggal_checkout DATE NOT NULL,
  skema_pembayaran ENUM('dp_50', 'lunas') NOT NULL DEFAULT 'dp_50',
  catatan TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_tanggal_sewa CHECK (tanggal_checkout > tanggal_checkin),
  CONSTRAINT chk_biaya_snapshot CHECK (biaya_pengambilan_snapshot >= 0),
  CONSTRAINT fk_pemesanan_mitra FOREIGN KEY (id_admin)
    REFERENCES akun_admin_mitra(id_admin) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_pelanggan FOREIGN KEY (id_pelanggan)
    REFERENCES pelanggan(id_pelanggan) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_opsi_mitra FOREIGN KEY (id_admin, id_opsi_pengambilan)
    REFERENCES opsi_pengambilan(id_admin, id_opsi) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_status FOREIGN KEY (kode_status)
    REFERENCES referensi_status_pesanan(kode_status) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_pemesanan_mitra_id (id_admin, id_pemesanan),
  INDEX idx_pemesanan_mitra_tanggal (id_admin, tanggal_checkin, tanggal_checkout),
  INDEX idx_pemesanan_status_tanggal (kode_status, created_at)
) ENGINE=InnoDB;

CREATE TABLE detail_pemesanan_tenda (
  id_detail_tenda BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_pemesanan INT UNSIGNED NOT NULL,
  id_admin INT UNSIGNED NOT NULL,
  id_tenda INT UNSIGNED NULL,
  nama_tenda_snapshot VARCHAR(120) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  harga_kontrak_malam DECIMAL(12,2) NOT NULL,
  UNIQUE KEY uq_dtenda_pesanan_tenda (id_pemesanan, id_tenda),
  INDEX idx_dtenda_admin_pemesanan (id_admin, id_pemesanan),
  CONSTRAINT chk_qty_tenda CHECK (qty > 0),
  CONSTRAINT chk_harga_kontrak_tenda CHECK (harga_kontrak_malam >= 0),
  CONSTRAINT fk_dtenda_pemesanan_mitra FOREIGN KEY (id_admin, id_pemesanan)
    REFERENCES pemesanan(id_admin, id_pemesanan) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_dtenda_master_mitra FOREIGN KEY (id_admin, id_tenda)
    REFERENCES tenda(id_admin, id_tenda) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_dtenda_tenda (id_tenda, id_pemesanan)
) ENGINE=InnoDB;

CREATE TABLE detail_pemesanan_addon (
  id_pemesanan INT UNSIGNED NOT NULL,
  id_admin INT UNSIGNED NOT NULL,
  id_addon INT UNSIGNED NOT NULL,
  nama_addon_snapshot VARCHAR(100) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  harga_kontrak_malam DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id_pemesanan, id_addon),
  CONSTRAINT chk_qty_addon CHECK (qty > 0),
  CONSTRAINT chk_harga_kontrak_addon CHECK (harga_kontrak_malam >= 0),
  CONSTRAINT fk_daddon_pemesanan_mitra FOREIGN KEY (id_admin, id_pemesanan)
    REFERENCES pemesanan(id_admin, id_pemesanan) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_daddon_master_mitra FOREIGN KEY (id_admin, id_addon)
    REFERENCES addon_perlengkapan(id_admin, id_addon) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_daddon_addon (id_addon, id_pemesanan)
) ENGINE=InnoDB;

CREATE TABLE pembayaran (
  id_pembayaran INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_pemesanan INT UNSIGNED NOT NULL,
  id_rekening INT UNSIGNED NULL,
  jenis_transaksi ENUM('dp_awal', 'pelunasan', 'pembayaran_lunas') NOT NULL,
  metode_pembayaran ENUM('transfer_bank', 'qris', 'tunai') NOT NULL,
  nama_metode_snapshot VARCHAR(320) NOT NULL,
  nominal_bayar DECIMAL(12,2) NOT NULL,
  bukti_transfer_url VARCHAR(500) NULL,
  status_verifikasi ENUM('menunggu', 'terverifikasi', 'ditolak') NOT NULL DEFAULT 'menunggu',
  waktu_bayar DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  waktu_verifikasi DATETIME NULL,
  CONSTRAINT chk_nominal_bayar CHECK (nominal_bayar > 0),
  CONSTRAINT chk_waktu_verifikasi CHECK (
    (status_verifikasi = 'menunggu' AND waktu_verifikasi IS NULL)
    OR (status_verifikasi <> 'menunggu' AND waktu_verifikasi IS NOT NULL)
  ),
  CONSTRAINT fk_pembayaran_pemesanan FOREIGN KEY (id_pemesanan)
    REFERENCES pemesanan(id_pemesanan) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pembayaran_rekening FOREIGN KEY (id_rekening)
    REFERENCES rekening_admin(id_rekening) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_pembayaran_verifikasi (status_verifikasi, waktu_bayar),
  INDEX idx_pembayaran_pemesanan (id_pemesanan, status_verifikasi)
) ENGINE=InnoDB;

-- 5. Data referensi awal. Opsi pickup dimasukkan setelah akun mitra dibuat.
INSERT INTO referensi_status_pesanan (kode_status, nama_status, menahan_stok, status_akhir) VALUES
  ('menunggu_verifikasi', 'Menunggu Verifikasi', TRUE, FALSE),
  ('dikonfirmasi', 'Dikonfirmasi', TRUE, FALSE),
  ('siap_diambil', 'Siap Diambil', TRUE, FALSE),
  ('disewakan', 'Disewakan', TRUE, FALSE),
  ('selesai', 'Selesai', FALSE, TRUE),
  ('dibatalkan', 'Dibatalkan', FALSE, TRUE);

-- Contoh opsi pickup untuk mitra yang id_admin = 1:
-- INSERT INTO opsi_pengambilan (id_admin, kode_opsi, nama_opsi, biaya_tambahan) VALUES
-- (1, 'basecamp', 'Ambil di Basecamp (Gratis)', 0.00),
-- (1, 'danau', 'Antar ke area danau', 20000.00);

-- 6. Views laporan. Nilai turunan dihitung saat dibaca agar tidak basi.
CREATE OR REPLACE VIEW v_monitoring_akun_admin AS
SELECT a.id_admin, a.kode_admin, a.nama_lengkap, a.nama_camp, a.lokasi_camp,
       a.username, a.email, a.no_whatsapp, a.kuota_maks_tenda, a.is_suspended,
       a.tanggal_dibuat, a.tanggal_kedaluwarsa,
       DATEDIFF(a.tanggal_kedaluwarsa, CURRENT_DATE) AS sisa_hari,
       CASE
         WHEN a.is_suspended THEN 'Nonaktif'
         WHEN a.tanggal_kedaluwarsa < CURRENT_DATE THEN 'Kedaluwarsa'
         WHEN a.tanggal_kedaluwarsa <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY) THEN 'Segera Habis'
         ELSE 'Aktif'
       END AS status_akun,
       COUNT(t.id_tenda) AS jumlah_jenis_tenda_aktif
FROM akun_admin_mitra a
LEFT JOIN tenda t ON t.id_admin = a.id_admin AND t.is_aktif = TRUE
GROUP BY a.id_admin, a.kode_admin, a.nama_lengkap, a.nama_camp, a.lokasi_camp,
         a.username, a.email, a.no_whatsapp, a.kuota_maks_tenda, a.is_suspended,
         a.tanggal_dibuat, a.tanggal_kedaluwarsa;

CREATE OR REPLACE VIEW v_ringkasan_pemesanan AS
SELECT p.id_pemesanan, p.kode_booking, p.id_admin, p.id_pelanggan, p.created_at, p.catatan,
       pl.nama_lengkap AS nama_pelanggan, pl.no_whatsapp, pl.email,
       p.nama_opsi_snapshot AS metode_pengambilan,
       p.kode_status, rs.nama_status, p.sumber_pesanan,
       p.tanggal_checkin, p.tanggal_checkout,
       DATEDIFF(p.tanggal_checkout, p.tanggal_checkin) AS durasi_malam,
       p.biaya_pengambilan_snapshot AS biaya_pengantaran,
       (COALESCE(dt.total_sewa, 0) + COALESCE(da.total_addon, 0)) *
          DATEDIFF(p.tanggal_checkout, p.tanggal_checkin) + p.biaya_pengambilan_snapshot AS total_tagihan,
       COALESCE(pb.total_terverifikasi, 0) AS jumlah_dibayar_valid,
       GREATEST(0,
         (COALESCE(dt.total_sewa, 0) + COALESCE(da.total_addon, 0)) *
          DATEDIFF(p.tanggal_checkout, p.tanggal_checkin) + p.biaya_pengambilan_snapshot
          - COALESCE(pb.total_terverifikasi, 0)
       ) AS sisa_pembayaran,
       CASE
         WHEN COALESCE(pb.total_terverifikasi, 0) = 0 THEN 'Belum Dibayar'
         WHEN COALESCE(pb.total_terverifikasi, 0) >=
           ((COALESCE(dt.total_sewa, 0) + COALESCE(da.total_addon, 0)) *
             DATEDIFF(p.tanggal_checkout, p.tanggal_checkin) + p.biaya_pengambilan_snapshot)
           THEN 'Lunas'
         ELSE 'DP Terverifikasi'
       END AS status_pembayaran
FROM pemesanan p
JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
JOIN referensi_status_pesanan rs ON rs.kode_status = p.kode_status
LEFT JOIN (
  SELECT id_pemesanan, SUM(qty * harga_kontrak_malam) AS total_sewa
  FROM detail_pemesanan_tenda GROUP BY id_pemesanan
) dt ON dt.id_pemesanan = p.id_pemesanan
LEFT JOIN (
  SELECT id_pemesanan, SUM(qty * harga_kontrak_malam) AS total_addon
  FROM detail_pemesanan_addon GROUP BY id_pemesanan
) da ON da.id_pemesanan = p.id_pemesanan
LEFT JOIN (
  SELECT id_pemesanan, SUM(nominal_bayar) AS total_terverifikasi
  FROM pembayaran WHERE status_verifikasi = 'terverifikasi' GROUP BY id_pemesanan
) pb ON pb.id_pemesanan = p.id_pemesanan;

-- Ketersediaan stok berdasarkan pesanan yang menahan stok dan rentang tanggal
-- perlu dihitung dalam transaksi aplikasi (SELECT ... FOR UPDATE) untuk mencegah
-- dua booking bersamaan mengambil unit yang sama.
