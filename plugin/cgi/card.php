<?php
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);set_time_limit(15);
$root=dirname(dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');
if($base===''&&preg_match('~^(.*)/flashdata/plugins/~',$root,$m)){ $base=$m[1];putenv('FS_PREFIX='.$base); }
require_once $root.'/lib/ui_bootstrap.php';
$file=DuplexArtworkScene::render($base.'/flashdata/plugins_data/duplex/a2/'.DuplexNative::SCOPE,cbml_get($_GET,'c',''));
if(!$file){header('Status: 503 Service Unavailable');header('Cache-Control: no-store');header('Content-Type: application/json');echo '{"error":"artwork_unavailable"}';exit;}
header('Content-Type: image/jpeg');header('Content-Length: '.filesize($file));
header('Cache-Control: public, max-age=31536000, immutable');header('X-Content-Type-Options: nosniff');readfile($file);
