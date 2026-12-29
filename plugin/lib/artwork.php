<?php
require_once dirname(__FILE__).'/artwork_scene.php';
class DuplexArtwork {
 static function rank($s){$i=array_search($s,array('dune','tmdb','kinopoisk','legacy'),true);return $i===false?3:$i;}
 static function local($dir,$u){return strpos((string)$u,'file://')===0&&is_file(substr($u,7))?$u:'';}
 static function display($dir,$u){return self::local($dir,$u)?$u:(preg_match('~^https?://[^\s<>]+$~D',(string)$u)?$u:'');}
 static function select($dir,$card,$meta=array(),$previous=array()){
  // Source adaptation only; no downloading, conversion, competing logo cache or scene cache.
  if(!empty($meta['sources']))$card['sources']=array_merge(cbml_get($card,'sources',array()),$meta['sources']);
  $logo=CbmlPreview::seriesLogo($meta);if($logo){$card['logo']=$logo;$card['_logo_url']=$logo;$card['_logo_source']='dune';}
  if(empty($card['bg'])&&!empty($meta['imgBackdrops']))$card['bg']=$meta['imgBackdrops'];
  if(isset($card['bg'])){$bg=array();foreach((array)$card['bg']as$u)if(is_string($u)&&strpos($u,'/cgi-bin/plugins/duplex/card?')===false&&strpos($u,'/poster-cache/card/v1/')===false)$bg[]=$u;$card['bg']=array_values(array_unique($bg));}
  return $card;
 }
 static function warm($base,$data,$scope,$d,$meta){
  $path=$data.'/a2/'.$scope.'/'.$d['id'].'.json';$c=CbmlStore::read($path);if(!$c)$c=array('name'=>$d['name'],'year'=>cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'bg'=>cbml_get($meta,'imgBackdrops',array()));$c['is_series']=CbmlMetadata::isSeries($d);
  $selected=self::select($data,$c,$meta);$ok=DuplexMelange::warm($selected);
  // Notify existing card/ribbon timers; image rendering remains entirely in the imported client.
  if($ok)CbmlA2Banner::mergeNeighborHeader($path,array('_melange_revision'=>sha1(json_encode(DuplexMelange::card($selected)))));
  return array('until'=>time()+($ok?MEL_CAT_FRESH:30),'hint'=>'melange','provider'=>'melange');
 }
}
