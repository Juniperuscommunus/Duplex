<?php
/* Supplemental, on-demand Kinopoisk data. Dune/cbilling credentials never
   leave their own services. A missing key is a normal offline condition. */
require_once dirname(__FILE__).'/tmdb.php';
class CbmlA2Extra {
    const API = 'https://kinopoiskapiunofficial.tech';
    public static $transport = null;
    public static $lastFailure = null;
    public static $background = false;
    static function warm($dir,$path) {
        $base=rtrim(getenv('FS_PREFIX'),'/');$php=$base.'/firmware_ext/php/php-cgi';
        if(!is_file($php)||!self::key($dir))return;
        $marker=$path.'.warm14';$state=CbmlStore::read($marker);
        if(cbml_get($state,'until',0)>time())return;
        CbmlStore::write($marker,array('until'=>time()+45));
        $libraries=$base.'/firmware_ext/php:'.$base.'/firmware/lib:'.$base.'/firmware_ext/lib:'.getenv('LD_LIBRARY_PATH');
        $env='FS_PREFIX='.escapeshellarg($base).' LD_LIBRARY_PATH='.escapeshellarg($libraries).' CBML_A2_CARD='.escapeshellarg($path);
        @exec($env.' '.escapeshellarg($php).' -q -f '.escapeshellarg(dirname(dirname(__FILE__)).'/bin/a2_warm.php').' < /dev/null > /dev/null 2>&1 &');
    }
    static function configPath($dir) { return dirname($dir).'/kinopoisk.json'; }
    static function storedKey($dir) {
        $c=CbmlStore::read(self::configPath($dir));
        $key=trim((string)cbml_get($c,'key',''));
        return preg_match('/^[A-Za-z0-9._-]{12,160}$/D',$key)?$key:'';
    }
    static function key($dir){return DuplexSources::kinopoisk($dir)?self::storedKey($dir):'';}
    static function saveKey($dir,$key) {
        $key=trim((string)$key);
        if($key!==''&&!preg_match('/^[A-Za-z0-9._-]{12,160}$/D',$key))
            throw new Exception('Неверный формат API-ключа.');
        $path=self::configPath($dir);
        CbmlStore::write($path,array('key'=>$key));
        @chmod($path,0600);
    }
    static function request($path,$key) {
        self::$lastFailure=null;
        if(self::$transport)return call_user_func(self::$transport,$path);
        if(!$key||!function_exists('curl_init'))return null;
        if(!preg_match('~^/api/(v2\.2/films(?:/[0-9]{1,12}(?:/(?:distributions|box_office|awards|videos|reviews|facts|seasons|images))?)?|v1/staff(?:/[0-9]{1,12})?)(?:\?[A-Za-z0-9_=&%-]+)?$~D',$path))return null;
        $body='';$c=curl_init(self::API.$path);
        curl_setopt($c,CURLOPT_HTTPHEADER,array('Accept: application/json','X-API-KEY: '.$key));
        curl_setopt($c,CURLOPT_CONNECTTIMEOUT,2);
        $timeout=self::$background?15000:(strpos($path,'/reviews?')!==false?4500:(strpos($path,'/films?')!==false?3500:1800));
        if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,$timeout);
        else curl_setopt($c,CURLOPT_TIMEOUT,(int)ceil($timeout/1000));
        curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);
        curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);
        $ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';
        if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
        curl_setopt($c,CURLOPT_ENCODING,'');
        curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$body){
            if(strlen($body)+strlen($buf)>2097152)return 0;
            $body.=$buf;return strlen($buf);
        });
        $ok=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);
        if(!$ok||$status!==200)self::$lastFailure=array('http'=>(int)$status,'curl'=>curl_errno($c));
        curl_close($c);
        return $ok&&$status===200?json_decode($body,true):null;
    }
    static function cached($dir,$path,$online=true) {
        if(!DuplexSources::kinopoisk($dir))return null;
        $file=$dir.'/kp-'.sha1($path).'.json';$old=CbmlStore::read($file);
        if(cbml_get($old,'until',0)>time()&&(!self::$background||cbml_get($old,'status')===null||cbml_get($old,'background_budget',0)>=15000))return cbml_get($old,'value');
        $key=self::key($dir);
        if(!$online||(!$key&&!self::$transport))return cbml_get($old,'value');
        $value=self::request($path,$key);
        $success=is_array($value);
        if(!$success){$latest=CbmlStore::read($file);if(cbml_get($latest,'until',0)>time()&&cbml_get($latest,'status')===null&&is_array(cbml_get($latest,'value')))return $latest['value'];$value=cbml_get($latest,'value',cbml_get($old,'value'));}
        CbmlStore::write($file,array('until'=>time()+($success?604800:120),'value'=>$value,'status'=>self::$lastFailure,'background_budget'=>self::$background?15000:0));
        return $value;
    }
    static function prefetch($dir,$paths,$alive=null) {
        if(!DuplexSources::kinopoisk($dir))return 0;
        $paths=array_values(array_unique(array_slice($paths,0,9)));$failures=0;
        if(self::$transport||!function_exists('curl_multi_init')){foreach($paths as $path){if($alive&&!call_user_func($alive))break;$value=self::cached($dir,$path,true);if(!is_array($value))$failures++;}return $failures;}
        $key=self::key($dir);if(!$key)return 0;
        foreach(array_chunk($paths,3) as $batch){
            if($alive&&!call_user_func($alive))return $failures;$multi=curl_multi_init();$handles=$bodies=$old=array();
            foreach($batch as $path){
                if(!preg_match('~^/api/(v2\.2/films/[0-9]{1,12}(?:/(?:distributions|box_office|awards|videos|reviews|facts|seasons|images))?|v1/staff)(?:\?[A-Za-z0-9_=&%-]+)?$~D',$path))continue;
                $file=$dir.'/kp-'.sha1($path).'.json';$old[$path]=CbmlStore::read($file);if(cbml_get($old[$path],'until',0)>time()&&(cbml_get($old[$path],'status')===null||cbml_get($old[$path],'background_budget',0)>=15000)){if(cbml_get($old[$path],'status')!==null)$failures++;continue;}
                $bodies[$path]='';$c=curl_init(self::API.$path);curl_setopt($c,CURLOPT_HTTPHEADER,array('Accept: application/json','X-API-KEY: '.$key));curl_setopt($c,CURLOPT_CONNECTTIMEOUT,2);
                $timeout=15000;if(defined('CURLOPT_TIMEOUT_MS'))curl_setopt($c,CURLOPT_TIMEOUT_MS,$timeout);else curl_setopt($c,CURLOPT_TIMEOUT,(int)ceil($timeout/1000));
                curl_setopt($c,CURLOPT_ENCODING,'');curl_setopt($c,CURLOPT_SSL_VERIFYPEER,true);curl_setopt($c,CURLOPT_SSL_VERIFYHOST,2);$ca=rtrim(getenv('FS_PREFIX'),'/').'/firmware/certs/ca-bundle.crt';if(is_file($ca))curl_setopt($c,CURLOPT_CAINFO,$ca);
                curl_setopt($c,CURLOPT_WRITEFUNCTION,function($ch,$buf)use(&$bodies,$path){if(strlen($bodies[$path])+strlen($buf)>2097152)return 0;$bodies[$path].=$buf;return strlen($buf);});
                $handles[$path]=$c;curl_multi_add_handle($multi,$c);
            }
            $running=0;do{do{$status=curl_multi_exec($multi,$running);}while($status===CURLM_CALL_MULTI_PERFORM);if($running){if(curl_multi_select($multi,.2)===-1)usleep(10000);}}while($running&&$status===CURLM_OK);
            $curlErrors=array();while($info=curl_multi_info_read($multi))$curlErrors[(int)$info['handle']]=(int)$info['result'];
            foreach($handles as $path=>$c){$code=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);$value=$code===200&&!curl_errno($c)?json_decode($bodies[$path],true):null;$ok=is_array($value);if(!$ok){$latest=CbmlStore::read($dir.'/kp-'.sha1($path).'.json');if(cbml_get($latest,'until',0)>time()&&cbml_get($latest,'status')===null&&is_array(cbml_get($latest,'value'))){curl_multi_remove_handle($multi,$c);curl_close($c);continue;}$failures++;$value=cbml_get($latest,'value',cbml_get($old[$path],'value'));}CbmlStore::write($dir.'/kp-'.sha1($path).'.json',array('until'=>time()+($ok?604800:120),'value'=>$value,'background_budget'=>15000,'status'=>$ok?null:array('http'=>$code,'curl'=>cbml_get($curlErrors,(int)$c,curl_errno($c)))));curl_multi_remove_handle($multi,$c);curl_close($c);}curl_multi_close($multi);
        }
        return $failures;
    }
    static function filmId($card,$dir=null,$online=true) {
        $id=(string)cbml_get(cbml_get($card,'sources',array()),'Kinopoisk','');
        if(preg_match('/^[0-9]{1,12}$/D',$id))return $id;
        if($dir){$r=self::record($dir,$card,$online);$id=(string)cbml_get($r,'kinopoiskId','');if(ctype_digit($id))return $id;}
        return '';
    }
    static function record($dir,$card,$online=true) {
        $id=self::filmId($card);$imdb=(string)cbml_get(cbml_get($card,'sources',array()),'IMDB','');
        if($id)return self::cached($dir,'/api/v2.2/films/'.$id,$online);
        if(!preg_match('/^(?:tt)?([0-9]{5,12})$/D',$imdb,$m)){
            if(!cbml_get($card,'is_series')||!cbml_get($card,'title_verified')||!cbml_get($card,'year')||!cbml_get($card,'name'))return array();
            $year=(int)$card['year'];$name=self::plain($card['name']);
            $result=self::cached($dir,'/api/v2.2/films?keyword='.rawurlencode($name).'&type=TV_SERIES&yearFrom='.$year.'&yearTo='.$year.'&page=1',$online);$matches=array();
            foreach(cbml_get($result,'items',array()) as $p){
                if((int)cbml_get($p,'year')!==$year||!in_array(cbml_get($p,'type'),array('TV_SERIES','MINI_SERIES'),true))continue;
                $names=array(cbml_get($p,'nameRu',''),cbml_get($p,'nameOriginal',''),cbml_get($p,'nameEn',''));
                $same=false;foreach($names as $n)if(CbmlMatch::normalize($n)===CbmlMatch::normalize($name))$same=true;
                if($same&&ctype_digit((string)cbml_get($p,'kinopoiskId','')))$matches[(string)$p['kinopoiskId']]=$p;
            }
            if(count($matches)!==1)return array();$p=reset($matches);$full=self::cached($dir,'/api/v2.2/films/'.$p['kinopoiskId'],$online);return is_array($full)?$full:$p;
        }
        $imdb='tt'.$m[1];$r=self::cached($dir,'/api/v2.2/films?imdbId='.$imdb,$online);$matches=array();
        foreach(cbml_get($r,'items',array()) as $film){
            if(cbml_get($film,'imdbId')!==$imdb||!ctype_digit((string)cbml_get($film,'kinopoiskId','')))continue;
            if(cbml_get($card,'year')&&abs((int)cbml_get($film,'year')-(int)$card['year'])>1)continue;
            $matches[(string)$film['kinopoiskId']]=$film;
        }
        return count($matches)===1?reset($matches):array();
    }
    static function enrichCard($dir,$card,$online=true) {
        if(!self::key($dir)&&!self::$transport)return $card;
        $film=self::record($dir,$card,$online);if(!$film)return $card;
        $id=(string)cbml_get($film,'kinopoiskId','');
        if(ctype_digit($id))$card['sources']['Kinopoisk']=$id;
        if(empty($card['sources']['IMDB'])&&preg_match('/^tt[0-9]{5,12}$/D',(string)cbml_get($film,'imdbId','')))$card['sources']['IMDB']=$film['imdbId'];
        $imdb=cbml_get($film,'ratingImdb');if(is_numeric($imdb)&&$imdb>0&&$imdb<=10&&!preg_match('/(?:^|\s*•\s*)IMDb\s+/u',$card['ratings']))$card['ratings']='IMDb  '.str_replace('.',',',sprintf('%.1f',$imdb)).($card['ratings']?'     •     '.$card['ratings']:'');
        $logo=CbmlMetadata::url(cbml_get($film,'logoUrl',''));if($logo&&empty($card['logo'])){$ready=CbmlA2Source::cachedLogo($dir,$logo,1400,false);$card['logo']=$ready!==''?$ready:$logo;}
        $rating=cbml_get($film,'ratingKinopoisk');
        if(is_numeric($rating)&&$rating>0&&$rating<=10&&!preg_match('/(?:^|\s*•\s*)КП\s+/u',$card['ratings'])){
            $parts=explode('     •     ',$card['ratings']);$at=$parts&&strpos($parts[0],'IMDb  ')===0?1:0;
            array_splice($parts,$at,0,array('КП  '.str_replace('.',',',sprintf('%.1f',$rating))));$card['ratings']=implode('     •     ',$parts);
        }
        if(empty($card['poster']))$card['poster']=CbmlMetadata::url(cbml_get($film,'posterUrl',''));
        if(empty($card['desc']))$card['desc']=self::plain(cbml_get($film,'description',''));
        return $card;
    }
    static function plain($s) {
        if(!is_scalar($s))return '';
        $s=preg_replace('~<br\s*/?>|</p>~i',"\n",(string)$s);
        return trim(html_entity_decode(strip_tags($s),ENT_QUOTES,'UTF-8'));
    }
    static function money($item) {
        $amount=cbml_get($item,'amount');$currency=cbml_get($item,'currencyCode',cbml_get($item,'symbol',''));
        if(!is_numeric($amount)||$amount<0)return '';
        return number_format((float)$amount,0,',',' ').($currency?' '.$currency:'');
    }
    static function details($dir,$card,$online=true) {
        $tmdb=DuplexTmdb::facts($dir,$card);
        $id=self::filmId($card,$dir,$online);if(!$id||!DuplexSources::kinopoisk($dir))return array('facts'=>$tmdb,'awards'=>array());
        $prefix='/api/v2.2/films/'.$id;
        $facts=$awards=array();
        $dates=self::cached($dir,$prefix.'/distributions',$online);
        $premieres=array();
        foreach(cbml_get($dates,'items',array()) as $d) {
            $date=cbml_get($d,'date','');
            if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date))continue;
            if(!in_array(cbml_get($d,'type'),array('WORLD_PREMIER','COUNTRY_SPECIFIC'),true))continue;
            $country=cbml_get(cbml_get($d,'country',array()),'country','');
            $name=cbml_get($d,'type')==='WORLD_PREMIER'?'Мировая премьера':'Премьера'.($country?' · '.$country:'');
            if(count($premieres)<4)$premieres[$name]=substr($date,8,2).'.'.substr($date,5,2).'.'.substr($date,0,4);
        }
        foreach($premieres as $label=>$value)$facts[]=array($label,$value);
        $box=self::cached($dir,$prefix.'/box_office',$online);
        $labels=array('BUDGET'=>'Бюджет','WORLD'=>'Сборы в мире','RUS'=>'Сборы в России','USA'=>'Сборы в США');
        foreach(cbml_get($box,'items',array()) as $item) {
            $type=cbml_get($item,'type');$value=self::money($item);
            if(isset($labels[$type])&&$value!=='')$facts[]=array($labels[$type],$value);
        }
        $result=self::cached($dir,$prefix.'/awards',$online);
        foreach(cbml_get($result,'items',array()) as $item) {
            $name=self::plain(cbml_get($item,'name',''));
            if(!$name)continue;
            $line=$name;
            if(cbml_get($item,'year'))$line.=' · '.(int)$item['year'];
            $line.=cbml_get($item,'win')?' · победа':' · номинация';
            $nom=self::plain(cbml_get($item,'nominationName',''));
            if($nom)$line.=' — '.$nom;
            $awards[]=$line;if(count($awards)>=40)break;
        }
        return array('facts'=>$tmdb?$tmdb:$facts,'awards'=>$awards);
    }
    static function reviews($dir,$card,$online=false) {
        $id=self::filmId($card,$dir,$online);$key=self::key($dir);
        if($id&&($key||self::$transport)) {
            $r=self::cached($dir,'/api/v2.2/films/'.$id.'/reviews?page=1&order=USER_POSITIVE_RATING_DESC',$online);
            $out=array();
            foreach(cbml_get($r,'items',array()) as $item) {
                $text=self::plain(cbml_get($item,'description',''));if(!$text)continue;
                $out[]=array('title'=>self::plain(cbml_get($item,'title','Рецензия')),
                    'text'=>$text,'author'=>self::plain(cbml_get($item,'author','Зритель')),
                    'type'=>cbml_get($item,'type','NEUTRAL'),
                    'likes'=>(int)cbml_get($item,'positiveRating',0),'demo'=>false);
                if(count($out)===7)break;
            }
            return $out;
        }
        return array();
    }
    static function facts($dir,$card,$online=false){
        $id=self::filmId($card,$dir,$online);if(!$id||(!self::key($dir)&&!self::$transport))return array();
        $response=self::cached($dir,'/api/v2.2/films/'.$id.'/facts',$online);$out=array();$seen=array();
        foreach(cbml_get($response,'items',array()) as $item){
            if(cbml_get($item,'type')!=='FACT')continue;
            $text=self::plain(cbml_get($item,'text',''));if($text===''||isset($seen[$text]))continue;$seen[$text]=true;
            $out[]=array('title'=>'Факт '.(count($out)+1),'text'=>$text,'spoiler'=>(bool)cbml_get($item,'spoiler',false));
            if(count($out)===7)break;
        }
        return $out;
    }
    static function seasons($dir,$card,$online=true){
        $id=self::filmId($card,$dir,$online);if(!$id||(!self::key($dir)&&!self::$transport))return array();
        return self::cached($dir,'/api/v2.2/films/'.$id.'/seasons',$online);
    }
    static function demoReviews() {
        $texts=array(
            array('История, которая остаётся с тобой','POSITIVE',
                'Фильм увлекает постепенно: сначала замечаешь детали мира и знакомишься с героями, а затем начинаешь сопоставлять их поступки. Особенно хорошо работают паузы и небольшие жесты — они порой говорят больше, чем длинные диалоги.',
                'Визуальный ряд поддерживает историю, не перетягивая на себя всё внимание. После финала хочется вернуться к первым сценам и проверить, какие подсказки были оставлены заранее. Для спокойного вечернего просмотра это интересный выбор.'),
            array('Атмосфера важнее темпа','NEUTRAL',
                'Больше всего запоминается настроение. Свет, музыка и пространство вокруг героев складываются в цельную картину. При этом темп может показаться неторопливым: некоторые сцены требуют терпения и внимания.',
                'Мне хотелось чуть яснее понять мотивы второстепенных персонажей. Однако фильм оставляет пространство для собственного прочтения, и обсуждать его после просмотра почти так же интересно, как смотреть.'),
            array('Сильные стороны и спорные решения','NEGATIVE',
                'У фильма выразительная постановка и несколько действительно удачных эпизодов. Но не все сюжетные повороты кажутся одинаково убедительными: иногда эффектная сцена подменяет развитие характера.',
                'Если воспринимать картину прежде всего как зрелище, впечатление будет более ровным. Тем, кто ждёт подробной драматургии, отдельные переходы могут показаться слишком резкими. Несмотря на оговорки, работу съёмочной группы легко оценить.')
        );
        $out=array();
        foreach($texts as $i=>$t)$out[]=array('title'=>$t[0],'type'=>$t[1],
            'text'=>$t[2]."\n\n".$t[3]."\n\n".'Это специально созданный демонстрационный текст для проверки оформления. Он не является опубликованным отзывом зрителя и не оценивает выбранный фильм.',
            'author'=>'Демонстрационный отзыв '.($i+1),'likes'=>0,'demo'=>true);
        return $out;
    }
    static function videoId($url) {
        if(!is_string($url))return '';
        $p=parse_url($url);$host=strtolower(cbml_get($p,'host',''));$id='';
        if($host==='youtu.be')$id=trim(cbml_get($p,'path',''),'/');
        elseif(in_array($host,array('youtube.com','www.youtube.com','m.youtube.com'),true)) {
            parse_str(cbml_get($p,'query',''),$q);$id=cbml_get($q,'v','');
            if(!$id&&preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})~',cbml_get($p,'path',''),$m))$id=$m[1];
        }
        return preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)?$id:'';
    }
    static function videos($dir,$card,$trailers,$online=true) {
        $out=array();$id=self::filmId($card,$dir,$online);
        if($id) {
            $r=self::cached($dir,'/api/v2.2/films/'.$id.'/videos',$online);
            foreach(cbml_get($r,'items',array()) as $item) {
                $video=self::videoId(cbml_get($item,'url',''));if(!$video)continue;
                $name=self::plain(cbml_get($item,'name','Видео'));
                $isTrailer=preg_match('/трейлер|тизер|trailer|teaser/iu',$name);
                if($trailers&&!$isTrailer)continue;
                $out[]=array('title'=>$name,'youtube'=>$video);
                if(count($out)>=20)break;
            }
        }
        if(!$out) {
            $name=cbml_get($card,'name','').' '.cbml_get($card,'year','');
            $queries=$trailers?array('Трейлер на русском'=>'трейлер русский ','Оригинальный трейлер'=>'official trailer '):
                array('Видео о создании'=>'съёмки фильма ','Интервью с актёрами'=>'интервью актёры ','Разбор фильма'=>'обзор фильма ');
            foreach($queries as $label=>$prefix)$out[]=array('title'=>'Поиск: '.$label,'query'=>$prefix.$name);
        }
        return $out;
    }
    static function enrichPerson($dir,$card,$profile,$job=0) {
        if(class_exists('CbmlA2Source'))$profile['photo']=CbmlA2Source::photoUrl(cbml_get($profile,'photo',''));
        $known=(string)cbml_get($profile,'kp_staff_id','');$film=self::filmId($card,$dir);
        if((!$film&&!ctype_digit($known))||(!self::key($dir)&&!self::$transport)||((int)cbml_get($profile,'kp_enriched',0)===2&&!empty($profile['photo'])))return $profile;
        if(ctype_digit($known))$id=$known;
        else{
            $staff=self::cached($dir,'/api/v1/staff?filmId='.$film);$match=array();
            foreach((array)$staff as $person){
                $same=CbmlMatch::normalize(cbml_get($person,'nameRu',''))===CbmlMatch::normalize($profile['name']);
                if(!$same&&cbml_get($profile,'original'))$same=CbmlMatch::normalize(cbml_get($person,'nameEn',''))===CbmlMatch::normalize($profile['original']);
                if($same&&cbml_get($person,'professionKey')===($job===2?'WRITER':($job?'DIRECTOR':'ACTOR')))$match[(string)cbml_get($person,'staffId')]=1;
            }
            if(count($match)!==1)return $profile;$ids=array_keys($match);$id=(string)$ids[0];if(!ctype_digit($id))return $profile;
        }
        $p=self::cached($dir,'/api/v1/staff/'.$id);
        if(!is_array($p))return $profile;
        $facts=array();
        foreach(array('birthplace'=>'Место рождения','birthday'=>'Дата рождения','death'=>'Дата смерти','profession'=>'Профессия') as $key=>$label) {
            $value=self::plain(cbml_get($p,$key,''));
            if(($key==='birthday'||$key==='death')&&preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$value,$date)){
                $value=$date[3].'.'.$date[2].'.'.$date[1];
                if($key==='birthday')$profile['info']=preg_replace('/^[0-9]{2}\.[0-9]{2}\.[0-9]{4}/',$value,$profile['info']);
            }
            if($value)$facts[]=$label.': '.$value;
        }
        foreach(cbml_get($p,'facts',array()) as $fact) {
            $fact=self::plain($fact);if($fact)$facts[]=$fact;
        }
        if($facts){
            $profile['kp_enriched']=2;
            $base=preg_replace('/\n*Биографические сведения · Кинопоиск.*$/us','',$profile['facts']);
            $profile['facts']=trim($base)."\n\nБиографические сведения · Кинопоиск\n\n".implode("\n\n",array_unique($facts));
        }
        if(empty($profile['photo']))$profile['photo']=CbmlMetadata::url(cbml_get($p,'posterUrl',''));
        return $profile;
    }
}
