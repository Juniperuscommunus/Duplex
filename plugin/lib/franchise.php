<?php
/* Adapter around Melange's original franchise date ordering, by a1d4r (MIT).
 * Data requests use the official TMDb collection endpoint asynchronously. */
require_once dirname(__FILE__).'/vendor/melange/franchise_parts.php';
class DuplexFranchise {
    /* The row remains available even if an earlier test build saved it as off. */
    static function enabled($dir){return true;}
    static function setEnabled($dir,$on){$p=DuplexSources::path($dir);$s=CbmlStore::read($p);if(!is_array($s))$s=array();$s['franchise']=(bool)$on;CbmlStore::write($p,$s);}
    static function heading($films){
        $tiles=array();foreach($films as$film)$tiles[]=array('type'=>'movie');
        $rows=mel_oc_poster_rows(array('ui'=>'ru','posters'=>array('parts'=>$tiles,'sim'=>array(),'cur'=>-1,'coll'=>'','wait'=>array())));
        return cbml_get(cbml_get($rows,'f',array()),'title','Франшиза');
    }
    static function items($dir,$card,$online=false){
        if(!self::enabled($dir)||DuplexTmdb::type($card)!=='movie')return array();
        $movie=DuplexTmdb::details($dir,$card,$online);
        $coll=cbml_get($movie,'belongs_to_collection',array());$id=(string)cbml_get($coll,'id','');
        if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||mel_cm_parts_key('tmdb.collection.'.$id)==='')return array();
        $raw=DuplexTmdb::cached($dir,'/collection/'.$id,array('language'=>'ru-RU'),$online);
        if(!is_array($raw)||(string)cbml_get($raw,'id','')!==$id)return array();
        $items=array();foreach((array)cbml_get($raw,'parts',array())as$p){
            $pid=(string)cbml_get($p,'id','');$name=trim((string)cbml_get($p,'title',''));
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$pid)||$name==='')continue;
            $items[]=array('id'=>'tmdb:'.$pid,'_tmdbId'=>$pid,'type'=>'movie','name'=>$name,
                'year'=>substr((string)cbml_get($p,'release_date',''),0,4),
                'released'=>(string)cbml_get($p,'release_date',''),
                'poster'=>DuplexTmdb::image(cbml_get($p,'poster_path',''),'w342'),
                'description'=>(string)cbml_get($p,'overview',''));
        }
        $films=array();$seen=array();foreach(mel_cm_parts_tiles($items,'movie')as$t){
            $pid=(string)cbml_get($t,'_tmdbId','');if($pid===''||isset($seen[$pid]))continue;$seen[$pid]=true;
            $poster=cbml_get($t,'poster','');if($poster==='')$poster=MEL_CATV_ICONS.'no_movie_poster.png';
            $films[]=array($t['name'],$poster,null,'',(int)$t['year'],array('source'=>'tmdb','type'=>'movie','id'=>$pid,'name'=>$t['name'],'description'=>$t['description']));
            if(count($films)>=40)break;
        }
        return count($films)>=2?$films:array();
    }
}
