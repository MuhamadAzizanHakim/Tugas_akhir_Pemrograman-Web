<?php
declare(strict_types=1);

const PROJECT_ROOT = __DIR__ . '/../../';

function loadEnvironment(): void
{
    $file = PROJECT_ROOT . '.env';
    if (!is_file($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim(trim($value), "\"'");
        if (getenv($key) === false) putenv($key . '=' . $value);
    }
}

loadEnvironment();
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Jakarta');

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: 'db_tenda_alahan_expression');
    $user = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: 'root');
    $password = getenv('DB_PASSWORD') ?: '';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $sslCa = trim((string)(getenv('DB_SSL_CA') ?: ''));
    $sslRequired = filter_var(getenv('DB_SSL_REQUIRED') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    if ($sslCa === '' && (str_ends_with(strtolower($host), '.tidbcloud.com') || $port === '4000')) {
        foreach (['/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem', '/etc/pki/tls/certs/ca-bundle.crt'] as $candidateCa) {
            if (is_file($candidateCa) && is_readable($candidateCa)) {
                $sslCa = $candidateCa;
                break;
            }
        }
    }
    if ($sslRequired && $sslCa === '') {
        throw new RuntimeException('DB_SSL_CA wajib diisi saat DB_SSL_REQUIRED aktif.');
    }
    if ($sslCa !== '') {
        if (!is_file($sslCa) || !is_readable($sslCa)) {
            throw new RuntimeException('DB_SSL_CA harus menunjuk ke file CA yang dapat dibaca.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $password, $options);
    return $pdo;
}

function isMissingTableError(PDOException $error): bool
{
    return (string)$error->getCode() === '42S02' || (int)($error->errorInfo[1] ?? 0) === 1146;
}

function ensureSessionTable(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS app_sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            data MEDIUMBLOB NOT NULL,
            expires_at INT UNSIGNED NOT NULL,
            INDEX idx_app_sessions_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function ensureMediaTable(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    db()->exec(
        'CREATE TABLE IF NOT EXISTS media_files (
            file_name VARCHAR(64) NOT NULL PRIMARY KEY,
            mime_type VARCHAR(64) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $ready = true;
}

function deleteStoredMedia(string $url): bool
{
    if (!preg_match('#^/media\.php\?file=([a-f0-9]{40}\.(?:jpg|png|webp))$#D', $url, $match)) {
        return true;
    }
    $ok = true;
    try {
        db()->prepare('DELETE FROM media_files WHERE file_name = ?')->execute([$match[1]]);
    } catch (PDOException $error) {
        if (!isMissingTableError($error)) {
            error_log('deleteStoredMedia DB error: ' . $error->getMessage());
            $ok = false;
        }
    }
    $file = PROJECT_ROOT . 'storage/uploads/' . $match[1];
    if (is_file($file) && !@unlink($file)) {
        $ok = false;
    }
    return $ok;
}

final class DbSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $sql = 'SELECT data FROM app_sessions WHERE id = ? AND expires_at >= ? LIMIT 1';
        try {
            $stmt = db()->prepare($sql);
            $stmt->execute([$id, time()]);
            $row = $stmt->fetch();
            return $row ? (string)$row['data'] : '';
        } catch (PDOException $error) {
            if (isMissingTableError($error)) {
                ensureSessionTable();
                return '';
            }
            throw $error;
        }
    }

    public function write(string $id, string $data): bool
    {
        $lifetime = max(86400, (int)(ini_get('session.gc_maxlifetime') ?: 86400));
        $expiresAt = time() + $lifetime;
        $sql = 'INSERT INTO app_sessions (id, data, expires_at) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)';
        try {
            db()->prepare($sql)->execute([$id, $data, $expiresAt]);
            return true;
        } catch (PDOException $error) {
            if (isMissingTableError($error)) {
                ensureSessionTable();
                db()->prepare($sql)->execute([$id, $data, $expiresAt]);
                return true;
            }
            throw $error;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            db()->prepare('DELETE FROM app_sessions WHERE id = ?')->execute([$id]);
        } catch (PDOException $error) {
            if (!isMissingTableError($error)) {
                throw $error;
            }
        }
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = db()->prepare('DELETE FROM app_sessions WHERE expires_at < ?');
            $stmt->execute([time()]);
            return $stmt->rowCount();
        } catch (PDOException $error) {
            if (isMissingTableError($error)) {
                return 0;
            }
            throw $error;
        }
    }
}

function isHttpsRequest(): bool
{
    return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function initSession(string $sameSite = 'Lax'): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (strtolower((string)(getenv('SESSION_DRIVER') ?: 'db')) !== 'file') {
        session_set_save_handler(new DbSessionHandler(), true);
    }
    session_name('teduhalam_session');
    $isHttps = isHttpsRequest();
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => $sameSite,
        'path' => '/',
    ]);
    session_start();
}

function respond(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requestData(): array
{
    $input = file_get_contents('php://input');
    if ($input === false || $input === '') return [];
    $data = json_decode($input, true);
    if (!is_array($data)) respond(['error' => 'Format JSON tidak valid.'], 400);
    return $data;
}

function requireRole(string ...$roles): array
{
    $user = $_SESSION['user'] ?? null;
    if (!$user || !in_array($user['role'], $roles, true)) respond(['error' => 'Akses tidak diizinkan.'], 403);
    return $user;
}

function requireCsrf(): void
{
    $expected = $_SESSION['csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($expected === '' || !hash_equals($expected, $provided)) respond(['error' => 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.'], 419);
}

function storeImage(?string $dataUrl): ?string
{
    if (!$dataUrl) return null;
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $dataUrl, $m)) {
        respond(['error' => 'Berkas harus berupa gambar JPG, PNG, atau WebP.'], 422);
    }
    $bytes = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
    if ($bytes === false || strlen($bytes) > 4 * 1024 * 1024 || @getimagesizefromstring($bytes) === false) {
        respond(['error' => 'Gambar tidak valid atau ukurannya melebihi 4 MB.'], 422);
    }
    $extension = $m[1] === 'jpeg' ? 'jpg' : $m[1];
    $mimeType = 'image/' . $m[1];
    $name = bin2hex(random_bytes(20)) . '.' . $extension;
    $sql = 'INSERT INTO media_files (file_name, mime_type, data) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), data = VALUES(data)';
    try {
        db()->prepare($sql)->execute([$name, $mimeType, $bytes]);
    } catch (PDOException $error) {
        if (isMissingTableError($error) && !db()->inTransaction()) {
            ensureMediaTable();
            db()->prepare($sql)->execute([$name, $mimeType, $bytes]);
        } else {
            error_log('storeImage DB error: ' . $error->getMessage());
            respond(['error' => 'Gambar gagal disimpan ke penyimpanan persisten.'], 500);
        }
    }
    $uploadDir = PROJECT_ROOT . 'storage/uploads';
    if (is_dir($uploadDir) && is_writable($uploadDir)) {
        @file_put_contents($uploadDir . '/' . $name, $bytes, LOCK_EX);
    }
    return '/media.php?file=' . rawurlencode($name);
}

function mapTent(array $row): array
{
    return [
        'id' => (int)$row['id_tenda'], 'code' => $row['kode_tenda'], 'name' => $row['nama_tenda'],
        'category' => $row['kategori'], 'capacity' => $row['kapasitas'], 'price' => (float)$row['harga_per_malam'],
        'stock' => (int)$row['stok_total'], 'status' => $row['status_operasional'], 'active' => (bool)$row['is_aktif'],
        'image' => $row['gambar_utama_url'], 'description' => $row['deskripsi'],
    ];
}

// Tanggal checkout tidak termasuk dalam masa penggunaan unit.
function peakReservedUnits(array $reservations, string $checkIn, string $checkOut): int
{
    $changes = [];
    foreach ($reservations as $reservation) {
        $start = max($checkIn, $reservation['tanggal_checkin']);
        $end = min($checkOut, $reservation['tanggal_checkout']);
        if ($start >= $end) continue;
        $qty = (int)$reservation['qty'];
        $changes[$start] = ($changes[$start] ?? 0) + $qty;
        $changes[$end] = ($changes[$end] ?? 0) - $qty;
    }
    ksort($changes);
    $used = $peak = 0;
    foreach ($changes as $change) {
        $used += $change;
        $peak = max($peak, $used);
    }
    return $peak;
}

function newBooking(array $data, int $tenantId, bool $manual = false): array
{
    $name = trim((string)($data['customer']['name'] ?? ''));
    $phone = trim((string)($data['customer']['phone'] ?? ''));
    $email = trim((string)($data['customer']['email'] ?? '')) ?: null;
    $tentId = (int)($data['tent_id'] ?? 0);
    $qty = (int)($data['qty'] ?? 1);
    $checkIn = (string)($data['check_in'] ?? '');
    $checkOut = (string)($data['check_out'] ?? '');
    if ($name === '' || $phone === '' || $tentId < 1 || $qty < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut) || $checkIn < date('Y-m-d') || $checkOut <= $checkIn || ($email && !filter_var($email,FILTER_VALIDATE_EMAIL))) {
        respond(['error' => 'Data pelanggan, unit, jumlah, dan tanggal sewa harus diisi dengan benar.'], 422);
    }
    $pdo = db();
    // Pastikan tabel media_files tersedia sebelum transaksi dimulai agar tidak memicu implicit commit DDL.
    if (!empty($data['proof_data_url'])) {
        ensureMediaTable();
    }
    // Setiap pembacaan stok melihat booking yang sudah selesai disimpan
    // sebelum kunci unit yang sama diperoleh.
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    try {
        $tenantCheck=$pdo->prepare('SELECT 1 FROM akun_admin_mitra WHERE id_admin=? AND is_deleted=0 AND is_suspended=0 AND tanggal_kedaluwarsa>=CURRENT_DATE');
        $tenantCheck->execute([$tenantId]);
        if(!$tenantCheck->fetchColumn()) throw new DomainException('Layanan mitra sedang tidak aktif.');
        $tentStmt = $pdo->prepare('SELECT * FROM tenda WHERE id_tenda = ? AND id_admin = ? AND is_aktif = 1 FOR UPDATE');
        $tentStmt->execute([$tentId, $tenantId]);
        $tent = $tentStmt->fetch();
        if (!$tent || $tent['status_operasional'] !== 'tersedia') throw new DomainException('Unit tenda sedang tidak tersedia.');
        $occupiedStmt = $pdo->prepare("SELECT p.tanggal_checkin,p.tanggal_checkout,d.qty FROM detail_pemesanan_tenda d JOIN pemesanan p ON p.id_pemesanan=d.id_pemesanan JOIN referensi_status_pesanan s ON s.kode_status=p.kode_status WHERE d.id_tenda=? AND s.menahan_stok=1 AND p.tanggal_checkin < ? AND p.tanggal_checkout > ?");
        $occupiedStmt->execute([$tentId, $checkOut, $checkIn]);
        if (peakReservedUnits($occupiedStmt->fetchAll(), $checkIn, $checkOut) + $qty > (int)$tent['stok_total']) throw new DomainException('Stok tidak cukup untuk rentang tanggal tersebut.');

        $optionId = (int)($data['pickup_option_id'] ?? 0);
        if ($optionId < 1) {
            $defaultOption = $pdo->prepare('SELECT id_opsi FROM opsi_pengambilan WHERE id_admin=? AND is_aktif=1 ORDER BY id_opsi LIMIT 1');
            $defaultOption->execute([$tenantId]);
            $optionId = (int)$defaultOption->fetchColumn();
        }
        $optionStmt = $pdo->prepare('SELECT * FROM opsi_pengambilan WHERE id_opsi=? AND id_admin=? AND is_aktif=1');
        $optionStmt->execute([$optionId, $tenantId]);
        $option = $optionStmt->fetch();
        if (!$option) throw new DomainException('Opsi pengambilan tidak tersedia.');

        $addons = $data['addons'] ?? [];
        if (!is_array($addons)) $addons = [];
        $addonRows = [];
        $addonNightly = 0.0;
        foreach ($addons as $addon) {
            $addonId = (int)($addon['id'] ?? 0);
            $addonQty = (int)($addon['qty'] ?? 0);
            if ($addonId < 1 || $addonQty < 1) continue;
            $stmt = $pdo->prepare('SELECT * FROM addon_perlengkapan WHERE id_addon=? AND id_admin=? AND is_aktif=1 FOR UPDATE');
            $stmt->execute([$addonId, $tenantId]);
            $row = $stmt->fetch();
            if (!$row) throw new DomainException('Add-on tidak ditemukan.');
            $addonOccupied=$pdo->prepare("SELECT p.tanggal_checkin,p.tanggal_checkout,d.qty FROM detail_pemesanan_addon d JOIN pemesanan p ON p.id_pemesanan=d.id_pemesanan JOIN referensi_status_pesanan s ON s.kode_status=p.kode_status WHERE d.id_addon=? AND s.menahan_stok=1 AND p.tanggal_checkin < ? AND p.tanggal_checkout > ?");
            $addonOccupied->execute([$addonId,$checkOut,$checkIn]);
            if(peakReservedUnits($addonOccupied->fetchAll(), $checkIn, $checkOut)+$addonQty>(int)$row['stok_total']) throw new DomainException('Stok add-on tidak cukup untuk tanggal tersebut.');
            $addonRows[] = [$row, $addonQty];
            $addonNightly += (float)$row['harga_per_malam'] * $addonQty;
        }

        $nights = (int)((new DateTimeImmutable($checkOut))->diff(new DateTimeImmutable($checkIn))->days);
        $unitPrice = ($manual && isset($data['unit_price'])) ? max(0.0, (float)$data['unit_price']) : (float)$tent['harga_per_malam'];
        $customAddonName = trim((string)($data['custom_addon']['name'] ?? ''));
        $customAddonPrice = max(0.0, (float)($data['custom_addon']['price'] ?? 0));
        if ($manual && $customAddonName !== '' && $customAddonPrice > 0) {
            $addonRows[] = [['id_addon'=>null,'nama_addon'=>$customAddonName,'harga_per_malam'=>$customAddonPrice], 1];
            $addonNightly += $customAddonPrice;
        }
        $total = ($unitPrice * $qty + $addonNightly) * $nights + (float)$option['biaya_tambahan'];
        $scheme = ($data['payment_scheme'] ?? 'dp_50') === 'lunas' ? 'lunas' : 'dp_50';
        $amount = isset($data['amount_paid']) ? max(0.0, (float)$data['amount_paid']) : ($scheme === 'lunas' ? $total : ceil($total / 2));
        $amount = min($amount, $total);
        if(!$manual && ($amount <= 0 || empty($data['proof_data_url']))) throw new DomainException('Bukti transfer wajib diunggah untuk membuat pesanan.');
        $method = trim((string)($data['payment_method_name'] ?? 'Transfer Bank'));
        $paymentAccountId=null;
        if (!$manual && $amount > 0) {
            $bankId=(int)($data['payment_account_id']??0);
            $bankStmt=$pdo->prepare('SELECT nama_bank,nama_pemilik,nomor_rekening FROM rekening_admin WHERE id_rekening=? AND id_admin=? AND is_aktif=1');
            $bankStmt->execute([$bankId,$tenantId]);
            $bankAccount=$bankStmt->fetch();
            if(!$bankAccount)throw new DomainException('Pilih rekening transfer aktif milik rental ini.');
            $paymentAccountId=$bankId;
            $method='Transfer '.$bankAccount['nama_bank'].' · '.$bankAccount['nomor_rekening'].' a.n. '.$bankAccount['nama_pemilik'];
        }
        $status = $manual ? 'dikonfirmasi' : 'menunggu_verifikasi';

        $googleSub = trim((string)($data['_customer_google_sub'] ?? '')) ?: null;
        $cust = $pdo->prepare('INSERT INTO pelanggan (nama_lengkap,no_whatsapp,email,google_sub) VALUES (?,?,?,?)');
        $cust->execute([$name, $phone, $email, $googleSub]);
        $customerId = (int)$pdo->lastInsertId();
        $code = 'TDA-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $order = $pdo->prepare('INSERT INTO pemesanan (kode_booking,id_admin,id_pelanggan,id_opsi_pengambilan,nama_opsi_snapshot,biaya_pengambilan_snapshot,kode_status,sumber_pesanan,tanggal_checkin,tanggal_checkout,skema_pembayaran,catatan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $order->execute([$code,$tenantId,$customerId,$optionId,$option['nama_opsi'],(float)$option['biaya_tambahan'],$status,$manual?'manual_admin':'website_pelanggan',$checkIn,$checkOut,$scheme,trim((string)($data['notes'] ?? '')) ?: null]);
        $orderId = (int)$pdo->lastInsertId();
        $line = $pdo->prepare('INSERT INTO detail_pemesanan_tenda (id_pemesanan,id_admin,id_tenda,nama_tenda_snapshot,qty,harga_kontrak_malam) VALUES (?,?,?,?,?,?)');
        $line->execute([$orderId,$tenantId,$tentId,$tent['nama_tenda'],$qty,$unitPrice]);
        $addonLine = $pdo->prepare('INSERT INTO detail_pemesanan_addon (id_pemesanan,id_admin,id_addon,nama_addon_snapshot,qty,harga_kontrak_malam) VALUES (?,?,?,?,?,?)');
        foreach ($addonRows as [$row,$addonQty]) {
            if (empty($row['id_addon'])) {
                $oneoff=$pdo->prepare('INSERT INTO addon_perlengkapan (id_admin,kode_addon,nama_addon,harga_per_malam,stok_total,is_aktif) VALUES (?,?,?,?,1,0)');
                $oneoff->execute([$tenantId,'MAN-'.strtoupper(bin2hex(random_bytes(4))),$row['nama_addon'],$row['harga_per_malam']]);
                $row['id_addon']=(int)$pdo->lastInsertId();
            }
            $addonLine->execute([$orderId,$tenantId,$row['id_addon'],$row['nama_addon'],$addonQty,$row['harga_per_malam']]);
        }
        if ($amount > 0) {
            $proof = storeImage($data['proof_data_url'] ?? null);
            $methodCode = stripos($method, 'qris') !== false ? 'qris' : (stripos($method, 'tunai') !== false ? 'tunai' : 'transfer_bank');
            $payment = $pdo->prepare('INSERT INTO pembayaran (id_pemesanan,id_rekening,jenis_transaksi,metode_pembayaran,nama_metode_snapshot,nominal_bayar,bukti_transfer_url,status_verifikasi,waktu_verifikasi) VALUES (?,?,?,?,?,?,?,?,?)');
            $paymentStatus = $manual ? 'terverifikasi' : 'menunggu';
            $payment->execute([$orderId,$paymentAccountId,$scheme==='lunas'?'pembayaran_lunas':'dp_awal',$methodCode,$method,$amount,$proof,$paymentStatus,$manual?date('Y-m-d H:i:s'):null]);
        }
        $pdo->commit();
        return ['id'=>$orderId,'code'=>$code,'total'=>$total,'amount_paid'=>$amount,'status'=>$status];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
