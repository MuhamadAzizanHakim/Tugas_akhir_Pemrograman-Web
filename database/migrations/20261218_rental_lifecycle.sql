INSERT INTO referensi_status_pesanan (kode_status, nama_status, menahan_stok, status_akhir)
VALUES ('disewakan', 'Disewakan', TRUE, FALSE)
ON DUPLICATE KEY UPDATE
  nama_status = VALUES(nama_status),
  menahan_stok = VALUES(menahan_stok),
  status_akhir = VALUES(status_akhir);
