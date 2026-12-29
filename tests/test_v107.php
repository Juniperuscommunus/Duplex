<?php
error_reporting(E_ALL);$plugin=$argv[1];$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex107-'.getmypid();putenv('FS_PREFIX='.$base);require $plugin.'/lib/ui_bootstrap.php';$checks=0;
function ok107($v,$label){if(!$v)throw new Exception('FAIL '.$label);$GLOBALS['checks']++;}
$series=array('is_series'=>true,'seasons'=>array(array('number'=>0,'episodes'=>array(array('number'=>1))),array('number'=>2,'episodes'=>array(array('number'=>8),array('number'=>3))),array('number'=>1,'episodes'=>array(array('number'=>4),array('number'=>2)))));
$target=DuplexPlayback::target($series,array());
ok107(!empty($target['initial']),'initial launch intent is distinct from resume and manual playback');
foreach(array('collection','linked-folder','online-service','future-service','similar','actor','director','writer')as$origin){
    $callback=array('handler_string_id'=>'plugin_handle_user_input','plugin_name'=>'shell_ext','params'=>array('control_id'=>'play_online','sup_id'=>$origin,'s'=>-1,'e'=>-1,'ignore_play_action'=>true));
    $supplier=array('handler_string_id'=>'plugin_handle_user_input','plugin_name'=>'supplier-'.$origin,'params'=>array('callback_action'=>json_encode($callback),'supplier_id'=>$origin));
    $result=DuplexPlayback::decorate($supplier,$target);$returned=json_decode($result['params']['callback_action'],true);
    ok107($returned['params']['s']===1&&$returned['params']['e']===2&&$returned['params']['play_default_directly']===1,'concrete start survives supplier discovery: '.$origin);
    ok107($returned['plugin_name']==='shell_ext'&&$result['plugin_name']==='supplier-'.$origin&&$returned['params']['sup_id']===$origin,'supplier namespace preserved: '.$origin);
    ok107(isset($returned['params']['duplex_resume']),'launch intent survives JSON callback: '.$origin);
}
class Source107 {function get_seasons($online,$id){return null;}function get_season_episodes($s,$online,$id){return array(9=>'ninth',3=>'third');}}
ok107(DuplexPlayback::sourceStart(new Source107(),true,'future')===array(-1,3),'episode-only catalogue has a concrete start');
$manual=DuplexPlayback::target($series,array(),0,1);ok107($manual['season']===0&&$manual['episode']===1,'manual specials unchanged');
ok107(empty($manual['initial']),'manual episode never replaced by first available');
$progress=DuplexPlayback::target($series,array('all'=>(object)array('s'=>1,'e'=>2,'pos'=>990,'len'=>1000)));ok107($progress['season']===1&&$progress['episode']===4&&$progress['position']===0,'98 percent advances inside season first');
$progress=DuplexPlayback::target($series,array('all'=>(object)array('s'=>1,'e'=>4,'pos'=>990,'len'=>1000)));ok107($progress['season']===2&&$progress['episode']===3,'season boundary uses real next episode');
$dir=$base.'/flashdata/plugins_data/duplex/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
// Local composition/CGI tests were retired with that implementation; see test_melange.php.
require $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);echo "Version 1.0.7: $checks focused checks passed\n";
