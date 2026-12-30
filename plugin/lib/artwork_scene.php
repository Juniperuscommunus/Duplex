<?php
/* Compatibility facade for old callers. All active artwork selection/rendering
 * now belongs to the imported Melange client (MIT, a1d4r). No local compositor. */
require_once dirname(__FILE__).'/melange.php';
class DuplexArtworkScene {
 static function identity($c){$i=DuplexMelange::identity($c);return $i['id']!==''?$i:null;}
 static function isRemote($u){return is_string($u)&&strpos($u,preg_replace('~stremio/$~','',MEL_CAT_BASE).'poster-cache/card/v1/')===0;}
 static function remote($c,$n=0){$r=DuplexMelange::card($c);return self::isRemote($r['bg'])?$r['bg']:'';}
 static function nativeRemote($c,$n=0){return self::remote($c,$n);}
 static function remoteLogo($c){$r=DuplexMelange::card($c);return $r['logo'];}
 static function request($dir,$c,$n=0){$r=DuplexMelange::card($c);return $r['bg'];}
 static function ready($dir,$c,$n=0){return self::request($dir,$c,$n);}
 static function prepare($dir,$c,$n=0,$force=false,$local=false){return self::request($dir,$c,$n);}
 static function lookup($dir,$c,$online=false){if($online)DuplexMelange::warm($c);return self::remote($c);}
 static function mayResolve($c){return self::identity($c)!==null;}
 static function failed($dir,$c,$n=0){return array();}
 static function fallback($dir,$c,$n=0){$r=DuplexMelange::card($c);return array('url'=>$r['bg'],'mask'=>$r['mask']);}
 static function plain($c,$n=0){$c['_art_index']=$n;$t=DuplexMelange::tile($c);return $t&&$t['background']!==''?self::backdropCached($t['background']):'';}
 static function backdropCached($url){$path=CbmlA2Images::dir().'/source-'.sha1($url).'.bin';return is_file($path)&&filesize($path)>128?'file://'.$path:$url;}
 static function warmBackdrop($c,$n=0){
  $url=self::plain($c,$n);if(strpos($url,'file://')===0)return true;
  if(!preg_match('~^https?://~i',$url))return false;
  if(CbmlA2Images::nativeCache($url))return true;
  $ok=CbmlA2Images::fetch($url,CbmlA2Images::dir().'/source-'.sha1($url).'.bin')!=='';
  if(!$ok)DuplexLog::limited('FANART_FETCH_FAILED');return $ok;
 }
 static function title($dir,$url){return '';}
 static function render($path){header('Status: 410 Gone');return false;}
}
