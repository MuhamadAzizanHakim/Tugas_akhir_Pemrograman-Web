<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/src/bootstrap.php';

session_name('teduhalam_session');
$isHttps=isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!==''&&strtolower((string)$_SERVER['HTTPS'])!=='off';
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function googleOAuthConfig(): ?array
{
    $clientId = trim((string)(getenv('GOOGLE_CLIENT_ID') ?: ''));
    $clientSecret = trim((string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''));
    $redirectUri = trim((string)(getenv('GOOGLE_REDIRECT_URI') ?: ''));
    if ($clientId === '' || $clientSecret === '' || $redirectUri === '') return null;
    return ['client_id'=>$clientId,'client_secret'=>$clientSecret,'redirect_uri'=>$redirectUri];
}

function isMissingPaymentAccountsTable(PDOException $error): bool
{
    return (string)$error->getCode() === '42S02' || (int)($error->errorInfo[1] ?? 0) === 1146;
}

function requirePaymentAccountsSchema(): void
{
    try {
        db()->query('SELECT 1 FROM rekening_admin LIMIT 0');
    } catch (PDOException $error) {
        if (isMissingPaymentAccountsTable($error)) {
            respond(['error'=>'Tabel rekening admin belum tersedia. Jalankan migrasi database/migrations/20261214_admin_payment_accounts.sql terlebih dahulu.'],503);
        }
        throw $error;
    }
}

function googleOAuthRequest(string $url, array $headers, ?array $form = null): array
{
    $curl = curl_init($url);
    if ($curl === false) throw new RuntimeException('Tidak dapat memulai koneksi Google.');
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($form !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($form, '', '&', PHP_QUERY_RFC3986);
    }
    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if (!is_string($body)) throw new RuntimeException('Koneksi ke Google gagal: ' . $error);
    if ($status < 200 || $status >= 300) throw new RuntimeException('Google menolak permintaan autentikasi (HTTP ' . $status . ').');
    try {
        $result = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('Respons Google tidak valid.', 0, $error);
    }
    if (!is_array($result)) throw new RuntimeException('Respons Google tidak valid.');
    return $result;
}

function customerReturnPath(int $tenantId, int $tentId, string $view = ''): string
{
    if ($tenantId > 0 && $tentId > 0) return '/booking.html?tenant_id=' . $tenantId . '&tent_id=' . $tentId;
    if ($view === 'riwayat') return '/booking.html?view=riwayat';
    return '/booking.html';
}

function bookingProgressInfo(string $statusCode): array
{
    return match ($statusCode) {
        'menunggu_verifikasi' => ['stage'=>0,'label'=>'Pesanan Masuk'],
        'dikonfirmasi' => ['stage'=>1,'label'=>'Verifikasi DP'],
        'siap_diambil' => ['stage'=>2,'label'=>'Unit Siap'],
        'disewakan' => ['stage'=>3,'label'=>'Disewakan'],
        'selesai' => ['stage'=>4,'label'=>'Selesai'],
        'dibatalkan' => ['stage'=>-1,'label'=>'Dibatalkan'],
        default => ['stage'=>0,'label'=>'Pesanan Masuk'],
    };
}

function redirectToGoogleLoginError(string $code, string $mode = 'login', string $returnPath = '/booking.html'): never
{
    $query = [
        'mode'=>in_array($mode,['login','signup'],true)?$mode:'login',
        'auth_error'=>$code,
    ];
    if (preg_match('#^/booking\.html\?tenant_id=(\d+)&tent_id=(\d+)$#',$returnPath,$matches)) {
        $query['tenant_id']=(int)$matches[1];
        $query['tent_id']=(int)$matches[2];
    } elseif ($returnPath === '/booking.html?view=riwayat') {
        $query['view']='riwayat';
    }
    $baseUrl = rtrim((string)(getenv('APP_BASE_URL') ?: 'http://localhost:8000'), '/');
    $authUrl = $baseUrl . '/customer-auth.html?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    header('Location: ' . $authUrl, true, 302);
    exit;
    }

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$segments = array_values(array_filter(explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/'))));
$apiIndex = array_search('api', $segments, true);
if ($apiIndex !== false) {
    $offset = (($segments[$apiIndex + 1] ?? '') === 'v1') ? $apiIndex + 2 : $apiIndex + 1;
    $route = array_slice($segments, $offset);
} else {
    $route = array_slice($segments, 2); // // /api/v1/...
}
$path = implode('/', $route);
$data = in_array($method, ['POST','PUT','PATCH','DELETE'], true) ? requestData() : [];

try {
    if ($method === 'GET' && $path === 'auth/google') {
        $mode = (string)($_GET['mode'] ?? 'login') === 'signup' ? 'signup' : 'login';
        $tenantId = max(0, (int)($_GET['tenant_id'] ?? 0));
        $tentId = max(0, (int)($_GET['tent_id'] ?? 0));
        $view = (string)($_GET['view'] ?? '');
        $returnPath = customerReturnPath($tenantId, $tentId, $view);
        $config = googleOAuthConfig();
        if (!$config) redirectToGoogleLoginError('google_config',$mode,$returnPath);
        // On local development, localhost and 127.0.0.1 have separate browser
        // cookies. Start OAuth on the same origin that Google will call back to.
        $callbackParts = parse_url($config['redirect_uri']);
        $requestHost = strtolower((string)(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?: ''));
        $callbackHost = strtolower((string)($callbackParts['host'] ?? ''));
        $requestScheme = $isHttps ? 'https' : 'http';
        $callbackScheme = strtolower((string)($callbackParts['scheme'] ?? ''));
        $requestPort = (int)(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_PORT) ?: ($isHttps ? 443 : 80));
        $callbackPort = (int)($callbackParts['port'] ?? ($callbackScheme === 'https' ? 443 : 80));
        $localHosts = ['localhost', '127.0.0.1', '::1'];
        if ($callbackHost !== '' && $requestHost !== $callbackHost
            && in_array($requestHost, $localHosts, true) && in_array($callbackHost, $localHosts, true)
            && $requestPort === $callbackPort && $requestScheme === $callbackScheme) {
            $origin = $callbackScheme . '://' . $callbackHost
                . (isset($callbackParts['port']) ? ':' . (int)$callbackParts['port'] : '');
            $query = http_build_query(['mode'=>$mode,'tenant_id'=>$tenantId,'tent_id'=>$tentId,'view'=>$view], '', '&', PHP_QUERY_RFC3986);
            header('Location: ' . $origin . '/api/v1/auth/google?' . $query, true, 303);
            exit;
        }
        if (!empty($_SESSION['customer'])) {
            header('Location: ' . $returnPath, true, 303);
            exit;
        }
        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
        $_SESSION['google_oauth'] = [
            'state'=>$state,
            'verifier'=>$verifier,
            'expires_at'=>time()+600,
            'return_path'=>$returnPath,
            'mode'=>$mode,
        ];
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'client_id'=>$config['client_id'],
            'redirect_uri'=>$config['redirect_uri'],
            'response_type'=>'code',
            'scope'=>'openid email profile',
            'state'=>$state,
            'code_challenge'=>$challenge,
            'code_challenge_method'=>'S256',
            'prompt'=>'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
        header('Cache-Control: no-store');
        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $query, true, 302);
        exit;
    }
    if ($method === 'GET' && $path === 'auth/google/callback') {
        $oauth = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);
        $mode = is_array($oauth) && ($oauth['mode'] ?? '') === 'signup' ? 'signup' : 'login';
        $returnPath = is_array($oauth) ? (string)($oauth['return_path'] ?? '/booking.html') : '/booking.html';
        if (!preg_match('#^/booking\.html(?:\?tenant_id=\d+&tent_id=\d+|\?view=riwayat)?$#', $returnPath)) {
            $returnPath = '/booking.html';
        }
        $config = googleOAuthConfig();
        if (!$config) redirectToGoogleLoginError('google_config',$mode,$returnPath);
        $returnedState = (string)($_GET['state'] ?? '');
        if (!empty($_GET['error'])) {
            redirectToGoogleLoginError((string)$_GET['error'] === 'access_denied' ? 'google_cancelled' : 'google_failed',$mode,$returnPath);
        }
        if (!is_array($oauth) || !isset($oauth['state'], $oauth['verifier'], $oauth['expires_at'])
            || (int)$oauth['expires_at'] < time() || $returnedState === ''
            || !hash_equals((string)$oauth['state'], $returnedState)) {
            redirectToGoogleLoginError('google_session_failed',$mode,$returnPath);
        }
        $code = trim((string)($_GET['code'] ?? ''));
        if ($code === '') redirectToGoogleLoginError('google_failed',$mode,$returnPath);
        try {
            $token = googleOAuthRequest(
                'https://oauth2.googleapis.com/token',
                ['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],
                [
                    'code'=>$code,
                    'client_id'=>$config['client_id'],
                    'client_secret'=>$config['client_secret'],
                    'redirect_uri'=>$config['redirect_uri'],
                    'grant_type'=>'authorization_code',
                    'code_verifier'=>$oauth['verifier'],
                ],
            );
        } catch (RuntimeException $error) {
            if (getenv('APP_ENV') === 'development') error_log($error->__toString());
            redirectToGoogleLoginError('google_token_failed',$mode,$returnPath);
        }
        $accessToken = trim((string)($token['access_token'] ?? ''));
        if ($accessToken === '') redirectToGoogleLoginError('google_token_failed',$mode,$returnPath);
        try {
            $profile = googleOAuthRequest(
                'https://openidconnect.googleapis.com/v1/userinfo',
                ['Accept: application/json','Authorization: Bearer ' . $accessToken],
            );
        } catch (RuntimeException $error) {
            if (getenv('APP_ENV') === 'development') error_log($error->__toString());
            redirectToGoogleLoginError('google_profile_failed',$mode,$returnPath);
        }
        $googleId = trim((string)($profile['sub'] ?? ''));
        $email = strtolower(trim((string)($profile['email'] ?? '')));
        $emailVerified = ($profile['email_verified'] ?? false) === true
            || ($profile['email_verified'] ?? '') === 'true';
        $name = trim((string)($profile['name'] ?? ''));
        if ($googleId === '' || !$emailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
            redirectToGoogleLoginError('google_profile_invalid',$mode,$returnPath);
        }
        $name = mb_substr($name, 0, 100, 'UTF-8');
        try {
            $pdo=db();
            $stmt=$pdo->prepare('SELECT google_sub,email,nama_lengkap,password_hash FROM akun_pelanggan_google WHERE google_sub=? LIMIT 1');
            $stmt->execute([$googleId]);
            $account=$stmt->fetch();
            if(!$account){
                $stmt=$pdo->prepare('SELECT google_sub,email,nama_lengkap,password_hash FROM akun_pelanggan_google WHERE email=? ORDER BY updated_at DESC LIMIT 1');
                $stmt->execute([$email]);
                $account=$stmt->fetch();
            }
            if($mode==='login'&&!$account)redirectToGoogleLoginError('google_not_registered',$mode,$returnPath);
            if($mode==='signup'&&$account&&!str_starts_with((string)$account['google_sub'],'local:'))redirectToGoogleLoginError('google_account_exists',$mode,$returnPath);
            if($mode==='login'&&$account&&!str_starts_with((string)$account['google_sub'],'local:')&&(string)$account['google_sub']!==$googleId)redirectToGoogleLoginError('google_not_registered',$mode,$returnPath);
            if($account&&str_starts_with((string)$account['google_sub'],'local:')){
                $stmt=$pdo->prepare('UPDATE akun_pelanggan_google SET google_sub=?,email=?,nama_lengkap=? WHERE google_sub=?');
                $stmt->execute([$googleId,$email,$name,$account['google_sub']]);
            } elseif($mode==='signup'){
                $stmt=$pdo->prepare('INSERT INTO akun_pelanggan_google (google_sub,email,nama_lengkap) VALUES (?,?,?)');
                $stmt->execute([$googleId,$email,$name]);
            } else {
                $stmt=$pdo->prepare('UPDATE akun_pelanggan_google SET email=?,nama_lengkap=? WHERE google_sub=?');
                $stmt->execute([$email,$name,$googleId]);
            }
        } catch (PDOException $error) {
            if (getenv('APP_ENV') === 'development') error_log($error->__toString());
            if((string)$error->getCode()==='23000'&&$mode==='signup')redirectToGoogleLoginError('google_account_exists',$mode,$returnPath);
            redirectToGoogleLoginError('google_storage',$mode,$returnPath);
        }
        session_regenerate_id(true);
        $_SESSION['customer'] = ['google_sub'=>$googleId,'name'=>$name,'email'=>$email];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: ' . $returnPath, true, 303);
        exit;
    }
    if ($method === 'GET' && $path === 'csrf') {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        respond(['csrf_token'=>$_SESSION['csrf']]);
    }
    if ($method === 'GET' && $path === 'auth/customer') {
        $customer = $_SESSION['customer'] ?? null;
        if (is_array($customer) && empty($customer['google_sub']) && !empty($customer['email'])) {
            $stmt = db()->prepare('SELECT google_sub FROM akun_pelanggan_google WHERE email=? ORDER BY updated_at DESC LIMIT 1');
            $stmt->execute([(string)$customer['email']]);
            $googleSub = $stmt->fetchColumn();
            if ($googleSub) {
                $customer['google_sub'] = (string)$googleSub;
                $_SESSION['customer'] = $customer;
            }
        }
        respond(['customer'=>$customer]);
    }
    if ($method === 'POST' && $path === 'auth/customer/manual') {
        requireCsrf();
        $action=(string)($data['action']??'login');
        $email=strtolower(trim((string)($data['email']??'')));
        $password=(string)($data['password']??'');
        $name=trim((string)($data['name']??''));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))respond(['error'=>'Masukkan alamat email yang valid.'],422);
        if(strlen($password)<8)respond(['error'=>'Password minimal 8 karakter.'],422);
        $pdo=db();
        if($action==='signup'){
            if($name==='')respond(['error'=>'Nama lengkap wajib diisi.'],422);
            $stmt=$pdo->prepare('SELECT google_sub,password_hash FROM akun_pelanggan_google WHERE email=? ORDER BY updated_at DESC LIMIT 1');
            $stmt->execute([$email]);$existing=$stmt->fetch();
            if($existing){
                $message=str_starts_with((string)$existing['google_sub'],'local:')
                    ? 'Email ini sudah terdaftar. Silakan masuk dengan email dan password.'
                    : 'Email ini sudah terhubung ke Google. Masuk dengan Google terlebih dahulu untuk mengaktifkan password manual.';
                respond(['error'=>$message],409);
            }
            $googleSub='local:'.bin2hex(random_bytes(24));
            $stmt=$pdo->prepare('INSERT INTO akun_pelanggan_google (google_sub,email,nama_lengkap,password_hash) VALUES (?,?,?,?)');
            $stmt->execute([$googleSub,$email,mb_substr($name,0,100,'UTF-8'),password_hash($password,PASSWORD_DEFAULT)]);
            $customer=['google_sub'=>$googleSub,'name'=>mb_substr($name,0,100,'UTF-8'),'email'=>$email];
        } elseif($action==='login'){
            $stmt=$pdo->prepare('SELECT google_sub,email,nama_lengkap,password_hash FROM akun_pelanggan_google WHERE email=? ORDER BY updated_at DESC LIMIT 1');
            $stmt->execute([$email]);$account=$stmt->fetch();
            if(!$account||empty($account['password_hash'])||!password_verify($password,(string)$account['password_hash']))respond(['error'=>'Email atau password salah. Jika akun dibuat dengan Google, pilih Masuk dengan Google.'],401);
            $customer=['google_sub'=>(string)$account['google_sub'],'name'=>(string)$account['nama_lengkap'],'email'=>(string)$account['email']];
        } else respond(['error'=>'Jenis autentikasi tidak valid.'],422);
        session_regenerate_id(true);
        $_SESSION['customer']=$customer;
        $_SESSION['csrf']=bin2hex(random_bytes(32));
        respond(['customer'=>$customer,'csrf_token'=>$_SESSION['csrf']]);
    }
    if ($method === 'POST' && $path === 'auth/customer/password') {
        requireCsrf();
        $customer=$_SESSION['customer']??null;
        $googleSub=is_array($customer)?trim((string)($customer['google_sub']??'')):'';
        if($googleSub==='')respond(['error'=>'Masuk ke akun pelanggan terlebih dahulu.'],401);
        $password=(string)($data['password']??'');
        if(strlen($password)<8)respond(['error'=>'Password minimal 8 karakter.'],422);
        $stmt=db()->prepare('UPDATE akun_pelanggan_google SET password_hash=? WHERE google_sub=?');
        $stmt->execute([password_hash($password,PASSWORD_DEFAULT),$googleSub]);
        respond(['ok'=>true]);
    }
    if ($method === 'GET' && $path === 'customer/history') {
        $customer = $_SESSION['customer'] ?? null;
        $googleSub = is_array($customer) ? trim((string)($customer['google_sub'] ?? '')) : '';
        if ($googleSub === '') respond(['error'=>'Masuk ke akun pelanggan untuk melihat riwayat transaksi.'],401);
        $pdo = db();
        $completeExpired = $pdo->prepare("UPDATE pemesanan p JOIN pelanggan pl ON pl.id_pelanggan=p.id_pelanggan SET p.kode_status='selesai' WHERE pl.google_sub=? AND p.kode_status='disewakan' AND p.tanggal_checkout<?");
        $completeExpired->execute([$googleSub, date('Y-m-d')]);
        $stmt = $pdo->prepare("SELECT v.id_pemesanan,v.kode_booking,v.kode_status,v.created_at,v.tanggal_checkin,v.tanggal_checkout,v.durasi_malam,v.nama_status,v.status_pembayaran,v.total_tagihan,v.jumlah_dibayar_valid,v.sisa_pembayaran,a.nama_camp,a.lokasi_camp,COALESCE((SELECT SUM(pb.nominal_bayar) FROM pembayaran pb WHERE pb.id_pemesanan=v.id_pemesanan AND pb.status_verifikasi IN ('menunggu','terverifikasi')),0) AS jumlah_dibayar_pengguna,(SELECT COUNT(*) FROM pembayaran pb WHERE pb.id_pemesanan=v.id_pemesanan AND pb.status_verifikasi='menunggu') AS pembayaran_menunggu FROM v_ringkasan_pemesanan v JOIN pelanggan pl ON pl.id_pelanggan=v.id_pelanggan LEFT JOIN akun_admin_mitra a ON a.id_admin=v.id_admin WHERE pl.google_sub=? ORDER BY v.created_at DESC,v.id_pemesanan DESC");
        $stmt->execute([$googleSub]);
        $orders = $stmt->fetchAll();
        foreach ($orders as &$order) {
            $lines = $pdo->prepare('SELECT nama_tenda_snapshot AS name,qty,harga_kontrak_malam AS price FROM detail_pemesanan_tenda WHERE id_pemesanan=? UNION ALL SELECT nama_addon_snapshot,qty,harga_kontrak_malam FROM detail_pemesanan_addon WHERE id_pemesanan=?');
            $lines->execute([(int)$order['id_pemesanan'],(int)$order['id_pemesanan']]);
            $order['items'] = $lines->fetchAll();
            $order = [
                'code'=>$order['kode_booking'],'createdAt'=>$order['created_at'],
                'checkIn'=>$order['tanggal_checkin'],'checkOut'=>$order['tanggal_checkout'],
                'nights'=>(int)$order['durasi_malam'],'status'=>bookingProgressInfo((string)$order['kode_status'])['label'],
                'paymentStatus'=>(int)$order['pembayaran_menunggu']>0?'Menunggu verifikasi':$order['status_pembayaran'],'total'=>(float)$order['total_tagihan'],
                'paid'=>(float)$order['jumlah_dibayar_pengguna'],'remaining'=>(float)$order['sisa_pembayaran'],
                'rentalName'=>$order['nama_camp'],'location'=>$order['lokasi_camp'],'items'=>$order['items'],
            ];
        }
        unset($order);
        respond(['orders'=>$orders]);
    }
    if ($method === 'POST' && $path === 'auth/login') {
        $username = trim((string)($data['username'] ?? ''));
        $password = (string)($data['password'] ?? '');
        $stmt = db()->prepare('SELECT id_super_admin AS id,nama_lengkap AS name,username,email,password_hash AS hash,\'super_admin\' AS role FROM super_admin WHERE username=? OR email=? LIMIT 1');
        $stmt->execute([$username,$username]);
        $user = $stmt->fetch();
        if (!$user) {
            $stmt = db()->prepare('SELECT id_admin AS id,nama_lengkap AS name,nama_camp AS campName,lokasi_camp AS location,username,email,password_hash AS hash,\'mitra\' AS role,is_suspended,is_deleted,tanggal_kedaluwarsa FROM akun_admin_mitra WHERE username=? OR email=? LIMIT 1');
            $stmt->execute([$username,$username]);
            $user = $stmt->fetch();
        }
        if (!$user || !password_verify($password, $user['hash']) || ($user['role']==='mitra' && ($user['is_suspended'] || $user['is_deleted'] || $user['tanggal_kedaluwarsa'] < date('Y-m-d')))) respond(['error'=>'Nama pengguna atau kata sandi salah, atau akun tidak aktif.'],401);
        unset($user['hash'],$user['is_suspended'],$user['is_deleted'],$user['tanggal_kedaluwarsa']);
        session_regenerate_id(true);
        $_SESSION['user']=$user;
        $_SESSION['csrf']=bin2hex(random_bytes(32));
        $_SESSION['admin_entry_grant']=bin2hex(random_bytes(32));
        respond(['user'=>$user,'csrf_token'=>$_SESSION['csrf']]);
    }
    if ($method === 'GET' && $path === 'auth/me') {
        if (!isset($_SESSION['user'])) respond(['user'=>null],401);
        respond(['user'=>$_SESSION['user'],'csrf_token'=>$_SESSION['csrf'] ?? null]);
    }
    if ($method === 'POST' && $path === 'auth/logout') {
        requireCsrf(); session_destroy(); respond(['ok'=>true]);
    }
    if ($method !== 'GET') requireCsrf();

    if ($method==='POST' && $path==='auth/admin-entry') {
        $user=$_SESSION['user']??null;
        $grant=$_SESSION['admin_entry_grant']??'';
        if(!$user||!is_string($grant)||$grant==='')respond(['error'=>'Login admin diperlukan sebelum membuka halaman ini.'],401);
        $requiredRole=(string)($data['role']??'');
        if(!in_array($requiredRole,['mitra','super_admin'],true))respond(['error'=>'Jenis akses admin tidak valid.'],422);
        if(($user['role']??'')==='mitra'){
            $stmt=db()->prepare('SELECT nama_camp AS campName,lokasi_camp AS location FROM akun_admin_mitra WHERE id_admin=? LIMIT 1');
            $stmt->execute([(int)$user['id']]);
            $profile=$stmt->fetch();
            if($profile){$user=array_merge($user,$profile);$_SESSION['user']=$user;}
        }
        if(($user['role']??'')===$requiredRole)unset($_SESSION['admin_entry_grant']);
        respond(['user'=>$user]);
    }

    if ($method === 'GET' && $path === 'health') {
        db()->query('SELECT 1'); respond(['ok'=>true,'database'=>'connected']);
    }
    if ($method === 'GET' && $path === 'public-catalog') {
        $pdo = db();
        $tenants = $pdo->query("SELECT a.id_admin AS id,a.nama_camp AS name,a.lokasi_camp AS location,a.no_whatsapp AS phone,a.username_instagram AS instagram,a.rekening_bank AS bank_account,(SELECT COUNT(*) FROM tenda t WHERE t.id_admin=a.id_admin AND t.is_aktif=1) AS tent_count FROM akun_admin_mitra a WHERE a.is_deleted=0 AND a.is_suspended=0 AND a.tanggal_kedaluwarsa>=CURRENT_DATE ORDER BY a.id_admin")->fetchAll();
        foreach ($tenants as &$tenant) {
            $tenant['id'] = (int)$tenant['id'];
            $tenant['tentCount'] = (int)$tenant['tent_count'];
            unset($tenant['tent_count']);
        }
        unset($tenant);

        $requestedTenantId = max(0, (int)($_GET['tenant_id'] ?? 0));
        if ($requestedTenantId > 0) {
            $selectedTenant = null;
            foreach ($tenants as $tenant) if ($tenant['id'] === $requestedTenantId) { $selectedTenant = $tenant; break; }
            if (!$selectedTenant) respond(['error'=>'Rental tidak ditemukan atau sedang tidak aktif.'],404);
        } else {
            $selectedTenant = null;
        }

        $sql = 'SELECT t.*,a.nama_camp AS tenant_name,a.lokasi_camp AS tenant_location FROM tenda t JOIN akun_admin_mitra a ON a.id_admin=t.id_admin WHERE t.is_aktif=1 AND a.is_deleted=0 AND a.is_suspended=0 AND a.tanggal_kedaluwarsa>=CURRENT_DATE';
        $params = [];
        if ($selectedTenant) { $sql .= ' AND t.id_admin=?'; $params[] = $requestedTenantId; }
        $sql .= ' ORDER BY a.id_admin,t.created_at DESC,t.id_tenda DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $checkIn = (string)($_GET['checkin'] ?? date('Y-m-d'));
        $checkOut = (string)($_GET['checkout'] ?? date('Y-m-d', strtotime('+1 day')));
        $hasDateRange = preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut)
            && $checkOut > $checkIn;
        $reservedByTent = [];
        if ($hasDateRange && $rows) {
            $tentIds = array_map(static fn(array $row): int => (int)$row['id_tenda'], $rows);
            $placeholders = implode(',', array_fill(0, count($tentIds), '?'));
            $occupied = $pdo->prepare("SELECT d.id_tenda,d.qty,p.tanggal_checkin,p.tanggal_checkout FROM detail_pemesanan_tenda d JOIN pemesanan p ON p.id_pemesanan=d.id_pemesanan JOIN referensi_status_pesanan s ON s.kode_status=p.kode_status WHERE d.id_tenda IN ($placeholders) AND s.menahan_stok=1 AND p.tanggal_checkin < ? AND p.tanggal_checkout > ?");
            $occupied->execute([...$tentIds, $checkOut, $checkIn]);
            foreach ($occupied->fetchAll() as $reservation) {
                $reservedByTent[(int)$reservation['id_tenda']][] = $reservation;
            }
        }
        $groups = [];
        foreach ($rows as $row) {
            $tenantId = (int)$row['id_admin'];
            $tent = mapTent($row);
            $tent['availableStock'] = $tent['status'] === 'tersedia'
                ? max(0, $tent['stock'] - peakReservedUnits($reservedByTent[$tent['id']] ?? [], $checkIn, $checkOut))
                : 0;
            $tent['tenantId'] = $tenantId;
            $tent['campName'] = $row['tenant_name'];
            $tent['location'] = $row['tenant_location'];
            $groups[$tenantId][] = $tent;
        }
        $enrichTent = static function(array $tent) use ($pdo): array {
            $gallery = $pdo->prepare('SELECT label_slide AS label,url_foto AS url FROM galeri_tenda WHERE id_tenda=? ORDER BY urutan');
            $gallery->execute([$tent['id']]);
            $tent['gallery'] = $gallery->fetchAll();
            if (!$tent['gallery'] && $tent['image']) $tent['gallery'] = [['label'=>$tent['name'],'url'=>$tent['image']]];
            $checklist = $pdo->prepare('SELECT nama_kelengkapan FROM kelengkapan_tenda WHERE id_tenda=?');
            $checklist->execute([$tent['id']]);
            $tent['checklist'] = array_column($checklist->fetchAll(),'nama_kelengkapan');
            return $tent;
        };

        if ($selectedTenant) {
            $addonStmt = $pdo->prepare('SELECT * FROM addon_perlengkapan WHERE id_admin=? AND is_aktif=1 ORDER BY id_addon');
            $addonStmt->execute([$requestedTenantId]);
            $pickupStmt = $pdo->prepare('SELECT * FROM opsi_pengambilan WHERE id_admin=? AND is_aktif=1 ORDER BY id_opsi');
            $pickupStmt->execute([$requestedTenantId]);
            $bankAccountsReady=true;
            try {
                $bankStmt = $pdo->prepare('SELECT id_rekening AS id,nama_bank AS bankName,nama_pemilik AS accountHolder,nomor_rekening AS accountNumber FROM rekening_admin WHERE id_admin=? AND is_aktif=1 ORDER BY id_rekening');
                $bankStmt->execute([$requestedTenantId]);
                $bankAccounts=$bankStmt->fetchAll();
            } catch (PDOException $error) {
                if (!isMissingPaymentAccountsTable($error)) throw $error;
                $bankAccountsReady=false;
                $bankAccounts=[];
            }
            $selectedTents = array_map($enrichTent,$groups[$requestedTenantId] ?? []);
            respond(['tenant'=>$selectedTenant,'tents'=>$selectedTents,'addons'=>$addonStmt->fetchAll(),'pickupOptions'=>$pickupStmt->fetchAll(),'bankAccounts'=>$bankAccounts,'bankAccountsReady'=>$bankAccountsReady]);
        }

        $roundRobin = [];
        $groupIds = array_keys($groups);
        if (count($groupIds) > 1) {
            $start = (int)date('z') % count($groupIds);
            $groupIds = array_merge(array_slice($groupIds,$start),array_slice($groupIds,0,$start));
        }
        $offset = 0;
        do {
            $added = false;
            foreach ($groupIds as $groupId) {
                $tenantTents = $groups[$groupId];
                if (isset($tenantTents[$offset])) { $roundRobin[] = $tenantTents[$offset]; $added = true; }
            }
            $offset++;
        } while ($added);
        $visibleRows = array_key_exists('limit',$_GET)
            ? array_slice($roundRobin,0,max(1,min(10,(int)$_GET['limit'])))
            : $roundRobin;
        $visibleTents = array_map($enrichTent,$visibleRows);
        respond(['tenants'=>$tenants,'tents'=>$visibleTents]);
    }
    if ($method === 'GET' && in_array($path, ['tents','addons','pickup-options'], true)) {
        $user = $_SESSION['user'] ?? null;
        $tenantId = ($user && $user['role']==='mitra') ? (int)$user['id'] : max(0,(int)($_GET['tenant_id'] ?? 0));
        if ($user && $user['role']==='super_admin') respond(['error'=>'Endpoint ini membutuhkan akun mitra.'],403);
        if ($tenantId < 1) respond(['error'=>'Pilih rental untuk memuat katalog.'],422);
        if ($path === 'tents') {
            $stmt=db()->prepare('SELECT t.* FROM tenda t JOIN akun_admin_mitra a ON a.id_admin=t.id_admin WHERE t.id_admin=? AND t.is_aktif=1 AND a.is_deleted=0 AND a.is_suspended=0 AND a.tanggal_kedaluwarsa>=CURRENT_DATE ORDER BY t.created_at DESC'); $stmt->execute([$tenantId]);
            $rows=$stmt->fetchAll();$result=[];
            foreach($rows as $row){$tent=mapTent($row);$q=db()->prepare('SELECT label_slide AS label,url_foto AS url FROM galeri_tenda WHERE id_tenda=? ORDER BY urutan');$q->execute([$row['id_tenda']]);$tent['gallery']=$q->fetchAll();if(!$tent['gallery']&&$tent['image'])$tent['gallery']=[['label'=>$tent['name'],'url'=>$tent['image']]];$q=db()->prepare('SELECT nama_kelengkapan FROM kelengkapan_tenda WHERE id_tenda=?');$q->execute([$row['id_tenda']]);$tent['checklist']=array_column($q->fetchAll(),'nama_kelengkapan');$result[]=$tent;}
            respond($result);
        }
        $table=$path==='addons'?'addon_perlengkapan':'opsi_pengambilan';
        $stmt=db()->prepare("SELECT * FROM $table WHERE id_admin=? AND is_aktif=1 ORDER BY id_".($path==='addons'?'addon':'opsi'));
        $stmt->execute([$tenantId]); respond($stmt->fetchAll());
    }
    if ($method==='GET' && $path==='store') {
        $user=$_SESSION['user']??null;
        if($user&&($user['role']??'')==='super_admin')respond(['error'=>'Akun Super Admin tidak memiliki profil rental.'],403);
        $tenantId=max(0,(int)($_GET['tenant_id']??(($user&&($user['role']??'')==='mitra')?$user['id']:0)));
        if($tenantId<1)respond(['error'=>'Pilih rental untuk memuat profil toko.'],422);
        $stmt=db()->prepare('SELECT nama_camp AS name,tagline_usaha AS tagline,lokasi_camp AS location,no_whatsapp AS phone,username_instagram AS instagram,rekening_bank AS bank_account FROM akun_admin_mitra WHERE id_admin=? AND is_deleted=0 AND is_suspended=0 AND tanggal_kedaluwarsa>=CURRENT_DATE LIMIT 1');
        $stmt->execute([$tenantId]);$store=$stmt->fetch();if(!$store)respond(['error'=>'Mitra belum dikonfigurasi.'],404);respond($store);
    }
    if ($path==='account/settings' && in_array($method,['GET','PUT'],true)) {
        $user=requireRole('mitra');
        if ($method==='GET') {
            $stmt=db()->prepare('SELECT nama_lengkap AS fullName,nama_camp AS campName,lokasi_camp AS location,alamat_basecamp AS address,username,email,no_whatsapp AS phone,username_instagram AS instagram FROM akun_admin_mitra WHERE id_admin=? LIMIT 1');
            $stmt->execute([(int)$user['id']]);
            $account=$stmt->fetch();
            if(!$account)respond(['error'=>'Data akun tidak ditemukan.'],404);
            try {
                $banks=db()->prepare('SELECT id_rekening AS id,nama_bank AS bankName,nama_pemilik AS accountHolder,nomor_rekening AS accountNumber,is_aktif AS active FROM rekening_admin WHERE id_admin=? ORDER BY id_rekening DESC');
                $banks->execute([(int)$user['id']]);
                respond(['account'=>$account,'bankAccounts'=>$banks->fetchAll(),'bankAccountsReady'=>true]);
            } catch (PDOException $error) {
                if (!isMissingPaymentAccountsTable($error)) throw $error;
                respond(['account'=>$account,'bankAccounts'=>[],'bankAccountsReady'=>false]);
            }
        }
        $map=['fullName'=>'nama_lengkap','campName'=>'nama_camp','location'=>'lokasi_camp','address'=>'alamat_basecamp','email'=>'email','phone'=>'no_whatsapp','instagram'=>'username_instagram'];
        $sets=[];$values=[];
        foreach($map as $key=>$column) if(array_key_exists($key,$data)){$value=trim((string)$data[$key]);if(in_array($key,['fullName','campName','location','address','email','phone'],true)&&$value==='')respond(['error'=>'Nama, rental, lokasi, alamat, email, dan WhatsApp harus diisi.'],422);$sets[]="$column=?";$values[]=$value!==''?$value:null;}
        if(!$sets)respond(['error'=>'Tidak ada perubahan data akun.'],422);
        $email=$data['email']??'';
        if($email!==''&&!filter_var((string)$email,FILTER_VALIDATE_EMAIL))respond(['error'=>'Format email tidak valid.'],422);
        $values[]=(int)$user['id'];
        try { $stmt=db()->prepare('UPDATE akun_admin_mitra SET '.implode(',',$sets).' WHERE id_admin=?');$stmt->execute($values); }
        catch(PDOException $error){if((string)$error->getCode()==='23000')respond(['error'=>'Email tersebut sudah digunakan akun lain.'],409);throw $error;}
        $stmt=db()->prepare('SELECT nama_lengkap AS fullName,nama_camp AS campName,lokasi_camp AS location,alamat_basecamp AS address,username,email,no_whatsapp AS phone,username_instagram AS instagram FROM akun_admin_mitra WHERE id_admin=? LIMIT 1');
        $stmt->execute([(int)$user['id']]);$account=$stmt->fetch();
        $_SESSION['user']=array_merge($user,['name'=>$account['fullName'],'campName'=>$account['campName'],'location'=>$account['location'],'email'=>$account['email']]);
        respond(['account'=>$account]);
    }
    if ($method==='POST' && $path==='account/password') {
        $user=requireRole('mitra');
        $current=(string)($data['currentPassword']??'');$next=(string)($data['newPassword']??'');
        if(strlen($next)<10)respond(['error'=>'Kata sandi baru minimal 10 karakter.'],422);
        $stmt=db()->prepare('SELECT password_hash FROM akun_admin_mitra WHERE id_admin=? LIMIT 1');$stmt->execute([(int)$user['id']]);$hash=$stmt->fetchColumn();
        if(!$hash||!password_verify($current,(string)$hash))respond(['error'=>'Kata sandi saat ini tidak sesuai.'],401);
        db()->prepare('UPDATE akun_admin_mitra SET password_hash=? WHERE id_admin=?')->execute([password_hash($next,PASSWORD_DEFAULT),(int)$user['id']]);
        respond(['ok'=>true]);
    }
    if ($path==='payment-accounts' && $method==='GET') {
        $user=requireRole('mitra');
        requirePaymentAccountsSchema();
        $stmt=db()->prepare('SELECT id_rekening AS id,nama_bank AS bankName,nama_pemilik AS accountHolder,nomor_rekening AS accountNumber,is_aktif AS active FROM rekening_admin WHERE id_admin=? ORDER BY id_rekening DESC');
        $stmt->execute([(int)$user['id']]);respond($stmt->fetchAll());
    }
    if ($path==='payment-accounts' && $method==='POST') {
        $user=requireRole('mitra');
        requirePaymentAccountsSchema();
        $bank=trim((string)($data['bankName']??''));$holder=trim((string)($data['accountHolder']??''));$number=trim((string)($data['accountNumber']??''));
        if($bank===''||$holder===''||$number==='')respond(['error'=>'Nama bank, nama pemilik, dan nomor rekening wajib diisi.'],422);
        $stmt=db()->prepare('INSERT INTO rekening_admin (id_admin,nama_bank,nama_pemilik,nomor_rekening) VALUES (?,?,?,?)');
        $stmt->execute([(int)$user['id'],$bank,$holder,$number]);respond(['id'=>(int)db()->lastInsertId(),'ok'=>true],201);
    }
    if (preg_match('#^payment-accounts/(\d+)$#',$path,$m) && in_array($method,['PATCH','DELETE'],true)) {
        $user=requireRole('mitra');$id=(int)$m[1];
        requirePaymentAccountsSchema();
        if($method==='DELETE'){$stmt=db()->prepare('UPDATE rekening_admin SET is_aktif=0 WHERE id_rekening=? AND id_admin=?');$stmt->execute([$id,(int)$user['id']]);respond(['ok'=>true]);}
        $map=['bankName'=>'nama_bank','accountHolder'=>'nama_pemilik','accountNumber'=>'nomor_rekening'];$sets=[];$values=[];
        foreach($map as $key=>$column)if(array_key_exists($key,$data)){$value=trim((string)$data[$key]);if($value==='')respond(['error'=>'Data rekening tidak boleh kosong.'],422);$sets[]="$column=?";$values[]=$value;}
        if(array_key_exists('active',$data)){$sets[]='is_aktif=?';$values[]=(int)!empty($data['active']);}
        if(!$sets)respond(['error'=>'Tidak ada perubahan rekening.'],422);
        $values[]=$id;$values[]=(int)$user['id'];$stmt=db()->prepare('UPDATE rekening_admin SET '.implode(',',$sets).' WHERE id_rekening=? AND id_admin=?');$stmt->execute($values);respond(['ok'=>true]);
    }
    if ($path === 'tents' && $method === 'POST') {
        $user=requireRole('mitra');
        $name=trim((string)($data['name']??'')); $price=(float)($data['price']??0); $stock=(int)($data['stock']??0);
        if ($name==='' || $price<0 || $stock<1) respond(['error'=>'Nama, harga, dan stok tenda harus valid.'],422);
        $limit=db()->prepare('SELECT kuota_maks_tenda,(SELECT COUNT(*) FROM tenda WHERE id_admin=? AND is_aktif=1) AS current_count FROM akun_admin_mitra WHERE id_admin=?');
        $limit->execute([$user['id'],$user['id']]);$quota=$limit->fetch();
        if(!$quota||(int)$quota['current_count'] >= (int)$quota['kuota_maks_tenda'])respond(['error'=>'Kuota unit tenda akun ini sudah penuh.'],409);
        $imageDataUrls=$data['images_data_urls']??(isset($data['image_data_url'])?[$data['image_data_url']]:[]);
        if(!is_array($imageDataUrls)||count($imageDataUrls)<1||count($imageDataUrls)>4)respond(['error'=>'Unggah minimal satu dan maksimal empat foto tenda.'],422);
        $imageDataUrls=array_values($imageDataUrls);
        foreach($imageDataUrls as $imageDataUrl){
            if(!is_string($imageDataUrl)||!preg_match('#^data:image/(jpeg|png|webp);base64,#',$imageDataUrl))respond(['error'=>'Gunakan foto JPG, PNG, atau WebP.'],422);
            $imageBytes=base64_decode(substr($imageDataUrl,strpos($imageDataUrl,',')+1),true);
            if($imageBytes===false||strlen($imageBytes)>4*1024*1024||@getimagesizefromstring($imageBytes)===false)respond(['error'=>'Setiap foto harus valid dan berukuran maksimal 4 MB.'],422);
        }
        $code='TND-'.strtoupper(bin2hex(random_bytes(6)));
        $pdo=db();
        $pdo->beginTransaction();
        $images=[];
        try {
            foreach($imageDataUrls as $imageDataUrl)$images[]=storeImage($imageDataUrl);
            $image=$images[0];
           $stmt = $pdo->prepare('INSERT INTO tenda (id_admin,kode_tenda,nama_tenda,kategori,kapasitas,harga_per_malam,gambar_utama_url,stok_total,deskripsi) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([(int)$user['id'],$code,$name,trim((string)($data['category']??'Camping')),trim((string)($data['capacity']??'4 Orang')),$price,$image,$stock,trim((string)($data['description']??''))]);
            $tentId=(int)$pdo->lastInsertId();
            $gallery=$pdo->prepare('INSERT INTO galeri_tenda (id_tenda,urutan,label_slide,url_foto,is_utama) VALUES (?,?,?,?,?)');
            foreach($images as $index=>$galleryImage)$gallery->execute([$tentId,$index+1,$index===0?'Foto utama':'Foto '.($index+1),$galleryImage,$index===0?1:0]);
            $pdo->commit();
        } catch(Throwable $error) {
            if($pdo->inTransaction()) $pdo->rollBack();
            foreach($images as $storedImage){
                parse_str((string)parse_url($storedImage,PHP_URL_QUERY),$query);
                if(!empty($query['file']))@unlink(PROJECT_ROOT.'storage/uploads/'.basename((string)$query['file']));
            }
            throw $error;
        }
        respond(['id'=>$tentId,'code'=>$code],201);
    }
    if (preg_match('#^tents/(\d+)$#',$path,$m) && in_array($method,['PATCH','DELETE'],true)) {
        $user=requireRole('mitra'); $id=(int)$m[1];
        if ($method==='DELETE') {
            $pdo=db();
            $pdo->beginTransaction();
            try {
                $tent=$pdo->prepare('SELECT gambar_utama_url FROM tenda WHERE id_tenda=? AND id_admin=? FOR UPDATE');
                $tent->execute([$id,$user['id']]);
                $row=$tent->fetch();
                if(!$row){$pdo->rollBack();respond(['error'=>'Tenda tidak ditemukan.'],404);}
                $open=$pdo->prepare('SELECT 1 FROM detail_pemesanan_tenda d JOIN pemesanan p ON p.id_pemesanan=d.id_pemesanan JOIN referensi_status_pesanan s ON s.kode_status=p.kode_status WHERE d.id_tenda=? AND s.status_akhir=0 LIMIT 1');
                $open->execute([$id]);
                if($open->fetchColumn())throw new DomainException('Tenda masih terkait pesanan yang berjalan. Selesaikan atau batalkan pesanan terlebih dahulu.');
                $history=$pdo->prepare('SELECT 1 FROM detail_pemesanan_tenda WHERE id_tenda=? LIMIT 1');
                $history->execute([$id]);
                if($history->fetchColumn()){
                    $nullable=$pdo->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='detail_pemesanan_tenda' AND COLUMN_NAME='id_tenda'")->fetchColumn();
                    if($nullable!=='YES')throw new DomainException('Jalankan migrasi database/migrations/20261219_delete_tent_history.sql untuk mempertahankan riwayat sebelum menghapus tenda.');
                    $pdo->prepare('UPDATE detail_pemesanan_tenda SET id_tenda=NULL WHERE id_tenda=? AND id_admin=?')->execute([$id,$user['id']]);
                }
                $gallery=$pdo->prepare('SELECT url_foto FROM galeri_tenda WHERE id_tenda=?');
                $gallery->execute([$id]);
                $images=array_unique(array_filter(array_merge([$row['gambar_utama_url']],$gallery->fetchAll(PDO::FETCH_COLUMN))));
                $pdo->prepare('DELETE FROM tenda WHERE id_tenda=? AND id_admin=?')->execute([$id,$user['id']]);
                $pdo->commit();
            } catch(Throwable $error) {
                if($pdo->inTransaction())$pdo->rollBack();
                if($error instanceof DomainException)respond(['error'=>$error->getMessage()],409);
                throw $error;
            }
            $cleanupFailed=false;
            foreach($images as $url){
                if(!preg_match('#^/media\\.php\\?file=([a-f0-9]{40}\\.(?:jpg|png|webp))$#D',(string)$url,$match))continue;
                try {
                    $used=$pdo->prepare('SELECT 1 FROM tenda WHERE gambar_utama_url=? UNION ALL SELECT 1 FROM galeri_tenda WHERE url_foto=? UNION ALL SELECT 1 FROM pembayaran WHERE bukti_transfer_url=? LIMIT 1');
                    $used->execute([$url,$url,$url]);
                    if($used->fetchColumn())continue;
                    $file=PROJECT_ROOT.'storage/uploads/'.$match[1];
                    if(is_file($file)&&!@unlink($file))$cleanupFailed=true;
                } catch(Throwable $error) {$cleanupFailed=true;}
            }
            respond(['ok'=>true,'imageCleanupFailed'=>$cleanupFailed]);
        } else {
            $allowed=['name'=>'nama_tenda','price'=>'harga_per_malam','stock'=>'stok_total','capacity'=>'kapasitas','category'=>'kategori','description'=>'deskripsi','status'=>'status_operasional'];
            $sets=[];$values=[];
            foreach($allowed as $key=>$column) if(array_key_exists($key,$data)){$sets[]="$column=?";$values[]=$data[$key];}
            if(!$sets) respond(['error'=>'Tidak ada perubahan data.'],422);
            $values[]=$id;$values[]=$user['id'];$stmt=db()->prepare('UPDATE tenda SET '.implode(',',$sets).' WHERE id_tenda=? AND id_admin=?');$stmt->execute($values);
        }
        respond(['ok'=>true]);
    }
    if ($method==='POST' && $path==='bookings') {
        $user=$_SESSION['user']??null;
        $manual=$user && ($user['role']??'')==='mitra' && !array_key_exists('tenant_id',$data);
        if ($user && ($user['role']??'')==='super_admin') respond(['error'=>'Akun super admin tidak dapat membuat pesanan.'],403);
        $customerSession=$_SESSION['customer']??null;
        if(!$manual&&(!is_array($customerSession)||empty($customerSession['google_sub'])))respond(['error'=>'Masuk dengan Google sebelum membuat pesanan.'],401);
        if(is_array($customerSession)&&!empty($customerSession['google_sub'])){
            $data['customer']=is_array($data['customer']??null)?$data['customer']:[];
            $data['customer']['email']=(string)($customerSession['email']??'');
            $data['_customer_google_sub']=(string)$customerSession['google_sub'];
        } else {
            unset($data['_customer_google_sub']);
        }
        $tenantId=$manual?(int)$user['id']:max(0,(int)($data['tenant_id']??0));
        if($tenantId<1)respond(['error'=>'Pilih rental sebelum membuat pesanan.'],422);
        try { respond(newBooking($data,$tenantId,$manual),201); }
        catch(DomainException $e){respond(['error'=>$e->getMessage()],409);}
    }
    if ($method==='GET' && $path==='bookings') {
        $user=requireRole('mitra');
        // Checkout date is the automatic end of a rental; admins can also finish it manually.
        $autoComplete=db()->prepare("UPDATE pemesanan SET kode_status='selesai' WHERE id_admin=? AND kode_status='disewakan' AND tanggal_checkout<?");
        $autoComplete->execute([$user['id'],date('Y-m-d')]);
        $stmt=db()->prepare('SELECT * FROM v_ringkasan_pemesanan WHERE id_admin=? ORDER BY created_at DESC');
        $stmt->execute([$user['id']]); $rows=$stmt->fetchAll();
        foreach($rows as &$row){$lines=db()->prepare('SELECT d.nama_tenda_snapshot AS name,d.qty,DATEDIFF(p.tanggal_checkout,p.tanggal_checkin) AS nights,d.harga_kontrak_malam AS price,d.id_tenda AS tentId FROM detail_pemesanan_tenda d JOIN pemesanan p USING(id_pemesanan) WHERE d.id_pemesanan=? UNION ALL SELECT d.nama_addon_snapshot,d.qty,DATEDIFF(p.tanggal_checkout,p.tanggal_checkin),d.harga_kontrak_malam,NULL FROM detail_pemesanan_addon d JOIN pemesanan p USING(id_pemesanan) WHERE d.id_pemesanan=?');$lines->execute([$row['id_pemesanan'],$row['id_pemesanan']]);$row['items']=$lines->fetchAll();$q=db()->prepare('SELECT nominal_bayar,status_verifikasi,nama_metode_snapshot,bukti_transfer_url FROM pembayaran WHERE id_pemesanan=? ORDER BY waktu_bayar');$q->execute([$row['id_pemesanan']]);$row['payments']=$q->fetchAll();$row['proofImage']=null;foreach($row['payments'] as $payment){if($payment['bukti_transfer_url']&&$payment['status_verifikasi']==='menunggu'){$row['proofImage']=$payment['bukti_transfer_url'];break;}}$progress=bookingProgressInfo((string)$row['kode_status']);$row['progressStage']=$progress['stage'];$row['progressLabel']=$progress['label'];$row['id']=(int)$row['id_pemesanan'];$row['createdAt']=$row['created_at'];$row['customerName']=$row['nama_pelanggan'];$row['customerPhone']=$row['no_whatsapp'];$row['checkIn']=$row['tanggal_checkin'];$row['checkOut']=$row['tanggal_checkout'];$row['amountPaid']=array_sum(array_map(static fn($p)=>(float)$p['nominal_bayar'],$row['payments']));$row['status']=$row['nama_status']==='Menunggu Verifikasi'?'Menunggu Verifikasi':($row['nama_status']==='Dikonfirmasi'?'DP Terverifikasi':($row['nama_status']==='Selesai'?'Selesai':$row['nama_status']));$row['paymentMethod']=$row['payments'][0]['nama_metode_snapshot']??'';}
        respond($rows);
    }
    if ($method==='GET' && preg_match('#^booking-status/([A-Za-z0-9-]+)$#',$path,$m)) {
        $autoComplete=db()->prepare("UPDATE pemesanan SET kode_status='selesai' WHERE kode_booking=? AND kode_status='disewakan' AND tanggal_checkout<?");
        $autoComplete->execute([$m[1],date('Y-m-d')]);
        $user=$_SESSION['user']??null;
        $tenantId=max(0,(int)($_GET['tenant_id']??(($user&&($user['role']??'')==='mitra')?$user['id']:0)));
        $sql='SELECT p.kode_booking,p.tanggal_checkin,p.tanggal_checkout,p.kode_status,s.nama_status,pl.nama_lengkap,pl.no_whatsapp,pl.email,v.total_tagihan,v.jumlah_dibayar_valid,v.sisa_pembayaran FROM pemesanan p JOIN pelanggan pl USING(id_pelanggan) JOIN referensi_status_pesanan s USING(kode_status) JOIN v_ringkasan_pemesanan v USING(id_pemesanan) WHERE p.kode_booking=?';
        if($tenantId>0)$sql.=' AND p.id_admin=?';
        $sql.=' LIMIT 1';
        $stmt=db()->prepare($sql);
        $stmt->execute($tenantId>0?[$m[1],$tenantId]:[$m[1]]);
        $row=$stmt->fetch();if(!$row)respond(['error'=>'Kode booking tidak ditemukan.'],404);$progress=bookingProgressInfo((string)$row['kode_status']);$row['progress_stage']=$progress['stage'];$row['progress_label']=$progress['label'];respond($row);
    }
    if (preg_match('#^bookings/(\d+)/(verify-payment|mark-paid|reject-payment|mark-ready|mark-rented|complete)$#',$path,$m) && $method==='POST') {
        $user=requireRole('mitra'); $orderId=(int)$m[1];
        if($m[2]==='verify-payment'){
            $stmt=db()->prepare("UPDATE pembayaran pb JOIN pemesanan p ON p.id_pemesanan=pb.id_pemesanan SET pb.status_verifikasi='terverifikasi',pb.waktu_verifikasi=NOW(),p.kode_status=CASE WHEN p.kode_status='menunggu_verifikasi' THEN 'dikonfirmasi' ELSE p.kode_status END WHERE p.id_pemesanan=? AND p.id_admin=? AND pb.status_verifikasi='menunggu'");
            $stmt->execute([$orderId,$user['id']]);
            if($stmt->rowCount()===0)respond(['error'=>'Tidak ada pembayaran menunggu verifikasi untuk pesanan ini.'],409);
        }elseif($m[2]==='reject-payment'){
            $stmt=db()->prepare("UPDATE pembayaran pb JOIN pemesanan p ON p.id_pemesanan=pb.id_pemesanan SET pb.status_verifikasi='ditolak',pb.waktu_verifikasi=NOW(),p.kode_status='dibatalkan' WHERE p.id_pemesanan=? AND p.id_admin=? AND p.kode_status='menunggu_verifikasi' AND pb.status_verifikasi='menunggu'");
            $stmt->execute([$orderId,$user['id']]);
            if($stmt->rowCount()===0)respond(['error'=>'Pembayaran tidak dapat ditolak. Pesanan mungkin sudah diproses.'],409);
        }elseif($m[2]==='mark-paid'){
            $stmt=db()->prepare('SELECT total_tagihan,jumlah_dibayar_valid FROM v_ringkasan_pemesanan WHERE id_pemesanan=? AND id_admin=?');$stmt->execute([$orderId,$user['id']]);$bill=$stmt->fetch();
            if(!$bill)respond(['error'=>'Pesanan tidak ditemukan.'],404);
            $pending=db()->prepare("SELECT COUNT(*) FROM pembayaran WHERE id_pemesanan=? AND status_verifikasi='menunggu'");$pending->execute([$orderId]);if((int)$pending->fetchColumn()>0)respond(['error'=>'Verifikasi bukti transfer sebelum mencatat pelunasan.'],409);
            $remaining=max(0,(float)$bill['total_tagihan']-(float)$bill['jumlah_dibayar_valid']);
            if($remaining>0){$insert=db()->prepare("INSERT INTO pembayaran (id_pemesanan,jenis_transaksi,metode_pembayaran,nama_metode_snapshot,nominal_bayar,status_verifikasi,waktu_verifikasi) VALUES (?,'pelunasan','tunai','Tunai di Basecamp',?,'terverifikasi',NOW())");$insert->execute([$orderId,$remaining]);}
        }elseif($m[2]==='mark-ready'){
            $stmt=db()->prepare("UPDATE pemesanan SET kode_status='siap_diambil' WHERE id_pemesanan=? AND id_admin=? AND kode_status='dikonfirmasi'");
            $stmt->execute([$orderId,$user['id']]);
            if($stmt->rowCount()===0)respond(['error'=>'Pesanan harus sudah diverifikasi DP sebelum unit ditandai siap.'],409);
        }elseif($m[2]==='mark-rented'){
            $rentedStatusExists=db()->query("SELECT 1 FROM referensi_status_pesanan WHERE kode_status='disewakan'")->fetchColumn();
            if(!$rentedStatusExists)respond(['error'=>'Status Disewakan belum tersedia di database. Jalankan database/migrations/20261218_rental_lifecycle.sql terlebih dahulu.'],503);
            $stmt=db()->prepare("UPDATE pemesanan SET kode_status='disewakan' WHERE id_pemesanan=? AND id_admin=? AND kode_status='siap_diambil'");
            $stmt->execute([$orderId,$user['id']]);
            if($stmt->rowCount()===0){$current=db()->prepare('SELECT kode_status FROM pemesanan WHERE id_pemesanan=? AND id_admin=?');$current->execute([$orderId,$user['id']]);$status=$current->fetchColumn();if($status==='disewakan')respond(['ok'=>true,'alreadyUpdated'=>true]);respond(['error'=>'Pesanan harus berstatus Unit Siap sebelum ditandai Disewakan.'],409);}
        }else{
            $pdo=db();$pdo->beginTransaction();
            try{
                $stmt=$pdo->prepare('SELECT kode_status FROM pemesanan WHERE id_pemesanan=? AND id_admin=? FOR UPDATE');$stmt->execute([$orderId,$user['id']]);$orderStatus=$stmt->fetchColumn();
                if($orderStatus==='selesai'){$pdo->commit();respond(['ok'=>true,'alreadyUpdated'=>true]);}
                if($orderStatus!=='disewakan')throw new DomainException('Tenda harus berstatus Disewakan sebelum dikembalikan.');
                $update=$pdo->prepare("UPDATE pemesanan SET kode_status='selesai' WHERE id_pemesanan=? AND id_admin=? AND kode_status='disewakan'");$update->execute([$orderId,$user['id']]);
                if($update->rowCount()===0)throw new DomainException('Status pesanan berubah. Muat ulang data lalu coba lagi.');
                $pdo->commit();
            }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();if($error instanceof DomainException)respond(['error'=>$error->getMessage()],409);throw $error;}
        }
        respond(['ok'=>true]);
    }
    if ($method==='GET' && $path==='accounts') {
        requireRole('super_admin'); $rows=db()->query('SELECT a.id_admin,a.kode_admin,a.nama_lengkap,a.nama_camp,a.lokasi_camp,a.username,a.email,a.no_whatsapp,a.kuota_maks_tenda,a.is_suspended,a.is_deleted,a.tanggal_dibuat,a.tanggal_kedaluwarsa,(SELECT COUNT(*) FROM tenda t WHERE t.id_admin=a.id_admin AND t.is_aktif=1) AS active_tents FROM akun_admin_mitra a ORDER BY a.id_admin DESC')->fetchAll();
        respond(array_map(static fn($r)=>['id'=>(int)$r['id_admin'],'code'=>$r['kode_admin'],'fullName'=>$r['nama_lengkap'],'campName'=>$r['nama_camp'],'location'=>$r['lokasi_camp'],'username'=>$r['username'],'email'=>$r['email'],'phone'=>$r['no_whatsapp'],'maxTents'=>(int)$r['kuota_maks_tenda'],'activeTents'=>(int)$r['active_tents'],'createdAt'=>$r['tanggal_dibuat'],'expiresAt'=>$r['tanggal_kedaluwarsa'],'isSuspended'=>(bool)$r['is_suspended'],'isDeleted'=>(bool)$r['is_deleted']],$rows));
    }
    if ($path==='accounts' && $method==='POST') {
        requireRole('super_admin');
        $required=['fullName','campName','username','email','phone','password'];foreach($required as $key)if(trim((string)($data[$key]??''))==='')respond(['error'=>"Kolom $key wajib diisi."],422);
        if(strlen((string)$data['password'])<10)respond(['error'=>'Kata sandi minimal 10 karakter.'],422);
        $duration=max(1,(int)($data['duration']??30));$start=new DateTimeImmutable('today');$expiry=$start->modify("+$duration days");
        $code='ADM-'.strtoupper(bin2hex(random_bytes(3)));
        $pdo=db();$pdo->beginTransaction();
        try {
            $stmt=$pdo->prepare('INSERT INTO akun_admin_mitra (kode_admin,nama_lengkap,nama_camp,lokasi_camp,alamat_basecamp,username,email,password_hash,no_whatsapp,kuota_maks_tenda,tanggal_dibuat,tanggal_kedaluwarsa) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$code,$data['fullName'],$data['campName'],$data['location']??'Alahan Panjang',$data['address']??($data['location']??'Alahan Panjang'),$data['username'],$data['email'],password_hash($data['password'],PASSWORD_DEFAULT),$data['phone'],max(1,(int)($data['maxTents']??20)),$start->format('Y-m-d'),$expiry->format('Y-m-d')]);
            $newTenantId=(int)$pdo->lastInsertId();
            $options=$pdo->prepare('INSERT INTO opsi_pengambilan (id_admin,kode_opsi,nama_opsi,biaya_tambahan) VALUES (?,?,?,?)');
            $options->execute([$newTenantId,'basecamp','Ambil di Basecamp (Gratis)',0]);$options->execute([$newTenantId,'antar','Antar ke lokasi pilihan',20000]);
            $addons=$pdo->prepare('INSERT INTO addon_perlengkapan (id_admin,kode_addon,nama_addon,harga_per_malam,stok_total) VALUES (?,?,?,?,20)');
            $addons->execute([$newTenantId,'ADD-MAT','Matras Spons',10000]);$addons->execute([$newTenantId,'ADD-SB','Sleeping Bag',15000]);$addons->execute([$newTenantId,'ADD-KOM','Kompor Portable + Gas',25000]);
            $pdo->commit();
        } catch(Throwable $e) {
            if($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        respond(['id'=>$newTenantId,'code'=>$code],201);
    }
    if (preg_match('#^accounts/(\d+)(?:/(extend|suspend))?$#',$path,$m) && in_array($method,['PATCH','DELETE','POST'],true)) {
        requireRole('super_admin');$id=(int)$m[1];$action=$m[2]??'';
        if($method==='DELETE'){
            $pdo=db();
            $pdo->beginTransaction();
            try {
                $account=$pdo->prepare('SELECT id_admin FROM akun_admin_mitra WHERE id_admin=? FOR UPDATE');
                $account->execute([$id]);
                if(!$account->fetchColumn()){
                    $pdo->rollBack();
                    respond(['error'=>'Akun tidak ditemukan.'],404);
                }

                $bookings=$pdo->prepare('SELECT COUNT(*) FROM pemesanan WHERE id_admin=?');
                $bookings->execute([$id]);
                if((int)$bookings->fetchColumn()>0){
                    throw new DomainException('Akun memiliki riwayat pemesanan, sehingga tidak dapat dihapus permanen. Nonaktifkan akun agar riwayat transaksi tetap utuh.');
                }

                $pdo->prepare('DELETE FROM riwayat_perpanjangan_akun WHERE id_admin=?')->execute([$id]);
                $pdo->prepare('DELETE FROM tenda WHERE id_admin=?')->execute([$id]);
                $pdo->prepare('DELETE FROM addon_perlengkapan WHERE id_admin=?')->execute([$id]);
                $pdo->prepare('DELETE FROM opsi_pengambilan WHERE id_admin=?')->execute([$id]);
                $pdo->prepare('DELETE FROM akun_admin_mitra WHERE id_admin=?')->execute([$id]);
                $pdo->commit();
            } catch(Throwable $e) {
                if($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
        elseif($action==='extend'){$duration=max(1,(int)($data['duration']??30));$pdo=db();$pdo->beginTransaction();try{$q=$pdo->prepare('SELECT tanggal_kedaluwarsa FROM akun_admin_mitra WHERE id_admin=? FOR UPDATE');$q->execute([$id]);$old=$q->fetchColumn();if(!$old)respond(['error'=>'Akun tidak ditemukan.'],404);$from=max(new DateTimeImmutable('today'),new DateTimeImmutable($old));$to=$from->modify("+$duration days");$pdo->prepare('UPDATE akun_admin_mitra SET tanggal_kedaluwarsa=?,is_suspended=0 WHERE id_admin=?')->execute([$to->format('Y-m-d'),$id]);$pdo->prepare("INSERT INTO riwayat_perpanjangan_akun (id_admin,id_super_admin,nilai_durasi,satuan_durasi,kedaluwarsa_sebelum,kedaluwarsa_sesudah) VALUES (?,(SELECT id_super_admin FROM super_admin WHERE username=?),?,'hari',?,?)")->execute([$id,$_SESSION['user']['username'],$duration,$old,$to->format('Y-m-d')]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
        elseif($action==='suspend'){$stmt=db()->prepare('UPDATE akun_admin_mitra SET is_suspended=? WHERE id_admin=?');$stmt->execute([(int)!empty($data['isSuspended']),$id]);}
        else{$map=['fullName'=>'nama_lengkap','campName'=>'nama_camp','location'=>'lokasi_camp','username'=>'username','email'=>'email','phone'=>'no_whatsapp','maxTents'=>'kuota_maks_tenda'];$sets=[];$values=[];foreach($map as $key=>$col)if(array_key_exists($key,$data)){$sets[]="$col=?";$values[]=$data[$key];}if(!empty($data['password'])){$sets[]='password_hash=?';$values[]=password_hash($data['password'],PASSWORD_DEFAULT);}if(!$sets)respond(['error'=>'Tidak ada perubahan data.'],422);$values[]=$id;$stmt=db()->prepare('UPDATE akun_admin_mitra SET '.implode(',',$sets).' WHERE id_admin=?');$stmt->execute($values);}
        respond(['ok'=>true]);
    }
    respond(['error'=>'Endpoint tidak ditemukan.'],404);
} catch (DomainException $e) {
    respond(['error'=>$e->getMessage()],409);
} catch (PDOException $e) {
    if (getenv('APP_ENV')==='development') error_log($e->__toString());
    $status=$e->getCode()==='23000'?409:500;
    respond(['error'=>$status===409?'Data bertabrakan dengan data yang sudah ada.':'Terjadi kesalahan server atau koneksi database.'], $status);
} catch (Throwable $e) {
    if (getenv('APP_ENV')==='development') error_log($e->__toString());
    respond(['error'=>'Terjadi kesalahan saat memproses permintaan.'],500);
}
