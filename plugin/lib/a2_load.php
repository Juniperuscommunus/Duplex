<?php
require_once dirname(__FILE__).'/native_metadata.php';
/* Fast first paint; network jobs run in separate PHP processes, never in key callbacks. */
class CbmlA2Load {
 const VERSION=110;
 static function configuration($dir){return sha1(DuplexTmdb::key($dir).':'.(DuplexSources::kinopoisk($dir)?CbmlA2Extra::storedKey($dir):'off').':franchise='.(DuplexFranchise::enabled($dir)?'on':'off'));}
 static function status($a){return CbmlStore::read($a->path.'.load19');}
 static function pending($a){if(CbmlA2Reviews::pending($a))return true;$tm=CbmlStore::read($a->path.'.tmdb100');if(cbml_get($tm,'stage')==='loading'&&time()-cbml_get($tm,'at',0)<90)return true;$s=self::status($a);return is_array($s)&&in_array(cbml_get($s,'stage'),array('queued','native','primary','extras'),true)&&time()-cbml_get($s,'started',0)<100;}
 static function active($dir,$id,$job){$s=CbmlStore::read($dir.'/.active19');return cbml_get($s,'id')===(string)$id&&cbml_get($s,'job')===$job;}
 static function spawn($path,$mode,$job){
  $base=rtrim((string)getenv('FS_PREFIX'),'/');$php='';
  foreach(array($base.'/firmware_ext/php/php-cgi',$base.'/firmware/bin/php-cgi',$base.'/firmware/bin/php')as$candidate)if(is_file($candidate)&&is_executable($candidate)){$php=$candidate;break;}
  if(!$php||!function_exists('exec')){DuplexLog::limited('WORKER_LAUNCH_UNAVAILABLE');return false;}
  $lib=$base.'/firmware_ext/php:'.$base.'/firmware/lib:'.$base.'/firmware_ext/lib:'.getenv('LD_LIBRARY_PATH');
  $env='FS_PREFIX='.escapeshellarg($base).' LD_LIBRARY_PATH='.escapeshellarg($lib).' CBML_A2_CARD='.escapeshellarg($path).' CBML_A2_MODE='.escapeshellarg($mode).' CBML_A2_JOB='.escapeshellarg($job);
  static $nice=null;if($nice===null){$lines=array();$status=1;@exec('command -v nice >/dev/null 2>&1',$lines,$status);$nice=$status===0;}
  $out=array();$status=1;@exec($env.' '.($nice?'nice -n 10 ':'').escapeshellarg($php).' -q -f '.escapeshellarg(dirname(dirname(__FILE__)).'/bin/a2_load.php').' < /dev/null > /dev/null 2>&1 &',$out,$status);
  if($status!==0)DuplexLog::limited('WORKER_LAUNCH_FAILED',array('status'=>(string)(int)$status));return $status===0;
 }
 static function prefix($native){if(cbml_get($native,'handler_string_id')!=='composite')return array();$actions=cbml_get(cbml_get($native,'data',array()),'actions',array());array_pop($actions);return $actions;}
 static function chain($actions){$actions=array_values(array_filter($actions));if(!$actions)return null;if(count($actions)===1)return $actions[0];return a2_action('composite',array('actions'=>$actions));}
 static function begin($base,$data,$api,$d,$meta,$catalog){
  $scope=$api->scope();$id=(string)$d['id'];$series=CbmlMetadata::isSeries($d);$url='a2v19:'.$id;
  $a=$series?new CbmlA2Series($data,$scope,$url):new CbmlA2($data,$scope,$url);$old=$a->card;
  if(!$old){
   $preview=CbmlStore::read($a->path.'.preview19');
   if(cbml_get($preview,'id')===$id&&is_array(cbml_get($preview,'card')))$a->card=$preview['card'];
   else{if(!$series)$a->buildCard($d,$meta,$catalog,true,false);}
   if($series){$a->prepareSeries($d,$meta,$catalog,new DuplexMetadata($base,$data),$base,false,false);}
   $a->card['_provisional']=true;$a->card['_revision']=sha1(json_encode($a->card));CbmlStore::write($a->path,$a->card);
  }
  $native=array();$nativePath=$base.'/flashdata/custom_mdb/user_movie/'.$a->mid.'.json';
  if(!is_file($nativePath)){$minimal=$d;if($series&&!isset($minimal['seasons']))$minimal['seasons']=array();$native=self::prefix(CbmlNative::open($base,$scope,$minimal,$meta));}
  CbmlA2Prefetch::start($a);$s=self::status($a);
  if(cbml_get($s,'version')===self::VERSION&&cbml_get($s,'configuration')===self::configuration($a->data)&&cbml_get($s,'until',0)>time()&&in_array(cbml_get($s,'stage'),array('done','error'),true))return self::chain(array_merge($native,array(cbml_open($url,$d['name']))));
  $active=CbmlStore::read($a->data.'/.active19');$same=cbml_get($active,'id')===$id&&self::pending($a)&&cbml_get($active,'job')===cbml_get($s,'job');
  if(!$same){
   $job=substr(sha1(uniqid('',true).mt_rand()),0,20);CbmlStore::write($a->data.'/.active19',array('id'=>$id,'job'=>$job));
   CbmlStore::write($a->path.'.load19',array('version'=>self::VERSION,'configuration'=>self::configuration($a->data),'job'=>$job,'stage'=>'queued','started'=>time()));
   self::spawn($a->path,'kp',$job);self::spawn($a->path,'native',$job);
   if(DuplexTmdb::key($a->data)){CbmlStore::write($a->path.'.tmdb100',array('stage'=>'loading','at'=>time()));self::spawn($a->path,'tmdb',$job);}
  }
  return self::chain(array_merge($native,array(cbml_open($url,$d['name']))));
 }
 static function reactivate($a){
  if($a->pid)return;$s=self::status($a);if(!in_array(cbml_get($s,'stage'),array('queued','native','primary','extras'),true))return;
  if(self::active($a->data,$a->cid,cbml_get($s,'job'))&&time()-cbml_get($s,'started',0)<100)return;
  $job=substr(sha1(uniqid('',true).mt_rand()),0,20);CbmlStore::write($a->data.'/.active19',array('id'=>$a->cid,'job'=>$job));CbmlStore::write($a->path.'.load19',array('version'=>self::VERSION,'job'=>$job,'stage'=>'queued','started'=>time()));self::spawn($a->path,'kp',$job);self::spawn($a->path,'native',$job);
 }
 static function saveNative($a,$native,$job){
  $actions=self::prefix($native);if(!$actions)return;
  $lock=@fopen($a->path.'.native19.lock','c');if(!$lock||!flock($lock,LOCK_EX)){if($lock)fclose($lock);return;}
  CbmlStore::write($a->path.'.native19',array('job'=>$job,'actions'=>$actions));flock($lock,LOCK_UN);fclose($lock);
 }
 static function takeNative($a){
  $file=$a->path.'.native19';if(!is_file($file))return array();$lock=@fopen($file.'.lock','c');if(!$lock||!flock($lock,LOCK_EX)){if($lock)fclose($lock);return array();}
  $s=CbmlStore::read($file);@unlink($file);flock($lock,LOCK_UN);fclose($lock);$state=self::status($a);
  return cbml_get($s,'actions',array());
 }
 static function refresh($a){
  if($a->pid)return null;$scene=$a->preparedScene();
  $promote=$a->pos[0]===0&&$a->priorScene108!==null&&!DuplexArtworkScene::isRemote($a->priorScene108)&&DuplexArtworkScene::isRemote($scene);
  if(!$promote&&$a->seenRevision===cbml_get($a->card,'_revision',''))return null;
  $a->seenRevision=cbml_get($a->card,'_revision','');
  $changes=array(array('id'=>'browse_content','children'=>$a->browseNodes(),'transition'=>'none'),array('id'=>'browse_hint','children'=>$a->hintNodes(),'transition'=>'none'));
  $header=$a->headerNodes();$headerHash=sha1(json_encode($header));if($headerHash!==$a->seenHeaderHash){$changes[]=array('id'=>'header','children'=>$header,'transition'=>'none');$a->seenHeaderHash=$headerHash;}
  /* A film opened from a credit may have no initial backdrop. Fill that empty
     plane once; subsequent enrichment must never repaint an existing fanart. */
  if(!$a->hadBackdrop&&(!empty($a->card['bg'])||DuplexArtworkScene::isRemote($scene))){$a->hadBackdrop=true;$changes[]=array('id'=>'backdrop','children'=>$a->backdropNodes(),'transition'=>'none');}
  elseif($promote){
   /* Upgrade a fallback once. Change the image URL in place, keeping the old
    * texture while the native image loader obtains the server composition. */
   $changes[]=array('id'=>'backdrop_main','props'=>array('url'=>$scene),'transition'=>'none');
   $changes[]=array('id'=>'backdrop_mask','props'=>array('alpha'=>0),'transition'=>'none');
  }
  $a->priorScene108=$scene;
  if(!empty($a->card['is_series'])){$old=$a->viewOffset;$a->viewOffset=$a->browseOffset($a->pos[0]);$delta=$a->viewOffset-$old;if($delta)$changes[]=array('id'=>'browse','view_position'=>array('x'=>0,'y'=>$delta),'transition'=>'none');}
  else{
   /* Keep the same selected row in view if a franchise arrives asynchronously. */
   $nextShift=$a->franchiseShift();$delta=in_array($a->pos[0],array(2,3,4),true)?$nextShift-$a->franchiseViewShift:0;
   $a->franchiseViewShift=$nextShift;if($delta)$changes[]=array('id'=>'browse','view_position'=>array('x'=>0,'y'=>$delta),'transition'=>'none');
  }
  return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>$changes,'sel_state'=>$a->serialState()));
 }
 static function decorate($a,$refresh,$action){return self::chain(array_merge(self::takeNative($a),array($refresh,$action)));}
 static function firstPaint($a){
  /* Clearing a native file-browser OSD can omit already decoded icons until the next paint.
     Repaint a text child once; keep all image objects and the fanart intact. */
  $nodes=$a->buttonNodes();$caption=end($nodes);
  return self::chain(array(a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'button_caption','children'=>$caption['specific_def']['children'],'transition'=>'none')),'sel_state'=>$a->serialState())),self::tick($a)));
 }
 static function tick($a){
  $refresh=self::refresh($a);$actions=self::takeNative($a);if($refresh)$actions[]=$refresh;
  $actions[]=a2_action('change_behaviour',array('actions'=>$a->actions(),'timer'=>self::pending($a)?array('delay_ms'=>400):null));
  return self::chain($actions);
 }
 static function stage($a,$job,$name,$extra=array()){
  if(!self::active($a->data,$a->cid,$job))return false;$s=self::status($a);$s['times'][$name]=microtime(true);$s=array_merge($s,$extra,array('version'=>self::VERSION,'job'=>$job,'stage'=>$name));CbmlStore::write($a->path.'.load19',$s);return true;
 }
 static function rebuild($base,$data,$api,$d,$meta,$catalog,$metadata,$job){
  $a=CbmlMetadata::isSeries($d)?new CbmlA2Series($data,$api->scope(),'a2v19:'.$d['id']):new CbmlA2($data,$api->scope(),'a2v19:'.$d['id']);
  if(!self::active($a->data,$a->cid,$job))return $a;
  if(CbmlMetadata::isSeries($d))$a->prepareSeries($d,$meta,$catalog,$metadata,$base,false,false);
  else $a->prepare($d,$meta,$catalog,cbml_open($a->url,$d['name']),false,false,false);
  $latest=CbmlStore::read($a->path);$a->card=DuplexArtwork::select($a->data,$a->card,$meta,$latest);CbmlA2Editor::native($a);unset($a->card['_revision'],$a->card['_provisional']);$a->card['_revision']=sha1(json_encode($a->card));CbmlStore::write($a->path,$a->card);DuplexArtworkScene::prepare($a->data,$a->card);return $a;
 }
 static function run($base,$data,$api,$id,$mode,$job){
  if($mode==='editor'){CbmlA2EditorSources::run($data,$api->scope(),$id,$job);return;}
  if($mode==='reviews'){CbmlA2Reviews::run($data,$api->scope(),$id,$job);return;}
  if($mode==='artwork'||$mode==='banner')return; // Old detached jobs are obsolete.
  if($mode==='images'){CbmlA2Prefetch::run($data,$api->scope(),$id,$job);return;}
  if($mode==='neighbors'){CbmlA2Banner::neighborsRun($base,$data,$api->scope());return;}
  if($mode==='tmdb'){
   $dir=$data.'/a2/'.$api->scope();$a=CbmlA2::restore($data,$api->scope(),'a2v19:'.$id);if(!self::active($dir,$id,$job))return;
   DuplexTmdb::details($dir,$a->card,true);$entry=DuplexNative::entry($id);$d=cbml_get($entry,'seed',array());
   if(!empty($a->card['is_series']))DuplexTmdb::seasons($dir,$a->card,$d,true);
   elseif(DuplexFranchise::enabled($dir))DuplexFranchise::items($dir,$a->card,true);
   CbmlStore::write($a->path.'.tmdb100',array('stage'=>'done','at'=>time()));
   if(self::active($dir,$id,$job)&&$d)self::rebuild($base,$data,$api,$d,cbml_get($entry,'meta',array()),CbmlCatalog::snapshot($data,$api->scope()),new DuplexMetadata($base,$data),$job);
   return;
  }
  if($mode==='sheet'){CbmlA2Window::load($data,$api->scope(),$id,$job);return;}
  $dir=$data.'/a2/'.$api->scope();$path=$dir.'/'.$id.'.json';$lock=@fopen($path.'.worker-'.$mode.'19.lock','c');if(!$lock)return;$lockDeadline=microtime(true)+30;$held=false;do{$held=flock($lock,LOCK_EX|LOCK_NB);if($held)break;if(!self::active($dir,$id,$job)){fclose($lock);return;}usleep(150000);}while(microtime(true)<$lockDeadline);if(!$held){fclose($lock);return;}
  try{
   if(!self::active($dir,$id,$job))throw new Exception('LOAD_CANCELLED');
   if($mode==='kp'){
    CbmlA2Extra::$background=true;$kpFailed=0;$card=CbmlStore::read($path);$deadline=microtime(true)+12;
    while(!CbmlA2Extra::filmId($card)&&!preg_match('/^(?:tt)?[0-9]{5,12}$/D',(string)cbml_get(cbml_get($card,'sources',array()),'IMDB',''))&&empty($card['title_verified'])&&CbmlA2Extra::key($dir)&&microtime(true)<$deadline){if(!self::active($dir,$id,$job))throw new Exception('LOAD_CANCELLED');usleep(150000);$card=CbmlStore::read($path);}
    if(CbmlA2Extra::key($dir)){
     $kid=CbmlA2Extra::filmId($card,$dir,false);if(!$kid){$film=CbmlA2Extra::record($dir,$card);$kid=(string)cbml_get($film,'kinopoiskId','');}
     if(ctype_digit((string)$kid)){
      $paths=array('/api/v2.2/films/'.$kid,'/api/v1/staff?filmId='.$kid);if(!empty($card['is_series']))$paths[]='/api/v2.2/films/'.$kid.'/seasons';
      $kpFailed=CbmlA2Extra::prefetch($dir,$paths);
     }else $kpFailed=1;
    }
    CbmlStore::write($path.'.kp19',array('job'=>$job,'done'=>true,'at'=>microtime(true),'failed'=>isset($kpFailed)?$kpFailed:1));
   }else{
    $catalog=CbmlCatalog::snapshot($data,$api->scope());$seed=cbml_get(cbml_get($catalog,'items',array()),$id,array());$entry=DuplexNative::entry($id);$headerSeed=cbml_get($entry,'seed',$seed);$headerSeed['id']=$id;if(!empty($headerSeed['name']))DuplexArtwork::warm($base,$data,$api->scope(),$headerSeed,cbml_get($entry,'meta',array()));$a=CbmlMetadata::isSeries($seed)?new CbmlA2Series($data,$api->scope(),'a2v19:'.$id):new CbmlA2($data,$api->scope(),'a2v19:'.$id);
    $netFailures=0;self::stage($a,$job,'native');$d=$api->movie($id);if(cbml_get($seed,'tab')==='series'){$d['tab']='series';if(!isset($d['seasons']))$d['seasons']=array();}$metadata=new DuplexMetadata($base,$data);$meta=$metadata->get($d);
    if(CbmlMetadata::isSeries($d)){$raw=$metadata->seriesDetails($d);if($raw)foreach(CbmlMetadata::sanitize($raw)as $k=>$v)if($v)$meta[$k]=$v;}
    if(!self::active($dir,$id,$job))throw new Exception('LOAD_CANCELLED');
    $nativeD=$d;if(CbmlMetadata::isSeries($d)&&!empty($meta['year']))$nativeD['year']=$meta['year'];self::saveNative($a,CbmlNative::open($base,$api->scope(),$nativeD,$meta),$job);
    $a=self::rebuild($base,$data,$api,$d,$meta,$catalog,$metadata,$job);self::stage($a,$job,'primary');
    $deadline=microtime(true)+35;
    do{$kp=CbmlStore::read($path.'.kp19');if(cbml_get($kp,'job')===$job&&cbml_get($kp,'done'))break;if(!self::active($dir,$id,$job))throw new Exception('LOAD_CANCELLED');usleep(150000);}while(microtime(true)<$deadline);
    $netFailures+=(int)cbml_get($kp,'failed',0);$a=self::rebuild($base,$data,$api,$d,$meta,$catalog,$metadata,$job);
    if(CbmlA2Extra::key($dir)&&self::active($dir,$id,$job)){$kid=CbmlA2Extra::filmId($a->card,$dir,false);if($kid){$paths=array('/api/v2.2/films/'.$kid,'/api/v1/staff?filmId='.$kid);if(!empty($a->card['is_series']))$paths[]='/api/v2.2/films/'.$kid.'/seasons';$netFailures+=CbmlA2Extra::prefetch($dir,$paths);$a=self::rebuild($base,$data,$api,$d,$meta,$catalog,$metadata,$job);}}
    self::stage($a,$job,'extras');
    if(CbmlA2Extra::key($dir)&&self::active($dir,$id,$job)){
     $kid=CbmlA2Extra::filmId($a->card,$dir,false);
     if($kid){$prefix='/api/v2.2/films/'.$kid;$netFailures+=CbmlA2Extra::prefetch($dir,array($prefix.'/reviews?page=1&order=USER_POSITIVE_RATING_DESC',$prefix.'/facts',$prefix.'/videos',$prefix.'/distributions',$prefix.'/box_office',$prefix.'/awards'),function()use($dir,$id,$job){return CbmlA2Load::active($dir,$id,$job);});}
    }
    if(self::active($dir,$id,$job)){$a=self::rebuild($base,$data,$api,$d,$meta,$catalog,$metadata,$job);self::stage($a,$job,'done',array('until'=>time()+($netFailures?120:900),'api_errors'=>$netFailures));}
   }
  }catch(Exception $e){if($mode==='kp')CbmlStore::write($path.'.kp19',array('job'=>$job,'done'=>true,'at'=>microtime(true),'failed'=>isset($kpFailed)?$kpFailed:1));elseif(isset($a)&&self::active($dir,$id,$job))self::stage($a,$job,'error',array('until'=>time()+30,'error'=>preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'LOAD_FAILED'));}
  flock($lock,LOCK_UN);fclose($lock);
 }
}
