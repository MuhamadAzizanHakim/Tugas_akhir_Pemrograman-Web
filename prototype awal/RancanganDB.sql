CREATE DATABASE IF NOT EXISTS db_tenda_alahan_4nf
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_tenda_alahan_4nf;

-- ============================================================================
-- 1. OTORITAS SUPER ADMIN & AKUN MITRA (BCNF & 4NF)
-- ============================================================================

CREATE TABLE super_admin (
  id_super_admin INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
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
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  no_whatsapp VARCHAR(25) NOT NULL,
  username_instagram VARCHAR(60) NULL,
  rekening_bank VARCHAR(120) NULL,
  kuota_maks_tenda INT UNSIGNED NOT NULL DEFAULT 20,
  is_suspended TINYINT(1) NOT NULL DEFAULT 0,
  tanggal_dibuat DATE NOT NULL,
  tanggal_kedaluwarsa DATE NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_masa_aktif (is_suspended, tanggal_kedaluwarsa)
) ENGINE=InnoDB;

-- Tanpa atribut turunan total_hari_ditambah & kedaluwarsa_sesudah (dihitung di VIEW)
CREATE TABLE riwayat_perpanjangan_akun (
  id_perpanjangan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  id_super_admin INT UNSIGNED NULL,
  nilai_durasi INT UNSIGNED NOT NULL,
  satuan_durasi ENUM('days', 'months', 'years') NOT NULL DEFAULT 'days',
  kedaluwarsa_sebelum DATE NOT NULL,
  waktu_perpanjangan TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_perpanjangan_admin
    FOREIGN KEY (id_admin) REFERENCES akun_admin_mitra(id_admin)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_perpanjangan_super_admin
    FOREIGN KEY (id_super_admin) REFERENCES super_admin(id_super_admin)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 2. KATALOG TENDA & DEKOMPOSISI MVD GALERI / KELENGKAPAN (4NF)
-- ============================================================================

-- Tanpa status_tone (karena bergantung transitif pada stok_total)
CREATE TABLE tenda (
  id_tenda INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NOT NULL,
  kode_tenda VARCHAR(20) NOT NULL UNIQUE,
  nama_tenda VARCHAR(120) NOT NULL,
  kategori VARCHAR(60) NOT NULL DEFAULT 'Dome Double Layer',
  kapasitas ENUM('2 Orang', '4 Orang', '6-8 Orang', '8-10 Orang') NOT NULL,
  harga_per_malam DECIMAL(12, 2) NOT NULL,
  stok_total INT UNSIGNED NOT NULL DEFAULT 1,
  label_foto VARCHAR(50) NULL,
  deskripsi TEXT NOT NULL,
  is_aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tenda_mitra
    FOREIGN KEY (id_admin) REFERENCES akun_admin_mitra(id_admin)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_katalog_filter (is_aktif, kapasitas, stok_total)
) ENGINE=InnoDB;

-- MVD Cabang 1: tenda ->> galeri_tenda (Composite PK)
CREATE TABLE galeri_tenda (
  id_tenda INT UNSIGNED NOT NULL,
  urutan TINYINT UNSIGNED NOT NULL,
  label_slide VARCHAR(60) NOT NULL,
  url_foto VARCHAR(255) NOT NULL,
  is_utama TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id_tenda, urutan),
  CONSTRAINT fk_galeri_tenda
    FOREIGN KEY (id_tenda) REFERENCES tenda(id_tenda)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- MVD Cabang 2: tenda ->> kelengkapan_tenda (All-Key 4NF Relation)
CREATE TABLE kelengkapan_tenda (
  id_tenda INT UNSIGNED NOT NULL,
  nama_kelengkapan VARCHAR(80) NOT NULL,
  PRIMARY KEY (id_tenda, nama_kelengkapan),
  CONSTRAINT fk_kelengkapan_tenda
    FOREIGN KEY (id_tenda) REFERENCES tenda(id_tenda)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 3. MASTER ADD-ONS, OPSI PENGAMBILAN, PELANGGAN & REFERENSI TAHAP (BCNF)
-- ============================================================================

CREATE TABLE addon_perlengkapan (
  id_addon INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_admin INT UNSIGNED NULL,
  kode_addon VARCHAR(30) NOT NULL UNIQUE,
  nama_addon VARCHAR(100) NOT NULL,
  harga_per_malam DECIMAL(12, 2) NOT NULL,
  is_aktif TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_addon_mitra
    FOREIGN KEY (id_admin) REFERENCES akun_admin_mitra(id_admin)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE opsi_pengambilan (
  id_opsi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_opsi VARCHAR(30) NOT NULL UNIQUE,
  nama_opsi VARCHAR(150) NOT NULL,
  biaya_tambahan DECIMAL(12, 2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB;

CREATE TABLE pelanggan (
  id_pelanggan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_lengkap VARCHAR(100) NOT NULL,
  no_whatsapp VARCHAR(25) NOT NULL,
  email_gmail VARCHAR(120) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_email_gmail CHECK (email_gmail IS NULL OR email_gmail LIKE '%@gmail.com'),
  INDEX idx_pelanggan_wa (no_whatsapp)
) ENGINE=InnoDB;

-- Memutus ketergantungan transitif tahap_progress -> nama_tahap
CREATE TABLE referensi_tahap_pesanan (
  tahap_progress TINYINT UNSIGNED PRIMARY KEY,
  nama_tahap VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- ============================================================================
-- 4. PEMESANAN & DEKOMPOSISI 3 MVD TRANSAKSI (4NF MURNI)
-- ============================================================================

-- Tanpa atribut turunan (durasi_malam, biaya_pengantaran, total_tagihan, jumlah_dibayar, sisa_pembayaran)
CREATE TABLE pemesanan (
  id_pemesanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_booking VARCHAR(35) NOT NULL UNIQUE,
  id_admin INT UNSIGNED NOT NULL,
  id_pelanggan INT UNSIGNED NOT NULL,
  id_opsi_pengambilan INT UNSIGNED NOT NULL,
  tahap_progress TINYINT UNSIGNED NOT NULL DEFAULT 1,
  sumber_pesanan ENUM('website_pelanggan', 'manual_admin') NOT NULL DEFAULT 'website_pelanggan',
  tanggal_checkin DATE NOT NULL,
  tanggal_checkout DATE NOT NULL,
  skema_pembayaran ENUM('DP 50%', 'Lunas 100%', 'DP Nominal Kustom') NOT NULL DEFAULT 'DP 50%',
  catatan TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pemesanan_mitra
    FOREIGN KEY (id_admin) REFERENCES akun_admin_mitra(id_admin)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_pelanggan
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_opsi
    FOREIGN KEY (id_opsi_pengambilan) REFERENCES opsi_pengambilan(id_opsi)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_pemesanan_tahap
    FOREIGN KEY (tahap_progress) REFERENCES referensi_tahap_pesanan(tahap_progress)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_tanggal_sewa CHECK (tanggal_checkout > tanggal_checkin),
  INDEX idx_cek_pesanan (kode_booking, tanggal_checkin)
) ENGINE=InnoDB;

-- MVD Transaksi 1: pemesanan ->> detail_pemesanan_tenda (Composite PK)
CREATE TABLE detail_pemesanan_tenda (
  id_pemesanan INT UNSIGNED NOT NULL,
  id_tenda INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  harga_kontrak_malam DECIMAL(12, 2) NOT NULL,
  PRIMARY KEY (id_pemesanan, id_tenda),
  CONSTRAINT fk_dtenda_pemesanan
    FOREIGN KEY (id_pemesanan) REFERENCES pemesanan(id_pemesanan)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_dtenda_master
    FOREIGN KEY (id_tenda) REFERENCES tenda(id_tenda)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- MVD Transaksi 2: pemesanan ->> detail_pemesanan_addon (Composite PK)
CREATE TABLE detail_pemesanan_addon (
  id_pemesanan INT UNSIGNED NOT NULL,
  id_addon INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  harga_kontrak_malam DECIMAL(12, 2) NOT NULL,
  PRIMARY KEY (id_pemesanan, id_addon),
  CONSTRAINT fk_daddon_pemesanan
    FOREIGN KEY (id_pemesanan) REFERENCES pemesanan(id_pemesanan)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_daddon_master
    FOREIGN KEY (id_addon) REFERENCES addon_perlengkapan(id_addon)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- MVD Transaksi 3: pemesanan ->> pembayaran
CREATE TABLE pembayaran (
  id_pembayaran INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_pemesanan INT UNSIGNED NOT NULL,
  jenis_transaksi ENUM('DP Awal', 'Pelunasan Sisa', 'Lunas Langsung') NOT NULL,
  metode_pembayaran ENUM(
    'Transfer Bank Nagari',
    'Transfer BRI',
    'Transfer BCA',
    'QRIS All Payment',
    'Tunai di Basecamp'
  ) NOT NULL DEFAULT 'Transfer BCA',
  nominal_bayar DECIMAL(12, 2) NOT NULL,
  bukti_transfer_url VARCHAR(255) NULL,
  status_verifikasi ENUM('Menunggu', 'Terverifikasi', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
  waktu_bayar DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  waktu_verifikasi DATETIME NULL,
  CONSTRAINT fk_pembayaran_pemesanan
    FOREIGN KEY (id_pemesanan) REFERENCES pemesanan(id_pemesanan)
    ON UPDATE CASCADE ON DELETE CASCADE,
  INDEX idx_verifikasi_bayar (status_verifikasi, waktu_bayar)
) ENGINE=InnoDB;

-- ============================================================================
-- 5. SQL VIEWS (KOMPUTASI ATRIBUT TURUNAN & STATUS REAL-TIME)
-- ============================================================================

-- View 1: Katalog Tenda dengan status_tone otomatis
CREATE OR REPLACE VIEW v_katalog_tenda_4nf AS
SELECT
  t.*,
  CASE
    WHEN t.stok_total <= 2 THEN 'amber'
    ELSE 'green'
  END AS status_tone
FROM tenda t;

-- View 2: Monitoring Masa Aktif Akun Admin Mitra
CREATE OR REPLACE VIEW v_monitoring_akun_admin_4nf AS
SELECT
  a.id_admin,
  a.kode_admin,
  a.nama_lengkap,
  a.nama_camp,
  a.lokasi_camp,
  a.username,
  a.email,
  a.no_whatsapp,
  a.kuota_maks_tenda,
  COUNT(t.id_tenda) AS jumlah_jenis_tenda_aktif,
  a.is_suspended,
  a.tanggal_dibuat,
  a.tanggal_kedaluwarsa,
  DATEDIFF(a.tanggal_kedaluwarsa, CURDATE()) AS sisa_hari,
  CASE
    WHEN a.is_suspended = 1 THEN 'Nonaktif'
    WHEN DATEDIFF(a.tanggal_kedaluwarsa, CURDATE()) < 0 THEN 'Kedaluwarsa'
    WHEN DATEDIFF(a.tanggal_kedaluwarsa, CURDATE()) <= 7 THEN 'Segera Habis'
    ELSE 'Aktif'
  END AS status_akun
FROM akun_admin_mitra a
LEFT JOIN tenda t ON t.id_admin = a.id_admin AND t.is_aktif = 1
GROUP BY
  a.id_admin, a.kode_admin, a.nama_lengkap, a.nama_camp, a.lokasi_camp,
  a.username, a.email, a.no_whatsapp, a.kuota_maks_tenda,
  a.is_suspended, a.tanggal_dibuat, a.tanggal_kedaluwarsa;

-- View 3: Ringkasan Transaksi, Tagihan, Kas Masuk & Sisa Pelunasan (Bebas Cartesian Join)
CREATE OR REPLACE VIEW v_ringkasan_pemesanan_4nf AS
SELECT
  p.id_pemesanan,
  p.kode_booking,
  p.id_admin,
  pl.nama_lengkap AS nama_pelanggan,
  pl.no_whatsapp,
  pl.email_gmail,
  o.nama_opsi AS metode_pengambilan,
  rt.nama_tahap,
  p.tanggal_checkin,
  p.tanggal_checkout,
  DATEDIFF(p.tanggal_checkout, p.tanggal_checkin) AS durasi_malam,
  o.biaya_tambahan AS biaya_pengantaran,
  (
    COALESCE(dt.total_sewa_tenda_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
    + COALESCE(da.total_sewa_addon_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
    + o.biaya_tambahan
  ) AS total_tagihan,
  COALESCE(pb.total_terverifikasi, 0) AS jumlah_dibayar_valid,
  GREATEST(
    0,
    (
      COALESCE(dt.total_sewa_tenda_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
      + COALESCE(da.total_sewa_addon_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
      + o.biaya_tambahan
    ) - COALESCE(pb.total_terverifikasi, 0)
  ) AS sisa_pembayaran,
  CASE
    WHEN COALESCE(pb.total_terverifikasi, 0) = 0 THEN 'Menunggu Verifikasi'
    WHEN COALESCE(pb.total_terverifikasi, 0) >= (
      COALESCE(dt.total_sewa_tenda_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
      + COALESCE(da.total_sewa_addon_malam, 0) * DATEDIFF(p.tanggal_checkout, p.tanggal_checkin)
      + o.biaya_tambahan
    ) THEN 'Lunas'
    ELSE 'DP Terverifikasi'
  END AS status_pembayaran
FROM pemesanan p
JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
JOIN opsi_pengambilan o ON o.id_opsi = p.id_opsi_pengambilan
JOIN referensi_tahap_pesanan rt ON rt.tahap_progress = p.tahap_progress
LEFT JOIN (
  SELECT id_pemesanan, SUM(qty * harga_kontrak_malam) AS total_sewa_tenda_malam
  FROM detail_pemesanan_tenda
  GROUP BY id_pemesanan
) dt ON dt.id_pemesanan = p.id_pemesanan
LEFT JOIN (
  SELECT id_pemesanan, SUM(qty * harga_kontrak_malam) AS total_sewa_addon_malam
  FROM detail_pemesanan_addon
  GROUP BY id_pemesanan
) da ON da.id_pemesanan = p.id_pemesanan
LEFT JOIN (
  SELECT id_pemesanan, SUM(nominal_bayar) AS total_terverifikasi
  FROM pembayaran
  WHERE status_verifikasi = 'Terverifikasi'
  GROUP BY id_pemesanan
) pb ON pb.id_pemesanan = p.id_pemesanan;

-- ============================================================================
-- 6. SEED DATA REFERENSI AWAL
-- ============================================================================

INSERT INTO referensi_tahap_pesanan (tahap_progress, nama_tahap) VALUES
(0, 'Pesanan Masuk'),
(1, 'Verifikasi DP'),
(2, 'Unit Siap'),
(3, 'Selesai');

INSERT INTO opsi_pengambilan (kode_opsi, nama_opsi, biaya_tambahan) VALUES
('basecamp', 'Ambil di Basecamp Alahan Panjang (Gratis)', 0.00),
('danau', 'Antar ke Spot Danau Diatas/Dibawah (+Rp 20.000)', 20000.00);