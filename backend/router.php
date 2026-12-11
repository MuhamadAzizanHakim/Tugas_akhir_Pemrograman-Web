<?php
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
if(str_starts_with($path,'/api/v1')){require __DIR__.'/../public/api/index.php';return true;}
$file=__DIR__.'/../public'.$path;
if($path!=='/'&&is_file($file))return false;
if(str_ends_with($path,'/')&&is_file(rtrim($file,'/').'/index.html')){$index=rtrim($file,'/').'/index.html';header('Content-Type: text/html; charset=utf-8');readfile($index);return true;}
if($path==='/'){$file=__DIR__.'/../public/index.html';if(is_file($file)){header('Content-Type: text/html; charset=utf-8');readfile($file);return true;}}
http_response_code(404);echo 'Not Found';return true;
