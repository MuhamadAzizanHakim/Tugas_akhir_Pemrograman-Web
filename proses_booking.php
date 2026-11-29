<?php
include 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kodeBooking = 'TDH-' . date('Ymd') . '-' . rand(100, 999);
    $nama        = mysqli_real_escape_string($conn, $_POST['nama_penyewa']);
    $email       = mysqli_real_escape_string($conn, $_POST['email_penyewa']);
    $noWa        = mysqli_real_escape_string($conn, $_POST['no_wa']);
    $idTenda     = (int) $_POST['id_tenda'];
    $tglMulai    = mysqli_real_escape_string($conn, $_POST['tgl_mulai']);
    $durasi      = (int) $_POST['durasi_hari'];
    $totalHarga  = (int) $_POST['total_harga'];

    // Upload foto KTP/KTM dan bukti pembayaran (opsional saat DP)
    $pathIdentitas = uploadGambar($_FILES['foto_identitas'], 'uploads/bukti');
    $pathBukti     = isset($_FILES['bukti_bayar']) ? uploadGambar($_FILES['bukti_bayar'], 'uploads/bukti') : '';

    if (!$pathIdentitas) {
        echo "<script>alert('Foto identitas (KTP/KTM) wajib diunggah (JPG/PNG, maks 3MB).'); history.back();</script>";
        exit;
    }

    $query = "INSERT INTO tb_pemesanan (kode_booking, nama_penyewa, email_penyewa, no_wa, id_tenda, tgl_mulai, durasi_hari, total_harga, foto_identitas, bukti_bayar)
              VALUES ('$kodeBooking', '$nama', '$email', '$noWa', $idTenda, '$tglMulai', $durasi, $totalHarga, '$pathIdentitas', '$pathBukti')";

    if (mysqli_query($conn, $query)) {
        echo "<script>alert('Booking berhasil! Kode Booking Anda: $kodeBooking'); window.location='Index.html';</script>";
    } else {
        echo "Error Database: " . mysqli_error($conn);
    }
}
?>