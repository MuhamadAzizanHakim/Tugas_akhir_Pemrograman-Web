ALTER TABLE pelanggan
  ADD COLUMN google_sub VARCHAR(255) NULL AFTER email,
  ADD INDEX idx_pelanggan_google_sub (google_sub),
  ADD CONSTRAINT fk_pelanggan_google_account
    FOREIGN KEY (google_sub)
    REFERENCES akun_pelanggan_google(google_sub)
    ON UPDATE CASCADE ON DELETE RESTRICT;
