<?php
header('Content-Type: application/json');
session_start();
require_once __DIR__ . '/koneksi.php';

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$rawCredential = $data['credential'] ?? '';
$rawAccessToken = $data['access_token'] ?? '';

$credential = is_string($rawCredential) ? trim($rawCredential) : '';
$accessToken = is_string($rawAccessToken) ? trim($rawAccessToken) : '';

if ($credential === '' && $accessToken === '') {
    echo json_encode(['status' => 'error', 'message' => 'Token Google tidak ditemukan.']);
    exit;
}

if ($credential !== '') {
    $verifyUrl = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($credential);
    $response = @file_get_contents($verifyUrl);

    if (!$response) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghubungi server verifikasi Google.']);
        exit;
    }

    $payload = json_decode($response, true);
    $googleSub = $payload['sub'] ?? '';
    $email = $payload['email'] ?? '';
    $nama = $payload['name'] ?? 'Pengguna Google';
    $foto = $payload['picture'] ?? '';
    $emailVerified = $payload['email_verified'] ?? false;
} else {
    $userInfoUrl = "https://www.googleapis.com/oauth2/v3/userinfo?access_token=" . urlencode($accessToken);
    $response = @file_get_contents($userInfoUrl);

    if (!$response) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal mengambil profil Google dari access token.']);
        exit;
    }

    $payload = json_decode($response, true);
    $googleSub = $payload['sub'] ?? '';
    $email = $payload['email'] ?? '';
    $nama = $payload['name'] ?? 'Pengguna Google';
    $foto = $payload['picture'] ?? '';
    $emailVerified = $payload['email_verified'] ?? false;
}

$isVerified = ($emailVerified === true || $emailVerified === 'true');

if (!$googleSub || !$email || !$isVerified) {
    echo json_encode(['status' => 'error', 'message' => 'Akun Google tidak terverifikasi.']);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO users (google_sub, nama, email, foto_url)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        nama = VALUES(nama),
        foto_url = VALUES(foto_url),
        login_terakhir = CURRENT_TIMESTAMP
");
$stmt->bind_param("ssss", $googleSub, $nama, $email, $foto);

if ($stmt->execute()) {
    $_SESSION['user_email'] = $email;
    $_SESSION['user_nama'] = $nama;
    echo json_encode([
        'status' => 'success',
        'nama' => $nama,
        'email' => $email,
        'foto' => $foto
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan akun ke database.']);
}