<?php
/* Native IDs and supplier actions stay with shell_ext. No content supplier is installed. */
class DuplexNative {
    const SCOPE='000000000001';
    static function text($value){
        $value=html_entity_decode((string)$value,ENT_QUOTES,'UTF-8');$value=str_replace(array("\xC2\xA0","\xE2\x80\xAF","\xE2\x80\x89","\xE2\x80\x8A"),' ',$value);$value=str_replace(array("\xEF\xBF\xBD","\xC2\xAD","\xE2\x80\x8B"),'',$value);
        if(strpos($value,'<key_')===false)return $value;
        static $map=null;if($map===null){$map=array();$path=rtrim(getenv('FS_PREFIX'),'/').'/firmware_ext/plugins/shell_ext/translations/dune_language_russian.txt';
            foreach((array)@file($path,FILE_IGNORE_NEW_LINES)as$line)if(preg_match('/^([A-Za-z0-9_]+)\s*=\s*(.*)$/u',$line,$m))$map[$m[1]]=$m[2];}
        $lookup=$map;$value=preg_replace_callback('~<key_(?:local|global)>([^<]+)</key_(?:local|global)>~',function($m)use($lookup){return isset($lookup[$m[1]])?$lookup[$m[1]]:'';},$value);
        return trim(str_replace(array('%tr%','%ext%'),'',$value));
    }
    static function data(){return rtrim((string)getenv('FS_PREFIX'),'/').'/flashdata/plugins_data/duplex';}
    static function plain($v){return json_decode(json_encode($v),true);}
    static function get($v,$key,$default=null){return is_object($v)?(isset($v->$key)?$v->$key:$default):cbml_get($v,$key,$default);}
    private static $indexValue=null,$indexStamp=null,$batchLock=null,$batchIndex=null,$batchChanged=false;
    static function indexStamp(){
        $p=self::data().'/native-index.json';clearstatcache(true,$p);$s=@stat($p);
        /* PHP on Windows reports inode zero: reread there rather than reuse an unverifiable file identity. */
        if($s&&!$s['ino'])return null;
        return $p.':'.($s?implode(':',array($s['ino'],$s['size'],$s['mtime'],$s['ctime'])):'missing');
    }
    static function index(){
        if(self::$batchLock)return self::$batchIndex;
        $stamp=self::indexStamp();if($stamp===null||self::$indexStamp!==$stamp){self::$indexValue=CbmlStore::read(self::data().'/native-index.json');self::$indexStamp=$stamp;}
        return self::$indexValue;
    }
    static function beginIndexBatch(){
        $dir=self::data();if(!is_dir($dir))@mkdir($dir,0700,true);
        $lock=fopen($dir.'/native-index.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new Exception('INDEX_LOCK');
        self::$batchIndex=self::index();if(!self::$batchIndex)self::$batchIndex=array('items'=>array(),'ids'=>array());self::$batchChanged=false;self::$batchLock=$lock;
    }
    static function endIndexBatch($commit=true){
        $lock=self::$batchLock;if(!$lock)return;
        try{if($commit&&self::$batchChanged)CbmlStore::write(self::data().'/native-index.json',self::$batchIndex);self::$indexValue=self::$batchIndex;self::$indexStamp=$commit?self::indexStamp():null;self::$batchLock=null;self::$batchIndex=null;flock($lock,LOCK_UN);fclose($lock);}
        catch(Exception $e){self::$batchLock=null;self::$batchIndex=null;self::$indexStamp=null;flock($lock,LOCK_UN);fclose($lock);throw $e;}
    }
    static function entryPath($cid){return self::data().'/native-items106/'.(string)$cid.'.json';}
    static function entry($cid){
        if(!preg_match('/^[0-9]{1,12}$/D',(string)$cid))return null;
        $e=CbmlStore::read(self::entryPath($cid));if($e)return $e;
        $i=self::index();return cbml_get(cbml_get($i,'items',array()),(string)$cid);
    }
    static function remember($mid,$url,$seed=null,$meta=null){
        if(!is_string($mid)||!preg_match('/^[A-Za-z0-9_-]{1,160}$/D',$mid))throw new Exception('NATIVE_ID');
        /* Selection updates one record, not the multi-megabyte legacy registry.
         * ID allocations still use its existing transaction/collision checks. */
        $identity=self::data().'/native-ids106/'.sha1($mid).'.json';$hint=CbmlStore::read($identity);$known=cbml_get($hint,'cid');
        if(!$known){$cached=self::index();$known=cbml_get(cbml_get($cached,'ids',array()),$mid);}
        if($known){$prior=self::entry($known);if($prior&&cbml_get($prior,'mid')===$mid){
            $next=$prior;if($url)$next['url']=$url;if($seed){$seed['id']=$known;$next['seed']=$seed;}if($meta)$next['meta']=$meta;
            if($next!==$prior||!is_file(self::entryPath($known)))CbmlStore::write(self::entryPath($known),$next);
            if(!$hint)CbmlStore::write($identity,array('cid'=>$known));return $known;
        }}
        $own=!self::$batchLock;if($own)self::beginIndexBatch();
        try{
            $i=&self::$batchIndex;$cid=cbml_get($i['ids'],$mid);if(!$cid){$n=hexdec(substr(sha1($mid),0,7))+1;while(isset($i['items'][(string)$n])&&$i['items'][(string)$n]['mid']!==$mid)$n++;$cid=(string)$n;$i['ids'][$mid]=$cid;}
            $old=cbml_get($i['items'],$cid,array());$e=$old;$e['mid']=$mid;if($url)$e['url']=$url;if($seed){$seed['id']=$cid;$e['seed']=$seed;}if($meta)$e['meta']=$meta;
            if($old!==$e){$i['items'][$cid]=$e;self::$batchChanged=true;}
            CbmlStore::write(self::entryPath($cid),$e);CbmlStore::write($identity,array('cid'=>$cid));
            if($own)self::endIndexBatch();return $cid;
        }catch(Exception $e){if($own)self::endIndexBatch(false);throw $e;}
    }
    static function movieURL($mid){return json_encode(array('screen_id'=>'movie','filter'=>'mdb','genre_id'=>'__all_genres__','stack'=>'','movie_id'=>$mid,'flags'=>0,'s'=>-1,'e'=>-1,'play_filter'=>null,'continue_action'=>null));}
    static function technical($mid,$url=null){
        if(!class_exists('DataModel',false))return array();
        $files=DataModel::get_instance()->get_files_by_movie_id($mid);$u=$url?json_decode($url,true):array();$candidates=array();
        foreach((array)$files as$f){if((int)self::get($f,'ass_type',0)!==0)continue;
            if(!empty($u['path'])&&self::get($f,'path')!==$u['path'])continue;
            if(!empty($u['folder_id'])&&(string)self::get($f,'folder_id')!==(string)$u['folder_id'])continue;
            $candidates[]=$f;
        }
        if(!$candidates)return array();
        if(class_exists('MediaTags',false)){MediaTags::init_tags_order();usort($candidates,function($a,$b){return MediaTags::cmp_tag_lists((string)DuplexNative::get($a,'tags'),(string)DuplexNative::get($b,'tags'));});}
        /* Keep one physical version. Never union DV/audio tags across files. */
        $f=$candidates[0];$t=(string)self::get($f,'tags','');$out=array('native_tags'=>$t,'native'=>true);
        $ext=strtolower(pathinfo((string)self::get($f,'path',''),PATHINFO_EXTENSION));
        if(in_array($ext,array('mkv','mp4','m2ts','ts','avi','iso'),true))$out['container']=$ext;
        foreach(array('dolby_vision_profile','dv_profile','dovi_profile')as$key){$v=self::get($f,$key);if(is_numeric($v)&&(int)$v>0&&(int)$v<=10){$out['dv_profile']=(int)$v;break;}}
        if(empty($out['dv_profile'])&&preg_match('~(?:dvhe|dvh1)[.]0?([1-9]|10)[.]|(?:DOLBY[ -]?VISION|DOVI|DV)[ _-]*(?:PROFILE|PROFIL|P|ПРОФИЛЬ)[ .:_-]*0?([1-9]|10)\b~iu',$t,$m))$out['dv_profile']=(int)(!empty($m[1])?$m[1]:$m[2]);
        return $out;
    }
    static function cachedDocument($mid){
        if(!preg_match('/^[a-f0-9]{24}$/D',(string)$mid))return array();
        $p=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/dunemdb_cache/movies/'.$mid.'.json';
        $doc=CbmlStore::read($p);$r=cbml_get($doc,'result',array());if(cbml_get($r,'id')!==$mid)$r=array();
        $override=CbmlStore::read(rtrim(getenv('FS_PREFIX'),'/').'/flashdata/custom_mdb/override/'.$mid.'.json');$custom=cbml_get($override,'result',array());
        if(cbml_get($custom,'id')===$mid){if(!$r)$r=array('id'=>$mid);foreach(array('imgLogo','imgBackdrops','imgPoster')as$k)if(array_key_exists($k,$custom))$r[$k]=$custom[$k];}return $r;
    }
    static function recommendations($raw){
        $out=array();$seen=array();self::beginIndexBatch();
        try{foreach((array)cbml_get($raw,'recommendations',array())as$m){
            $mid=(string)cbml_get($m,'id','');if(!preg_match('/^[a-f0-9]{24}$/D',$mid)||isset($seen[$mid]))continue;
            $name=a2_local(cbml_get($m,'title',''));$poster=CbmlA2SeriesSource::image(array(cbml_get($m,'imgPoster')),true);if(!$name)continue;$seen[$mid]=true;
            $i=self::index();$cid=cbml_get(cbml_get($i,'ids',array()),$mid);$prior=$cid?self::entry($cid):null;
            if(!$prior){$seed=array('name'=>$name,'poster'=>$poster,'year'=>(int)cbml_get($m,'year',0),'tab'=>cbml_get($m,'type')==='series'?'series':'movies','genres'=>array());$meta=CbmlMetadata::sanitize($m);$cid=self::remember($mid,self::movieURL($mid),$seed,$meta);}
            $out[]=array($name,$poster,$cid);if(count($out)>=10)break;
        }self::endIndexBatch();}catch(Exception $e){self::endIndexBatch(false);throw $e;}return $out;
    }
    static function cachedRecommendations($d){
        $metadata=new DuplexMetadata(rtrim(getenv('FS_PREFIX'),'/'),self::data());
        return self::recommendations($metadata->raw($d,false));
    }
    /* Background addresses come only from the current Dune record/cache or a
       user's native override; provider and old compositor caches are excluded. */
    static function flattenBackdrops($values,&$out,$depth=0){
        if($depth>5||count($out)>=64)return;
        if(is_string($values)){$out[]=$values;return;}
        if(!is_array($values))return;
        foreach($values as$value){self::flattenBackdrops($value,$out,$depth+1);if(count($out)>=64)break;}
    }
    static function backdrops($mid,$hints=array(),$previous=array()){
        if(!is_string($mid)||!preg_match('/^[A-Za-z0-9_-]{1,160}$/D',$mid))return array();
        $candidates=array();$full=self::cachedDocument($mid);
        $cached=CbmlStore::read(self::data().'/native-meta-'.sha1($mid).'.json');$raw=cbml_get($cached,'value',array());
        if(cbml_get($raw,'id')===$mid||(strpos($mid,'duplex-tmdb-')===0&&preg_match('/^[a-f0-9]{24}$/D',(string)cbml_get($raw,'id','')))){
            foreach((array)cbml_get($raw,'imgBackdrops',array())as$u)$candidates[]=$u;
        }
        if(!empty($full['imgBackdrops']))$candidates=array_merge((array)$full['imgBackdrops'],$candidates);
        foreach((array)$hints as$u)$candidates[]=$u;
        if(class_exists('DunemdbCache',false)){
            $cache=DunemdbCache::get_instance();$m=$cache?$cache->get_short_movie($mid):null;
            $u=(string)self::get($m,'fanart_url','');if($u!=='')$candidates[]=$u;
        }
        foreach((array)$previous as$u)$candidates[]=$u;
        $flat=array();self::flattenBackdrops($candidates,$flat);$out=array();foreach($flat as$u){
            if(!is_string($u)||strlen($u)>2048||preg_match('/[\x00-\x1f]/',$u)||strpos($u,'aiometadata.kompotik.com')!==false||strpos($u,'/poster-cache/card/')!==false)continue;
            if(CbmlMetadata::url($u)!==''||(class_exists('CbmlA2Images',false)&&CbmlA2Images::source($u,false)!==''))$out[]=$u;
        }return array_values(array_unique($out));
    }
    static function record($movie,$url=null,$preserveCached=false){
        $mid=(string)self::get($movie,'id');if(!$mid)throw new Exception('NATIVE_MISSING');
        $ext=self::get($movie,'ext');$series=(bool)self::get($movie,'series_type',false);
        $poster=(string)self::get($movie,'poster_url',self::get($movie,'thumb_url',''));
        if(class_exists('MovieHelper',false))$poster=MovieHelper::get_movie_poster_url($movie,1);
        $d=array('name'=>(string)self::get($movie,'title',''),'original_name'=>(string)self::get($movie,'native_title',''),'description'=>(string)self::get($movie,'description',''),'poster'=>$poster,'year'=>(int)self::get($movie,'year',0),'time'=>(int)self::get($movie,'duration',0),'country'=>(string)self::get($movie,'country',''),'director'=>(string)self::get($ext,'directors_str',self::get($ext,'directors','')),'actors'=>(string)self::get($ext,'actors_str',''),'genres'=>preg_split('/,\s*/u',(string)self::get($movie,'genre_str','')),'tab'=>$series?'series':'movies','age'=>(string)self::get($movie,'content_rating_str',''));
        $technical=self::technical($mid,$url);if($technical)$d['files']=array($technical);
        $meta=array('id'=>$mid,'year'=>$d['year'],'description'=>array('ru'=>$d['description']),'sources'=>array(),'rating'=>array(),'people'=>array(),'imgBackdrops'=>array());
        foreach(array('kp_id'=>'Kinopoisk','imdb_id'=>'IMDB','tmdb_id'=>'TheMovieDB','tmdbtv_id'=>'TheMovieDBTV')as$k=>$v){$x=self::get($movie,$k);if($x)$meta['sources'][$v]=(string)$x;}
        foreach(array('rate_imdb'=>'imdb','rate_kinopoisk'=>'kp')as$k=>$v){$x=self::get($movie,$k);if((float)$x>0)$meta['rating'][$v]=array('rating'=>(float)$x);}
        $bg=(string)self::get($movie,'fanart_url','');if($bg)$meta['imgBackdrops'][]=$bg;
        $cache=class_exists('DunemdbCache',false)?DunemdbCache::get_instance():null;
        $conn=self::get($movie,'conn');
        foreach((array)self::get($conn,'people_by_job',array())as$job=>$ids)foreach((array)$ids as$pid){
            $p=$cache?self::get($cache->person_by_id,$pid):null;if(!$p)continue;
            $meta['people'][]=array('id'=>$pid,'name'=>array('ru'=>(string)self::get($p,'name',self::get($p,'title',''))),'imgPhoto'=>array('ru'=>(string)self::get($p,'photo_url','')),'type'=>(int)$job,'role'=>array('ru'=>''));
        }
        if($series){$d['seasons']=array();foreach((array)self::get($movie,'seasons',array())as$s){
            $sn=(int)self::get($s,'number',0);$row=array('number'=>$sn,'title'=>array('ru'=>(string)self::get($s,'title','')),'description'=>array('ru'=>(string)self::get($s,'description','')),'imgPoster'=>array('ru'=>(string)self::get($s,'poster_url','')),'episodes'=>array());
            foreach((array)self::get($s,'episodes',array())as$ep)$row['episodes'][]=array('number'=>(int)self::get($ep,'number',0),'title'=>array('ru'=>(string)self::get($ep,'title','')),'description'=>array('ru'=>(string)self::get($ep,'description','')),'imgThumbnail'=>array('ru'=>(string)self::get($ep,'image_url',self::get($ep,'thumb_url',''))));
            $d['seasons'][]=$row;
        }$meta['seasons']=$d['seasons'];$meta['type']='series';}
        $d['country']=self::text($d['country']);foreach($d['genres']as&$g)$g=self::text($g);unset($g);$d['genres']=array_values(array_filter($d['genres']));
        /* The native disk cache has graphics before a card has ever been opened. */
        $full=self::cachedDocument($mid);
        $rich=$full?CbmlMetadata::sanitize($full):array();
        if($rich){
            $meta['sources']=array_merge(cbml_get($rich,'sources',array()),$meta['sources']);
            $meta['rating']=array_merge(cbml_get($rich,'rating',array()),$meta['rating']);
            if(!$meta['people']&&!empty($rich['people']))$meta['people']=$rich['people'];
            if(!$d['description']&&!empty($rich['description'])){$meta['description']=$rich['description'];$d['description']=a2_local($rich['description']);}
        }
        foreach(array('imgLogo','imgBackdrops','imgPoster')as$k)if(!empty($full[$k]))$meta[$k]=$full[$k];
        if(empty($d['poster'])&&!empty($full['imgPoster']))$d['poster']=a2_local($full['imgPoster']);
        $meta['_duplex_native_bg']=$meta['imgBackdrops'];
        if($preserveCached){
            $hint=CbmlStore::read(self::data().'/native-ids106/'.sha1($mid).'.json');$prior=cbml_get($hint,'cid')?self::entry($hint['cid']):array();
            foreach(cbml_get($prior,'seed',array())as$k=>$v)if(empty($d[$k])&&$v)$d[$k]=$v;
            $old=cbml_get($prior,'meta',array());
            if(empty($meta['_duplex_native_bg'])&&!empty($old['_duplex_native_bg']))$meta['_duplex_native_bg']=$old['_duplex_native_bg'];
            foreach(array('sources','rating')as$k)$meta[$k]=array_merge(cbml_get($old,$k,array()),cbml_get($meta,$k,array()));
            foreach(array('imgLogo','imgBackdrops','people','seasons')as$k)if(empty($meta[$k])&&!empty($old[$k]))$meta[$k]=$old[$k];
            if(!a2_local(cbml_get($meta,'description',array()))&&!empty($old['description']))$meta['description']=$old['description'];
        }
        $cid=self::remember($mid,$url?$url:self::movieURL($mid),$d,$meta);$d['id']=$cid;return array($d,$meta);
    }
    static function applyTechnical($a,$d){
        if(empty($d['files'][0]))return;
        $f=$d['files'][0];$a->card['tech']=CbmlA2::formats($d,$f);$a->card['dv_profile']=(int)cbml_get($f,'dv_profile',0);
    }
    static function catalog(){
        $i=self::index();$out=array('items'=>array(),'tabs'=>array('movies'=>array(),'series'=>array()));
        foreach(cbml_get($i,'items',array())as$cid=>$e){$d=cbml_get($e,'seed');if($d)$out['items'][(string)$cid]=$d;}
        return $out;
    }
    static function enrich($a,$movie){
        $cache=DunemdbCache::get_instance();$out=array();$conn=self::get($movie,'conn');
        self::beginIndexBatch();try{foreach(array_slice((array)self::get($conn,'similar_movie_ids',array()),0,10)as$mid){
            $m=self::get($cache->movie_by_id,$mid);if(!$m)continue;list($d,$meta)=self::record($m);$out[]=array($d['name'],$d['poster'],$d['id']);
        }self::endIndexBatch();}catch(Exception $e){self::endIndexBatch(false);throw $e;}if(!$out){$entry=self::entry($a->cid);$out=self::cachedRecommendations(cbml_get($entry,'seed',array('id'=>$a->cid)));}if($out)$a->card['similar']=$out;
    }
    /* One native-ID adapter for browse rows, related rows and filmographies.
       Runs in the detached preparer, before the original Melange cache fill. */
    static function artworkQueue($queue){
        $raws=array();$need=array();$now=time();
        foreach($queue as$item){$mid=(string)cbml_get($item,'native_id','');if(!preg_match('/^[a-f0-9]{24}$/D',$mid))continue;
            $p=self::data().'/native-meta-'.sha1($mid).'.json';$c=CbmlStore::read($p);$r=cbml_get($c,'value',array());if(cbml_get($r,'id')!==$mid)$r=array();
            $native=self::cachedDocument($mid);$raws[$mid]=array_merge($r,$native);
            if((!$raws[$mid]||(empty($raws[$mid]['imgBackdrops'])&&empty($c['fanart_checked109'])))&&cbml_get($c,'retry_artwork_after',0)<=$now)$need[$mid]=true;
        }
        if($need){$wanted=array_slice(array_keys($need),0,12);$found=array();
            foreach(CbmlA2Source::mdbArtworkBatch($wanted)as$r){$mid=(string)cbml_get($r,'id','');if(!in_array($mid,$wanted,true))continue;$found[$mid]=true;
                // This answer did not request recommendations or full episodes.
                // Re-read after the RPC: the card worker may have filled them.
                unset($r['recommendations'],$r['seasons']);$raws[$mid]=$r;
                $c=CbmlStore::read(self::data().'/native-meta-'.sha1($mid).'.json');$previous=cbml_get($c,'value',array());if(cbml_get($previous,'id')!==$mid)$previous=array();
                CbmlStore::write(self::data().'/native-meta-'.sha1($mid).'.json',array('until'=>$now+86400,'artwork_full'=>true,'fanart_checked109'=>!empty($r['imgBackdrops']),'retry_artwork_after'=>empty($r['imgBackdrops'])?$now+3600:0,'value'=>array_merge($previous,$r)));
            }
            foreach($wanted as$mid)if(empty($found[$mid])){$c=CbmlStore::read(self::data().'/native-meta-'.sha1($mid).'.json');if(!is_array($c))$c=array();$c['retry_artwork_after']=$now+15;CbmlStore::write(self::data().'/native-meta-'.sha1($mid).'.json',$c);}
        }
        $out=array();foreach($queue as$item){$mid=(string)cbml_get($item,'native_id','');$raw=cbml_get($raws,$mid,array());$d=$item['d'];
            if($raw){$series=CbmlMetadata::isSeries($d);if(isset($raw['type'])&&($raw['type']==='series')!==$series)continue;
                $item['meta']=array_merge(cbml_get($item,'meta',array()),CbmlMetadata::sanitize($raw));$item['meta']['_duplex_native_bg']=cbml_get($raw,'imgBackdrops',array());if(empty($d['name']))$d['name']=a2_local(cbml_get($raw,'title',array()));if(empty($d['year']))$d['year']=(int)cbml_get($raw,'year',0);
            }$item['d']=$d;$out[]=$item;
        }return $out;
    }
    static function openCard($cid){
        $entry=self::entry((string)$cid);if(!$entry||empty($entry['seed']))return cbml_message('Сведения об этом произведении пока недоступны.');
        $d=$entry['seed'];$d['id']=(string)$cid;$data=self::data();$metadata=new DuplexMetadata(rtrim(getenv('FS_PREFIX'),'/'),$data);$meta=array_merge(cbml_get($entry,'meta',array()),$metadata->cached($d));
        CbmlA2Load::begin(rtrim(getenv('FS_PREFIX'),'/'),$data,new DuplexApi(),$d,$meta,array('items'=>array((string)$cid=>$d),'tabs'=>array()));
        $a=CbmlA2::restore($data,self::SCOPE,'a2v19:'.$cid);$before=$a->card;
        $a->card=DuplexArtwork::select($a->data,$a->card,$meta,$before);$a->card['is_series']=CbmlMetadata::isSeries($d);$a->card['_native_id']=$entry['mid'];self::applyTechnical($a,$d);
        if(empty($a->card['similar'])){$related=self::cachedRecommendations($d);if($related)$a->card['similar']=$related;}
        if($a->card!==$before){unset($a->card['_revision']);$a->card['_revision']=sha1(json_encode($a->card));CbmlStore::write($a->path,$a->card);}
        return cbml_open('a2v19:'.$cid,$d['name']);
    }
    static function url($cid){$e=self::entry($cid);if(!$e||empty($e['url']))throw new Exception('NATIVE_MISSING');return $e['url'];}
    static function play($a,$season=-1,$episode=-1){$t=DuplexPlayback::forCard($a,$season,$episode);return cbml_input('native_play',array('movie_id'=>$a->cid,'season'=>$t['season'],'episode'=>$t['episode'],'duplex_main'=>$episode<0?1:0));}
    static function editor($a){
        $ed=CbmlStore::read($a->path.'.edit21');if(!is_array($ed)||!$ed)return;
        $base=rtrim(getenv('FS_PREFIX'),'/');$mid=$a->mid;
        if(!preg_match('/^[A-Za-z0-9_-]{1,160}$/D',$mid))throw new Exception('NATIVE_ID');
        $user=substr($mid,0,2)==='m-';$dir=$base.'/flashdata/custom_mdb/'.($user?'user_movie':'override');$path=$dir.'/'.$mid.'.json';
        $doc=CbmlStore::read($path);if(!$doc)$doc=array('code'=>100,'result'=>array('id'=>$mid,'customType'=>$user?'user':'override'));
        if(cbml_get(cbml_get($doc,'result',array()),'id')!==$mid)throw new Exception('EDITOR_RECORD');
        $r=&$doc['result'];$card=CbmlA2Editor::apply($a,$a->card,$ed);
        foreach(array('name'=>'title','original'=>'title','desc'=>'description','poster'=>'imgPoster')as$k=>$field)if(isset($ed[$k]))$r[$field][$k==='original'?'en':'ru']=$card[$k];
        foreach(array('year','bg')as$k)if(isset($ed[$k]))$r[$k==='bg'?'imgBackdrops':$k]=$card[$k];
        if(!empty($ed['seasons'])){
            $existing=array();foreach(cbml_get($r,'seasons',array())as$s)$existing[(string)$s['number']]=$s;
            foreach(cbml_get($card,'seasons',array())as$s){$n=(string)$s['number'];if(empty($ed['seasons'][$n]))continue;$se=$ed['seasons'][$n];$v=cbml_get($existing,$n,array('number'=>$s['number']));
                foreach(array('title','description','poster')as$k)if(isset($se[$k]))$v[$k==='poster'?'imgPoster':$k]=array('ru'=>$s[$k]);
                $eps=array();foreach(cbml_get($v,'episodes',array())as$ep)$eps[(string)$ep['number']]=$ep;
                foreach(cbml_get($s,'episodes',array())as$ep){$en=(string)$ep['number'];$ee=cbml_get(cbml_get($se,'episodes',array()),$en,array());if(!$ee)continue;$ev=cbml_get($eps,$en,array('number'=>$ep['number']));foreach(array('title','description','image')as$k)if(isset($ee[$k]))$ev[$k==='image'?'imgThumbnail':$k]=array('ru'=>$ep[$k]);$eps[$en]=$ev;}
                $v['episodes']=array_values($eps);$existing[$n]=$v;
            }$r['seasons']=array_values($existing);
        }
        CbmlStore::write($path,$doc,false);
    }
}
class CbmlNative {
    static function id($scope,$cid){$e=DuplexNative::entry($cid);if(!$e)throw new Exception('NATIVE_MISSING');return $e['mid'];}
    static function shell($handler,$control,$params=array()){$a=cbml_input($control,array_merge(array('handler_id'=>$handler),$params));$a['plugin_name']='shell_ext';return $a;}
    static function open($base,$scope,$d,$meta=array()){return cbml_open(DuplexNative::url($d['id']),$d['name']);}
}
class CbmlCatalog {static function snapshot($data,$scope){return DuplexNative::catalog();}}
class DuplexApi {
    function scope(){return DuplexNative::SCOPE;}
    function movie($cid){$e=DuplexNative::entry($cid);if(!$e||empty($e['seed']))throw new Exception('NATIVE_MISSING');return $e['seed'];}
    function cachedMovie($cid){return $this->movie($cid);}
}
