CREATE DATABASE IF NOT EXISTS db_teduhalam;
USE db_teduhalam;

-- 1. Tabel Akun Penyewa (Sinkron dengan Login Gmail / WhatsApp)
CREATE TABLE tb_users (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    email_gmail VARCHAR(120) UNIQUE NOT NULL,
    metode_login VARCHAR(30) DEFAULT 'Google',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Tabel Katalog Tenda (Menyimpan Path Gambar Tenda)
CREATE TABLE tb_tenda (
    id_tenda INT AUTO_INCREMENT PRIMARY KEY,
    nama_tenda VARCHAR(100) NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    kapasitas VARCHAR(50) NOT NULL,
    harga_sewa INT NOT NULL,
    stok INT NOT NULL DEFAULT 1,
    deskripsi TEXT,
    gambar_tenda VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Tabel Pemesanan / Booking (Menyimpan Path Foto Identitas & Bukti Bayar)
CREATE TABLE tb_pemesanan (
    id_booking INT AUTO_INCREMENT PRIMARY KEY,
    kode_booking VARCHAR(30) UNIQUE NOT NULL,
    nama_penyewa VARCHAR(100) NOT NULL,
    email_penyewa VARCHAR(120) NOT NULL,
    no_wa VARCHAR(25) NOT NULL,
    id_tenda INT NOT NULL,
    tgl_mulai DATE NOT NULL,
    durasi_hari INT NOT NULL,
    total_harga INT NOT NULL,
    foto_identitas VARCHAR(255) NOT NULL,
    bukti_bayar VARCHAR(255) DEFAULT NULL,
    status_sewa ENUM('Menunggu Verifikasi', 'Disewa', 'Selesai', 'Dibatalkan') DEFAULT 'Menunggu Verifikasi',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_tenda) REFERENCES tb_tenda(id_tenda) ON DELETE CASCADE
);