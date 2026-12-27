<?php
class DuplexMetadata extends CbmlMetadata {
    private $dataDir,$baseDir;
    function __construct($base,$data,$transport=null){parent::__construct($base,$data,$transport);$this->dataDir=$data;$this->baseDir=$base;}
    function nativeSeasons($d){$e=DuplexNative::entry($d['id']);return preg_match('/^[a-f0-9]{24}$/D',$e['mid']);}
    function rawPath($d){$e=DuplexNative::entry($d['id']);return $this->dataDir.'/native-meta-'.sha1($e['mid']).'.json';}
    function raw($d,$online){
        $entry=DuplexNative::entry($d['id']);
        if(!$this->nativeSeasons($d)){
            $local=CbmlStore::read($this->baseDir.'/flashdata/custom_mdb/user_movie/'.$entry['mid'].'.json');$r=cbml_get($local,'result',array());
            return cbml_get($r,'id')===$entry['mid']?$r:array();
        }
        $native=DuplexNative::cachedDocument($entry['mid']);
        if($native&&(!$online||!CbmlMetadata::isSeries($d)||!empty($native['seasons'])))return $native;
        $p=$this->rawPath($d);$c=CbmlStore::read($p);if(!$online||cbml_get($c,'until',0)>time())return cbml_get($c,'value',array());
        $e=DuplexNative::entry($d['id']);$r=CbmlA2Source::mdb('movie',$e['mid'],array('movieAnswerType'=>CbmlMetadata::isSeries($d)?'full_with_episodes_with_recommendations':'full_with_recommendations','lang'=>'ru'));
        if(!is_array($r)||cbml_get($r,'id')!==$e['mid'])return cbml_get($c,'value',array());
        CbmlStore::write($p,array('until'=>time()+86400,'value'=>$r));return $r;
    }
    function cached($d){$e=DuplexNative::entry($d['id']);$raw=$this->raw($d,false);$meta=$raw?array_merge(cbml_get($e,'meta',array()),self::sanitize($raw)):cbml_get($e,'meta',array());foreach(parent::cached($d)as$k=>$v)if($v)$meta[$k]=$v;if($this->nativeSeasons($d))foreach(array('imgLogo','imgBackdrops','imgPoster')as$k)if(!empty($raw[$k]))$meta[$k]=$raw[$k];return $meta;}
    function get($d){
        if(!$this->nativeSeasons($d)){$meta=$this->cached($d);foreach(parent::get($d)as$k=>$v)if($v)$meta[$k]=$v;return $meta;}
        $raw=$this->raw($d,true);return $raw?array_merge($this->cached($d),self::sanitize($raw)):$this->cached($d);
    }
    function seriesDetails($d,$online=true){
        if(!$this->nativeSeasons($d)){$resolved=parent::seriesDetails($d,$online);if($resolved)return $resolved;}
        $raw=$this->raw($d,$online);if($raw)return $raw;
        $e=DuplexNative::entry($d['id']);$meta=cbml_get($e,'meta',array());$meta['id']=$e['mid'];$meta['seasons']=cbml_get($e['seed'],'seasons',array());return $meta;
    }
}
