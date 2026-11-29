<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/src/bootstrap.php';
$name=basename((string)($_GET['file']??''));
if(!preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/',$name)) {http_response_code(404);exit;}
$path=PROJECT_ROOT.'storage/uploads/'.$name;
if(!is_file($path)){http_response_code(404);exit;}
$type=match(pathinfo($path,PATHINFO_EXTENSION)){'jpg'=>'image/jpeg','png'=>'image/png',default=>'image/webp'};
header('Content-Type: '.$type);header('X-Content-Type-Options: nosniff');header('Cache-Control: public, max-age=86400');readfile($path);
