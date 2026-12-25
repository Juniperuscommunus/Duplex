<?php
// Warm public metadata using the private per-device key.
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);set_time_limit(35);
$root=dirname(dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');$data=$base.'/flashdata/plugins_data/duplex';
require_once $root.'/lib/storage.php';$state=DuplexStore::read($data.'/state.json');if(empty($state['enabled']))exit;
define('DUPLEX_REQUIRE_ENABLED',true);
require_once $root.'/lib/helpers.php';require_once $root.'/lib/compat.php';require_once $root.'/lib/match.php';require_once $root.'/lib/metadata.php';require_once $root.'/lib/a2_extra.php';
$path=getenv('CBML_A2_CARD');$prefix=$data.'/a2/';
if(strpos($path,$prefix)!==0||!preg_match('~^000000000001/[0-9]{1,12}\\.json$~D',substr($path,strlen($prefix))))exit;
$lock=@fopen($path.'.warm-lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit;
try{$card=CbmlStore::read($path);$dir=dirname($path);if($card&&CbmlA2Extra::key($dir)){CbmlA2Extra::details($dir,$card);CbmlA2Extra::reviews($dir,$card,true);CbmlA2Extra::facts($dir,$card,true);CbmlA2Extra::videos($dir,$card,true);}CbmlStore::write($path.'.warm14',array('until'=>time()+1800));}catch(Exception $e){}
flock($lock,LOCK_UN);fclose($lock);
