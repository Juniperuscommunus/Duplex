<?php
require_once dirname(__FILE__).'/a2_editor.php';
require_once dirname(__FILE__).'/diagnostic.php';
/* One antialiased bitmap per image. All decoding/masking runs in the image
   loader, never in the remote-control callback. Public artwork only. */
class CbmlA2Images {
 public static $enabled=null;
 static function root(){return dirname(dirname(__FILE__));}
 static function dir(){return rtrim(getenv('FS_PREFIX'),'/').'/flashdata/plugins_data/duplex/a2/images';}
 static function binary(){
  $m=strtolower(php_uname('m'));$name=preg_match('/aarch64|arm64|armv8/',$m)?'arm64':(preg_match('/^arm/',$m)?'arm':'');
  $p=self::root().'/bin/a2_image_'.$name;return $name&&is_executable($p)?$p:'';
 }
 static function port(){
  $port=getenv('HD_HTTP_LOCAL_PORT');
  return ctype_digit((string)$port)&&(int)$port>0&&(int)$port<=65535?(string)(int)$port:'80';
 }
 static function fingerprint($binary){
  return $binary?basename($binary).':'.(int)@filemtime($binary).':'.(int)@filesize($binary).':'.self::port():'';
 }
 static function enabled(){
  if(self::$enabled!==null)return self::$enabled;
  $binary=self::binary();$ready=CbmlStore::read(self::dir().'/.ready109.json');
  self::$enabled=$binary&&is_array($ready)&&!empty($ready['ok'])&&cbml_get($ready,'fingerprint')===self::fingerprint($binary);
  return (bool)self::$enabled;
 }
 /* Called during enable, never from a remote-control or row-render callback. */
 static function refreshCapability(){
  $binary=self::binary();$ok=false;$status=1;$reason='helper';
  if($binary&&function_exists('exec')){
   $in=self::root().'/icons/plugin.png';$out=rtrim(sys_get_temp_dir(),'/').'/duplex-image-check-'.getmypid().'.png';
   @unlink($out);$result=array();
   @exec('GOMAXPROCS=1 '.escapeshellarg($binary).' --in '.escapeshellarg($in).' --out '.escapeshellarg($out).' --w 2 --h 2 --r 1 --fit cover 2>/dev/null',$result,$status);
   $size=$status===0?@getimagesize($out):false;@unlink($out);
   if($size&&$size[0]===2&&$size[1]===2){
    $reason='curl_missing';
    if(function_exists('curl_init')){
     $reason='cgi';$url='http://127.0.0.1'.(self::port()==='80'?'':':'.self::port()).'/cgi-bin/plugins/duplex/image?probe=1';
     $c=curl_init($url);curl_setopt($c,CURLOPT_RETURNTRANSFER,true);curl_setopt($c,CURLOPT_FOLLOWLOCATION,false);
     if(defined('CURLOPT_TIMEOUT_MS')){curl_setopt($c,CURLOPT_CONNECTTIMEOUT_MS,500);curl_setopt($c,CURLOPT_TIMEOUT_MS,2000);}
     else{curl_setopt($c,CURLOPT_CONNECTTIMEOUT,1);curl_setopt($c,CURLOPT_TIMEOUT,2);}
     $body=@curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
     $ok=$status===200&&$body==='duplex-image-ready';if(!$ok&&$status===200)$reason='cgi_response';
    }
   }
  }
  $record=array('ok'=>$ok,'fingerprint'=>self::fingerprint($binary));
  try{CbmlStore::write(self::dir().'/.ready109.json',$record);}catch(Exception $e){$ok=false;}
  self::$enabled=$ok;if(!$ok)DuplexLog::limited('IMAGE_PIPELINE_UNAVAILABLE',array('reason'=>$reason,'status'=>(string)(int)$status));
  else DuplexLog::event('IMAGE_PIPELINE_READY');
  return $ok;
 }
 static function fallback($id){
  if(!preg_match('/^[a-f0-9]{40}$/D',(string)$id))return '';
  $spec=CbmlStore::read(self::dir().'/'.$id.'.json');
  if(!is_array($spec)||sha1(json_encode($spec))!==$id||cbml_get($spec,'v')!==21)return '';
  return self::source(cbml_get($spec,'url',''));
 }

 static function original($url){
  if(!is_string($url)||!preg_match('~^http://127[.]0[.]0[.]1(?::[0-9]+)?/cgi-bin/plugins/duplex/image[?]i=([a-f0-9]{40})$~D',$url,$m))return $url;
  $source=self::fallback($m[1]);
  return $source!==''&&substr($source,0,1)==='/'?'file://'.$source:$source;
 }
 static function nativeCache($url,$logo=false){
  $p=@parse_url($url);if(!is_array($p)||!isset($p['scheme'],$p['host'],$p['path'])||isset($p['query'])||isset($p['fragment'])||isset($p['port'])||isset($p['user'])||isset($p['pass']))return '';
  if(!in_array(strtolower($p['scheme']),array('http','https'),true)||!preg_match('~^[A-Za-z0-9.-]+$~D',$p['host'])||!preg_match('~^/[A-Za-z0-9/_.-]+$~D',$p['path']))return '';
  $paths=array($p['path']);if($logo&&strtolower($p['host'])==='image.tmdb.org'&&preg_match('~^/t/p/(?:original|w[0-9]+)/([A-Za-z0-9_-]+[.]png)$~D',$p['path'],$m))$paths=array_unique(array($p['path'],'/t/p/original/'.$m[1],'/t/p/w780/'.$m[1]));
  $prefix=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/image_cache/main/';
  foreach($paths as$path)foreach($p['scheme']==='https'?array('s.','h.'):array('h.','s.')as$scheme){
   $file=$prefix.$scheme.$p['host'].str_replace('/','@2F',$path);
   if(is_file($file)&&filesize($file)>24){$h=@fopen($file,'rb');$magic=$h?fread($h,12):'';if($h)fclose($h);
    if(substr($magic,0,2)==="\xff\xd8"||substr($magic,0,8)==="\x89PNG\r\n\x1a\n"||substr($magic,0,3)==='GIF'||substr($magic,0,4)==='RIFF')return $file;
   }
  }return '';
 }
 static function source($url,$validate=true){
  $main=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/image_cache/main/';
  if(strpos($url,'file://'.$main)===0&&preg_match('~^[hs][.][A-Za-z0-9@._=-]+$~D',substr($url,strlen('file://'.$main)))){$file=substr($url,7);return !$validate||is_file($file)?$file:'';}
  $native=self::nativeCache($url);if($native)return $native;
  if(preg_match('~^plugin_file://(?:%duplex%/)?a2/([a-z0-9_-]+\.png)$~D',$url,$m))return self::root().'/a2/'.$m[1];
  $people=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/duplex_people_favorites/';if(strpos($url,'file://'.$people)===0&&preg_match('~^duplex-[a-f0-9]{24}/photo[.]png$~D',substr($url,strlen('file://'.$people)))){$local=substr($url,7);return is_file($local)?$local:'';}
  if(substr($url,0,7)==='file://'&&class_exists('CbmlA2Editor')){$local=CbmlA2Editor::localImage(substr($url,7),$validate);if($local)return substr($local,7);}
  if(preg_match('~^cached_image://(mdb/(?:movie_poster|coll_poster|person_photo|movie_fanart)/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png)):(https?://.+)$~D',$url,$m)){
   $path=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/image_cache/'.$m[1];
   return is_file($path)?$path:CbmlMetadata::url($m[2]);
  }
  if(preg_match('~^(?:file://)?(/flashdata/(?:image_cache/mdb/(?:movie_poster|coll_poster|person_photo|movie_fanart)|main_screen_items/@Movies)/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png))$~D',$url,$m)){
   $path=rtrim(getenv('FS_PREFIX'),'/').$m[1];return !$validate||is_file($path)?$path:'';
  }
  if(preg_match('~^plugin_file://(?:%shell_ext%/)?icons/(no_movie_poster\.png)$~D',$url,$m))return rtrim(getenv('FS_PREFIX'),'/').'/firmware_ext/plugins/shell_ext/icons/'.$m[1];
  return CbmlMetadata::url($url);
 }
 static function url($url,$w,$h,$radius,$fit='stretch'){
  if(!self::enabled()||!self::source($url,false))return '';
  $spec=array('v'=>21,'url'=>$url,'w'=>(int)$w,'h'=>(int)$h,'r'=>(int)$radius,'fit'=>$fit);$id=sha1(json_encode($spec));$dir=self::dir();
  if(!is_file($dir.'/'.$id.'.json')){CbmlStore::write($dir.'/'.$id.'.json',$spec);@chmod($dir.'/'.$id.'.json',0644);}
  $port=self::port();return 'http://127.0.0.1'.($port==='80'?'':':'.$port).'/cgi-bin/plugins/duplex/image?i='.$id;
 }
 static function thumbnail($url,$w,$h,$fit='stretch'){
  // Only small cover/still bitmaps. Keep large artwork and portrait crops intact.
  if($w>360||$h>540||$fit==='portrait')return $url;
  $p=@parse_url($url);if(!is_array($p)||!isset($p['host'])||isset($p['query'])||isset($p['fragment']))return $url;
  $host=strtolower($p['host']);$path=cbml_get($p,'path','');$portrait=$h>$w;
  if($host==='image.tmdb.org'&&preg_match('~^/t/p/(original|w[0-9]+)/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))$~iD',$path,$m)){
   $width=$portrait?342:500;if($m[1]!=='original'&&(int)substr($m[1],1)<=$width)return $url;
   return 'https://image.tmdb.org/t/p/w'.$width.'/'.$m[2];
  }
  if($host==='kinopoiskapiunofficial.tech'&&preg_match('~^/images/posters/kp/([0-9]+\.jpg)$~D',$path,$m))
   return 'https://kinopoiskapiunofficial.tech/images/posters/kp_small/'.$m[1];
  if($host==='avatars.mds.yandex.net'&&preg_match('~^(/get-kinopoisk-image/[^/]+/[^/]+/)(orig|([0-9]+)x[0-9]*)$~D',$path,$m)){
   if($m[2]!=='orig'&&(int)$m[3]<=300)return $url;
   return 'https://avatars.mds.yandex.net'.$m[1].'300x';
  }
  if($portrait&&in_array($host,array('www.thetvdb.com','artworks.thetvdb.com'),true)&&preg_match('~^/banners/(seasons/[A-Za-z0-9_./-]+\.(?:jpg|jpeg|png))$~iD',$path,$m))
   return 'https://'.$host.'/banners/_cache/'.$m[1];
  return $url;
 }
 static function fetchBest($dir,$url,$w,$h,$fit){
  $small=self::thumbnail($url,$w,$h,$fit);$urls=$small===$url?array($url):array($small,$url);
  // Reuse an existing full source before starting another download.
  foreach($urls as $candidate){$path=$dir.'/source-'.sha1($candidate).'.bin';if(is_file($path)&&filesize($path)>24)return self::fetch($candidate,$path);}
  foreach($urls as $candidate){$source=self::fetch($candidate,$dir.'/source-'.sha1($candidate).'.bin');if($source)return $source;}
  return '';
 }
 static function fetch($url,$path){
  if(is_file($path)&&filesize($path)>24){if(time()-filemtime($path)>60)@touch($path);return $path;}
  $failed=$path.'.failed';clearstatcache(true,$failed);
  if(is_file($failed)&&time()-@filemtime($failed)<30)return '';
  $source=self::source($url);if(!$source)return '';
  if(substr($source,0,1)==='/')return is_file($source)?$source:'';
  if(!function_exists('curl_init'))return '';
  $tmp=$path.'.download.'.getmypid();$h=@fopen($tmp,'wb');if(!$h)return '';$bytes=0;
  $c=curl_init($source);curl_setopt($c,CURLOPT_FOLLOWLOCATION,true);curl_setopt($c,CURLOPT_MAXREDIRS,3);
  curl_setopt($c,CURLOPT_CONNECTTIMEOUT,1);if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,3500);else curl_setopt($c,CURLOPT_TIMEOUT,4);
  curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);
  $ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
  curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use($h,&$bytes){$bytes+=strlen($buf);if($bytes>6291456)return 0;return fwrite($h,$buf);});
  $ok=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);fclose($h);
  $size=$ok&&$status===200?@getimagesize($tmp):false;
  if(!$size||$size[0]<1||$size[1]<1||$size[0]>8192||$size[1]>8192||$size[0]*$size[1]>24000000){@unlink($tmp);@touch($failed);return '';}
  @chmod($tmp,0644);if(!@rename($tmp,$path)){@unlink($tmp);return '';}@unlink($failed);return $path;
 }
 static function trim($keep){
  $dir=self::dir();$marker=$dir.'/.gc';if(is_file($marker)&&time()-filemtime($marker)<3600)return;@touch($marker);
  $files=array_merge((array)glob($dir.'/*.png'),(array)glob($dir.'/source-*.bin'));$total=0;$entries=array();
  foreach($files as $file){$size=(int)@filesize($file);$total+=$size;$entries[]=array($file,$size,(int)@filemtime($file));}
  if($total<=268435456)return;
  usort($entries,function($a,$b){return $a[2]-$b[2];});
  foreach($entries as $e){if($total<=201326592)break;if($e[0]===$keep||$e[2]>time()-300)continue;if(@unlink($e[0]))$total-=$e[1];}
 }
 static function render($id){
  if(!preg_match('/^[a-f0-9]{40}$/D',(string)$id))return '';
  $dir=self::dir();$path=$dir.'/'.$id.'.png';if(is_file($path)&&filesize($path)>24){if(time()-filemtime($path)>60)@touch($path);return $path;}
  $spec=CbmlStore::read($dir.'/'.$id.'.json');if(!is_array($spec)||sha1(json_encode($spec))!==$id||cbml_get($spec,'v')!==21)return '';
  foreach(array('w','h','r') as $k)if(!isset($spec[$k])||!is_int($spec[$k]))return '';
  if($spec['w']<1||$spec['w']>1920||$spec['h']<1||$spec['h']>1080||$spec['r']<0||$spec['r']>min($spec['w'],$spec['h'])/2||!in_array($spec['fit'],array('stretch','cover','portrait'),true))return '';
  $binary=self::binary();if(!$binary){DuplexLog::limited('IMAGE_HELPER_UNAVAILABLE');return '';}
  $lock=@fopen($path.'.lock','c');if(!$lock||!flock($lock,LOCK_EX)){if($lock)fclose($lock);return '';}
  if(is_file($path)&&filesize($path)>24){flock($lock,LOCK_UN);fclose($lock);return $path;}
  $source=self::fetchBest($dir,$spec['url'],$spec['w'],$spec['h'],$spec['fit']);
  if(!$source)DuplexLog::limited('IMAGE_FETCH_FAILED');
  if($source){
   $args=' --in '.escapeshellarg($source).' --out '.escapeshellarg($path).' --w '.$spec['w'].' --h '.$spec['h'].' --r '.$spec['r'].' --fit '.escapeshellarg($spec['fit']);
   $out=array();$status=1;@exec('GOMAXPROCS=1 '.escapeshellarg($binary).$args.' 2>/dev/null',$out,$status);
   // WebP/AVIF sources can be decoded by the existing firmware when available.
   if($status!==0){
    $ff=rtrim(getenv('FS_PREFIX'),'/').'/firmware/bin/ffmpeg';$jpeg=$path.'.source.jpg';
    if(is_executable($ff))@exec(escapeshellarg($ff).' -v error -y -i '.escapeshellarg($source).' -frames:v 1 -c:v mjpeg -q:v 2 '.escapeshellarg($jpeg).' > /dev/null 2>&1');
    if(is_file($jpeg)){$args=' --in '.escapeshellarg($jpeg).' --out '.escapeshellarg($path).' --w '.$spec['w'].' --h '.$spec['h'].' --r '.$spec['r'].' --fit '.escapeshellarg($spec['fit']);@exec('GOMAXPROCS=1 '.escapeshellarg($binary).$args.' 2>/dev/null',$out,$status);@unlink($jpeg);}
   }
  }
  flock($lock,LOCK_UN);fclose($lock);if(is_file($path)&&filesize($path)>24){self::trim($path);return $path;}DuplexLog::limited('IMAGE_RENDER_FAILED');return '';
 }
}
