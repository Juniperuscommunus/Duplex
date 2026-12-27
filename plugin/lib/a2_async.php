<?php
require_once dirname(__FILE__).'/native_metadata.php';
/* Detached enrichment shares the card cache with ribbons; UI never waits for it. */
class CbmlA2Banner {
 static function leaseLive($dir,$role){
  $s=CbmlStore::read($dir.'/.'.$role.'-running104');$pid=(int)cbml_get($s,'pid',0);
  return cbml_get($s,'until',0)>time()&&$pid>0&&is_dir('/proc/'.$pid);
 }
 static function lease($dir,$role,$running=false){CbmlStore::write($dir.'/.'.$role.'-running104',array('pid'=>getmypid(),'until'=>time()+($running?65:3)));}
 static function release($dir,$role){$p=$dir.'/.'.$role.'-running104';$s=CbmlStore::read($p);if((int)cbml_get($s,'pid')===getmypid())CbmlStore::write($p,array('until'=>0));}
 static function nativeMetadata($base,$data,$d,$meta,$online=false){
  $entry=DuplexNative::entry($d['id']);if(!$entry)return $meta;$m=new DuplexMetadata($base,$data);$cached=$m->cached($d);
  $out=array_merge($cached,$meta);foreach(array('imgLogo','imgBackdrops','imgPoster')as$k)if(!empty($cached[$k]))$out[$k]=$cached[$k];
  if($online&&!CbmlPreview::seriesLogo($out)&&preg_match('/^[a-f0-9]{24}$/D',cbml_get($entry,'mid',''))){
   $raw=$m->raw($d,true);if($raw){$out=array_merge($out,CbmlMetadata::sanitize($raw));}
  }return $out;
 }
 static function primeNative($base,$data,$scope,$d,$meta,$online=false){
  $meta=self::nativeMetadata($base,$data,$d,$meta,$online);$logo=CbmlPreview::seriesLogo($meta);if(!$logo)return $meta;
  $dir=$data.'/a2/'.$scope;$local=CbmlA2Source::cachedLogo($dir,$logo,1800,true);$path=$dir.'/'.$d['id'].'.json';
  $card=CbmlStore::read($path);$fresh=!$card;if(!$card){$a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);$a->buildCard($d,$meta,null,true,false);$card=$a->card;}
  /* Publish the Dune title before any provider lookup or unrelated backdrop. */
  $card['logo']=$local?$local:$logo;self::mergeNeighborHeader($path,$fresh?$card:array('logo'=>$card['logo']));
  return $meta;
 }
 static function mergeNeighborHeader($path,$card){
  $current=CbmlStore::read($path);if(!$current){unset($card['_revision']);$card['_revision']=sha1(json_encode($card));CbmlStore::write($path,$card);return;}
  $changed=false;foreach(array('logo','director','directors','writers','ratings','names','sources')as$k)if(!empty($card[$k])){
   $value=$k==='sources'?array_merge(cbml_get($current,$k,array()),$card[$k]):$card[$k];
   if(cbml_get($current,$k)!==$value){$current[$k]=$value;$changed=true;}
  }
  if($changed){unset($current['_revision']);$current['_revision']=sha1(json_encode($current));CbmlStore::write($path,$current);}
 }
 static function neighborsSchedule($data,$scope,$queue){
  if(!$queue)return;$dir=$data.'/a2/'.$scope;$token=substr(sha1(json_encode($queue)),0,20);
  CbmlStore::write($dir.'/.neighbors100',array('token'=>$token,'queue'=>$queue,'at'=>microtime(true)));
  if(self::leaseLive($dir,'neighbors'))return;
  self::lease($dir,'neighbors');CbmlA2Load::spawn($dir.'/'.$queue[0]['d']['id'].'.json','neighbors',$token);
 }
 static function neighborsRun($base,$data,$scope){
  $dir=$data.'/a2/'.$scope;$lock=@fopen($dir.'/.neighbors100.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
  self::lease($dir,'neighbors',true);$deadline=microtime(true)+45;$last='';
  do{usleep(450000);$s=CbmlStore::read($dir.'/.neighbors100');if(!$s||$s['token']===$last||CbmlA2Prefetch::playing())break;if(microtime(true)-$s['at']<.35)continue;$last=$s['token'];
   /* All cached Dune titles in the queue get their turn before TMDb/KP. */
   foreach($s['queue']as$item){$live=CbmlStore::read($dir.'/.neighbors100');if(cbml_get($live,'token')!==$last||microtime(true)>$deadline||CbmlA2Prefetch::playing())break;self::primeNative($base,$data,$scope,$item['d'],cbml_get($item,'meta',array()),false);}
   foreach($s['queue']as$item){$live=CbmlStore::read($dir.'/.neighbors100');if(cbml_get($live,'token')!==$last||microtime(true)>$deadline||CbmlA2Prefetch::playing())break;
    $d=$item['d'];$path=$dir.'/'.$d['id'].'.json';$old=CbmlStore::read($path.'.neighbor100');if(cbml_get($old,'version')===5&&cbml_get($old,'until',0)>time())continue;
    $a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);$meta=self::primeNative($base,$data,$scope,$d,cbml_get($item,'meta',array()),true);
    $seed=array('name'=>$d['name'],'year'=>cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($d));
    if(DuplexTmdb::key($dir)){$meta=DuplexTmdb::metadata($dir,$seed,$meta,true);$nativeLogo=CbmlPreview::seriesLogo($meta);if($nativeLogo)CbmlA2Source::cachedLogo($dir,$nativeLogo,1800,true);}
    $art=CbmlA2Source::artwork($dir,array_merge($meta,array('type'=>CbmlMetadata::isSeries($d)?'series':'movie')),(int)cbml_get($d,'year',0),1800,true);$logo=cbml_get($art,'logo','');if($logo)CbmlA2Source::cachedLogo($dir,$logo,1800,true);
    $a->buildCard($d,$meta,null,true,false);$a->card['is_series']=CbmlMetadata::isSeries($d);
    self::mergeNeighborHeader($path,$a->card);
    CbmlStore::write($path.'.neighbor100',array('version'=>5,'until'=>time()+600));
   }
  }while(microtime(true)<$deadline);
  self::release($dir,'neighbors');flock($lock,LOCK_UN);fclose($lock);
  $next=CbmlStore::read($dir.'/.neighbors100');if($next&&cbml_get($next,'token')!==$last)self::neighborsSchedule($data,$scope,$next['queue']);
 }
 static function schedule($data,$scope,$d,$meta){
  $dir=$data.'/a2/'.$scope;$id=(string)$d['id'];$state=CbmlStore::read($dir.'/.banner21');
  $job=substr(sha1(json_encode(array($id,$d['name'],cbml_get($d,'year',0)))),0,20);
  $thin=array();foreach(array('id','name','original_name','year','tab','poster','description','time','genres','country','director','actors','age','studio','rating','logo','files') as $field)if(isset($d[$field]))$thin[$field]=$d[$field];
  if(CbmlMetadata::isSeries($d)){$thin['tab']='series';if(isset($d['seasons'])){$thin['seasons']=array();foreach($d['seasons'] as $season){$episodes=array();foreach(cbml_get($season,'series',cbml_get($season,'episodes',array())) as $episode)$episodes[]=array('number'=>cbml_get($episode,'number',0));$thin['seasons'][]=array('number'=>cbml_get($season,'number',0),'series'=>$episodes);}}}
  $next=array('id'=>$id,'job'=>$job,'d'=>$thin,'meta'=>$meta,'at'=>cbml_get($state,'job')===$job?cbml_get($state,'at',microtime(true)):microtime(true));if($next!==$state)CbmlStore::write($dir.'/.banner21',$next);
  $art=CbmlStore::read($dir.'/'.$id.'.json.artwork104');$hint=CbmlPreview::seriesLogo($meta);if((cbml_get($art,'until',0)<time()||cbml_get($art,'hint','')!==$hint)&&!self::leaseLive($dir,'artwork')){self::lease($dir,'artwork');CbmlA2Load::spawn($dir.'/'.$id.'.json','artwork',$job);}
  $done=CbmlStore::read($dir.'/'.$id.'.json.banner21');
  if(cbml_get($done,'version')===5&&cbml_get($done,'until',0)>time())return;
  if(self::leaseLive($dir,'banner'))return;
  self::lease($dir,'banner');
  CbmlA2Load::spawn($dir.'/'.$id.'.json','banner',$job);
 }
 static function artworkRun($data,$scope){
  $dir=$data.'/a2/'.$scope;$lock=@fopen($dir.'/.artwork103.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
  self::lease($dir,'artwork',true);$deadline=microtime(true)+50;$last='';
  do{usleep(250000);$s=CbmlStore::read($dir.'/.banner21');if(!$s||$s['job']===$last)break;if(microtime(true)-$s['at']<.2)continue;$last=$s['job'];
   $path=$dir.'/'.$s['id'].'.json';$hint=CbmlPreview::seriesLogo(cbml_get($s,'meta',array()));$old=CbmlStore::read($path.'.artwork104');if(cbml_get($old,'until',0)>time()&&cbml_get($old,'hint','')===$hint)continue;
   try{
    $meta=self::primeNative(rtrim(getenv('FS_PREFIX'),'/'),$data,$scope,$s['d'],cbml_get($s,'meta',array()),true);
    $logo=CbmlPreview::seriesLogo($meta);$provider=$logo?'dune':'';
    if(!$logo){
     $seed=array('name'=>$s['d']['name'],'year'=>cbml_get($s['d'],'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($s['d']));
     if(DuplexTmdb::key($dir)){$meta=DuplexTmdb::metadata($dir,$seed,$meta,true);$logo=CbmlPreview::seriesLogo($meta);if($logo)$provider='tmdb';}
     if(!$logo){$film=CbmlA2Extra::record($dir,$seed,true);$logo=CbmlMetadata::url(cbml_get($film,'logoUrl',''));if($logo)$provider='kinopoisk';}
    }
    $local=$logo?CbmlA2Source::cachedLogo($dir,$logo,1800,true):'';
    if($local)self::mergeNeighborHeader($path,array('logo'=>$local));
    CbmlStore::write($path.'.artwork104',array('until'=>time()+($local?604800:15),'hint'=>$hint,'logo'=>(bool)$local,'provider'=>$provider));
   }catch(Exception $e){CbmlStore::write($path.'.artwork104',array('until'=>time()+15,'hint'=>$hint));}
  }while(microtime(true)<$deadline);
  self::release($dir,'artwork');flock($lock,LOCK_UN);fclose($lock);
  $next=CbmlStore::read($dir.'/.banner21');if($next&&cbml_get($next,'job')!==$last)self::schedule($data,$scope,$next['d'],cbml_get($next,'meta',array()));
 }
 static function behaviour($poll){
  return a2_action('change_behaviour',array('actions'=>array('key_enter'=>cbml_input('selected'),'key_play'=>cbml_input('selected'),'plugin_rows_info_update'=>cbml_input('rows_info'),'key_popup_menu'=>cbml_input('service_popup'),'key_setup'=>cbml_input('settings'),'timer'=>cbml_input('banner_tick')),'timer'=>$poll?array('delay_ms'=>1200):null));
 }
 static function run($base,$data,$api){
  $dir=$data.'/a2/'.$api->scope();$lock=@fopen($dir.'/.banner21.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
  self::lease($dir,'banner',true);$deadline=microtime(true)+55;$last='';
  do{
   usleep(650000);$s=CbmlStore::read($dir.'/.banner21');if(!$s||$s['job']===$last)break;if(microtime(true)-$s['at']<.5)continue;
   $last=$s['job'];$done=CbmlStore::read($dir.'/'.$s['id'].'.json.banner21');if(cbml_get($done,'version')===5&&cbml_get($done,'until',0)>time())continue;
   try{
    CbmlA2Extra::$background=true;$metadata=new DuplexMetadata($base,$data);$d=$s['d'];$meta=self::primeNative($base,$data,$api->scope(),$d,cbml_get($s,'meta',array()),true);
    $a=CbmlMetadata::isSeries($d)?new CbmlA2Series($data,$api->scope(),'a2v19:'.$s['id']):new CbmlA2($data,$api->scope(),'a2v19:'.$s['id']);
    /* Selected titles need the same TMDb background lookup as their neighbors.
       Foreground row/card callbacks continue to read the cache only. */
    $seed=array('name'=>$d['name'],'year'=>cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($d));
    if(DuplexTmdb::key($dir)){$meta=DuplexTmdb::metadata($dir,$seed,$meta,true);$remoteLogo=CbmlPreview::seriesLogo($meta);if($remoteLogo)CbmlA2Source::cachedLogo($dir,$remoteLogo,2500,true);}
    $previous=$a->card;$card=$a->buildCard($d,$meta,null,true,false);$card['is_series']=CbmlMetadata::isSeries($d);
    $film=CbmlA2Extra::record($dir,$card,true);$kid=(string)cbml_get($film,'kinopoiskId','');if(!empty($film['imdbId']))$meta['sources']['IMDB']=$film['imdbId'];
    if(ctype_digit($kid)){CbmlA2Extra::prefetch($dir,array('/api/v2.2/films/'.$kid,'/api/v1/staff?filmId='.$kid));$meta['sources']['Kinopoisk']=$kid;}
    // Re-read after the network round trip: a card worker may have completed meanwhile.
    $a->card=CbmlStore::read($a->path);$previous=$a->card;$card=$a->buildCard($d,$meta,null,true,false);$card['is_series']=CbmlMetadata::isSeries($d);
    if($previous){foreach(array('seasons','title_verified','similar','_provisional','tech','language','spec') as $k)if(isset($previous[$k]))$card[$k]=$previous[$k];}
    $logo=CbmlPreview::seriesLogo($meta);if(!$logo)$logo=CbmlMetadata::url(cbml_get($film,'logoUrl',''));if(!$logo){$meta['type']=CbmlMetadata::isSeries($d)?'series':'movie';$art=CbmlA2Source::artwork($dir,$meta,(int)cbml_get($d,'year',0),2300,true);$logo=cbml_get($art,'logo','');}if($logo){$local=CbmlA2Source::cachedLogo($dir,$logo,1400,true);if($local)$card['logo']=$local;}if(!empty($d['files'][0])){$card['tech']=CbmlA2::formats($d,$d['files'][0]);$card['dv_profile']=(int)cbml_get($d['files'][0],'dv_profile',0);}$card['_revision']=sha1(json_encode($card));CbmlStore::write($a->path,$card);
    CbmlStore::write($a->path.'.preview19',array('id'=>$s['id'],'card'=>$card,'at'=>time()));
    CbmlStore::write($a->path.'.banner21',array('version'=>5,'until'=>time()+($kid?1800:120),'revision'=>$card['_revision']));
   }catch(Exception $e){CbmlStore::write($dir.'/'.$s['id'].'.json.banner21',array('until'=>time()+60));}
  }while(microtime(true)<$deadline);
  self::release($dir,'banner');flock($lock,LOCK_UN);fclose($lock);
  $next=CbmlStore::read($dir.'/.banner21');if($next&&cbml_get($next,'job')!==$last)self::schedule($data,$api->scope(),$next['d'],cbml_get($next,'meta',array()));
 }
}
class CbmlA2Prefetch {
 public static $playerPollAt=0,$playerState='';
 static function isPlaying($state){return $state!==''&&$state!=='navigator';}
 static function playing(){
  if(microtime(true)-self::$playerPollAt<4)return self::isPlaying(self::$playerState);self::$playerPollAt=microtime(true);
  if(!function_exists('curl_init'))return false;$port=getenv('HD_HTTP_LOCAL_PORT');if(!ctype_digit((string)$port)||(int)$port<1||(int)$port>65535)$port='80';
  $c=curl_init('http://127.0.0.1:'.$port.'/cgi-bin/do?cmd=status&result_syntax=json');curl_setopt($c,CURLOPT_RETURNTRANSFER,true);if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,300);else curl_setopt($c,CURLOPT_TIMEOUT,1);$r=@curl_exec($c);curl_close($c);$s=is_string($r)?json_decode($r,true):null;self::$playerState=(string)cbml_get($s,'player_state','');return self::isPlaying(self::$playerState);
 }
 static function running($active,$job,$deadline){return cbml_get($active,'token')===$job&&microtime(true)<$deadline&&!self::playing();}
 static function start($a){
  $token=substr(sha1($a->url),0,20);$active=CbmlStore::read($a->data.'/.images21');
  CbmlStore::write($a->data.'/.images21',array('token'=>$token,'url'=>$a->url,'at'=>time()));
  if(cbml_get($active,'token')===$token&&time()-cbml_get($active,'at',0)<45)return;
  CbmlA2Load::spawn($a->path,'images',$token);
 }
 static function cancel($a){CbmlStore::write($a->data.'/.images21',array());}
 static function collect($a){
  $queue=array();$add=function($url,$w,$h,$r,$fit='cover')use(&$queue){if(!$url)return;$u=CbmlA2Images::url($url,$w,$h,$r,$fit);if(preg_match('/[?&]i=([a-f0-9]{40})$/D',$u,$m))$queue[$m[1]]=$m[1];};
  if($a->person){foreach($a->person['films'] as $m)$add($m[1],195,292,16);return array_values($queue);}
  foreach(cbml_get($a->card,'cast',array()) as $p)$add(CbmlA2Source::photoUrl($p[2]),166,166,83,'portrait');
  foreach(array('directors','writers') as $k)foreach(array_slice(cbml_get($a->card,$k,array()),0,2) as $p)$add(CbmlA2Source::photoUrl($p[2]),110,110,55,'portrait');
  $seasons=cbml_get($a->card,'seasons',array());$selected=(int)CbmlStore::read($a->path.'.season');
  foreach($seasons as $s)$add(cbml_get($s,'poster'),195,292,16);
  if(isset($seasons[$selected]))foreach($seasons[$selected]['episodes'] as $e)$add(cbml_get($e,'image'),320,180,16);
  foreach(cbml_get($a->card,'similar',array()) as $m)$add($m[1],195,292,16);
  foreach($seasons as $i=>$s)if($i!==$selected)foreach($s['episodes'] as $e)$add(cbml_get($e,'image'),320,180,16);
  return array_values($queue);
 }
 static function run($data,$scope,$id,$job){
  $dir=$data.'/a2/'.$scope;$lock=@fopen($dir.'/.images21.lock','c');if(!$lock)return;$held=false;$wait=microtime(true)+8;do{$held=flock($lock,LOCK_EX|LOCK_NB);if($held)break;$active=CbmlStore::read($dir.'/.images21');if(cbml_get($active,'token')!==$job){fclose($lock);return;}usleep(120000);}while(microtime(true)<$wait);if(!$held){fclose($lock);return;}
  usleep(900000);$seen=array();$deadline=microtime(true)+180;
  do{
   $active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break;
   $a=CbmlA2::restore($data,$scope,$active['url']);$todo=self::collect($a);$worked=false;
   foreach($todo as $token){if(isset($seen[$token]))continue;$active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break 2;
    // A single low-priority decode/download at a time leaves foreground workers free.
    CbmlA2Images::render($token);$seen[$token]=true;$worked=true;usleep(80000);
   }
   if(!$worked&&!CbmlA2Load::pending($a))break;usleep(500000);
  }while(microtime(true)<$deadline);
  if(isset($a)&&!$a->person&&microtime(true)<$deadline){
   $people=array();foreach(array_slice(cbml_get($a->card,'cast',array()),0,7) as $p)$people[]=array($p,0);foreach(array(1=>'directors',2=>'writers') as $role=>$field)foreach(array_slice(cbml_get($a->card,$field,array()),0,2) as $p)$people[]=array($p,$role);foreach(array_slice(cbml_get($a->card,'cast',array()),7) as $p)$people[]=array($p,0);
   $catalog=CbmlCatalog::snapshot($data,$scope);$profiles=0;
   foreach($people as $person){$active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break;
    try{$profile=CbmlA2Source::person($person[0][3],$dir,$person[0],$catalog,$person[1]);if(!$profile)continue;$profile=CbmlA2Extra::enrichPerson($dir,$a->card,$profile,$person[1]);CbmlStore::write($dir.'/'.($person[1]===2?'writer-':($person[1]?'director-':'actor-')).$person[0][3].'.json',$profile);$profiles++;
     foreach(cbml_get($profile,'films',array()) as $film){$active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break 2;$url=CbmlA2Images::url($film[1],195,292,16,'cover');if(preg_match('/[?&]i=([a-f0-9]{40})$/D',$url,$m)&&!isset($seen[$m[1]])){CbmlA2Images::render($m[1]);$seen[$m[1]]=true;usleep(80000);}}
    }catch(Exception $e){}
   }
  }
  CbmlStore::write($dir.'/.images-result21',array('token'=>$job,'images'=>count($seen),'profiles'=>isset($profiles)?$profiles:0,'finished'=>time()));
  flock($lock,LOCK_UN);fclose($lock);
 }
}

class CbmlA2Reviews {
 static function provider($a){
  if(DuplexSources::kinopoisk($a->data)){$kid=CbmlA2Extra::filmId($a->card,$a->data,false);$kp=$kid?CbmlA2Extra::cached($a->data,self::path($kid,1),false):null;if(!empty($kp['items']))return 'kinopoisk';}
  $r=DuplexTmdb::reviews($a->data,$a->card,1,false);return !empty($r['items'])?'tmdb':(DuplexSources::kinopoisk($a->data)?'kinopoisk':'');
 }
 static function page($a,$page,$online=false){
  if(self::provider($a)==='tmdb')return DuplexTmdb::reviews($a->data,$a->card,$page,$online);
  if(!DuplexSources::kinopoisk($a->data))return null;$kid=CbmlA2Extra::filmId($a->card,$a->data,false);
  return $kid?CbmlA2Extra::cached($a->data,self::path($kid,$page),$online):null;
 }
 static function offset($a){$s=CbmlStore::read($a->path.'.reviews21');return cbml_get($s,'source',self::provider($a))!==self::provider($a)?0:max(0,(int)cbml_get($s,'offset',0));}
 static function path($kid,$page){return '/api/v2.2/films/'.$kid.'/reviews?page='.$page.'&order=USER_POSITIVE_RATING_DESC';}
 static function batch($a){
  if(self::provider($a)==='')return array();
  $all=array();$seen=array();$pages=1;$missing=0;
  for($page=1;$page<=min(1000,$pages);$page++){
   $r=self::page($a,$page,false);
   if(!is_array($r)||!isset($r['items'])){$missing=$page;break;}$pages=max(1,(int)cbml_get($r,'totalPages',1));
   foreach($r['items'] as $item){$text=CbmlA2Extra::plain(cbml_get($item,'text',cbml_get($item,'description','')));if(!$text)continue;
    if(isset($item['text'])){if(!isset($seen[$item['id']])){$seen[$item['id']]=true;$all[]=$item;}continue;}
    $rid=(string)cbml_get($item,'kinopoiskId',cbml_get($item,'reviewId',sha1(json_encode($item))));if(isset($seen[$rid]))continue;$seen[$rid]=true;
    $all[]=array('id'=>$rid,'title'=>CbmlA2Extra::plain(cbml_get($item,'title','Рецензия')),'text'=>$text,'author'=>CbmlA2Extra::plain(cbml_get($item,'author','Зритель')),'type'=>cbml_get($item,'type','NEUTRAL'),'likes'=>(int)cbml_get($item,'positiveRating',0),'demo'=>false,'source'=>'Кинопоиск');
   }
   if(count($all)>self::offset($a)+7){$missing=$page<$pages?$page+1:0;break;}
  }
  $offset=self::offset($a);$rows=array_slice($all,$offset,7);
  if($rows&&(count($all)>$offset+count($rows)||$missing))$rows[]=array('_next'=>true,'offset'=>$offset+count($rows),'page'=>count($all)>$offset+count($rows)?0:$missing,'title'=>'Читать следующие отзывы');
  if($offset>0)array_unshift($rows,array('_prev'=>true,'offset'=>max(0,$offset-7),'title'=>'Читать предыдущие отзывы'));
  return $rows;
 }
 static function previous($a){
  $offset=self::offset($a);if(!$offset)return null;
  /* Invalidate the pending next-page worker before changing the cached page. */
  CbmlStore::write($a->path.'.reviews-load21',array('job'=>substr(sha1(uniqid('',true)),0,20),'stage'=>'cancelled'));
  $offset=max(0,$offset-7);CbmlStore::write($a->path.'.reviews21',array('offset'=>$offset,'source'=>self::provider($a)));
  $a->reviewRows=null;$a->pos[1]=$offset?1:0;return $a->update(false);
 }
 static function pending($a){$s=CbmlStore::read($a->path.'.reviews-load21');return in_array(cbml_get($s,'stage'),array('queued','loading'),true)&&time()-cbml_get($s,'started',0)<65;}
 static function failed($a,$offset){$s=CbmlStore::read($a->path.'.reviews-load21');return cbml_get($s,'stage')==='error'&&(int)cbml_get($s,'offset',-1)===(int)$offset;}
 static function next($a){
  $rows=$a->reviews();$item=end($rows);if(empty($item['_next'])||self::pending($a))return null;
  $offset=$item['offset'];$kid=CbmlA2Extra::filmId($a->card,$a->data,false);
  if(!$item['page']||self::page($a,$item['page'],false)){
   CbmlStore::write($a->path.'.reviews21',array('offset'=>$offset,'source'=>self::provider($a)));$a->reviewRows=null;$a->pos[1]=1;return $a->update(false);
  }
  if(self::failed($a,$offset)){$cachePath=$a->data.'/kp-'.sha1(self::path($kid,$item['page'])).'.json';$cache=CbmlStore::read($cachePath);if(is_array($cache)&&cbml_get($cache,'status')!==null){$cache['until']=0;CbmlStore::write($cachePath,$cache);}}
  $job=substr(sha1(uniqid('',true)),0,20);CbmlStore::write($a->path.'.reviews-load21',array('job'=>$job,'stage'=>'queued','started'=>time(),'page'=>$item['page'],'offset'=>$offset));
  CbmlA2Load::spawn($a->path,'reviews',$job);
  return CbmlA2Load::chain(array($a->update(false),a2_action('change_behaviour',array('actions'=>$a->actions(),'timer'=>array('delay_ms'=>400)))));
 }
 static function run($data,$scope,$id,$job){
  $a=CbmlA2::restore($data,$scope,'a2v19:'.$id);$path=$a->path.'.reviews-load21';$s=CbmlStore::read($path);if(cbml_get($s,'job')!==$job)return;
  $s['stage']='loading';CbmlStore::write($path,$s);CbmlA2Extra::$background=true;$kid=CbmlA2Extra::filmId($a->card,$a->data,false);
  $r=self::page($a,$s['page'],true);
  $live=CbmlStore::read($path);if(cbml_get($live,'job')!==$job||cbml_get($live,'stage')!=='loading')return;
  if(is_array($r)&&isset($r['items'])){CbmlStore::write($a->path.'.reviews21',array('offset'=>$s['offset'],'source'=>self::provider($a)));$s['stage']='done';}else $s['stage']='error';
  $s['finished']=time();CbmlStore::write($path,$s);$card=CbmlStore::read($a->path);$card['_revision']=sha1(json_encode(array($card,microtime(true))));CbmlStore::write($a->path,$card);
 }
}
