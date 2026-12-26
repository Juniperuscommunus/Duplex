<?php
error_reporting(E_ALL);
$plugin=$argv[1];$base=str_replace('\\','/',(getenv('DUPLEX_TEST_TMP') ? getenv('DUPLEX_TEST_TMP') : sys_get_temp_dir())).'/duplex-v1-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
require $plugin.'/lib/ui_bootstrap.php';require $plugin.'/lib/patcher.php';
$checks=0;function verify($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);$GLOBALS['checks']++;}
$data=DuplexNative::data();$dir=$data.'/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
verify(!DuplexSources::kinopoisk($dir),'Kinopoisk is off on first install');
$requests=0;CbmlA2Extra::$transport=function($path)use(&$requests){$requests++;return array();};
CbmlA2Extra::saveKey($dir,'fixture_not_a_real_kinopoisk_key');
verify(CbmlA2Extra::key($dir)===''&&CbmlA2Extra::cached($dir,'/api/v2.2/films/1',true)===null&&$requests===0,'disabled Kinopoisk cannot use a saved key or make requests');
verify(CbmlA2Extra::reviews($dir,array('name'=>'Фильм'),false)===array(),'missing reviews never generate demonstration text');
foreach(array(str_repeat('a',32),'eyJhbGciOiJIUzI1NiJ9.eyJmaXh0dXJlIjoiZXhhbXBsZSJ9.Zml4dHVyZV9zaWduYXR1cmU')as$key){
    $token=substr(sha1($key),0,32);$file=CbmlA2Phone::path($data,sha1($token));
    CbmlStore::write($file,array('provider'=>'tmdb','token'=>$token,'host'=>'192.0.2.1','until'=>time()+300,'status'=>'pending'));
    $r=CbmlA2Phone::receive($data,$token,'POST',array('tmdb_key'=>$key),'192.0.2.1','null',strlen($key)+50);
    verify($r[0]===200&&strpos($r[1],$key)===false&&DuplexTmdb::key($dir)===$key,'TMDb phone accepts v3 key or read token without reflecting it');
    CbmlA2Phone::receive($data,$token,'POST',array('tmdb_key'=>str_repeat('b',32)),'192.0.2.1');
    verify(DuplexTmdb::key($dir)===$key,'consumed TMDb link cannot change credentials');
}
verify(!DuplexTmdb::validKey('username:password')&&!DuplexTmdb::validKey(str_repeat('g',32)),'phone rejects account credentials and malformed API keys');
$token=str_repeat('8',32);$file=CbmlA2Phone::path($data,sha1($token));
CbmlStore::write($file,array('provider'=>'tmdb','token'=>$token,'host'=>'192.0.2.1','until'=>time()+300,'status'=>'pending'));
$foreign=CbmlA2Phone::receive($data,$token,'POST',array('tmdb_key'=>str_repeat('a',32)),'192.0.2.1','http://other.invalid');verify($foreign[0]===403,'TMDb rejects a foreign origin');
$text=DuplexInfo::text();$lines=CbmlA2Window::lines($text,1380,30);
verify(strpos(implode(' ',$lines),'Read Access Token')!==false&&strpos(implode(' ',$lines),'certified by TMDB')!==false,'complete settings instructions and attribution survive wrapping');
$view=DuplexInfo::view(999999);
verify($view['data']['sel_state']>0&&isset($view['data']['actions']['key_page_up']),'settings page can scroll to the final attribution');
$card=array('name'=>'Пример','year'=>2020,'sources'=>array('TheMovieDB'=>'42'),'is_series'=>false);
$calls=0;DuplexTmdb::$transport=function($path,$params)use(&$calls){
    $calls++;
    if($path==='/movie/42')return array('id'=>42,'overview'=>'Русское описание фильма','runtime'=>120,'backdrop_path'=>'/backdrop.jpg','images'=>array('logos'=>array(array('iso_639_1'=>'ru','file_path'=>'/title.png'))),'credits'=>array('cast'=>array(array('id'=>12,'name'=>'Артист','character'=>'Роль','profile_path'=>'/person.jpg'))),'reviews'=>array('total_pages'=>1,'results'=>array(array('id'=>'ru1','author'=>'Автор','content'=>'Это интересный фильм с прекрасной актёрской игрой и убедительной историей.'),array('id'=>'en1','author'=>'Author','content'=>'A very good movie that I would recommend to all my friends.'))));
    if($path==='/search/movie')return array('results'=>array(array('id'=>42,'title'=>'Пример','release_date'=>'2020-01-01'),array('id'=>43,'title'=>'Другой','release_date'=>'2020-01-01')));
    if($path==='/tv/7/season/1')return array('season_number'=>1,'name'=>'Сезон 1','overview'=>'Описание сезона','poster_path'=>'/season.jpg','episodes'=>array(array('episode_number'=>3,'name'=>'Третья','overview'=>'Описание третьей серии','still_path'=>'/episode.jpg')));
    return null;
};
$r=DuplexTmdb::details($dir,$card,true);verify($r['id']===42,'official movie request uses a matching ID');
$before=$calls;$meta=DuplexTmdb::metadata($dir,$card,array(),false);
verify($calls===$before&&$meta['description']['ru']==='Русское описание фильма'&&$meta['people'][0]['type']===0,'cached metadata never performs network IO');
$reviews=DuplexTmdb::reviews($dir,$card,1,false);verify(count($reviews['items'])===1&&$reviews['items'][0]['id']==='ru1','English reviews do not enter the Russian ribbon');
$titleOnly=array('name'=>'Пример','year'=>2020,'sources'=>array());
verify(DuplexTmdb::id($dir,$titleOnly,true)==='42'&&DuplexTmdb::id($dir,$titleOnly,false)==='42','conservative title matching is reusable offline');
$provider=array('seasons'=>array(array('number'=>1,'episodes'=>array(array('number'=>3),array('number'=>4))),array('number'=>0,'episodes'=>array(array('number'=>2)))));
$tv=array('sources'=>array('TheMovieDBTV'=>'7'),'is_series'=>true);
$seasons=DuplexTmdb::seasons($dir,$tv,$provider,true);
$merged=CbmlA2SeriesSource::merge($provider,$seasons,array());
verify($merged[0]['number']===1&&$merged[1]['number']===0&&$merged[1]['title']==='Спецвыпуски','specials follow regular seasons and retain number zero');
verify(count($merged[0]['episodes'])===2&&$merged[0]['episodes'][0]['number']===3,'TMDb does not insert unavailable provider episodes or renumber playback');
verify($merged[0]['poster']==='https://image.tmdb.org/t/p/w342/season.jpg','season posters use a small TMDb image');
/* Reproduce a cold boot: /tmp is cleared while the prepared EPF persists. */
$paths=new DuplexPaths($base.'/coldboot',$plugin);@mkdir($paths->firmware.'/common',0700,true);
file_put_contents($paths->firmware.'/common/ui_dirty.php','<?php const EPFS_DIRTY_PATH="/tmp/ui/dirty/shell_ext_epfs";const MC_DIRTY_ON_BOOT_PATH="/flashdata/plugins_epfs/shell_ext/mc_boot_dirty";const FLAG_MC_SINGLE=1;const FLAG_MC_SERIES=2;const FLAG_ALL_SINGLE=16;const FLAG_ALL_SERIES=32;const FLAG_OTHER_SINGLE=64;const FLAG_OTHER_SERIES=128;const FLAG_TV=1024;');
$epf=$paths->base.'/flashdata/plugins_epfs/shell_ext';@mkdir($epf,0700,true);
$hash=str_repeat('a',40);@mkdir($paths->data.'/a2/images',0700,true);
DuplexStore::write($paths->data.'/a2/images/'.$hash.'.json',array('url'=>'cached_image://mdb/movie_poster/film.jpg:https://example.org/film.jpg'));
$own=json_encode(array('image_url'=>'http://127.0.0.1/cgi-bin/plugins/duplex/image?i='.$hash));
file_put_contents($epf.'/movies_all.json',$own);@chmod($epf.'/movies_all.json',0644);file_put_contents($epf.'/series_my_collection.json',$own);
file_put_contents($epf.'/movies_native.json','{"untouched":true}');file_put_contents($epf.'/tv.json',$own);
DuplexPatcher::invalidateMovieViews($paths);@unlink($paths->base.'/tmp/ui/dirty/shell_ext_epfs');
$restored=json_decode(file_get_contents($epf.'/movies_all.json'),true);$series=json_decode(file_get_contents($epf.'/series_my_collection.json'),true);
verify($restored['image_url']==='cached_image://mdb/movie_poster/film.jpg:https://example.org/film.jpg'&&$series===$restored,'rollback restores original posters without waiting for network rebuild');
verify(DIRECTORY_SEPARATOR==='\\'||(fileperms($epf.'/movies_all.json')&0777)===0644,'rollback preserves native EPF access permissions');
verify(file_get_contents($epf.'/movies_native.json')==='{"untouched":true}'&&file_get_contents($epf.'/tv.json')===$own,'stock cache and TV EPFs remain unchanged');
verify(is_file($paths->base.'/flashdata/plugins_epfs/shell_ext/mc_boot_dirty'),'rollback survives loss of temporary dirty flags on cold boot');
DuplexPatcher::purgeTree($base,$base);
echo "Version 1.0: ".$checks." provider, phone, specials and cold-boot checks passed\n";
