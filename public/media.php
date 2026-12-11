<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/src/bootstrap.php';

session_name('teduhalam_session');
$isHttps=isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!==''&&strtolower((string)$_SERVER['HTTPS'])!=='off';
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Strict','path'=>'/']);
session_start();

$name=basename((string)($_GET['file']??''));
if(!preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/',$name)) {http_response_code(404);exit;}
$url='/media.php?file='.rawurlencode($name);
$pdo=db();
$public=$pdo->prepare('SELECT 1 FROM tenda WHERE gambar_utama_url=? UNION SELECT 1 FROM galeri_tenda WHERE url_foto=? LIMIT 1');
$public->execute([$url,$url]);
$isPublic=(bool)$public->fetchColumn();
if(!$isPublic) {
    $user=$_SESSION['user']??null;
    if(!$user||($user['role']??'')!=='mitra') {http_response_code(404);exit;}
    $private=$pdo->prepare('SELECT 1 FROM pembayaran pb JOIN pemesanan p ON p.id_pemesanan=pb.id_pemesanan WHERE pb.bukti_transfer_url=? AND p.id_admin=? LIMIT 1');
    $private->execute([$url,(int)$user['id']]);
    if(!$private->fetchColumn()) {http_response_code(404);exit;}
}
$path=PROJECT_ROOT.'storage/uploads/'.$name;
if(!is_file($path)){http_response_code(404);exit;}
$type=match(pathinfo($path,PATHINFO_EXTENSION)){'jpg'=>'image/jpeg','png'=>'image/png',default=>'image/webp'};
header('Content-Type: '.$type);header('X-Content-Type-Options: nosniff');header('Cache-Control: '.($isPublic?'public, max-age=86400':'private, no-store'));readfile($path);
