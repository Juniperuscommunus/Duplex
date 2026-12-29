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
            if(cbml_get($r,'id')===$entry['mid'])return $r;
            if(!preg_match('/^duplex-tmdb-(?:movie|tv)-[0-9]+$/D',(string)$entry['mid']))return array();
            // A TMDb filmography entry has no Dune ID until the detached lookup resolves it.
            $p=$this->rawPath($d);$c=CbmlStore::read($p);$cached=cbml_get($c,'value',array());
            if(!$online||cbml_get($c,'until',0)>time())return $cached;
            $found=$this->resolveNative($d);$id=(string)cbml_get($found,'id','');$sources=cbml_get($entry['meta'],'sources',array());$matched=false;
            foreach(array('IMDB','TheMovieDB','TheMovieDBTV')as$k)if(!empty($sources[$k])&&(string)cbml_get(cbml_get($found,'sources',array()),$k,'')===(string)$sources[$k])$matched=true;
            if(!$matched||!preg_match('/^[a-f0-9]{24}$/D',$id))return $cached;
            $r=CbmlA2Source::mdb('movie',$id,array('movieAnswerType'=>CbmlMetadata::isSeries($d)?'full_with_episodes_with_recommendations':'full_with_recommendations','lang'=>'ru'));
            if(!is_array($r)||cbml_get($r,'id')!==$id)return $cached;
            CbmlStore::write($p,array('until'=>time()+86400,'value'=>$r));return $r;
        }
        $native=DuplexNative::cachedDocument($entry['mid']);
        $p=$this->rawPath($d);$c=CbmlStore::read($p);$cached=cbml_get($c,'value',array());
        if(!is_array($cached)||cbml_get($cached,'id')!==$entry['mid'])$cached=array();
        /* Native short records do not contain recommendations. Keep the full
         * detached response, while current native artwork/fields stay first. */
        $merged=array_merge($cached,$native);
        $complete=array_key_exists('recommendations',$merged)&&(!CbmlMetadata::isSeries($d)||!empty($merged['seasons']));
        $nativeComplete=array_key_exists('recommendations',$native)&&(!CbmlMetadata::isSeries($d)||!empty($native['seasons']));
        if(!$online||$nativeComplete||($complete&&cbml_get($c,'until',0)>time()))return $merged;
        $r=CbmlA2Source::mdb('movie',$entry['mid'],array('movieAnswerType'=>CbmlMetadata::isSeries($d)?'full_with_episodes_with_recommendations':'full_with_recommendations','lang'=>'ru'));
        if(!is_array($r)||cbml_get($r,'id')!==$entry['mid'])return $merged;
        CbmlStore::write($p,array('until'=>time()+86400,'value'=>$r));return array_merge($r,$native);
    }
    function cached($d){$e=DuplexNative::entry($d['id']);$raw=$this->raw($d,false);$meta=$raw?array_merge(cbml_get($e,'meta',array()),self::sanitize($raw)):cbml_get($e,'meta',array());foreach(parent::cached($d)as$k=>$v)if($v)$meta[$k]=$v;if($this->nativeSeasons($d))foreach(array('imgLogo','imgBackdrops','imgPoster')as$k)if(!empty($raw[$k]))$meta[$k]=$raw[$k];return $meta;}
    function get($d){
        if(!$this->nativeSeasons($d)){$e=DuplexNative::entry($d['id']);if(strpos((string)cbml_get($e,'mid',''),'duplex-tmdb-')===0){$raw=$this->raw($d,true);if($raw)return array_merge($this->cached($d),self::sanitize($raw));}$meta=$this->cached($d);foreach(parent::get($d)as$k=>$v)if($v)$meta[$k]=$v;return $meta;}
        $raw=$this->raw($d,true);return $raw?array_merge($this->cached($d),self::sanitize($raw)):$this->cached($d);
    }
    function seriesDetails($d,$online=true){
        if(!$this->nativeSeasons($d)){$resolved=parent::seriesDetails($d,$online);if($resolved)return $resolved;}
        $raw=$this->raw($d,$online);if($raw)return $raw;
        $e=DuplexNative::entry($d['id']);$meta=cbml_get($e,'meta',array());$meta['id']=$e['mid'];$meta['seasons']=cbml_get($e['seed'],'seasons',array());return $meta;
    }
}
