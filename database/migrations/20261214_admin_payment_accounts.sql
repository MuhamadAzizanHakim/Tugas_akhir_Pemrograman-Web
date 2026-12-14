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

INSERT INTO rekening_admin (id_admin, nama_bank, nama_pemilik, nomor_rekening)
SELECT id_admin, 'Bank', nama_lengkap, rekening_bank
FROM akun_admin_mitra
WHERE rekening_bank IS NOT NULL AND TRIM(rekening_bank) <> '';

ALTER TABLE pembayaran
  ADD COLUMN id_rekening INT UNSIGNED NULL AFTER id_pemesanan,
  MODIFY COLUMN nama_metode_snapshot VARCHAR(320) NOT NULL,
  ADD CONSTRAINT fk_pembayaran_rekening
    FOREIGN KEY (id_rekening)
    REFERENCES rekening_admin(id_rekening)
    ON UPDATE CASCADE ON DELETE SET NULL;
