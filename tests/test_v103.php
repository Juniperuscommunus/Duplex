<?php
error_reporting(E_ALL);
$plugin=$argv[1];$base=str_replace('\\','/',(getenv('DUPLEX_TEST_TMP')?getenv('DUPLEX_TEST_TMP'):sys_get_temp_dir())).'/duplex-v103-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
require $plugin.'/lib/ui_bootstrap.php';require $plugin.'/lib/patcher.php';
$checks=0;function verify103($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);$GLOBALS['checks']++;}
$data=DuplexNative::data();$dir=$data.'/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
CbmlA2Source::$metadataTransport=function($url,$ms){throw new Exception('UNEXPECTED_NETWORK');};
$seasons=array(array('number'=>1,'poster'=>'https://example.org/one.jpg'),array('number'=>2,'poster'=>''),array('number'=>3,'poster'=>'https://example.org/three.jpg'),array('number'=>0));
$filled=CbmlA2SeriesSource::seasonPosters($seasons);
verify103($filled[1]['poster']===$seasons[0]['poster']&&$filled[3]['poster']===$seasons[0]['poster'],'missing regular and special posters inherit season one');
verify103($filled[2]['poster']===$seasons[2]['poster']&&array_keys($filled)===array_keys($seasons),'existing covers and season identities are retained');
$native=array('number'=>2,'imgPoster'=>array('ru'=>'native.jpg'),'episodes'=>array(array('number'=>4,'imgThumbnail'=>array('ru'=>'native-episode.jpg'))));
$extra=array('number'=>2,'imgPoster'=>array('ru'=>'tmdb.jpg'),'description'=>array('ru'=>'Описание'),'episodes'=>array(array('number'=>4,'imgThumbnail'=>array('ru'=>'tmdb-episode.jpg'),'description'=>array('ru'=>'Серия'))));
$combined=CbmlA2SeriesSource::supplement($native,$extra);
verify103($combined['imgPoster']['ru']==='native.jpg'&&$combined['episodes'][0]['imgThumbnail']['ru']==='native-episode.jpg'&&$combined['description']['ru']==='Описание','TMDb fills gaps without replacing native season or episode graphics');
verify103(CbmlA2SeriesSource::supplement('native.jpg',array('ru'=>'tmdb.jpg'))==='native.jpg','a native image string survives a localized TMDb image object');
$mid=str_repeat('1',24);$next=str_repeat('2',24);$raw=array('id'=>$mid,'imgLogo'=>array('ru'=>'https://image.tmdb.org/t/p/original/native.png'),'imgBackdrops'=>array('https://example.org/native.jpg'),'recommendations'=>array(array('id'=>$next,'title'=>array('ru'=>'Похожий сериал'),'type'=>'series','year'=>2020,'imgPoster'=>array('ru'=>'https://example.org/related.jpg'))));
CbmlStore::write($base.'/flashdata/dunemdb_cache/movies/'.$mid.'.json',array('code'=>100,'result'=>$raw));
$movie=(object)array('id'=>$mid,'title'=>'Пример','series_type'=>true,'poster_url'=>'https://example.org/poster.jpg');
list($seed,$meta)=DuplexNative::record($movie);
verify103($meta['imgLogo']===$raw['imgLogo']&&$meta['imgBackdrops']===$raw['imgBackdrops'],'first selection reads native graphics without visiting the card');
$metadata=new DuplexMetadata($base,$data);verify103($metadata->raw($seed,false)===$raw,'native disk metadata is usable offline');
$related=DuplexNative::recommendations($raw);verify103(count($related)===1&&cbml_get(DuplexNative::entry($related[0][2]),'mid')===$next,'Dune recommendations retain their native movie identity');
$a=new CbmlA2Series($data,DuplexNative::SCOPE,'a2v19:'.$seed['id']);$seed['seasons']=array(array('number'=>1,'episodes'=>array(array('number'=>1))));$raw['seasons']=$seed['seasons'];CbmlStore::write($base.'/flashdata/dunemdb_cache/movies/'.$mid.'.json',array('result'=>$raw));
$a->prepareSeries($seed,$meta,DuplexNative::catalog(),$metadata,$base,false,false);
verify103(count($a->card['similar'])===1&&$a->card['similar'][0][2]===$related[0][2],'series rebuild retains Dune recommendations beside season rows');
$late=array('seasons'=>array(array('number'=>2,'episodes'=>array(array('number'=>1)))));$firstOnly=array('seasons'=>array(array('number'=>1,'imgPoster'=>array('ru'=>'https://example.org/first.jpg'))));$later=CbmlA2SeriesSource::merge($late,$firstOnly,array());verify103($later[0]['number']===2&&$later[0]['poster']==='https://example.org/first.jpg','season-one poster fallback works without making that season playable');
$a->pos=array(4,0);$a->viewOffset=369;$a->seenRevision='before';$a->card['_revision']='after';$expected=$a->browseOffset(4)-369;$update=CbmlA2Load::refresh($a);$scroll=null;foreach($update['data']['change_defs']as$change)if($change['id']==='browse')$scroll=$change;
verify103($expected>0&&$scroll['view_position']['y']===$expected&&$a->viewOffset===$a->browseOffset(4),'late season rows move the actual viewport as well as serialized selection');
$overrideLogo='https://image.tmdb.org/t/p/original/custom.png';CbmlStore::write($base.'/flashdata/custom_mdb/override/'.$mid.'.json',array('result'=>array('id'=>$mid,'imgLogo'=>array('ru'=>$overrideLogo))));$customGraphics=DuplexNative::cachedDocument($mid);verify103($customGraphics['imgLogo']['ru']===$overrideLogo,'native artwork priority includes the existing Dune editor override');@unlink($base.'/flashdata/custom_mdb/override/'.$mid.'.json');
if(DIRECTORY_SEPARATOR!=='\\'){
$pid=str_repeat('3',24);$a->pid=$pid;$a->job=1;$a->url.=':'.$pid.':1';$a->person=array('name'=>'Имя режиссёра','photo'=>'plugin_file://%duplex%/a2/avatar-portrait.png','films'=>array(),'facts'=>'');
$root=$base.'/flashdata/main_screen_items';@mkdir($root.'/Existing',0755,true);file_put_contents($root.'/Existing/dune_folder.txt','untouched');
$on=DuplexPeopleFavorites::toggle($a);$path=DuplexPeopleFavorites::path($pid);
verify103($on&&DuplexMarks::favorite($a)&&is_file($path.'/photo.png'),'person toggle creates a photo bookmark in the native favorites folder');
verify103(hash_file('sha256',DuplexPeopleFavorites::root().'/.folder.png')===hash_file('sha256',$plugin.'/icons/people-favorites.png'),'folder uses the supplied icon unchanged');
$items=DuplexPeopleFavorites::items();verify103(count($items)===1&&$items[0]['caption']==='Имя режиссёра'&&CbmlA2Images::source('file://'.$path.'/photo.png',false)===$path.'/photo.png','favorite folder exposes a named portrait from its own local photo cache');
$grid=DuplexPeopleFavorites::grid(0);$frame=$grid[0][1]['geom_def'];$caption=$grid[0][2]['geom_def'];verify103($frame['align_def']['y']+$frame['h']<=$caption['align_def']['y'],'person focus surrounds the photograph and excludes its name');
$open=DuplexPeopleFavorites::open($pid);verify103($open['data']['media_url']===$a->url,'bookmark reopens the same director profile');
$profilePath=$dir.'/director-'.$pid.'.json';@unlink($profilePath);@unlink($a->path);$restored=DuplexPeopleFavorites::open($pid);$profileRestored=CbmlStore::read($profilePath);verify103($restored&&is_file($a->path)&&$profileRestored['name']==='Имя режиссёра','saved person restores its card and profile after cache removal without a metadata request');
$offNode=$a->personButton(2,false,0,0,false);$onNode=$a->personButton(2,false,0,0,true);verify103($offNode!==$onNode,'person favorite remains visibly active without focus');
verify103(!DuplexPeopleFavorites::toggle($a)&&!DuplexMarks::favorite($a)&&!is_dir($path)&&file_get_contents($root.'/Existing/dune_folder.txt')==='untouched','second press removes only this bookmark');
}
if(DIRECTORY_SEPARATOR!=='\\')foreach(array(0,2)as$job){$a->job=$job;$a->pid=str_repeat($job===0?'4':'5',24);$a->url='a2v19:'.$seed['id'].':'.$a->pid.':'.$job;DuplexPeopleFavorites::toggle($a);$link=DuplexPeopleFavorites::open($a->pid);verify103($link['data']['media_url']===$a->url&&DuplexMarks::favorite($a),'actor and writer links retain their role and selected state');DuplexPeopleFavorites::toggle($a);}
$a->pid=null;$a->card=array('name'=>'Пример','year'=>2020,'sources'=>array('TheMovieDBTV'=>'42','Kinopoisk'=>'99'),'is_series'=>true);
DuplexTmdb::$transport=function($p,$q){return array('id'=>42,'images'=>array('logos'=>array(array('iso_639_1'=>'ru','file_path'=>'/tmdb.png'))),'backdrop_path'=>'/tmdb.jpg','reviews'=>array('results'=>array(array('id'=>'tmdb-review','author'=>'Автор','content'=>'Хороший русский отзыв о фильме и его актёрах.')),'total_pages'=>1));};
DuplexTmdb::details($dir,$a->card,true);$merged=DuplexTmdb::metadata($dir,$a->card,$meta,false);
verify103($merged['imgLogo']['ru']===$meta['imgLogo']['ru']&&$merged['imgBackdrops'][0]===$meta['imgBackdrops'][0],'native logo and background take priority over cached TMDb alternatives');
DuplexSources::setKinopoisk($dir,true);$path=CbmlA2Reviews::path('99',1);CbmlStore::write($dir.'/kp-'.sha1($path).'.json',array('until'=>time()+600,'value'=>array('items'=>array(array('reviewId'=>1,'title'=>'Отзыв КП','description'=>'Текст отзыва Кинопоиска','author'=>'Зритель')),'totalPages'=>1)));
verify103(CbmlA2Reviews::provider($a)==='kinopoisk'&&cbml_get(current(CbmlA2Reviews::batch($a)),'source')==='Кинопоиск','available KP reviews are shown ahead of TMDb');
DuplexSources::setKinopoisk($dir,false);verify103(CbmlA2Reviews::provider($a)==='tmdb','disabled KP leaves available Russian TMDb reviews');
verify103(strpos(DuplexInfo::text(),'Juniperus_communus')!==false&&strpos(DuplexInfo::text(),'Выключить и подготовить к удалению')!==false,'information includes requested author and removal instructions');
DuplexPatcher::purgeTree($base,$base);echo 'Version 1.0.3: '.$checks." regression checks passed\n";
