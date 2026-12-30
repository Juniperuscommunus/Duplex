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
  $dir=$data.'/a2/'.$scope;$path=$dir.'/'.$d['id'].'.json';
  $card=CbmlStore::read($path);$fresh=!$card;if(!$card){$a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);$a->buildCard($d,$meta,null,true,false);$card=$a->card;}
  /* Publish the Dune title before any provider lookup or unrelated backdrop. */
  $card['logo']=$logo;$card['_logo_url']=$logo;$card['_logo_source']='dune';self::mergeNeighborHeader($path,$fresh?$card:array('logo'=>$logo,'_logo_url'=>$logo,'_logo_source'=>'dune'));
  return $meta;
 }
 static function mergeNeighborHeader($path,$card){
  if(!array_filter($card))return;
  $current=CbmlStore::read($path);$entry=DuplexNative::entry(basename($path,'.json'));$card['_native_id']=cbml_get($entry,'mid','');$card=DuplexArtwork::select(dirname($path),$card,array(),$current);if(!$current){unset($card['_revision']);$card['_revision']=sha1(json_encode($card));CbmlStore::write($path,$card);return;}
  $changed=false;foreach(array('logo','_logo_source','_logo_url','_native_id','_remote_scene','_remote_key','_remote_bg','_melange_revision','director','directors','writers','ratings','names','sources')as$k)if(!empty($card[$k])){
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
  self::lease($dir,'neighbors',true);$deadline=microtime(true)+35;$last='';
  do{$s=CbmlStore::read($dir.'/.neighbors100');if(!$s||cbml_get($s,'token')===$last||CbmlA2Prefetch::playing())break;$last=$s['token'];$cards=array();
   foreach(DuplexNative::artworkQueue($s['queue'])as$item){$d=$item['d'];$meta=cbml_get($item,'meta',array());
    // Native row adapters carry typed scalar IDs, never a request in a key callback.
    $card=array('name'=>$d['name'],'year'=>cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($d),'bg'=>cbml_get($meta,'imgBackdrops',array()),'logo'=>CbmlPreview::seriesLogo($meta),'_native_id'=>cbml_get($item,'native_id',''));
    $cards[]=DuplexArtwork::select($dir,$card,$meta);
   }
   DuplexMelange::warmMany($cards);
  }while(microtime(true)<$deadline);
  self::release($dir,'neighbors');flock($lock,LOCK_UN);fclose($lock);
  $next=CbmlStore::read($dir.'/.neighbors100');if($next&&cbml_get($next,'token')!==$last)self::neighborsSchedule($data,$scope,$next['queue']);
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
 static function workerRunning($dir){
  $lock=@fopen($dir.'/.images21.lock','c');if(!$lock)return false;
  $available=@flock($lock,LOCK_EX|LOCK_NB);if($available)flock($lock,LOCK_UN);fclose($lock);return !$available;
 }
 static function start($a){
  $token=substr(sha1($a->url),0,20);$active=CbmlStore::read($a->data.'/.images21');
  $dir=dirname($a->path);$result=CbmlStore::read($dir.'/.images-result21');
  $queued=microtime(true)-cbml_get($active,'at',0)<3
   &&(cbml_get($result,'token')!==$token||cbml_get($result,'finished',0)<cbml_get($active,'at',0));
  $running=cbml_get($active,'token')===$token&&(self::workerRunning($dir)||$queued);
  CbmlStore::write($a->data.'/.images21',array('token'=>$token,'url'=>$a->url,'at'=>microtime(true)));
  if(!$running)CbmlA2Load::spawn($a->path,'images',$token);
 }
 static function cancel($a){CbmlStore::write($a->data.'/.images21',array());}
 static function relatedArtwork($a){
  $films=$a->person?cbml_get($a->person,'films',array()):cbml_get($a->card,'similar',array());$queue=array();
  foreach(array_slice($films,0,12)as$f){$cid=(string)cbml_get($f,2,'');$e=$cid?DuplexNative::entry($cid):null;
   $native='';if($e){$d=$e['seed'];$d['id']=$cid;$meta=cbml_get($e,'meta',array());$native=$e['mid'];}
   else{$r=cbml_get($f,5,array());if(cbml_get($r,'source')!=='tmdb')continue;$type=cbml_get($r,'type');$id=(string)cbml_get($r,'id','');if(!ctype_digit($id))continue;
    $d=array('id'=>$a->cid,'name'=>cbml_get($r,'name',cbml_get($f,0,'')),'year'=>(int)cbml_get($f,4,0),'tab'=>$type==='tv'?'series':'movies');$meta=array('sources'=>array($type==='tv'?'TheMovieDBTV':'TheMovieDB'=>$id));}
   $queue[]=array('native_id'=>$native,'d'=>$d,'meta'=>$meta);
  }
  if($queue)CbmlA2Banner::neighborsSchedule(DuplexNative::data(),DuplexNative::SCOPE,$queue);
 }
 static function collect($a,$limit=0,$seen=array()){
  $queue=array();$add=function($url,$w,$h,$r,$fit='cover')use(&$queue,$limit,$seen){
   if(!$url||($limit>0&&count($queue)>=$limit))return;
   $u=CbmlA2Images::url($url,$w,$h,$r,$fit);
   if(preg_match('/[?&]i=([a-f0-9]{40})$/D',$u,$m)&&!isset($seen[$m[1]]))$queue[$m[1]]=$m[1];
  };
  if($a->person){foreach($a->person['films'] as$m)$add($m[1],195,292,16);return array_values($queue);}
  $cast=cbml_get($a->card,'cast',array());$seasons=cbml_get($a->card,'seasons',array());
  $selected=(int)CbmlStore::read($a->path.'.season');$episodes=isset($seasons[$selected])?cbml_get($seasons[$selected],'episodes',array()):array();
  /* Show a few of each visible strip before exhausting any one image category. */
  foreach(array_slice($cast,0,2)as$p)$add(CbmlA2Source::photoUrl($p[2]),166,166,83,'portrait');
  foreach(array_slice($seasons,0,2)as$s)$add(cbml_get($s,'poster'),195,292,16);
  foreach(array_slice($episodes,0,3)as$e)$add(cbml_get($e,'image'),320,180,16);
  foreach(array_slice($cast,2,2)as$p)$add(CbmlA2Source::photoUrl($p[2]),166,166,83,'portrait');
  foreach(array_slice($seasons,2,6)as$s)$add(cbml_get($s,'poster'),195,292,16);
  foreach(array_slice($episodes,3,2)as$e)$add(cbml_get($e,'image'),320,180,16);
  foreach(array_slice($cast,4)as$p)$add(CbmlA2Source::photoUrl($p[2]),166,166,83,'portrait');
  foreach(array('directors','writers')as$k)foreach(array_slice(cbml_get($a->card,$k,array()),0,2)as$p)$add(CbmlA2Source::photoUrl($p[2]),110,110,55,'portrait');
  foreach(array_slice($seasons,8)as$s)$add(cbml_get($s,'poster'),195,292,16);
  foreach(array_slice($episodes,5)as$e)$add(cbml_get($e,'image'),320,180,16);
  foreach(cbml_get($a->card,'franchise',array())as$m)$add($m[1],195,292,16);
  foreach(cbml_get($a->card,'similar',array())as$m)$add($m[1],195,292,16);
  foreach($seasons as$i=>$s)if($i!==$selected)foreach(cbml_get($s,'episodes',array())as$e)$add(cbml_get($e,'image'),320,180,16);
  return array_values($queue);
 }
 static function run($data,$scope,$id,$job){
  $dir=$data.'/a2/'.$scope;$lock=@fopen($dir.'/.images21.lock','c');if(!$lock)return;$held=false;$wait=microtime(true)+8;do{$held=flock($lock,LOCK_EX|LOCK_NB);if($held)break;$active=CbmlStore::read($dir.'/.images21');if(cbml_get($active,'token')!==$job){fclose($lock);return;}usleep(120000);}while(microtime(true)<$wait);if(!$held){fclose($lock);return;}
  usleep(250000);$seen=array();$artRevision='';$priority=0;$backdrop=false;$deadline=microtime(true)+180;
  do{
   $active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break;
   $a=CbmlA2::restore($data,$scope,$active['url']);$a->card=DuplexArtwork::select($a->data,$a->card);$todo=self::collect($a,4,$seen);$worked=false;$revision=sha1(json_encode($a->person?cbml_get($a->person,'films',array()):cbml_get($a->card,'similar',array())));if($revision!==$artRevision){self::relatedArtwork($a);$artRevision=$revision;}
   foreach($todo as $token){if(isset($seen[$token]))continue;$active=CbmlStore::read($dir.'/.images21');if(!self::running($active,$job,$deadline))break 2;
    // A single low-priority decode/download at a time leaves foreground workers free.
    CbmlA2Images::render($token);$seen[$token]=true;$worked=true;$priority++;
    // Keep the first visible portraits ahead of the optional lower-ribbon background.
    if(!$backdrop&&!$a->pid&&empty($a->card['is_series'])&&$priority>=7&&self::running(CbmlStore::read($dir.'/.images21'),$job,$deadline)){DuplexArtworkScene::warmBackdrop($a->card,$a->pref[0]);$backdrop=true;}
    usleep(30000);
   }
   if(!$worked){if(!$backdrop&&!$a->pid&&self::running(CbmlStore::read($dir.'/.images21'),$job,$deadline)){DuplexArtworkScene::warmBackdrop($a->card,$a->pref[0]);$backdrop=true;}if(!CbmlA2Load::pending($a))break;usleep(300000);}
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
  CbmlStore::write($dir.'/.images-result21',array('token'=>$job,'images'=>count($seen),'profiles'=>isset($profiles)?$profiles:0,'finished'=>microtime(true)));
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
