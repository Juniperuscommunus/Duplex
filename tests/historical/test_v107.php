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
$card=array('bg'=>array('https://example.test/background.jpg'),'logo'=>'https://example.test/title.png');$spec=DuplexArtworkScene::spec($card);$path=DuplexArtworkScene::path($dir,$spec);
ok107(DuplexArtworkScene::backgroundTransport('https://image.tmdb.org/t/p/original/frame.jpg')==='https://image.tmdb.org/t/p/w1920/frame.jpg','cold fanart download is limited to the display resolution');
ok107(DuplexArtworkScene::backgroundTransport('https://image.tmdb.org/t/p/w1280/frame.jpg')==='https://image.tmdb.org/t/p/w1280/frame.jpg','an already smaller rendition is not enlarged on the network');
ok107(DuplexArtworkScene::backgroundTransport('https://example.test/original/frame.jpg')==='https://example.test/original/frame.jpg','foreign providers retain their URL semantics');
CbmlA2Images::$enabled=true;$url=DuplexArtworkScene::request($dir,$card);
ok107(strpos($url,'/cgi-bin/plugins/duplex/card?c=')!==false,'first selection already has a stable prepared-image endpoint');
ok107(DuplexArtworkScene::ready($dir,$card)==='','unprepared artwork never blocks navigation');
file_put_contents($path,str_repeat('x',256));ok107(DuplexArtworkScene::ready($dir,$card)==='file://'.$path,'prepared immutable scene used immediately');
ok107(DuplexArtworkScene::request($dir,$card)===$url,'URL does not change when background preparation finishes');
$mixed=$card;$mixed['bg']=array($url,$card['bg'][0]);$clean=DuplexArtwork::select($dir,$mixed);ok107($clean['bg']===$card['bg'],'prepared presentation URL never becomes compositor input');
ok107(DuplexArtworkScene::render($dir,'../invalid')==='','image endpoint rejects path traversal');
$changed=$card;$changed['logo']='https://example.test/other.png';ok107(DuplexArtworkScene::path($dir,DuplexArtworkScene::spec($changed))!==$path,'different title cannot reuse old scene');
$changed=$card;$changed['bg']=array('https://example.test/other.jpg');ok107(DuplexArtworkScene::ready($dir,$changed)==='','different fanart cannot reuse old title scene');
CbmlStore::write($path.'.fail',array('until'=>time()+30,'background'=>'file:///outside/cache.jpg'));
ok107(DuplexArtworkScene::request($dir,$card)==='','failed scene does not issue repeated image requests');
$fallback=DuplexArtworkScene::fallback($dir,$card);ok107($fallback['url']==='gui_skin://images/bg.jpg','failure cannot expose an arbitrary local file');
ok107(DuplexArtworkScene::failed($dir,$changed)===array(),'a failed old selection cannot suppress a different title');
CbmlStore::write($path.'.fail',array('until'=>time()-1));ok107(DuplexArtworkScene::request($dir,$card)===$url,'expired failure can retry the same immutable URL');
require $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);echo "Version 1.0.7: $checks focused checks passed\n";
