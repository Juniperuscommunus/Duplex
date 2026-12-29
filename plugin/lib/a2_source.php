<?php
/* Public read-only AIOMetadata configuration used in Melange's catalog.php.
   The Dune authorization suffix is only attached to Dune MDB requests. */
class CbmlA2Source {
 /* Shared read-only instance configuration published by a1d4r/dune-hd-melange, plugin/melange/catalog.php. Not a personal API key. */
 const META='https://aiometadata.kompotik.com/stremio/e3778c33-0d0e-4d2e-a4db-a817b2d506f4/meta/movie/';
 public static $imageTransport=null;
 public static $metadataTransport=null;
  public static $nativeBatchTransport=null;
 static function cachedLogo($dir,$url,$timeout=1400,$online=true){
  if(strpos((string)$url,'file://')===0)return DuplexArtwork::local($dir,$url);
  if(preg_match('~^https?://image\.tmdb\.org/t/p/(?:original|w[0-9]+)/([A-Za-z0-9_-]+\.png)$~iD',(string)$url,$match))$url='https://image.tmdb.org/t/p/w780/'.$match[1];
  if(!preg_match('~^https://(?:image\.tmdb\.org/t/p/[a-z0-9_]+/[A-Za-z0-9_-]+\.png|avatars\.mds\.yandex\.net/(?:get-kinopoisk-image|get-ott)/[A-Za-z0-9_/-]+)$~D',(string)$url))return '';
  $file=$dir.'/logo-'.sha1($url).'.png';
  if(is_file($file)&&filesize($file)>24)return 'file://'.$file;
  if(class_exists('CbmlA2Images',false)){$native=CbmlA2Images::nativeCache($url,true);if($native)return 'file://'.$native;}
  if(!$online)return '';
  $failed=CbmlStore::read($file.'.fail');if(cbml_get($failed,'until',0)>time())return '';
  if(!function_exists('curl_init')&&!self::$imageTransport)return '';
  $body='';$ok=false;
  if(self::$imageTransport){$body=call_user_func(self::$imageTransport,$url);$ok=is_string($body);}
  else{
   $c=curl_init($url);curl_setopt($c,CURLOPT_CONNECTTIMEOUT,1);
   if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,$timeout);else curl_setopt($c,CURLOPT_TIMEOUT,2);
   curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);
   $ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
   curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$body){if(strlen($body)+strlen($buf)>2097152)return 0;$body.=$buf;return strlen($buf);});
   $ok=curl_exec($c)&&curl_getinfo($c,CURLINFO_HTTP_CODE)===200;curl_close($c);
  }
  if(!$ok||!is_string($body)||substr($body,0,8)!=="\x89PNG\r\n\x1a\n") {CbmlStore::write($file.'.fail',array('until'=>time()+15));return '';}
  CbmlMenu::assertMutable($file);if(!is_dir($dir))@mkdir($dir,0770,true);
  $tmp=$file.'.tmp.'.getmypid();
  if(@file_put_contents($tmp,$body,LOCK_EX)!==strlen($body))return '';
  $size=@getimagesize($tmp);if(!$size||$size[0]<4||$size[1]<4){@unlink($tmp);return '';}
  @chmod($tmp,0644);if(!@rename($tmp,$file)){@unlink($tmp);return '';}
  return 'file://'.$file;
 }
 static function photoUrl($url){
  if(!is_string($url)||trim($url)==='')return '';
  $url=trim($url);$u=@parse_url($url);
  if(is_array($u)&&preg_match('~/(?:null|undefined|none)(?:\.[a-z]+)?/?$~i',cbml_get($u,'path','')))return '';
  if(is_array($u)&&isset($u['host'])&&strtolower($u['host'])==='image.tmdb.org'){
   if(!preg_match('~^/t/p/(?:original|w[0-9]+)/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))$~iD',cbml_get($u,'path',''),$m))return '';
   return 'https://image.tmdb.org/t/p/w342/'.$m[1];
  }
  return $url;
 }
 static function fetch($url,$ms){
  if(self::$metadataTransport)return call_user_func(self::$metadataTransport,$url,$ms);
  if(!function_exists('curl_init'))return null;
  $c=curl_init($url);$body='';
  curl_setopt($c,CURLOPT_CONNECTTIMEOUT,2);
  if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,$ms);
  else curl_setopt($c,CURLOPT_TIMEOUT,3);
  curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);
  curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);
  $ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';
  if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
  curl_setopt($c,CURLOPT_ENCODING,'');
  curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$body){
   if(strlen($body)+strlen($buf)>4194304)return 0;
   $body.=$buf;return strlen($buf);
  });
  $ok=curl_exec($c);$code=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
  if(!$ok||$code!==200)return null;
  return json_decode($body,true);
 }
 static function mdb($op,$id,$params=array()){
  if(!preg_match('/^[a-f0-9]{24}$/D',$id))return null;
  $base=rtrim(getenv('FS_PREFIX'),'/');
  $auth=trim((string)@file_get_contents($base.'/tmp/dune_auth.txt'));
  $server=trim((string)@file_get_contents($base.'/tmp/dunemdb_api_url.txt'));
  if(!$server)$server='http://dunemdb.dune-hd.com:5535/';
  if(!$auth||!preg_match('~^https?://[a-z0-9.:-]+/?$~iD',$server))return null;
  $r=self::fetch(rtrim($server,'/').'/'.$op.'/'.$id.'?'.($op==='moviesByPerson'?'perPage=1000&':'').($params?http_build_query($params).'&':'').$auth,3500);
  return cbml_get($r,'code')==100?cbml_get($r,'result'):null;
 }
  /* Dune's own moviesByIds operation. Only the detached artwork adapter calls
     it; a short catalogue answer does not carry the external IDs or title art. */
  static function mdbArtworkBatch($ids){
   $ids=array_values(array_unique(array_filter($ids,function($id){return is_string($id)&&preg_match('/^[a-f0-9]{24}$/D',$id);})));$ids=array_slice($ids,0,12);if(!$ids)return array();
   if(self::$nativeBatchTransport)return (array)call_user_func(self::$nativeBatchTransport,$ids);
   $base=rtrim(getenv('FS_PREFIX'),'/');$auth=trim((string)@file_get_contents($base.'/tmp/dune_auth.txt'));$server=trim((string)@file_get_contents($base.'/tmp/dunemdb_api_url.txt'));
   if(!$server)$server='http://dunemdb.dune-hd.com:5535/';if(!$auth||!preg_match('~^https?://[a-z0-9.:-]+/?$~iD',$server)||!function_exists('curl_init'))return array();
   $c=curl_init(rtrim($server,'/').'/moviesByIds?lang=ru&movieAnswerType=full&'.$auth);$body='';
   curl_setopt_array($c,array(CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>array('Content-Type: application/json'),CURLOPT_POSTFIELDS=>json_encode(array('ids'=>$ids)),CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>3,CURLOPT_ENCODING=>'',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2));
   $ca=$base.'/firmware/certs/ca-bundle.crt';if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
   curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$body){if(strlen($body)+strlen($buf)>4194304)return 0;$body.=$buf;return strlen($buf);});
   $ok=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);if(!$ok||$status!==200)return array();$r=json_decode($body,true);return cbml_get($r,'code')==100?(array)cbml_get($r,'result',array()):array();
  }
 static function artwork($dir,$meta,$year,$timeout=2300,$online=true){
  $out=array();$logo=CbmlPreview::seriesLogo($meta);if($logo)$out['logo']=$logo;
  $b=cbml_get($meta,'imgBackdrops',array());if(!empty($b[0]))$out['background']=$b[0];
  $seed=array('sources'=>cbml_get($meta,'sources',array()),'is_series'=>cbml_get($meta,'type')==='series','year'=>$year);
  if(empty($out['logo'])||empty($out['background'])){
   $official=DuplexTmdb::details($dir,$seed,false);
   foreach(cbml_get(cbml_get($official,'images',array()),'logos',array())as$l)if(empty($out['logo'])&&cbml_get($l,'iso_639_1')==='ru'){$out['logo']=DuplexTmdb::image($l['file_path'],'w500');break;}
   $bg=DuplexTmdb::image(cbml_get($official,'backdrop_path',''),'w1280');if(empty($out['background'])&&$bg)$out['background']=$bg;
  }
  /* Reuse previously downloaded TMDb artwork without contacting the retired proxy. */
  $sources=cbml_get($meta,'sources',array());$imdb=cbml_get($sources,'IMDB','');$tmdb=cbml_get($sources,$seed['is_series']?'TheMovieDBTV':'TheMovieDB','');$key='';
  if(preg_match('/^(?:tt)?([0-9]{5,12})$/D',$imdb,$m))$key='tt'.$m[1];elseif(ctype_digit((string)$tmdb))$key='tmdb-'.$tmdb;
  if($key){$old=CbmlStore::read($dir.'/art-v3-'.($seed['is_series']?'series':'movie').'-'.$key.'.json');foreach(array('logo','background')as$k)if(empty($out[$k])&&!empty($old['value'][$k]))$out[$k]=$old['value'][$k];}
  if(empty($out['logo'])||empty($out['background'])){
   $film=CbmlA2Extra::record($dir,$seed,$online);
   if(empty($out['logo'])){$logo=CbmlMetadata::url(cbml_get($film,'logoUrl',''));if($logo)$out['logo']=$logo;}
   if(empty($out['background'])){$bg=CbmlMetadata::url(cbml_get($film,'coverUrl',''));if($bg)$out['background']=$bg;}
  }return $out;
 }
 static function artFields($m,$key,$year,$type='movie'){
  if(!is_array($m)||cbml_get($m,'type')!==$type||($year&&abs((int)cbml_get($m,'year')-$year)>1))return array();
  if(!in_array($key,array(cbml_get($m,'imdb_id'),cbml_get($m,'id'),'tmdb:'.cbml_get($m,'_tmdbId')),true))return array();
  $a=array();
  if(cbml_get($m,'logoLang')==='ru'&&preg_match('~^https://(?:aiometadata\.kompotik\.com/poster-cache/logo/https://)?image\.tmdb\.org/t/p/[a-z0-9_]+/([A-Za-z0-9_-]+\.png)$~D',cbml_get($m,'logo',''),$match))
   $a['logo']='https://image.tmdb.org/t/p/w780/'.$match[1];
  if(preg_match('~^https://(?:aiometadata\.kompotik\.com/poster-cache/background/https://)?image\.tmdb\.org/t/p/[a-z0-9_]+/([A-Za-z0-9_-]+\.jpg)$~D',cbml_get($m,'background',''),$match))
   $a['background']='https://image.tmdb.org/t/p/w1280/'.$match[1];
  if(!empty($m['studios'][0])&&is_string($m['studios'][0]))$a['studio']=$m['studios'][0];
  return $a;
 }
 static function person($id,$dir,$p,$catalog,$job=0){
  $path=$dir.'/'.($job===2?'writer-':($job?'director-':'actor-')).$id.'.json';$old=CbmlStore::read($path);
  if(cbml_get($old,'until',0)>time()&&cbml_get($old,'profile_version',0)===14)return $old;
  if(is_file($dir.'/tmdb-credit-'.$id.'.json')){
   $a=DuplexTmdb::person($dir,$id,true,$job);
   if($a){$a['profile_version']=14;$a['until']=time()+604800;CbmlStore::write($path,$a);return $a;}
   if($old)return $old;
  }
  $credit=CbmlStore::read($dir.'/kp-credit-'.$id.'.json');
  if(ctype_digit((string)cbml_get($credit,'kp_staff_id',''))){
   $a=self::profile(array(),array(),$p,$catalog,$job);$a['original']=cbml_get($credit,'nameEn','');$a['kp_staff_id']=$credit['kp_staff_id'];
   $a=CbmlA2Extra::enrichPerson($dir,array(),$a,$job);$a['profile_version']=14;$a['until']=time()+604800;CbmlStore::write($path,$a);return $a;
  }
  $bio=self::mdb('person',$id);$works=self::mdb('moviesByPerson',$id);
  if(!$bio||!$works){if($old)return $old;}
  if(!$bio&&!$works)return null;
  $a=self::profile($bio,$works,$p,$catalog,$job);
  $a['profile_version']=14;$a['until']=time()+($bio&&$works?604800:120);
  CbmlStore::write($path,$a);
  return $a;
 }
 static function profile($bio,$works,$p,$catalog,$job=0){
  $name=a2_local(cbml_get($bio,'name',$p[0]));
  $photo=self::photoUrl(CbmlMetadata::url(a2_local(cbml_get($bio,'imgPhoto',''))));
  $facts=a2_local(cbml_get($bio,'facts',''));
  $facts=html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i',' ',(string)$facts)),ENT_QUOTES,'UTF-8');
  $facts=trim(preg_replace('/\s+/u',' ',$facts));
  $info=array();$date=(int)cbml_get($bio,'birthday',0);
  if($date&&$date!=-2147483648)$info[]=gmdate('d.m.Y',$date);
  if(!empty($bio['height'])&&$bio['height']>0)$info[]=$bio['height'].' см';
  $index=array();
  foreach(cbml_get($catalog,'items',array()) as $key=>$film){
   if(cbml_get($film,'tab')!=='movies'||empty($film['year']))continue;
   $title=preg_replace('/\s*\((?:4K|FHD|UHD|HDR|1080p|2160p)[^)]*\)/iu','',CbmlMetadata::cleanTitle($film['name']));
   $k=$film['year'].'/'.CbmlMatch::normalize($title);
   $index[$k][]=array((string)$key,cbml_get($film,'poster',''),$film['name']);
  }
  $list=array();
  foreach((array)$works as $m){
   if(!is_array($m)||empty($m['id'])||!preg_match('/^[a-f0-9]{24}$/D',$m['id']))continue;
   $jobs=cbml_get(cbml_get($m,'personContext',array()),'types',array());if($jobs&&!in_array($job,(array)$jobs))continue;
   $title=a2_local(cbml_get($m,'title',''));if(!$title)continue;$img=CbmlMetadata::url(a2_local(cbml_get($m,'imgPoster','')));if(!$img)continue;
   $nativeIndex=DuplexNative::index();$cid=cbml_get(cbml_get($nativeIndex,'ids',array()),$m['id']);$type=cbml_get($m,'type')==='series'?'tv':'movie';$year=(int)cbml_get($m,'year',0);
   $list[$m['id']]=array(CbmlMetadata::cleanTitle($title).($year?' ('.$year.')':''),$img,$cid,$m['id'],$year,array('source'=>'dune','type'=>$type,'name'=>$title,'meta'=>CbmlMetadata::sanitize($m)));
  }
  $list=array_values($list);
  usort($list,function($a,$b){
   if((bool)$a[2] !== (bool)$b[2])return $a[2]?-1:1;
   return $b[4]-$a[4];
  });
  return array('name'=>$name,'original'=>a2_local(cbml_get($bio,'nativeName','')),'photo'=>$photo?$photo:self::photoUrl($p[2]),
   'facts'=>$facts,'info'=>implode('    •    ',$info),'films'=>array_slice($list,0,10));
 }
}
