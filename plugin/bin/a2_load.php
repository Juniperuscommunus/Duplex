<?php
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);set_time_limit(90);
$root=dirname(dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');$data=$base.'/flashdata/plugins_data/duplex';
$path=getenv('CBML_A2_CARD');$mode=getenv('CBML_A2_MODE');$job=getenv('CBML_A2_JOB');$prefix=$data.'/a2/';
if(strpos($path,$prefix)!==0||!preg_match('~^([a-f0-9]{12})/([0-9]{1,12})\.json$~D',substr($path,strlen($prefix)),$m)||$m[1]!=='000000000001'||!in_array($mode,array('native','kp','sheet','banner','artwork','images','reviews','editor','tmdb','neighbors'),true)||!preg_match('/^[a-f0-9]{20}$/D',$job))exit;
require_once $root.'/lib/storage.php';$state=DuplexStore::read($data.'/state.json');if(empty($state['enabled']))exit;
define('DUPLEX_REQUIRE_ENABLED',true);require_once $root.'/lib/ui_bootstrap.php';require_once $root.'/lib/native_metadata.php';
if($mode==='images')set_time_limit(240);
try{CbmlA2Load::run($base,$data,new DuplexApi(),$m[2],$mode,$job);}catch(Exception $e){}
