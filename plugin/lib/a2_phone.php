<?php
/* One-time LAN key entry. Neither the QR code nor an HTTP response contains the API key. */
class CbmlA2Phone {
 static function path($data,$id){if(!preg_match('/^[a-f0-9]{40}$/D',(string)$id))throw new Exception('PHONE_LINK_INVALID');return $data.'/a2/phone-'.$id.'.json';}
 static function ip(){
  $out=array();@exec('ifconfig 2>/dev/null',$out);$interface='';$ips=array();
  foreach($out as $line){
   if(preg_match('/^([^\s:]+)/',$line,$m))$interface=$m[1];
   if($interface&&preg_match('/\binet(?: addr:)?\s*([0-9]{1,3}(?:\.[0-9]{1,3}){3})/',$line,$m)&&strpos($m[1],'127.')!==0&&$m[1]!=='0.0.0.0')$ips[$interface]=$m[1];
  }
  foreach(array('eth0','wlan0') as $interface)if(isset($ips[$interface]))return $ips[$interface];
  foreach($ips as $interface=>$ip)if(!preg_match('/^(tun|wg|ppp|lo)/',$interface))return $ip;
  return '';
 }
 static function pngChunk($type,$bytes){return pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));}
 static function qr($url){
  require_once dirname(__FILE__).'/qr/qrcode.php';
  $code=CbmlQRCode::getMinimumQRCode($url,CbmlQR_ERROR_CORRECT_LEVEL_M);$n=$code->getModuleCount();$quiet=4;$scale=max(1,(int)floor(410/($n+2*$quiet)));$side=($n+2*$quiet)*$scale;
  $white="\0".str_repeat("\xff",$side);$raw=str_repeat($white,$quiet*$scale);
  for($row=0;$row<$n;$row++){
   $line="\0".str_repeat("\xff",$quiet*$scale);
   for($col=0;$col<$n;$col++)$line.=str_repeat($code->isDark($row,$col)?"\0":"\xff",$scale);
   $line.=str_repeat("\xff",$quiet*$scale);$raw.=str_repeat($line,$scale);
  }
  $raw.=str_repeat($white,$quiet*$scale);
  return array("\x89PNG\r\n\x1a\n".self::pngChunk('IHDR',pack('NNCCCCC',$side,$side,8,0,0,0,0)).self::pngChunk('IDAT',gzcompress($raw,9)).self::pngChunk('IEND',''),$side);
 }
 static function start($data,$provider='kinopoisk'){
  if(!in_array($provider,array('kinopoisk','tmdb'),true))throw new Exception('PHONE_PROVIDER');
  $ip=self::ip();if($ip==='')throw new Exception('PHONE_NETWORK_UNAVAILABLE');
  $handle=@fopen('/dev/urandom','rb');$random=$handle?fread($handle,16):false;if($handle)fclose($handle);
  if(!is_string($random)||strlen($random)!==16)throw new Exception('PHONE_LINK_UNAVAILABLE');
  $token=bin2hex($random);$id=sha1($token);$port=getenv('HD_HTTP_LOCAL_PORT');
  $host=$ip;if(is_string($port)&&ctype_digit($port)&&(int)$port>0&&(int)$port<=65535&&$port!=='80')$host.=':'.$port;
  $url='http://'.$host.'/cgi-bin/plugins/'.CbmlMenu::PLUGIN.'/kinopoisk?t='.$token;
  $path=self::path($data,$id);$qr=$data.'/a2/phone-'.$id.'.png';$png=self::qr($url);
  $session=array('provider'=>$provider,'token'=>$token,'url'=>$url,'host'=>$host,'until'=>time()+900,'status'=>'pending','qr'=>$qr,'side'=>$png[1]);
  CbmlStore::write($path,$session);CbmlMenu::assertMutable($qr);
  if(@file_put_contents($qr,$png[0],LOCK_EX)!==strlen($png[0]))throw new Exception('PHONE_LINK_UNAVAILABLE');@chmod($qr,0644);
  return cbml_open('kp_phone:'.$id,$provider==='tmdb'?'Ключ TMDb':'Ключ Кинопоиска');
 }
 static function authority($s){
  $s=strtolower(trim((string)$s));if(strpos($s,'http://')===0)$s=substr($s,7);
  if(strpos($s,'/')!==false||strpos($s,'@')!==false||strpos($s,'https:')===0)return '!invalid';
  return preg_replace('/:80$/D','',$s);
 }
 static function same($a,$b){
  if(!is_string($a)||!is_string($b)||strlen($a)!==strlen($b))return false;
  if(function_exists('hash_equals'))return hash_equals($a,$b);
  $diff=0;for($i=0;$i<strlen($a);$i++)$diff|=ord($a[$i])^ord($b[$i]);return $diff===0;
 }
 static function ownership($path,$reference){
  $p=is_file($path)?$path:$reference;return array(@fileowner($p),@filegroup($p));
 }
 static function restoreOwner($path,$owner){
  if($owner[0]!==false)@chown($path,$owner[0]);if($owner[1]!==false)@chgrp($path,$owner[1]);@chmod($path,0600);
 }
 static function receive($data,$token,$method,$post,$host='',$origin='',$length=0){
  if(!preg_match('/^[a-f0-9]{32}$/D',(string)$token))return array(403,'Ссылка недоступна. Откройте ввод ключа на телевизоре.');
  $path=self::path($data,sha1($token));$s=CbmlStore::read($path);
  if(!$s)return array(403,'Этот QR-код больше не действует. Откройте «Ввести API-ключ с телефона» на телевизоре и отсканируйте новый код.');
  if(cbml_get($s,'status')==='saved')return array(200,'Ключ уже сохранён на Дуне. Можно вернуться к телевизору.');
  if(cbml_get($s,'until',0)<time())return array(410,'Время ввода истекло. На телевизоре откройте «Ввести API-ключ с телефона» заново.');
  if(!self::same(cbml_get($s,'token',''),$token)||cbml_get($s,'status')!=='pending')return array(403,'Откройте ввод ключа на телевизоре и отсканируйте новый QR-код.');
  if($host!==''&&!self::same(self::authority($host),self::authority($s['host'])))return array(403,'Адрес страницы отличается от QR-кода. Откройте новую ссылку с телевизора.');
  if($method==='GET')return array(200,'');
  /* Safari may send an opaque origin with a no-referrer form. The one-time nonce and Host remain mandatory. */
  if($origin!==''&&$origin!=='null'&&!self::same(self::authority($origin),self::authority('http://'.$s['host'])))return array(403,'Откройте страницу в Safari или Chrome и вставьте ключ ещё раз.');
  if($method!=='POST'||$length>4096)return array(400,'Не удалось принять ключ.');
  $provider=cbml_get($s,'provider','kinopoisk');
  $key=trim((string)cbml_get($post,$provider==='tmdb'?'tmdb_key':'kp_key',''));
  if($provider==='tmdb'?!DuplexTmdb::validKey($key):!preg_match('/^[A-Za-z0-9_-]{20,128}$/D',$key))return array(400,$provider==='tmdb'?'Вставьте API Key или Read Access Token TMDb целиком.':'Вставьте полный API-ключ Кинопоиска.');
  $owner=self::ownership($path,dirname($path));$cfg=$provider==='tmdb'?DuplexTmdb::configPath($data.'/a2/settings'):CbmlA2Extra::configPath($data.'/a2/settings');$cfgOwner=self::ownership($cfg,$path);
  if($provider==='tmdb')DuplexTmdb::saveKey($data.'/a2/settings',$key);else CbmlA2Extra::saveKey($data.'/a2/settings',$key);self::restoreOwner($cfg,$cfgOwner);
  $s['status']='saved';$s['until']=time();unset($s['token']);CbmlStore::write($path,$s);self::restoreOwner($path,$owner);
  return array(200,($provider==='tmdb'?'Ключ TMDb':'Ключ Кинопоиска').' сохранён. Можно вернуться к телевизору.');
 }
 static function view($data,$id){
  $s=CbmlStore::read(self::path($data,$id));if(!$s)throw new Exception('PHONE_LINK_INVALID');
  $nodes=array(CbmlA2Skin::dialogFrame(160,70,1600,940,CbmlA2Skin::dialog()));
  $label=function($text,$x,$y,$w,$h,$size,$color='#FFE9ECF1')use(&$nodes){$text=str_replace('\\n',"\n",$text);$nodes[]=a2_node('ttf_label',$x,$y,$w,$h,array('text'=>$text,'font_size'=>$size,'text_color'=>$color,'max_num_lines'=>3,'fit'=>'insert_ellipsis'));};
  $label(cbml_get($s,'provider')==='tmdb'?'Ключ TMDb':'Ключ Кинопоиска',224,120,1400,80,48);
  $label('Откройте камеру телефона\nи отсканируйте QR-код.',224,290,870,150,34);
  $label('Вставьте API-ключ в открывшуюся страницу.\nТелефон должен быть в той же сети, что и Дуня.',224,490,870,150,29);
  $label('Ссылка действует 15 минут.\nСам ключ в QR-код не включён.',224,670,870,90,25,'#FFB8C6D5');
  $nodes[]=a2_node('image',1240,310,$s['side'],$s['side'],array('url'=>'file://'.$s['qr'],'alpha'=>255,'keep_aspect_ratio'=>false,'upscale_enabled'=>false));
  $label(str_replace('?t=',"\n?t=",$s['url']),224,820,1420,90,22,'#FFB8C6D5');$label('RETURN · Закрыть',224,951,1400,40,24,'#FFB8C6D5');
  return array('view_kind'=>'view_gcomps','multiple_views_supported'=>false,
   'data'=>array('window_def'=>array('background_color'=>'#FF08111C','comp_defs'=>$nodes),
    'sel_state'=>'','actions'=>array('timer'=>cbml_input('kp_phone_tick',array('phone_id'=>$id))),
    'timer'=>array('delay_ms'=>1200)));
 }
 static function tick($data,$id){
  $s=CbmlStore::read(self::path($data,$id));
  if(cbml_get($s,'status')==='saved')return a2_action('close_and_run',array('post_action'=>cbml_message('Ключ сохранён.')));
  if(!$s||cbml_get($s,'until',0)<time())return a2_action('close_and_run',array('post_action'=>cbml_message('Ссылка истекла. Откройте ввод ключа с телефона ещё раз.')));
  if(cbml_get($s,'until',0)<time()+300){$s['until']=time()+900;CbmlStore::write(self::path($data,$id),$s);}
  return a2_action('change_behaviour',array('actions'=>array('timer'=>cbml_input('kp_phone_tick',array('phone_id'=>$id))),'timer'=>array('delay_ms'=>1200)));
 }
}
