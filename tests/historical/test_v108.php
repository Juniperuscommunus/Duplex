<?php
error_reporting(E_ALL);$plugin=$argv[1];$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex108-'.getmypid();putenv('FS_PREFIX='.$base);require $plugin.'/lib/ui_bootstrap.php';$checks=0;
function ok108($v,$label){if(!$v)throw new Exception('FAIL '.$label);$GLOBALS['checks']++;}
$dir=$base.'/flashdata/plugins_data/duplex/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
$card=array('name'=>'Fixture','bg'=>array('https://image.tmdb.org/t/p/original/5lTZyuBTNOfawsfPT8Q0cIg6qAF.jpg'),'logo'=>'https://image.tmdb.org/t/p/w780/o0LoHDCUkDfbQQ2n40KI8frP8R3.png');
$url='https://aiometadata.kompotik.com/poster-cache/card/v1/n/o0LoHDCUkDfbQQ2n40KI8frP8R3.png/5lTZyuBTNOfawsfPT8Q0cIg6qAF.jpg?dune_image_cache=1';
ok108(DuplexArtworkScene::remote($card)===$url,'same immutable composed URL as Melange');
ok108(DuplexArtworkScene::request($dir,$card)===$url,'first focus returns the direct server URL');
ok108(DuplexArtworkScene::prepare($dir,$card)===$url,'background worker does not build the same scene locally');
ok108(!glob($dir.'/scene107-*'),'remote path creates no local JPEG or preparation specification');
foreach(array('collection','linked-folder','online','future-service','similar','actor','director','writer')as$source){$c=$card;$c['sources']=array('IMDB'=>'tt37287335');$c['_native_id']=$source;ok108(DuplexArtworkScene::request($dir,$c)===$url,'shared artwork identity across '.$source);}
$c=$card;$c['bg'][0]=str_replace('/original/','/w1280/',$c['bg'][0]);ok108(DuplexArtworkScene::remote($c)===$url,'CDN size does not split the prepared-image cache');
$c=$card;$c['logo']='file://'.$dir.'/logo-cache.png';$c['_logo_url']=$card['logo'];ok108(DuplexArtworkScene::remote($c)===$url,'local presentation path retains original logo identity');
$c=$card;$c['logo']='';ok108(strpos(DuplexArtworkScene::remote($c),'/v1/5lTZ')!==false&&!DuplexArtworkScene::remoteLogo($c),'no-logo background keeps the text fallback');
$c=$card;$c['bg'][0]='https://foreign.example/frame.jpg';ok108(DuplexArtworkScene::remote($c)==='','unsupported provider remains on its existing fallback');
$c=$card;$c['logo']='https://image.tmdb.org/t/p/w780/../../private.png';ok108(DuplexArtworkScene::remote($c)==='','logo path traversal is rejected');
$c=$card;$c['bg'][0].='?auth=private';ok108(DuplexArtworkScene::remote($c)==='','source credentials never enter the composition URL');
$c=$card;$c['bg'][0]='https://image.tmdb.org.evil.example/t/p/original/5lTZyuBTNOfawsfPT8Q0cIg6qAF.jpg';ok108(DuplexArtworkScene::remote($c)==='','lookalike source hosts are rejected');
$p=DuplexArtworkScene::path($dir,DuplexArtworkScene::spec($card));CbmlStore::write($p.'.fail',array('until'=>time()+30));ok108(DuplexArtworkScene::failed($dir,$card)===array(),'old local-builder failure does not suppress the direct server image');
$foreign=array('bg'=>array('https://thetvdb.com/background.jpg'),'logo'=>$card['logo'],'sources'=>array('IMDB'=>'tt1234567'),'year'=>2020,'is_series'=>false);
$calls=0;CbmlA2Source::$metadataTransport=function($u,$ms)use(&$calls,$card){$calls++;return array('meta'=>array('id'=>'tt1234567','type'=>'movie','year'=>2020,'background'=>$card['bg'][0],'logo'=>$card['logo']));};
ok108(DuplexArtworkScene::lookup($dir,$foreign,false)===''&&$calls===0,'foreground lookup never asks the metadata server');
ok108(DuplexArtworkScene::request($dir,$foreign)===''&&$calls===0,'unknown server assets do not start a local composition in the key callback');
ok108(DuplexArtworkScene::lookup($dir,$foreign,true)===$url&&$calls===1,'worker resolves server artwork for a foreign backdrop by its film identity');
ok108(DuplexArtworkScene::lookup($dir,$foreign,false)===$url&&$calls===1,'resolved server assets are reused without a network request');
$resolved=DuplexArtwork::select($dir,$foreign);ok108(DuplexArtworkScene::remote($resolved)===$url,'all presentation paths see the cached server composition');
$resolved['sources']['IMDB']='tt7654321';ok108(DuplexArtworkScene::remote($resolved)==='','late assets for another film cannot replace the selected film');
$series=$foreign;$series['is_series']=true;ok108(DuplexArtworkScene::lookup($dir,$series,false)==='','movie and series metadata have separate cache namespaces');
ok108(DuplexArtworkScene::lookup($dir,$series,true)==='','metadata for the wrong object type is rejected');
CbmlA2Source::$metadataTransport=null;
$fixture=array('name'=>'Fixture','year'=>2020,'tab'=>'movies','poster'=>'','description'=>'Description text for the spacing check.','genres'=>array());$meta=array('imgBackdrops'=>$card['bg'],'imgLogo'=>array('ru'=>$card['logo']));$mid=str_repeat('b',24);$fixture['id']=DuplexNative::remember($mid,DuplexNative::movieURL($mid),$fixture,$meta);
$a=CbmlA2::restore($base.'/flashdata/plugins_data/duplex',DuplexNative::SCOPE,'a2v19:'.$fixture['id']);
$a->buildCard($fixture,$meta,null,true,false);
$a->card['bg']=$card['bg'];$a->card['logo']=$card['logo'];$a->card['_logo_url']=$card['logo'];$a->card['_revision']='one';$a->seenRevision='one';$a->preparedScene107='';$a->priorScene108='';$a->hadBackdrop=true;
$refresh=CbmlA2Load::refresh($a);$ids=array();foreach($refresh['data']['change_defs']as$d)$ids[]=$d['id'];
ok108(in_array('backdrop_main',$ids,true)&&!in_array('backdrop',$ids,true),'late server artwork updates the existing image rather than rebuilding the background group');
ok108(CbmlA2Load::refresh($a)===null,'the server upgrade is performed once');
$a->card['_revision']='two';$refresh=CbmlA2Load::refresh($a);$ids=array();foreach($refresh['data']['change_defs']as$d)$ids[]=$d['id'];ok108(!in_array('backdrop_main',$ids,true)&&!in_array('backdrop',$ids,true),'ordinary enrichment never reloads an established server background');
$a->card['ratings']='IMDb  7,5     •     КП  7,0     •     TMDb  7,8';$nodes=$a->headerNodes();$spacing=false;$small=0;$ys=array();
foreach($nodes as$n){$d=cbml_get($n,'specific_def',array());$url=cbml_get($d,'url','');if(strpos($url,'/imdb.png')!==false){$small++;ok108($n['geom_def']['h']===36,'rating logo has the requested smaller height');}if(cbml_get($d,'line_spacing')===5)$spacing=true;if(in_array(cbml_get($d,'text'),array('Режиссёр','В ролях'),true))$ys[$d['text']]=$n['geom_def']['align_def']['y'];}
ok108($small>0&&$spacing,'description uses the requested interline spacing');
ok108(isset($ys['Режиссёр'],$ys['В ролях'])&&$ys['В ролях']-$ys['Режиссёр']===33,'director and cast lines retain the tighter separation');
require $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);echo "Version 1.0.8: $checks server-composition checks passed\n";
