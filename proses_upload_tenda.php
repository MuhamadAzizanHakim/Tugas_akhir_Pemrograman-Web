<?php
include 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama      = mysqli_real_escape_string($conn, $_POST['nama_tenda']);
    $kategori  = mysqli_real_escape_string($conn, $_POST['kategori']);
    $kapasitas = mysqli_real_escape_string($conn, $_POST['kapasitas']);
    $harga     = (int) $_POST['harga_sewa'];
    $stok      = (int) $_POST['stok'];
    $deskripsi = mysqli_real_escape_string($conn, $_POST['deskripsi'] ?? '');

    // Upload gambar ke folder uploads/tenda/
    $pathGambar = uploadGambar($_FILES['gambar_tenda'], 'uploads/tenda');

    if (!$pathGambar) {
        echo "<script>alert('Gagal upload gambar! Pastikan format JPG/PNG/WEBP dan ukuran maks 3MB.'); history.back();</script>";
        exit;
    }

    $query = "INSERT INTO tb_tenda (nama_tenda, kategori, kapasitas, harga_sewa, stok, deskripsi, gambar_tenda)
              VALUES ('$nama', '$kategori', '$kapasitas', $harga, $stok, '$deskripsi', '$pathGambar')";

    if (mysqli_query($conn, $query)) {
        echo "<script>alert('Tenda dan foto berhasil disimpan ke database!'); window.location='admin.html';</script>";
    } else {
        echo "Error Database: " . mysqli_error($conn);
    }
}
?>