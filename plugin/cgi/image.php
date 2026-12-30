<?php
if(isset($_GET['probe'])&&$_GET['probe']==='1'){header('Content-Type: text/plain');header('Cache-Control: no-store');echo 'duplex-image-ready';exit;}
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);set_time_limit(12);
$root=dirname(dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');if($base===''&&preg_match('~^(.*)/flashdata/plugins/~',$root,$m)){$base=$m[1];putenv('FS_PREFIX='.$base);}
require_once $root.'/lib/helpers.php';require_once $root.'/lib/compat.php';require_once $root.'/lib/metadata.php';require_once $root.'/lib/a2_images.php';
$file=CbmlA2Images::render(cbml_get($_GET,'i',''));
if(!$file){
    $original=CbmlA2Images::fallback(cbml_get($_GET,'i',''));
    if(preg_match('~^https?://~i',$original)){
        DuplexLog::limited('IMAGE_FALLBACK_ORIGINAL');header('Cache-Control: no-store');header('Location: '.$original,true,302);exit;
    }
    if($original!==''&&is_file($original)){
        $size=@getimagesize($original);
        if($size&&!empty($size['mime'])&&strpos($size['mime'],'image/')===0){
            DuplexLog::limited('IMAGE_FALLBACK_ORIGINAL');header('Content-Type: '.$size['mime']);header('Content-Length: '.filesize($original));header('Cache-Control: no-store');readfile($original);exit;
        }
    }
    DuplexLog::limited('IMAGE_FALLBACK_UNAVAILABLE');header('Status: 404 Not Found');header('Cache-Control: no-store');exit;
}
header('Content-Type: image/png');header('Content-Length: '.filesize($file));header('Cache-Control: public, max-age=604800');header('X-Content-Type-Options: nosniff');readfile($file);
