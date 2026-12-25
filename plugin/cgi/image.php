<?php
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);set_time_limit(12);
$root=dirname(dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');if($base===''&&preg_match('~^(.*)/flashdata/plugins/~',$root,$m)){$base=$m[1];putenv('FS_PREFIX='.$base);}
require_once $root.'/lib/helpers.php';require_once $root.'/lib/compat.php';require_once $root.'/lib/metadata.php';require_once $root.'/lib/a2_images.php';
$file=CbmlA2Images::render(cbml_get($_GET,'i',''));
if(!$file){header('Status: 404 Not Found');header('Cache-Control: no-store');exit;}
header('Content-Type: image/png');header('Content-Length: '.filesize($file));header('Cache-Control: public, max-age=604800');header('X-Content-Type-Options: nosniff');readfile($file);
