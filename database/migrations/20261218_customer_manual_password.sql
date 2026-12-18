ALTER TABLE akun_pelanggan_google
  ADD COLUMN password_hash VARCHAR(255) NULL AFTER nama_lengkap;
