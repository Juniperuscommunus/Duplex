<?php
class DuplexFilmography {
    static function open($parent,$film){
        $cid=(string)cbml_get($film,2,'');$entry=$cid?DuplexNative::entry($cid):null;
        $route=cbml_get($film,5,array());
        if(!$entry&&cbml_get($route,'source')==='tmdb'){
            $key=cbml_get($route,'type')==='tv'?'TheMovieDBTV':'TheMovieDB';$index=DuplexNative::index();
            foreach(cbml_get($index,'items',array())as$id=>$known)if(strpos($known['mid'],'duplex-tmdb-')!==0&&(string)cbml_get(cbml_get(cbml_get($known,'meta',array()),'sources',array()),$key,'')===(string)cbml_get($route,'id','')){$cid=(string)$id;$entry=$known;break;}
        }
        if(!$entry){
            $route=cbml_get($film,5,array());$mid=(string)cbml_get($film,3,'');$source=cbml_get($route,'source','dune');
            $type=cbml_get($route,'type','movie');$meta=cbml_get($route,'meta',array());
            if($source==='tmdb'){
                $id=(string)cbml_get($route,'id','');if(!ctype_digit($id)||!in_array($type,array('movie','tv'),true))return cbml_message('Сведения об этом произведении пока недоступны.');
                $mid='duplex-tmdb-'.$type.'-'.$id;$meta['sources']=array($type==='tv'?'TheMovieDBTV':'TheMovieDB'=>$id);
            }elseif(!preg_match('/^[a-f0-9]{24}$/D',$mid))return cbml_message('Сведения об этом произведении пока недоступны.');
            $d=array('name'=>cbml_get($route,'name',cbml_get($film,0,'')),'poster'=>cbml_get($film,1,''),'year'=>(int)cbml_get($film,4,0),'tab'=>$type==='tv'?'series':'movies','description'=>cbml_get($route,'description',''),'genres'=>array());
            if($type==='tv'){$d['seasons']=cbml_get($meta,'seasons',array());$meta['type']='series';}
            $cid=DuplexNative::remember($mid,DuplexNative::movieURL($mid),$d,$meta);$entry=DuplexNative::entry($cid);
        }
        return DuplexNative::openCard($cid);
    }
}
