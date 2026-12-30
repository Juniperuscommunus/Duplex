<?php
/* Official TMDb v3 API. Network access is restricted to detached workers.
   Configuration and credentials live in plugins_data, never in the package. */
class DuplexSources {
    static function path($dir){return dirname($dir).'/sources.json';}
    static function kinopoisk($dir){$s=CbmlStore::read(self::path($dir));return !empty($s['kinopoisk']);}
    static function setKinopoisk($dir,$on){$s=CbmlStore::read(self::path($dir),array());$s['kinopoisk']=(bool)$on;CbmlStore::write(self::path($dir),$s);}
}
class DuplexTmdb {
    public static $transport=null;
    static function configPath($dir){return dirname($dir).'/tmdb.json';}
    static function userKey($dir){$c=CbmlStore::read(self::configPath($dir));$k=trim((string)cbml_get($c,'key',''));return self::validKey($k)?$k:'';}
    static function applicationKey(){static $key=null;if($key===null){$file=dirname(__FILE__).'/tmdb_app.php';$key=is_file($file)?require($file):'';}return self::validKey($key)?$key:'';}
    static function key($dir){$user=self::userKey($dir);return $user!==''?$user:self::applicationKey();}
    static function validKey($k){return preg_match('/^(?:[a-fA-F0-9]{32}|[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)$/D',(string)$k)&&strlen($k)<=2048;}
    static function saveKey($dir,$key){$key=trim((string)$key);if(!self::validKey($key))throw new Exception('Вставьте API-ключ или Read Access Token TMDb целиком.');$p=self::configPath($dir);CbmlStore::write($p,array('key'=>$key));@chmod($p,0600);}
    static function type($card){return !empty($card['is_series'])||cbml_get($card,'type')==='series'||cbml_get($card,'tab')==='series'?'tv':'movie';}
    static function request($dir,$path,$params=array()){
        if(!preg_match('~^/(?:movie/[0-9]+(?:/(?:reviews|images|credits|videos))?|tv/[0-9]+(?:/(?:season/[0-9]+|reviews|images|aggregate_credits|videos))?|collection/[0-9]+|find/tt[0-9]+|search/(?:movie|tv)|person/[0-9]+)$~D',$path))return null;
        if(self::$transport)return call_user_func(self::$transport,$path,$params);
        $key=self::key($dir);if(!$key||!function_exists('curl_init'))return null;
        $headers=array('Accept: application/json');
        if(strpos($key,'.')!==false)$headers[]='Authorization: Bearer '.$key;else $params['api_key']=$key;
        $c=curl_init('https://api.themoviedb.org/3'.$path.'?'.http_build_query($params));$body='';
        curl_setopt($c,CURLOPT_HTTPHEADER,$headers);curl_setopt($c,CURLOPT_CONNECTTIMEOUT,2);
        if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,3000);else curl_setopt($c,CURLOPT_TIMEOUT,3);
        curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);curl_setopt($c,CURLOPT_ENCODING,'');
        $ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
        curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$body){if(strlen($body)+strlen($buf)>4194304)return 0;$body.=$buf;return strlen($buf);});
        $ok=curl_exec($c);$code=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
        return $ok&&$code===200?json_decode($body,true):null;
    }
    static function cached($dir,$path,$params=array(),$online=false){
        ksort($params);$file=$dir.'/tmdb-'.sha1($path.'?'.http_build_query($params)).'.json';$old=CbmlStore::read($file);
        if(!$online||cbml_get($old,'until',0)>time())return cbml_get($old,'value');
        if(!self::key($dir)&&!self::$transport)return cbml_get($old,'value');
        $r=self::request($dir,$path,$params);$ok=is_array($r)&&empty($r['status_code']);
        CbmlStore::write($file,array('until'=>time()+($ok?604800:120),'value'=>$ok?$r:cbml_get($old,'value')));
        return $ok?$r:cbml_get($old,'value');
    }
    static function image($path,$size='w342'){return preg_match('~^/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)$~iD',(string)$path)?'https://image.tmdb.org/t/p/'.$size.$path:'';}
    static function id($dir,$card,$online=false){
        $src=cbml_get($card,'sources',array());$type=self::type($card);
        $id=cbml_get($src,$type==='tv'?'TheMovieDBTV':'TheMovieDB','');if(ctype_digit((string)$id)&&(int)$id>0)return (string)$id;
        $matchPath=$dir.'/tmdb-match-'.sha1(json_encode(array($type,cbml_get($card,'name',''),cbml_get($card,'year',0),$src))).'.json';
        $match=CbmlStore::read($matchPath);if(cbml_get($match,'until',0)>time()&&ctype_digit((string)cbml_get($match,'id','')))return (string)$match['id'];
        $imdb=cbml_get($src,'IMDB','');
        if(preg_match('/^(?:tt)?([0-9]{5,12})$/D',(string)$imdb,$m)){
            $r=self::cached($dir,'/find/tt'.$m[1],array('external_source'=>'imdb_id','language'=>'ru-RU'),$online);
            $items=cbml_get($r,$type==='tv'?'tv_results':'movie_results',array());if(count($items)===1){$id=(string)$items[0]['id'];CbmlStore::write($matchPath,array('id'=>$id,'until'=>time()+604800));return $id;}
        }
        if(!$online)return '';
        $name=CbmlMetadata::seriesTitle(cbml_get($card,'name',''));if($name==='')return '';
        $params=array('query'=>$name,'language'=>'ru-RU','include_adult'=>'false');
        $year=(int)cbml_get($card,'year',0);if($year)$params[$type==='tv'?'first_air_date_year':'year']=$year;
        $r=self::cached($dir,'/search/'.$type,$params,true);$matches=array();
        foreach(cbml_get($r,'results',array())as$item){
            $date=cbml_get($item,$type==='tv'?'first_air_date':'release_date','');
            if($year&&substr($date,0,4)!==(string)$year)continue;
            foreach(array('title','name','original_title','original_name')as$k)if(CbmlMatch::normalize(cbml_get($item,$k,''))===CbmlMatch::normalize($name))$matches[(string)$item['id']]=true;
        }
        $id=count($matches)===1?(string)key($matches):'';if($id)CbmlStore::write($matchPath,array('id'=>$id,'until'=>time()+604800));return $id;
    }
    static function details($dir,$card,$online=false){
        $id=self::id($dir,$card,$online);if(!$id)return array();$type=self::type($card);
        $append=$type==='tv'?'aggregate_credits,external_ids,images,reviews,videos':'credits,external_ids,images,reviews,videos,release_dates';
        $r=self::cached($dir,'/'.$type.'/'.$id,array('language'=>'ru-RU','append_to_response'=>$append,'include_image_language'=>'ru,null'),$online);
        return is_array($r)&&cbml_get($r,'id')==$id?$r:array();
    }
    static function people($dir,$raw,$native=array()){
        $credits=cbml_get($raw,'aggregate_credits',cbml_get($raw,'credits',array()));$out=array();$seen=array();
        foreach(array('cast','crew')as$group)foreach(cbml_get($credits,$group,array())as$p){
            $jobs=$group==='cast'?array(array('job'=>'Actor','character'=>cbml_get($p,'character',cbml_get(cbml_get($p,'roles',array()),0,array())))):cbml_get($p,'jobs',array(array('job'=>cbml_get($p,'job',''))));
            foreach($jobs as$j){$job=cbml_get($j,'job','');$type=$group==='cast'?0:($job==='Director'?1:(in_array($job,array('Writer','Screenplay','Teleplay','Story','Novel','Creator'),true)?2:-1));if($type<0)continue;
                $name=cbml_get($p,'name','');$pid=substr(sha1('tmdb-person:'.$p['id']),0,24);
                foreach($native as$n)if(CbmlMatch::normalize(a2_local(cbml_get($n,'name','')))===CbmlMatch::normalize($name)){$pid=$n['id'];break;}
                if(isset($seen[$pid.':'.$type]))continue;$seen[$pid.':'.$type]=true;$role=cbml_get($p,'character','');
                if(!$role&&!empty($p['roles'][0]['character']))$role=$p['roles'][0]['character'];
                $photo=self::image(cbml_get($p,'profile_path',''),'w185');
                $out[]=array('id'=>$pid,'name'=>array('ru'=>$name),'type'=>$type,'role'=>array('ru'=>$role),'imgPhoto'=>array('ru'=>$photo));
                $mapPath=$dir.'/tmdb-credit-'.$pid.'.json';$map=array('id'=>$p['id'],'name'=>$name,'photo'=>$photo);if(CbmlStore::read($mapPath)!==$map)CbmlStore::write($mapPath,$map);
            }
        }
        foreach($native as$n){$key=$n['id'].':'.cbml_get($n,'type',-1);if(!isset($seen[$key])){$out[]=$n;$seen[$key]=true;}}
        return $out;
    }
    static function metadata($dir,$card,$native,$online=false){
        $r=self::details($dir,$card,$online);if(!$r)return $native;$type=self::type($card);$meta=$native;
        $meta['sources'][$type==='tv'?'TheMovieDBTV':'TheMovieDB']=(string)$r['id'];
        if(!empty($r['external_ids']['imdb_id']))$meta['sources']['IMDB']=$r['external_ids']['imdb_id'];
        foreach(array('overview'=>'description','runtime'=>'duration')as$from=>$to)if(!empty($r[$from]))$meta[$to]=$to==='description'?array('ru'=>$r[$from]):$r[$from];
        if(!empty($r['genres'])){$meta['genres']=array();foreach($r['genres']as$g)$meta['genres'][]=$g['name'];}
        $meta['people']=self::people($dir,$r,cbml_get($native,'people',array()));
        $bg=self::image(cbml_get($r,'backdrop_path',''),'w1280');if($bg)$meta['imgBackdrops']=array_values(array_unique(array_merge(cbml_get($native,'imgBackdrops',array()),array($bg))));
        $logos=cbml_get(cbml_get($r,'images',array()),'logos',array());foreach($logos as$l)if(empty($meta['imgLogo']['ru'])&&cbml_get($l,'iso_639_1')==='ru'){$meta['imgLogo']['ru']=self::image($l['file_path'],'w500');$meta['_duplex_logo_source']='tmdb';break;}
        $poster=self::image(cbml_get($r,'poster_path',''),'w342');if($poster&&empty($meta['imgPoster']['ru']))$meta['imgPoster']['ru']=$poster;
        $meta['tmdb_details']=$r;return $meta;
    }
    static function enrichCard($dir,$card){
        $r=self::details($dir,$card,false);if(!$r)return $card;$type=self::type($card);
        $card['sources'][$type==='tv'?'TheMovieDBTV':'TheMovieDB']=(string)$r['id'];
        if(!empty($r['overview']))$card['desc']=CbmlA2Extra::plain($r['overview']);
        if(!empty($r['vote_count'])&&!empty($r['vote_average'])){
            $rating='TMDb  '.str_replace('.',',',sprintf('%.1f',$r['vote_average']));$parts=explode('     •     ',cbml_get($card,'ratings',''));$out=array();$added=false;
            foreach($parts as$part){if(strpos($part,'TMDb  ')===0)continue;if(!$added&&!preg_match('/^(IMDb|КП)  /u',$part)){$out[]=$rating;$added=true;}if($part!=='')$out[]=$part;}if(!$added)$out[]=$rating;$card['ratings']=implode('     •     ',$out);
        }
        if(empty($card['poster']))$card['poster']=self::image(cbml_get($r,'poster_path',''),'w342');
        return $card;
    }
    static function seasons($dir,$card,$provider,$online=false){
        $id=self::id($dir,$card,$online);$out=array('seasons'=>array());if(!$id)return $out;
        foreach(cbml_get($provider,'seasons',array())as$s){
            $number=(int)cbml_get($s,'number',-1);if($number<0)continue;
            $r=self::cached($dir,'/tv/'.$id.'/season/'.$number,array('language'=>'ru-RU'),$online);if(!is_array($r)||cbml_get($r,'season_number',-1)!==$number)continue;
            $row=array('number'=>$number,'title'=>array('ru'=>$number===0?'Спецвыпуски':cbml_get($r,'name','Сезон '.$number)),'description'=>array('ru'=>cbml_get($r,'overview','')),'imgPoster'=>array('ru'=>self::image(cbml_get($r,'poster_path',''),'w342')),'episodes'=>array());
            foreach(cbml_get($r,'episodes',array())as$ep)$row['episodes'][]=array('number'=>(int)$ep['episode_number'],'title'=>array('ru'=>cbml_get($ep,'name','')),'description'=>array('ru'=>cbml_get($ep,'overview','')),'imgThumbnail'=>array('ru'=>self::image(cbml_get($ep,'still_path',''),'w300')),'premiered'=>cbml_get($ep,'air_date',''));
            $out['seasons'][]=$row;
        }
        return $out;
    }
    static function reviews($dir,$card,$page=1,$online=false){
        $id=self::id($dir,$card,$online);if(!$id)return null;
        $r=self::cached($dir,'/'.self::type($card).'/'.$id.'/reviews',array('language'=>'ru-RU','page'=>(int)$page),$online);
        if(!is_array($r)){$d=self::details($dir,$card,false);$r=$page===1?cbml_get($d,'reviews'):null;}if(!is_array($r))return null;
        $out=array('items'=>array(),'totalPages'=>(int)cbml_get($r,'total_pages',1));
        foreach(cbml_get($r,'results',array())as$review){
            $text=CbmlA2Extra::plain(cbml_get($review,'content',''));
            /* A locale is a request preference, never proof that a review is Russian. */
            if(isset($review['iso_639_1'])&&$review['iso_639_1']!=='ru')continue;
            preg_match_all('/[А-Яа-яЁё]/u',$text,$ru);preg_match_all('/\p{L}/u',$text,$letters);
            if(count($ru[0])<15||count($ru[0])<count($letters[0])*.5)continue;
            $out['items'][]=array('id'=>$review['id'],'title'=>'Отзыв TMDb','text'=>$text,'author'=>cbml_get($review,'author','Зритель'),'type'=>'NEUTRAL','likes'=>0,'demo'=>false,'source'=>'TMDb');
        }return $out;
    }
    static function facts($dir,$card){
        $r=self::details($dir,$card,false);if(!$r)return array();$facts=array();
        $date=cbml_get($r,self::type($card)==='tv'?'first_air_date':'release_date','');if($date)$facts[]=array('Премьера',$date);
        foreach(array('budget'=>'Бюджет','revenue'=>'Сборы')as$k=>$label)if(!empty($r[$k]))$facts[]=array($label,number_format($r[$k],0,',',' ').' USD');
        return $facts;
    }
    static function person($dir,$pid,$online=true,$job=0){
        $map=CbmlStore::read($dir.'/tmdb-credit-'.$pid.'.json');if(empty($map['id']))return null;
        $r=self::cached($dir,'/person/'.$map['id'],array('language'=>'ru-RU','append_to_response'=>'combined_credits'),$online);if(!$r)return null;
        $films=array();$job=(int)$job;$credits=cbml_get($r,'combined_credits',array());$works=$job?cbml_get($credits,'crew',array()):cbml_get($credits,'cast',array());$seen=array();
        foreach($works as$m){
            if($job===1&&cbml_get($m,'job')!=='Director')continue;
            if($job===2&&!in_array(cbml_get($m,'job'),array('Writer','Screenplay','Story','Teleplay','Creator'),true))continue;
            $type=cbml_get($m,'media_type','movie');$id=(string)cbml_get($m,'id','');if(!ctype_digit($id)||!in_array($type,array('movie','tv'),true)||isset($seen[$type.':'.$id]))continue;
            $title=cbml_get($m,'title',cbml_get($m,'name',''));$img=self::image(cbml_get($m,'poster_path',''),'w342');$date=cbml_get($m,'release_date',cbml_get($m,'first_air_date',''));$year=(int)substr($date,0,4);
            if($title&&$img){$seen[$type.':'.$id]=true;$films[]=array($title,$img,null,'',$year,array('source'=>'tmdb','type'=>$type,'id'=>$id,'name'=>$title,'description'=>cbml_get($m,'overview','')));}
        }
        return array('name'=>cbml_get($r,'name',$map['name']),'original'=>'','photo'=>self::image(cbml_get($r,'profile_path',''),'w342'),'facts'=>cbml_get($r,'biography',''),'info'=>cbml_get($r,'birthday',''),'films'=>array_slice($films,0,10));
    }
}
