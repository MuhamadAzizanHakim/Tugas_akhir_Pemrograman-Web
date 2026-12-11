<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$username=trim((string)(getenv('ADMIN_USERNAME')?:readline('Username super admin: ')));
$email=trim((string)(getenv('ADMIN_EMAIL')?:readline('Email super admin: ')));
$name=trim((string)(getenv('ADMIN_NAME')?:readline('Nama lengkap: ')));
$password=(string)(getenv('ADMIN_PASSWORD')?:readline('Kata sandi (min. 12 karakter): '));
if($username===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||$name===''||strlen($password)<12){fwrite(STDERR,"Data tidak valid. Kata sandi harus minimal 12 karakter.\n");exit(1);}
$stmt=db()->prepare('INSERT INTO super_admin (nama_lengkap,username,email,password_hash) VALUES (?,?,?,?)');
$stmt->execute([$name,$username,$email,password_hash($password,PASSWORD_DEFAULT)]);
fwrite(STDOUT,"Akun super admin berhasil dibuat.\n");
