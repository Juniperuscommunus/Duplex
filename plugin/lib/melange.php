<?php
/* Duplex adapters for the unmodified Melange header/client, by a1d4r (MIT).
 * UI/layout/image URL/cache algorithms live in vendor/melange, not here. */
require_once dirname(__FILE__).'/vendor/melange/parse_core.php';
require_once dirname(__FILE__).'/vendor/melange/catalog.php';
require_once dirname(__FILE__).'/vendor/melange/kit.php';
if(!defined('MEL_PLUGIN'))define('MEL_PLUGIN','duplex');
require_once dirname(__FILE__).'/vendor/melange/view_catalog.php';
require_once dirname(__FILE__).'/vendor/melange/view_catalog_info.php';
require_once dirname(__FILE__).'/vendor/melange/host_bindings.php';
require_once dirname(__FILE__).'/vendor/melange/cp_meta.php';
require_once dirname(__FILE__).'/vendor/melange/cache_support.php';
MelCat::$logo=true;MelCat::$lang='ru';
class MelKit extends MelKitBuild {}
function mel_log($message) {} // The host owns logging; no provider URLs or personal paths in its log.
function mel_data_dir(){return DuplexNative::data().'/melange';}
function mel_write_file($path,$text){CbmlMenu::assertMutable($path);$tmp=$path.'.tmp.'.getmypid();if(@file_put_contents($tmp,$text)!==strlen($text))return false;@chmod($tmp,0600);return @rename($tmp,$path);}
function mel_catv_in($input,$key){return is_array($input)?cbml_get($input,$key,''):(isset($input->$key)?$input->$key:'');}
function mel_gc_plural($lang,$n,$key){$keys=array('one','few','many');$i=$n%10===1&&$n%100!==11?0:($n%10>=2&&$n%10<=4&&($n%100<12||$n%100>14)?1:2);return mel_tr($lang,$key.'_'.$keys[$i]);}
class DuplexMelange {
 static $titles=true;
 static $activeCard=null;
 static $requestType='';
 static $tiles=array();
 static function identity($c){
  $type=!empty($c['is_series'])?'series':'movie';$s=cbml_get($c,'sources',array());$imdb=(string)cbml_get($s,'IMDB','');if(ctype_digit($imdb))$imdb='tt'.$imdb;
  if(!preg_match('/^tt[0-9]{1,10}$/D',$imdb))$imdb='';$tmdb=(string)cbml_get($s,$type==='series'?'TheMovieDBTV':'TheMovieDB','');if(!preg_match('/^[1-9][0-9]{0,9}$/D',$tmdb))$tmdb='';
  $id=$imdb!==''?$imdb:($tmdb!==''?'tmdb:'.$tmdb:'');return array('type'=>$type,'id'=>$id,'imdb'=>$imdb,'tmdb'=>$tmdb,'key'=>$type.':'.$id);
 }
 static function proxy($url,$kind){
  $url=preg_replace('~^http://image[.]tmdb[.]org/~','https://image.tmdb.org/',(string)$url);$p=parse_url($url);if(!$p||isset($p['query'])||isset($p['user'])||isset($p['pass']))return '';
  if(preg_match('~^https://image[.]tmdb[.]org/t/p/[a-z0-9_]+/[A-Za-z0-9]{10,40}[.](?:jpg|png|svg)$~D',$url))return preg_replace('~stremio/$~','',MEL_CAT_BASE).'poster-cache/'.$kind.'/'.$url;
  $base=preg_replace('~stremio/$~','',MEL_CAT_BASE).'poster-cache/'.$kind.'/';return strpos($url,$base)===0?$url:'';
 }
 static function seed($c){
  $i=self::identity($c);$line=explode('    •    ',cbml_get($c,'line',''));$minutes=(int)cbml_get($c,'duration',0);
  if(!$minutes&&preg_match('/(?:(\d+) ч )?(\d+) мин/u',cbml_get($c,'line',''),$m))$minutes=(int)$m[1]*60+(int)$m[2];
  $genres=cbml_get($c,'genres',array());if(!$genres)foreach($line as$part)if(preg_match('/[а-яa-z]/iu',$part)&&strpos($part,' мин')===false&&strpos($part,' ч')===false){$genres=preg_split('/,\s*/u',$part);break;}
  $rates=array();$countries='';foreach(explode('     •     ',cbml_get($c,'ratings',''))as$p){if(preg_match('/^(IMDb|КП|TMDb)\s+([0-9.,]+)$/u',$p,$m))$rates[$m[1]]=str_replace(',','.',$m[2]);elseif($countries==='')$countries=$p;}
  $bg=cbml_get($c,'bg',array());$logo=cbml_get($c,'_logo_url',cbml_get($c,'logo',''));$logo=self::proxy($logo,'logo');$back=$bg?self::proxy($bg[((int)cbml_get($c,'_art_index',0))%count($bg)],'background'):'';
  $cast=array();foreach((array)cbml_get($c,'cast',array())as$p)if(!empty($p[0]))$cast[]=$p[0];if(!$cast)$cast=preg_split('/,\s*/u',cbml_get($c,'names',''),-1,PREG_SPLIT_NO_EMPTY);
  return mel_cat_tile(array('id'=>$i['id']!==''?$i['id']:'duplex-'.sha1(cbml_get($c,'_native_id',cbml_get($c,'name',''))),'type'=>$i['type'],'imdb_id'=>$i['imdb'],'_tmdbId'=>$i['tmdb'],'name'=>cbml_get($c,'name',''),'englishTitle'=>cbml_get($c,'original',''),'year'=>(string)cbml_get($c,'year',''),'description'=>CbmlA2::description(array('description'=>cbml_get($c,'desc',''))),'genres'=>$genres,'country'=>$countries,'runtime'=>$minutes>0?$minutes.'min':'','age'=>cbml_get($c,'age',preg_match('/(?:^|•)\s*(\d{1,2})\+?$/u',cbml_get($c,'line',''),$m)?$m[1].'+':''),'logo'=>$logo,'logoLang'=>$logo!==''?'ru':'','background'=>$back,'poster'=>cbml_get($c,'poster',''),'cast'=>$cast,'imdbRating'=>cbml_get($rates,'IMDb',''),'kpRating'=>cbml_get($rates,'КП',''),'seasons'=>(int)cbml_get($c,'season_count',0)),$i['type']);
 }
 static function tile($c){
  $t=self::seed($c);if(!$t)return null;$i=self::identity($c);if($i['id']==='')return $t;
  $dir=mel_data_dir();if(!is_dir($dir))@mkdir($dir,0700,true);
  $cached=mel_cpm_tile($i['type'],$i['imdb'],$i['tmdb']);
  // Read old prepared tiles during migration, but all new preparation uses Melange cp_meta.
  if(!$cached){$copy=mel_cat_cache_read('tile:'.$i['key']);$cached=$copy&&isset($copy['data'][0])?mel_cat_tile($copy['data'][0],$i['type']):null;}
  if($cached&&$cached['type']===$i['type']&&($i['imdb']!==''?$cached['imdb_id']===$i['imdb']:$cached['_tmdbId']===$i['tmdb'])){
   // As in the catalog: the tile already holds image addresses before focus.
   foreach(array('background','logo','logoLang')as$k)if($t[$k]===''&&$cached[$k]!=='')$t[$k]=$cached[$k];
   foreach(array('description','genres','country','runtime','cast','englishTitle','imdbRating','kpRating','age','seasons')as$k)if(empty($t[$k])&&!empty($cached[$k]))$t[$k]=$cached[$k];
   $t['description']=CbmlA2::description(array('description'=>$t['description']),array('description'=>cbml_get($cached,'description','')));
  }
  $key=$i['key'].':'.cbml_get($c,'_native_id','').':'.(int)cbml_get($c,'_art_index',0);
  $old=isset(MelCat::$on_screen['duplex'][$key])?MelCat::$on_screen['duplex'][$key]:null;
  if($old&&$old['background']!==''&&$old['logo']!==''){foreach(array('background','logo','logoLang')as$k)$t[$k]=$old[$k];}
  elseif($old){unset(MelCat::$on_screen['duplex'][$key]);}
  mel_catv_on_screen_add('duplex',array($key=>$t));
  if(count(MelCat::$on_screen['duplex'])>500)array_shift(MelCat::$on_screen['duplex']);
  return $t;
 }
 static function card($c){$t=self::tile($c);$r=mel_catv_card($t,true);if($t&&$t['background']===''&&!empty($c['bg'])){$r=mel_catv_card(array('background'=>$c['bg'][0],'logo'=>''),false);$r['nl']=null;}return $r;}
 static function warm($c){self::warmMany(array($c));$t=self::tile($c);return $t&&$t['background']!==''&&$t['logo']!=='';}
 static function warmMany($cards){
  $dir=mel_data_dir();if(!is_dir($dir))@mkdir($dir,0700,true);
  $pause=CbmlStore::read($dir.'/.prepare-pause.json');if(cbml_get($pause,'until',0)>time()&&cbml_get($pause,'until',0)<=time()+MEL_CPM_PAUSE_S)return;
  $tiles=array();$groups=array();foreach($cards as$c){$i=self::identity($c);if($i['id']==='')continue;$tile=self::seed($c);if($tile&&($tile['background']===''||$tile['logo']==='')){$tiles[]=$tile;$groups[$i['type']][]=$tile;}}if(!$tiles)return;
  if(!defined('MEL_VERSION'))define('MEL_VERSION','0.86.0');if(!defined('MEL_CA_BUNDLE'))define('MEL_CA_BUNDLE',rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt');
  require_once dirname(__FILE__).'/vendor/melange/net.php';require_once dirname(__FILE__).'/vendor/melange/http_client.php';
  $lock=@fopen($dir.'/.prepare.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
  // Original bounded parallel preparation, retry judgement and atomic cache.
  MelCpm::$hold=mel_cpm_keys(array_map(function($t){return array($t['type'],$t['imdb_id'],$t['_tmdbId']);},$tiles));
  $end=microtime(true)+6;$oldType=self::$requestType;foreach($groups as$type=>$group){$left=$end-microtime(true);if($left<MEL_CPM_MIN_S)break;self::$requestType=$type;mel_cpm_fill($group,$left,array());}self::$requestType=$oldType;if(mel_cpm_paused())CbmlStore::write($dir.'/.prepare-pause.json',array('until'=>MelCpm::$pause));flock($lock,LOCK_UN);fclose($lock);
 }
 static function ratings($rates,$age){
  if(self::$activeCard!==null){$all=cbml_get(self::$activeCard,'ratings','');$host=array();foreach($rates as$r)$host[$r[0]]=$r;
   foreach(array('IMDb'=>'imdb','КП'=>'kp','TMDb'=>'tmdb')as$label=>$key)if(preg_match('/'.preg_quote($label,'/').'\s+([0-9.,]+)/u',$all,$m))$host[$key]=array($key,$label,$m[1]);
   $rates=array();foreach(array('imdb','kp','tmdb')as$key)if(isset($host[$key]))$rates[]=$host[$key];}

  $items=array();$map=array('imdb'=>array('imdb',67),'kp'=>array('kp-orange-84',32),'tmdb'=>array('tmdb-rating',77));
  foreach($rates as$r){if(!isset($r[0],$r[2],$map[$r[0]])||!is_numeric(str_replace(',','.',$r[2])))continue;$v=(float)str_replace(',','.',$r[2]);if($v<=0||$v>10)continue;$m=$map[$r[0]];$items[]=MelKit::row(array(MelKit::image('plugin_file://%duplex%/a2/'.$m[0].'.png',$m[1],32),MelKit::text(str_replace('.',',',sprintf('%.1f',$v)),MEL_K_PX_SECONDARY,MEL_K_C_TEXT1)),'s');}
  if($age!=='')$items[]=MelKit::text($age,MEL_K_PX_SECONDARY,MEL_K_C_TEXT3);return $items?MelKit::row($items,'m','duplex_ratings'):null;
 }
 static function technical($c){
  $items=array();$widths=CbmlStore::read(dirname(__FILE__).'/../a2/tech.json');$room=MEL_K_CARD_TEXT_W;
  foreach((array)cbml_get($c,'tech',array())as$key){if(!isset($widths[$key]))continue;$w=(int)round($widths[$key]*32/42);if($w+MEL_K_GAP_S>$room)break;$items[]=MelKit::image('plugin_file://%duplex%/a2/tech-'.($key==='4k'?'4k-outline':$key).'.png',$w,32);$room-=$w+MEL_K_GAP_S;}
  return $items?MelKit::row($items,'s','duplex_technical'):null;
 }
 static function places($c){
  $tile=self::tile($c);if(!$tile)return array();$d=mel_catv_c1($tile,'ru');$d['people_color']='#FFFFFF40';if(!$d['countries']&&$tile['country']!=='')$d['countries']=array($tile['country']);$rates=array();$all=cbml_get($c,'ratings','');foreach(array('IMDb'=>'imdb','КП'=>'kp','TMDb'=>'tmdb')as$label=>$key)if(preg_match('/'.preg_quote($label,'/').'\s+([0-9.,]+)/u',$all,$m))$rates[]=array($key,$label,$m[1]);
  if($rates)$d['ratings']=$rates;$tech=self::technical($c);if($tech)$d['disk']=$tech;$d['more']=0;
  $card=self::card($c);return mel_catv_c1_places($tile['name'],'',$card['logo'],MelKit::facts('card_facts',$d));
 }
 static function header($c,$host=null){return MelKit::page('wide','card',array(),self::places($c),$host);}
 static function info($input,$c,$titles){
  $native=mel_catv_in($input,'item_id');$folder=mel_catv_in($input,'folder_key');
  $t=self::tile($c);$key=sha1(json_encode(array(self::identity($c),cbml_get($c,'_native_id',''),cbml_get($c,'_art_index',0))));
  if(!isset(MelCat::$lists['duplex']))MelCat::$lists['duplex']=array('tiles'=>array());
  MelCat::$lists['duplex']['tiles'][$key]=$t;
  $in=(object)array('item_id'=>mel_catv_tile_id('duplex:'.$key),'folder_key'=>MEL_PLUGIN.':cat_tab:'.$t['type']);
  $previous=self::$activeCard;self::$activeCard=$c;
  try{$action=mel_catv_info($in);}catch(Exception $e){self::$activeCard=$previous;throw $e;}
  self::$activeCard=$previous;
  $action['data']['info']['item_id']=$native;
  // The internal catalog folder is for layout only. Native timer events omit
  // folder_key: let Dune target its current pane rather than a synthetic URL.
  if($folder!=='')$action['data']['info']['folder_key']=$folder;else unset($action['data']['info']['folder_key']);
  return $action;
 }
}
