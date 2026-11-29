<?php
$host     = "localhost";
$username = "root";
$password = "";
$database = "db_teduhalam";

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}

// Fungsi bantu untuk mengunggah gambar ke folder & mengembalikan path-nya
function uploadGambar($fileInput, $folderTujuan) {
    if (!isset($fileInput) || $fileInput['error'] !== UPLOAD_ERR_OK) {
        return false;
    }

    $namaAsli = $fileInput['name'];
    $tmpFile  = $fileInput['tmp_name'];
    $ukuran   = $fileInput['size'];
    $ekstensi = strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));

    $ekstensiValid = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ekstensi, $ekstensiValid) || $ukuran > 3000000) { // Maksimal 3MB
        return false;
    }

    if (!is_dir($folderTujuan)) {
        mkdir($folderTujuan, 0777, true);
    }

    $namaFileBaru = time() . '_' . uniqid() . '.' . $ekstensi;
    $pathLengkap  = rtrim($folderTujuan, '/') . '/' . $namaFileBaru;

    if (move_uploaded_file($tmpFile, $pathLengkap)) {
        return $pathLengkap;
    }
    return false;
}
?>