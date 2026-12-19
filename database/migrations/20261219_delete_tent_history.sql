-- Jalankan sekali pada database yang sudah ada, sebelum menghapus tenda
-- yang memiliki riwayat pesanan selesai atau dibatalkan.
ALTER TABLE detail_pemesanan_tenda
  DROP FOREIGN KEY fk_dtenda_master_mitra;

ALTER TABLE detail_pemesanan_tenda
  ADD INDEX idx_dtenda_admin_pemesanan (id_admin, id_pemesanan),
  DROP PRIMARY KEY,
  ADD COLUMN id_detail_tenda BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
  MODIFY COLUMN id_tenda INT UNSIGNED NULL,
  ADD UNIQUE KEY uq_dtenda_pesanan_tenda (id_pemesanan, id_tenda);

ALTER TABLE detail_pemesanan_tenda
  ADD CONSTRAINT fk_dtenda_master_mitra FOREIGN KEY (id_admin, id_tenda)
    REFERENCES tenda(id_admin, id_tenda) ON UPDATE CASCADE ON DELETE RESTRICT;
