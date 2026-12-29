<?php
error_reporting(E_ALL);$plugin=$argv[1];$base=str_replace('\\','/',getenv('DUPLEX_TEST_TMP')?getenv('DUPLEX_TEST_TMP'):sys_get_temp_dir()).'/duplex-v105-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
require $plugin.'/lib/ui_bootstrap.php';$checks=0;
function verify105($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);$GLOBALS['checks']++;}
function wh105($s,$e,$pos,$len){return (object)array('s'=>$s,'e'=>$e,'pos'=>$pos,'len'=>$len);}
$film=array('name'=>'Film','is_series'=>false);$series=array('is_series'=>true,'seasons'=>array(array('number'=>1,'episodes'=>array(array('number'=>12),array('number'=>13))),array('number'=>2,'episodes'=>array(array('number'=>1),array('number'=>2)))));
foreach(array(array(0,'Просмотр'),array(759,'Просмотр с 12:39'),array(3723,'Просмотр с 1:02:03'))as$case){$t=DuplexPlayback::target($film,array('all'=>wh105(-1,-1,$case[0],10000)));verify105($t['caption']===$case[1]&&$t['position']===$case[0],'film caption and target agree');}
$t=DuplexPlayback::target($series,array('all'=>wh105(1,13,949,5000)));verify105($t['caption']==='Просмотр S1:E13 с 15:49'&&$t['season']===1&&$t['episode']===13,'series resumes exact episode');
$t=DuplexPlayback::target($series,array('all'=>wh105(1,12,980,1000)));verify105($t['episode']===12&&$t['position']===980,'exactly 98 percent does not advance');
$t=DuplexPlayback::target($series,array('all'=>wh105(1,12,981,1000)));verify105($t['season']===1&&$t['episode']===13&&$t['position']===0&&$t['advanced'],'next episode precedes next season');
$t=DuplexPlayback::target($series,array('all'=>wh105(1,13,999,1000)));verify105($t['season']===2&&$t['episode']===1&&$t['caption']==='Просмотр S2:E1','season boundary starts first actual episode');
$t=DuplexPlayback::target($series,array('all'=>wh105(2,2,999,1000)));verify105(!$t['advanced']&&$t['season']===2&&$t['episode']===2,'last known episode has no fabricated successor');
$t=DuplexPlayback::target($film,array('all'=>wh105(-1,-1,999,1000)));verify105($t['restart']&&$t['position']===0&&$t['caption']==='Просмотр','finished film starts at zero');
$t=DuplexPlayback::target($series,array('all'=>wh105(1,12,500,1000),'2x2'=>wh105(2,2,77,1000)),2,2);verify105($t['season']===2&&$t['episode']===2&&$t['position']===77,'explicit episode ignores different last-viewed episode');
$data=DuplexNative::data();$dir=$data.'/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);$mid=str_repeat('1',24);$seed=array('name'=>'Native title','year'=>2020,'tab'=>'movies','poster'=>'','description'=>'','genres'=>array());$cid=DuplexNative::remember($mid,DuplexNative::movieURL($mid),$seed);$seed['id']=$cid;
$native='https://image.tmdb.org/t/p/w780/native.png';$other='https://image.tmdb.org/t/p/w780/provider.png';$image=file_get_contents($plugin.'/a2/imdb.png');foreach(array($native,$other)as$url)file_put_contents($dir.'/logo-'.sha1($url).'.png',$image);
CbmlA2Source::$metadataTransport=function($u,$ms){throw new Exception('Unexpected foreground network');};DuplexTmdb::$transport=function($p,$q){throw new Exception('Unexpected provider request');};
$a=new CbmlA2($data,DuplexNative::SCOPE,'a2v19:'.$cid);$meta=array('imgLogo'=>array('ru'=>$native));$a->buildCard($seed,$meta,null,false,false);$local=$a->card['logo'];verify105(strpos($local,'file://')===0,'native title is ready without network');
$a->buildCard($seed,array('imgLogo'=>array('ru'=>'https://image.tmdb.org/t/p/w780/pending.png')),null,false,false);verify105($a->card['logo']===$local,'pending replacement cannot erase ready title');
$a->card=array();$a->buildCard($seed,array(),null,false,false);verify105($a->card['logo']===$local,'title survives a cache-only card rebuild');
$provider=array('_native_id'=>$mid,'logo'=>$other,'_logo_source'=>'tmdb');$selected=DuplexArtwork::select($dir,$provider);verify105($selected['logo']===$local&&$selected['_logo_source']==='dune','lower-priority worker cannot replace native title');
$another=DuplexArtwork::select($dir,array('_native_id'=>str_repeat('2',24),'logo'=>$other,'_logo_source'=>'tmdb'));verify105($another['logo']!==$local,'title caches are isolated by movie identity');
CbmlStore::write($a->path,$a->card);$a->person=array('films'=>array());$external=array('External film','https://image.tmdb.org/t/p/w342/poster.jpg',null,'',2023,array('source'=>'tmdb','type'=>'movie','id'=>'123','name'=>'External film','description'=>'Summary'));
$open=DuplexFilmography::open($a,$external);verify105(strpos($open['data']['media_url'],'a2v19:')===0,'external film opens Duplex instead of file-browser callback');
$externalId=substr($open['data']['media_url'],6);$entry=DuplexNative::entry($externalId);verify105($entry['mid']==='duplex-tmdb-movie-123'&&$entry['meta']['sources']['TheMovieDB']==='123','TMDb ID remains namespaced and is never treated as a Dune ID');
$nativeFilm=array('Native credit','https://image.tmdb.org/t/p/w342/poster.jpg',null,str_repeat('3',24),2021,array('source'=>'dune','name'=>'Native credit','type'=>'movie','meta'=>array()));$open=DuplexFilmography::open($a,$nativeFilm);verify105(strpos($open['data']['media_url'],'a2v19:')===0,'native credit opens before full native cache or files exist');
$oldPos=$a->pos;DuplexFilmography::open($a,$external);verify105($a->pos===$oldPos,'opening filmography item does not modify parent selection');
$choice=array('handler_string_id'=>'plugin_handle_user_input','params'=>array('handler_id'=>'gcomps_movie','control_id'=>'play_online','sup_id'=>'available-service'));
$dialog=array('handler_string_id'=>'show_dialog','data'=>array('defs'=>array(array('specific_def'=>array('push_action'=>$choice)))));
verify105(DuplexPlayback::findChoice($dialog,'removed-service')===null,'removed supplier never reuses a stored launch action');
$chosen=DuplexPlayback::findChoice($dialog,'available-service');verify105($chosen['params']['need_close_dialog']===0,'known current supplier launches without closing the card as a dialog');
$t=DuplexPlayback::target($series,array('all'=>wh105(1,13,999,1000)));$choices=DuplexPlayback::applyChoice($dialog,$t);$selected=DuplexPlayback::findChoice($choices,'available-service');
$resume=json_decode($selected['params']['duplex_resume'],true);verify105($selected['params']['s']===2&&$selected['params']['e']===1&&$resume['advanced'],'source choice retains the next-episode target');
foreach($selected['params']as$value)verify105(is_scalar($value)||$value===null,'native action properties contain no arrays or objects');
$launch=DuplexPlayback::decorate(array('handler_string_id'=>'launch_media_url','data'=>array('url'=>'file:///movie.mkv','params'=>array('play__continue_mode'=>1))),array('position'=>0,'restart'=>true));
verify105($launch['data']['params']['play__skip_resume']===1&&!isset($launch['data']['params']['play__continue_mode']),'completed movie uses the native skip-resume flag');
$launch=DuplexPlayback::decorate(array('handler_string_id'=>'launch_media_url','data'=>array('url'=>'file:///movie.mkv')),array('position'=>759));verify105($launch['data']['params']['play__continue_mode']===1,'partial movie uses native continue mode');
$tv=array('handler_string_id'=>'launch_tv','data'=>array('channel_id'=>'unchanged'));verify105(DuplexPlayback::decorate($tv,array('position'=>759))===$tv,'TV action is untouched by resume decoration');
$pid=str_repeat('a',24);CbmlStore::write($dir.'/tmdb-credit-'.$pid.'.json',array('id'=>42,'name'=>'Fixture person'));
DuplexTmdb::$transport=function($path,$params){return array('id'=>42,'name'=>'Fixture person','combined_credits'=>array('cast'=>array(array('id'=>101,'media_type'=>'movie','title'=>'Acting credit','poster_path'=>'/cast.jpg')),'crew'=>array(array('id'=>102,'media_type'=>'movie','title'=>'Directing credit','job'=>'Director','poster_path'=>'/director.jpg'),array('id'=>103,'media_type'=>'tv','name'=>'Writing credit','job'=>'Writer','poster_path'=>'/writer.jpg'))));};
foreach(array(0=>101,1=>102,2=>103)as$job=>$id){$profile=DuplexTmdb::person($dir,$pid,true,$job);$route=$profile['films'][0][5];verify105(count($profile['films'])===1&&$route['source']==='tmdb'&&$route['id']===(string)$id&&$route['type']===($job===2?'tv':'movie'),'actor, director and writer filmographies preserve the correct source, role and media type');}
$a=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$cid);$a->hadBackdrop=false;$a->seenRevision='before';$a->card['_revision']='loaded';$a->card['bg']=array('https://image.tmdb.org/t/p/w1280/backdrop.jpg');
$refresh=CbmlA2Load::refresh($a);$ids=array();foreach($refresh['data']['change_defs']as$def)$ids[]=$def['id'];verify105(in_array('backdrop',$ids,true)&&$a->hadBackdrop,'first available backdrop fills an initially empty card');
$a->card['_revision']='more-details';$refresh=CbmlA2Load::refresh($a);$ids=array();foreach($refresh['data']['change_defs']as$def)$ids[]=$def['id'];verify105(!in_array('backdrop',$ids,true),'later metadata never redraws an existing backdrop');
DuplexTmdb::$transport=null;CbmlA2Source::$metadataTransport=null;
require_once $plugin.'/lib/patcher.php';DuplexPatcher::purgeTree($base,$base);
echo "Version 1.0.5: $checks playback, title persistence and filmography checks passed\n";
