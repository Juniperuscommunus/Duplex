<?php
error_reporting(E_ALL);$plugin=$argv[1];$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex106-'.getmypid();putenv('FS_PREFIX='.$base);require $plugin.'/lib/ui_bootstrap.php';$checks=0;
function ok106($ok,$label){if(!$ok)throw new Exception('FAIL '.$label);$GLOBALS['checks']++;}
$s=array('is_series'=>true,'seasons'=>array(array('number'=>0,'episodes'=>array(array('number'=>1))),array('number'=>3,'episodes'=>array(array('number'=>2))),array('number'=>1,'episodes'=>array(array('number'=>7),array('number'=>2)))));
$t=DuplexPlayback::target($s,array());ok106($t['season']===1&&$t['episode']===2&&$t['position']===0,'unwatched uses first REAL regular episode, not specials or array position');
$t=DuplexPlayback::target($s,array(),0,1);ok106($t['season']===0&&$t['episode']===1,'manual specials preserved');
$t=DuplexPlayback::target(array('is_series'=>true,'seasons'=>array()),array());ok106($t['episode']===-1,'unknown episodes never fabricated');
$t=DuplexPlayback::target($s,array('all'=>(object)array('s'=>1,'e'=>7,'pos'=>990,'len'=>1000)));ok106($t['season']===3&&$t['episode']===2&&$t['advanced'],'non-contiguous next season uses actual episode');
$t=DuplexPlayback::target($s,array('all'=>(object)array('s'=>1,'e'=>2,'pos'=>980,'len'=>1000)));ok106(!$t['advanced']&&$t['position']===980,'98 percent unchanged');
$dir=$base.'/flashdata/plugins_data/duplex/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
CbmlA2Source::$imageTransport=function($u){throw new Exception('foreground image download');};CbmlA2Source::$metadataTransport=function($u,$ms){throw new Exception('foreground metadata request');};DuplexTmdb::$transport=function($p,$q){throw new Exception('foreground TMDb');};
$id=str_repeat('a',24);$u='https://image.tmdb.org/t/p/w780/uncached106.png';$c=array('_native_id'=>$id,'name'=>'Fixture','logo'=>'','is_series'=>false);
$start=microtime(true);$r=DuplexArtwork::select($dir,$c,array('imgLogo'=>array('ru'=>$u)));ok106($r['logo']===$u&&microtime(true)-$start<.2,'uncached native URL returned on first paint without download');
$again=DuplexArtwork::select($dir,$c);ok106($again['logo']===$u,'raw title survives empty metadata on return');
$r=DuplexArtwork::select($dir,array('_native_id'=>$id,'logo'=>'https://image.tmdb.org/t/p/w780/lower.png','_logo_source'=>'tmdb'));ok106($r['logo']===$u&&$r['_logo_source']==='dune','lower provider cannot overwrite native URL');
$ready=$dir.'/logo-'.sha1($u).'.png';file_put_contents($ready,file_get_contents($plugin.'/a2/imdb.png'));
$r=DuplexArtwork::select($dir,$c);ok106($r['logo']==='file://'.$ready,'downloaded image reuses local file');
$r=DuplexArtwork::select($dir,$c,array('imgLogo'=>array('ru'=>'https://image.tmdb.org/t/p/w780/pending106.png')));ok106($r['logo']==='file://'.$ready,'pending replacement cannot erase ready title');
$r=DuplexArtwork::select($dir,array('_native_id'=>'duplex-tmdb-tv-123','logo'=>'https://image.tmdb.org/t/p/w780/tv.png','_logo_source'=>'tmdb'));ok106($r['logo']!==$u,'external namespace remains isolated');
$cid=DuplexNative::remember($id,DuplexNative::movieURL($id),array('name'=>'Fixture'));$a=new CbmlA2($base.'/flashdata/plugins_data/duplex',DuplexNative::SCOPE,'a2v19:'.$cid);$a->card=array_merge($c,array('logo'=>$u,'line'=>'','ratings'=>'','desc'=>'','director'=>'','names'=>'','tech'=>array(),'cast'=>array()));$nodes=$a->headerNodes();ok106($nodes[0]['kind']==='image'&&$nodes[0]['specific_def']['keep_aspect_ratio'],'card uses unified title and retains proportions');
$choice=array('handler_string_id'=>'plugin_handle_user_input','params'=>array('control_id'=>'play_online'));$t=DuplexPlayback::target($s,array());$act=DuplexPlayback::applyChoice($choice,$t);ok106($act['params']['s']===1&&$act['params']['e']===2&&$act['params']['play_default_directly']===1,'automatic source gets concrete initial episode');
class Source106 {function get_seasons($online,$id){return array(0,3,1);}function get_season_episodes($s,$online,$id){return $s==1?array(5=>'fifth',2=>'second'):array(1=>'first');}}
$st=DuplexPlayback::sourceStart(new Source106(),true,'supplier');ok106($st===array(1,2),'source discovery uses sorted real episode numbers');
$index=DuplexNative::data().'/native-index.json';$hash=sha1_file($index);DuplexNative::remember($id,DuplexNative::movieURL($id),array('name'=>'Updated'));ok106(sha1_file($index)===$hash&&cbml_get(cbml_get(DuplexNative::entry($cid),'seed'),'name')==='Updated','selection update leaves bulk registry untouched');
require $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);echo "Version 1.0.6: $checks focused checks passed\n";
