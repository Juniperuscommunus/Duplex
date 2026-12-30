<?php
error_reporting(E_ALL);
$plugin=$argv[1];$base=str_replace('\\','/',(getenv('DUPLEX_TEST_TMP') ? getenv('DUPLEX_TEST_TMP') : sys_get_temp_dir())).'/duplex-ui-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
function check($yes,$name){if(!$yes)throw new Exception('FAIL: '.$name);$GLOBALS['checks']++;}
$checks=0;
abstract class DunePluginFw {public static $instance;abstract function call_plugin($json);}
class DuneSystem {public static $properties=array();}
DuneSystem::$properties=array('install_dir_path'=>$plugin,'data_dir_path'=>$base.'/flashdata/plugins_data/duplex');
require $plugin.'/main.php';
CbmlA2Source::$metadataTransport=function($url,$ms){return null;};
$fw=DunePluginFw::$instance;
$initial=json_decode($fw->call_plugin(json_encode(array('op_type_code'=>'get_folder_view','input_data'=>array('media_url'=>'settings')))),true);
check(!$initial['is_error']&&$initial['data']['view_kind']==='view_controls','settings entry opens');
$names=array();foreach($initial['data']['data']['defs']as$def)$names[]=cbml_get($def,'name','');check(in_array('enable',$names,true)&&!in_array('phone_tmdb',$names,true),'settings offer enable without TMDb key entry');
check(!is_dir($base.'/flashdata/plugins/shell_ext'),'opening settings does not install overlay');
check($fw->input(array('control_id'=>'install'))===null&&!is_dir($base.'/flashdata/plugins/shell_ext'),'install remains off');
$data=DuplexNative::data();DuplexSources::setKinopoisk($data.'/a2/settings',true);DuplexStore::write($data.'/state.json',array('enabled'=>true,'integration'=>str_repeat('a',40)));
$movie=(object)array('id'=>str_repeat('1',24),'title'=>'Тестовый фильм','native_title'=>'Example','description'=>str_repeat('Текст биографии и описания. ',200),'series_type'=>false,'year'=>2020,'duration'=>120,'genre_str'=>'Драма','country'=>'Россия','poster_url'=>'https://example.invalid/poster.jpg','fanart_url'=>'https://example.invalid/bg.jpg','rate_imdb'=>8.1,'rate_kinopoisk'=>8.4,'kp_id'=>'123456','ext'=>(object)array('directors_str'=>'Режиссёр','actors_str'=>'Актёр'));
$original=json_encode(array('screen_id'=>'movie','filter'=>'folder','folder_id'=>'media-label','path'=>'/storage/Film 4K.mkv','tags'=>'4K HDR','movie_id'=>$movie->id,'stack'=>'','flags'=>0,'s'=>-1,'e'=>-1));
list($seed,$meta)=DuplexNative::record($movie,$original);$cid=$seed['id'];
check(CbmlNative::id(DuplexNative::SCOPE,$cid)===$movie->id,'native movie id preserved');
check(DuplexNative::url($cid)===$original,'file/folder/tags context preserved');
$other=clone $movie;$other->id=str_repeat('2',24);list($second,$secondMeta)=DuplexNative::record($other);
check($cid!==$second['id'],'FHD and 4K native entries remain distinct');
$a=new CbmlA2($data,DuplexNative::SCOPE,'a2v19:'.$cid);$a->buildCard($seed,$meta,null,false,false);CbmlStore::write($a->path,$a->card);
check(strpos($a->card['ratings'],'КП')!==false&&$a->card['director']==='Режиссёр','native rating and director normalized');
check(cbml_get($a->view(),'view_kind')==='view_gcomps','real film renderer produces GComps');
check(cbml_get(cbml_get($a->nativePlay(),'params',array()),'movie_id')===$cid,'play passes native mapping to live registry');
$a->card['cast']=array_fill(0,20,array('Актёр','Роль','https://example.invalid/photo.jpg',str_repeat('3',24)));
$a->card['similar']=array_fill(0,20,array('Фильм','https://example.invalid/poster.jpg',$second['id']));CbmlStore::write($a->path,$a->card);
$a->pos=array(0,0);$move=$a->move('right');check($move['handler_string_id']==='change_gcomps','button move is component animation');
check(array_slice(json_decode($move['data']['sel_state'],true),0,2)===array(0,1),'button selection preserved');
$a->pos=array(1,7);$move=$a->move('right');check($move['handler_string_id']==='change_gcomps','cast scroll reuses component motion');
$a->pos=array(0,0);$open=CbmlA2Window::open($a,'movie');$w=new CbmlA2Window($data,DuplexNative::SCOPE,$open['data']['media_url']);
check(cbml_get($w->view(),'view_kind')==='view_gcomps','information sheet opens');
foreach(array('down','up','p_plus','p_minus')as$key){$action=$w->input($key);check(is_array($action),'sheet scrolling '.$key);}
CbmlStore::write($w->layoutPath,array('height'=>2000,'crew'=>array()));
foreach(array('movie','actor','review','fact')as$type){
    $w->spec['type']=$type;$w->offset=0;$w->input('down');
    check($w->offset===($type==='movie'||$type==='actor'?520:40),'down scrolling for '.$type);
    $w->offset=520;$w->input('up');
    check($w->offset===($type==='movie'||$type==='actor'?0:480),'up scrolling for '.$type);
    $w->offset=0;$w->input('p_minus');check($w->offset===520,'page down for '.$type);
    $w->offset=520;$w->input('p_plus');check($w->offset===0,'page up for '.$type);
}
$w->spec['type']='movie';

$a->pos=array(0,0);$edit=CbmlA2Window::open($a,'editor');$editor=new CbmlA2Window($data,DuplexNative::SCOPE,$edit['data']['media_url']);
$editorView=$editor->view();check($editorView['view_kind']==='view_gcomps','accepted graphical editor opens');
$nativePath=$base.'/flashdata/custom_mdb/override/'.$movie->id.'.json';CbmlStore::write($nativePath,array('code'=>100,'result'=>array('id'=>$movie->id,'customType'=>'override','unknown_field'=>'preserve','description'=>array('en'=>'keep English'))));
CbmlStore::write($a->path.'.edit21',array('name'=>'Новое название','desc'=>'Новое описание'));
DuplexNative::editor($a);$saved=CbmlStore::read($nativePath);
check($saved['result']['unknown_field']==='preserve'&&$saved['result']['description']['en']==='keep English','editor merges native override fields');
check($saved['result']['title']['ru']==='Новое название','editor persists native title');
check(!is_dir($base.'/flashdata/custom_mdb/user_movie'),'ordinary movie is not cloned to user DB');
$s=clone $movie;$s->id=str_repeat('4',24);$s->series_type=true;$s->title='Сериал';$s->seasons=array((object)array('number'=>2,'poster_url'=>'','episodes'=>array((object)array('number'=>3,'title'=>'Третья серия','description'=>'Описание серии','image_url'=>'https://example.invalid/episode.jpg'))));
list($ds,$ms)=DuplexNative::record($s);$series=new CbmlA2Series($data,DuplexNative::SCOPE,'a2v19:'.$ds['id']);$series->prepareSeries($ds,$ms,null,new DuplexMetadata($base,$data),$base,false);
check(count($series->seasons())===1&&count($series->episodes())===1,'native season and episode retained');
check(cbml_get(cbml_get($series->episodes(),0,array()),'image')==='https://example.invalid/episode.jpg','native episode artwork mapped');
$pref=(object)array('person'=>null,'path'=>$base.'/queue-card','card'=>array('cast'=>array(),'seasons'=>array(),'similar'=>array()));
for($i=0;$i<12;$i++)$pref->card['cast'][]=array('Actor','Role','https://example.invalid/p'.$i.'.jpg','id');
for($i=0;$i<2;$i++){
    $episodes=array();for($j=0;$j<7;$j++)$episodes[]=array('image'=>'https://example.invalid/s'.$i.'e'.$j.'.jpg');
    $pref->card['seasons'][]=array('poster'=>'https://example.invalid/s'.$i.'.jpg','episodes'=>$episodes);
}
CbmlStore::write($pref->path.'.season',1);
$previousEnabled=CbmlA2Images::$enabled;CbmlA2Images::$enabled=true;
$tokenOf=function($url,$w,$h,$r,$fit='cover'){$u=CbmlA2Images::url($url,$w,$h,$r,$fit);preg_match('/i=([a-f0-9]{40})$/D',$u,$m);return $m[1];};
$q=CbmlA2Prefetch::collect($pref);
check($q[2]===$tokenOf('https://example.invalid/s0.jpg',195,292,16),'first season ahead of distant cast portraits');
check($q[4]===$tokenOf('https://example.invalid/s1e0.jpg',320,180,16),'selected season episodes ahead of distant cast portraits');
$first=CbmlA2Prefetch::collect($pref,4);$second=CbmlA2Prefetch::collect($pref,4,array_fill_keys($first,true));
check(count($first)===4&&$second[0]===$q[4]&&$second[2]===$q[6],'image queue resumes in small priority batches');
check(CbmlA2Images::fallback($q[2])==='https://example.invalid/s0.jpg','poster fallback preserves original URL');
check(CbmlA2SeriesSource::image(array('https://image.tmdb.org/t/p/original/abcd.jpg'))==='https://image.tmdb.org/t/p/w300/abcd.jpg','episode image uses a small source');
CbmlA2Images::$enabled=$previousEnabled;

$ep=$series->nativeEpisode(2,3);check($ep['params']['season']===2&&$ep['params']['episode']===3,'episode playback coordinates retained');
$custom=clone $movie;$custom->id='m-test-provider-version';list($customSeed,$customMeta)=DuplexNative::record($custom);
$customRaw=array('id'=>$custom->id,'title'=>array('ru'=>'Тестовый фильм'),'imgLogo'=>array('ru'=>'https://example.invalid/local-logo.png'),'sources'=>array('Kinopoisk'=>'123456'));
CbmlStore::write($base.'/flashdata/custom_mdb/user_movie/'.$custom->id.'.json',array('code'=>100,'result'=>$customRaw));
$resolver=new DuplexMetadata($base,$data,function($query){return array('code'=>100,'result'=>array(array('id'=>str_repeat('5',24),'type'=>'single','title'=>array('ru'=>'Тестовый фильм','en'=>'Example'),'year'=>2020,'sources'=>array('Kinopoisk'=>'123456'),'imgLogo'=>array('ru'=>'https://example.invalid/online-logo.png'))));});
check(!$resolver->nativeSeasons($customSeed),'supplier episode catalogue remains authoritative');
$resolved=$resolver->cached($customSeed);check($resolved['imgLogo']['ru']==='https://example.invalid/local-logo.png','supplier custom record artwork retained');
$resolved=$resolver->get($customSeed);check($resolved['imgLogo']['ru']==='https://example.invalid/online-logo.png','supplier record can enrich through conservative Dune matching');
$resolved=$resolver->get($customSeed);check($resolved['imgLogo']['ru']==='https://example.invalid/online-logo.png','enriched supplier metadata survives subsequent cache hits');
$token=str_repeat('d',32);$phone=CbmlA2Phone::path($data,sha1($token));CbmlStore::write($phone,array('token'=>$token,'host'=>'192.0.2.1','until'=>time()+300,'status'=>'pending'));
check(cbml_get(CbmlA2Phone::receive($data,$token,'POST',array('kp_key'=>'test_key_for_kinopoisk_00000000'),'other-host'),0)===403,'phone wrong host rejected');
$r=CbmlA2Phone::receive($data,$token,'POST',array('kp_key'=>'test_key_for_kinopoisk_00000000'),'192.0.2.1');check($r[0]===200&&strpos($r[1],'test_key_')===false,'phone saves without reflecting key');
check(cbml_get(CbmlA2Phone::receive($data,$token,'GET',array(),'192.0.2.1'),0)===200,'phone consumed link reports saved without showing form');
$beforeKey=CbmlA2Extra::key($data.'/a2/settings');
CbmlA2Phone::receive($data,$token,'POST',array('kp_key'=>'replacement_key_00000000000000'),'192.0.2.1');
check(CbmlA2Extra::key($data.'/a2/settings')===$beforeKey,'consumed token cannot replace key');
$token2=str_repeat('e',32);$phone2=CbmlA2Phone::path($data,sha1($token2));
CbmlStore::write($phone2,array('token'=>$token2,'host'=>'192.0.2.1','until'=>time()+300,'status'=>'pending'));
check(cbml_get(CbmlA2Phone::receive($data,$token2,'GET',array(),'192.0.2.1:80','null'),0)===200,'mobile GET accepts default port and opaque scanner origin');
check(cbml_get(CbmlA2Phone::receive($data,$token2,'POST',array('kp_key'=>'other_test_key_00000000000000'),'192.0.2.1:80','http://192.0.2.1:80'),0)===200,'mobile POST accepts equivalent origin and default port');
$token3=str_repeat('f',32);$phone3=CbmlA2Phone::path($data,sha1($token3));
CbmlStore::write($phone3,array('token'=>$token3,'host'=>'192.0.2.1','until'=>time()+300,'status'=>'pending'));
check(cbml_get(CbmlA2Phone::receive($data,$token3,'POST',array('kp_key'=>'safari_test_key_00000000000000'),'192.0.2.1','http://other-host'),0)===403,'cross-site form still rejected');
check(cbml_get(CbmlA2Phone::receive($data,$token3,'POST',array('kp_key'=>'safari_test_key_00000000000000'),'192.0.2.1','null'),0)===200,'Safari opaque Origin POST saves using the one-time nonce');
$qr=CbmlA2Phone::qr('http://192.0.2.1/one-time');check(substr($qr[0],0,8)==="\x89PNG\r\n\x1a\n",'QR renderer produces PNG');

/* Parent results are sentinel native structures; non-movie operations must be identical. */
if(getenv('DUPLEX_TEST_FIRMWARE_ROOT'))require getenv('DUPLEX_TEST_FIRMWARE_ROOT').'/lib/media_url.php';
else {class MediaURL {private $map;static function decode($s){$o=new self();$o->map=json_decode($s);return $o;}static function encode($u){return json_encode($u);}function to_array(){return (array)$this->map;}function __get($key){return isset($this->map->$key)?$this->map->$key:null;}function __isset($key){return isset($this->map->$key);}}}
class HD {static function get($v,$k,$d=null){return DuplexNative::get($v,$k,$d);}}
function hd_print($s){}
class MovieListScreen {function get_action_map($u,&$cookies){return array('key_enter'=>array('handler_string_id'=>'screen-enter'));}}
class GenreRowsScreen extends MovieListScreen {
    static function get_media_url_str_for_mdb($sub,$series){return json_encode(array('screen_id'=>'genre_rows','filter'=>'mdb','subsection'=>$sub,'series'=>$series));}
    static function get_media_url_str_for_all($sub,$series){return json_encode(array('screen_id'=>'genre_rows','filter'=>'all','subsection'=>$sub,'series'=>$series));}
}
class MovieHelper {static function get_movie_poster_url($m,$n){return $m->poster_url;}static function filter_is_mc($filter){return $filter==='folder';}}
class MainHelper {public static $stack,$movie_helper,$movie_screen;}
class TestStack {public $url;function sync_current_folder($u,$s){$this->url=$u;}}
class CurrentMovieFiles {static function get_instance(){static $o;if(!$o)$o=new self();return $o;}function sync_with_media_url($u){}function get_episode_files($s,$e){return array('episode-file');}function get_local_movie_files_by_ass_type($type){return array('local-file');}}
class WatchHistory {static function get_instance(){return new self();}function ensure_loaded(){}function movie_is_watched($id){$p=rtrim(getenv('FS_PREFIX'),'/').'/config/watch_history/watched_movies.txt';return is_file($p)&&strpos(file_get_contents($p),$id)!==false;}function get_movie_episode_items($id){return array('history'=>$id);}}
class LiveChoices {function get_choose_play_type_action($mc,$mid,$s,$e,$n,$force,$continue,$filter,$sort,$handler,$wh){$GLOBALS['last_choice']=array($mid,$s,$e,$force,$wh);return array('handler_string_id'=>'show_dialog','data'=>array('supplier'=>$GLOBALS['provider'],'callback'=>array('handler_string_id'=>'plugin_handle_user_input','params'=>array('handler_id'=>'gcomps_movie','control_id'=>'play_action','sup_id'=>$GLOBALS['provider']))));}}
class MainPlugin {
    function __construct(){}
    function get_plugin_cookies(){return array();}
    function get_screen_by_url($u,$safe=false){return in_array($u->screen_id,array('movies','series','genre_rows'))?new MovieListScreen():new stdClass();}
    function get_folder_view_v2($url,$sel,&$cookies){return array('view_kind'=>'view_rows','sentinel'=>$url,'data'=>array('icon_url'=>'https://example.invalid/TV.jpg'));}
    function get_regular_folder_items($url,$from,&$cookies){return array('sentinel'=>$url,'from'=>$from);}
    function get_folder_rows($url,$ids){return array('sentinel'=>$url,'rows'=>$ids);}
    function handle_user_input(&$in,&$cookies){return array('native'=>$in->handler_id,'control'=>$in->control_id);}
}
require $plugin.'/lib/runtime.php';$native=new MainPlugin();$duplex=new DuplexShellPlugin();$cookies=array();
$activeState=$data.'/active.json';@unlink($activeState);mkdir($activeState);
$blocked=@new DuplexShellPlugin();
check($blocked instanceof DuplexShellPlugin,'unwritable active state cannot stop the native shell');
rmdir($activeState);unset($blocked);

foreach(array('tv','embedded_tv','channels','epg','radio','music','setup')as$id){$url=json_encode(array('screen_id'=>$id));check($native->get_folder_view_v2($url,'',$cookies)===$duplex->get_folder_view_v2($url,'',$cookies),'unmodified native view '.$id);check($native->get_folder_rows($url,array('one'))===$duplex->get_folder_rows($url,array('one')),'unmodified native rows '.$id);}
$in=(object)array('handler_id'=>'tv','control_id'=>'play','parent_media_url'=>json_encode(array('screen_id'=>'tv')));check($native->handle_user_input($in,$cookies)===$duplex->handle_user_input($in,$cookies),'TV callback delegated unchanged');
$action=array('handler_string_id'=>'plugin_handle_user_input','params'=>array('handler_id'=>'gcomps_movie','control_id'=>'play_action','supplier'=>'live-provider'));
$context=DuplexShellPlugin::nativeContext($action,$original);check($context['params']['supplier']==='live-provider'&&$context['params']['parent_media_url']===$original,'native supplier callback retained with full context');
check(CbmlPreview::seriesLogo(array('imgLogo'=>array('ru'=>'https://example.invalid/logo.png')))==='https://example.invalid/logo.png','native title logo accepted');
MainHelper::$stack=new TestStack();MainHelper::$movie_helper=new LiveChoices();MainHelper::$movie_screen=new stdClass();
$provider='first-install';$input=(object)array('handler_id'=>'duplex','control_id'=>'native_play','movie_id'=>$cid,'season'=>2,'episode'=>3);$choice=$duplex->handle_user_input($input,$cookies);
check($last_choice[0]===$movie->id&&$last_choice[1]===2&&$last_choice[2]===3&&$last_choice[3]===true,'live choices use native id, episode and force-dialog');
check(MainHelper::$stack->url->path==='/storage/Film 4K.mkv'&&MainHelper::$stack->url->folder_id==='media-label','play retains path and folder identity');
$provider='reinstalled-supplier';$choice2=$duplex->handle_user_input($input,$cookies);check($choice['data']['supplier']!==$choice2['data']['supplier'],'supplier reinstallation is visible without cached actions');
CbmlA2Images::$enabled=true;
$grid=array('media_url'=>$original,'view_item_params'=>array('icon_path'=>'https://example.invalid/grid.jpg'));$rounded=DuplexBrowse::covers($grid);
check(strpos($rounded['view_item_params']['icon_path'],'/cgi-bin/plugins/duplex/image?i=')!==false,'grid nested poster receives rounded mask');
$row=array('id'=>'icon:0:1:'.$movie->id,'icon_url'=>'https://example.invalid/strip.jpg','stickers'=>array(array('icon_url'=>'https://example.invalid/sticker.jpg')));$rounded=DuplexBrowse::covers($row);
check(strpos($rounded['icon_url'],'/cgi-bin/plugins/duplex/image?i=')!==false&&$rounded['stickers']===$row['stickers'],'strip cover rounded without changing stickers');
@mkdir($base.'/firmware_ext/plugins/shell_ext/translations',0700,true);
file_put_contents($base.'/firmware_ext/plugins/shell_ext/translations/dune_language_russian.txt',"genre_crime = Криминал\ncountry_us = США\n");
check(DuplexNative::text('%tr%<key_local>genre_crime</key_local>')==='Криминал','native genre marker resolved to readable text');
check(DuplexNative::text('<key_local>country_us</key_local>')==='США','native country marker resolved to readable text');

/* Real-shaped native cache URLs and version-specific tags, without file probing. */
$cacheUrl='cached_image://mdb/movie_poster/'.str_repeat('1',24).'.jpg:https://example.invalid/poster.jpg';
check(CbmlA2Images::source($cacheUrl,false)==='https://example.invalid/poster.jpg','native cache wrapper falls back to original artwork');
$cacheDir=$base.'/flashdata/image_cache/mdb/movie_poster';@mkdir($cacheDir,0700,true);file_put_contents($cacheDir.'/'.str_repeat('1',24).'.jpg','cached');
check(CbmlA2Images::source($cacheUrl,false)===$cacheDir.'/'.str_repeat('1',24).'.jpg','native artwork reuses existing disk cache');
$maskedNative=DuplexBrowse::covers(array('id'=>'icon:0:1:'.$movie->id,'icon_url'=>$cacheUrl));check(strpos($maskedNative['icon_url'],'/cgi-bin/plugins/duplex/image?i=')!==false,'native cache poster is masked');
class DataModel {public static $files=array();static function get_instance(){return new self();}function get_files_by_movie_id($id){return self::$files;}}
DataModel::$files=array((object)array('path'=>'first.mkv','folder_id'=>'disk','tags'=>'Blu-ray,MKV,4K,DV,HEVC,Atmos,7.1','ass_type'=>0),(object)array('path'=>'other.mp4','folder_id'=>'disk','tags'=>'MP4,1080,HDR10,AVC,DD,5.1','ass_type'=>0));
$t=DuplexNative::technical($movie->id,json_encode(array('path'=>'other.mp4','folder_id'=>'disk')));$tags=CbmlA2::formats(array('name'=>'Ignore 4K Dolby Vision title'),$t);
check($t['container']==='mp4'&&in_array('1080',$tags,true)&&!in_array('dv',$tags,true)&&!in_array('4k',$tags,true),'selected FHD version never borrows 4K or DV from another file');
$t=DuplexNative::technical($movie->id,json_encode(array('path'=>'first.mkv','folder_id'=>'disk')));$tags=CbmlA2::formats(array(),$t);
check(in_array('mkv',$tags,true)&&in_array('bluray',$tags,true)&&in_array('atmos',$tags,true),'container, source and audio from one known native file');
check(empty($t['dv_profile']),'plain DV tag never invents a profile');
DataModel::$files[0]->dv_profile=7;$t=DuplexNative::technical($movie->id,json_encode(array('path'=>'first.mkv','folder_id'=>'disk')));
check(in_array('dv-p7',CbmlA2::formats(array(),$t),true),'explicit DV profile uses a profile badge');
unset(DataModel::$files[0]->dv_profile);DataModel::$files[0]->tags='MKV,4K,dvhe.05.06,HEVC';$t=DuplexNative::technical($movie->id,json_encode(array('path'=>'first.mkv','folder_id'=>'disk')));
check(cbml_get($t,'dv_profile')===5,'explicit codec descriptor supplies DV profile');
class ReviewFixture {public $card,$path,$data,$reviewRows=null,$pos=array(3,0);function reviews(){return CbmlA2Reviews::batch($this);}function update($v){return $this->reviews();}}
$rf=new ReviewFixture();$rf->data=$base.'/reviews';$rf->path=$rf->data.'/card.json';DuplexSources::setKinopoisk($rf->data,true);$rf->card=array('name'=>'Fixture','sources'=>array('Kinopoisk'=>'123456'));
$items=array();for($n=1;$n<=20;$n++)$items[]=array('kinopoiskId'=>$n,'title'=>'Review '.$n,'description'=>'Body '.$n,'author'=>'Author');
CbmlStore::write($rf->data.'/kp-'.sha1(CbmlA2Reviews::path('123456',1)).'.json',array('until'=>time()+3600,'value'=>array('totalPages'=>1,'items'=>$items)));
$r=CbmlA2Reviews::batch($rf);check(count($r)===8&&empty($r[0]['_prev'])&&!empty($r[7]['_next']),'first page contains seven reviews and only next navigation');
$r=CbmlA2Reviews::next($rf);check(!empty($r[0]['_prev'])&&$r[1]['id']==='8'&&$r[8]['offset']===14,'next page has previous tile without counting it as a review');
$r=CbmlA2Reviews::next($rf);check(!empty($r[0]['_prev'])&&$r[1]['id']==='15'&&empty($r[count($r)-1]['_next']),'last page has previous navigation and no spurious next');
$r=CbmlA2Reviews::previous($rf);check($r[1]['id']==='8'&&CbmlA2Reviews::offset($rf)===7,'previous page returns to exact prior review batch');
$r=CbmlA2Reviews::previous($rf);check($r[0]['id']==='1'&&empty($r[0]['_prev'])&&CbmlA2Reviews::offset($rf)===0,'previous returns to beginning without an extra nav tile');
$reviewState=CbmlStore::read($rf->path.'.reviews-load21');check($reviewState['stage']==='cancelled','backward navigation cancels pending next-page worker');
$ri=array('view_kind'=>'view_rows','data'=>array('pane'=>array('header_enabled'=>true,'rows'=>array())));$ri=DuplexBrowse::covers($ri);
check($ri['data']['pane']['header_enabled']===true&&!isset($ri['data']['pane']['min_header_width']),'movie categories remain enabled while the collapsed header keeps categories and original Melange clipping');


check(DuplexBrowse::folderKey(array('parent_media_url'=>'movies_FutureService'))==='shell_ext:movies_FutureService','future provider pane identity is derived without a service allowlist');
check(DuplexBrowse::folderKey(array('parent_media_url'=>$parentURL=json_encode(array('screen_id'=>'genre_movies','filter'=>'folder','folder_id'=>'fixture'))))==='shell_ext:'.$parentURL,'linked folder keeps its native JSON pane identity');
/* Browse timers update only the selected movie's info, keeping native rows/actions. */
$parent=json_encode(array('screen_id'=>'genre_rows','filter'=>'mdb','series'=>0));
$ri['data']['actions']=array('key_enter'=>array('handler_string_id'=>'native-enter'));
$watched=DuplexBrowse::watchView($ri,$parent);
check($watched['data']['actions']['key_enter']===$ri['data']['actions']['key_enter']&&isset($watched['data']['actions']['timer']),'browse polling preserves native actions and category navigation');
$resumed=DuplexBrowse::resume($duplex,array('parent_media_url'=>$parent,'selected_item_id'=>'icon:0:0:'.$movie->id));check($resumed['handler_string_id']===CHANGE_BEHAVIOUR_ACTION_ID&&isset($resumed['data']['actions']['timer'])&&$resumed['data']['actions']['key_enter']===$ri['data']['actions']['key_enter'],'return from a card rearms browse prefetch while preserving native Enter');check(DuplexBrowse::resume($duplex,array('parent_media_url'=>'tv','selected_item_id'=>'channel:1'))===null,'card-return rearming never changes TV or unrelated screens');
$state=array('cid'=>$cid,'input'=>array('parent_media_url'=>$parent,'item_id'=>'icon:0:0:'.$movie->id),'header'=>'not-yet-rendered','until'=>microtime(true)+30,'bg'=>'cached_image://fixture','original'=>array('data'=>array('info'=>array('item_id'=>'icon:0:0:'.$movie->id,'folder_key'=>$parent,'bg_url'=>'cached_image://fixture'))));
CbmlStore::write($data.'/browse.json',$state);
$context=array('browse_parent'=>$parent,'topmenu_root_id'=>'plugin:shell_ext:movies_all','selected_item_id'=>$state['input']['item_id']);
$paintAction=array('handler_string_id'=>'fixture');check(DuplexBrowse::decorate($paintAction,array('style_pending'=>true))===$paintAction,'the retired style handler cannot alter the native fanart, mask or clipping');
$tick=DuplexBrowse::tick($duplex,'',$context);
check($tick['handler_string_id']===CHANGE_BEHAVIOUR_ACTION_ID&&!empty($tick['data']['post_action']['data']['clear_cache'])&&!isset($tick['data']['info']),'changed metadata uses original Melange cache-clear/requery, not ignored timer info');
$nativeInput=$state['input'];$nativeInput['folder_key']='shell_ext:movies_all';$nativeReply=DuplexBrowse::cachedInfo($nativeInput,$duplex);check($nativeReply['data']['info']['item_id']===$context['selected_item_id'],'native requery receives the original complete renderer reply');
check(!isset($tick['data']['post_action']['data']['actions']),'browse tick preserves the native view action map');
$changedHeader=$nativeReply;$changedHeader['data']['info']['info_defs'][0]['id']='metadata-enrichment-fixture';$idle=a2_action('change_behaviour',array('timer'=>array('delay_ms'=>1000)));$invalidate=DuplexBrowse::refresh($nativeInput,$changedHeader,$idle);check(empty($invalidate['data']['post_action']),'enrichment of an already visible complete panel does not force another background transition');$repeat=DuplexBrowse::refresh($nativeInput,$changedHeader,$idle);check(empty($repeat['data']['post_action']),'the same pending metadata revision is invalidated only once');
$tick=DuplexBrowse::tick($duplex,'',$context);
check(empty($tick['data']['post_action']),'unchanged metadata does not redraw');
$context['selected_item_id']='icon:0:1:'.str_repeat('7',24);$s=CbmlStore::read($data.'/browse.json');$s['until']=microtime(true)-10;CbmlStore::write($data.'/browse.json',$s);
$tick=DuplexBrowse::tick($duplex,'',$context);
check(strpos(json_encode($tick),'clear_cache')===false&&empty($tick['data']['post_action']),'a stale timer cannot invalidate or repaint a different cached selection');
unset($context['selected_item_id']);
$context['selected_item_id']='icon:uncached-row:0:'.$movie->id;$restore=DuplexBrowse::tick($duplex,'',$context);
check($restore['handler_string_id']===CHANGE_BEHAVIOUR_ACTION_ID&&!empty($restore['data']['post_action']['data']['clear_cache']),'an outdated cached native tile is requested again through the source refresh chain');
$nativeInput=array('item_id'=>$context['selected_item_id'],'folder_key'=>'shell_ext:movies_all');$restore=DuplexBrowse::cachedInfo($nativeInput,$duplex);
check($restore['data']['info']['folder_key']==='shell_ext:movies_all','native-cache recovery uses the actual top-menu pane key rather than normalized metadata routing');
$legacy=CbmlStore::read($data.'/browse.json');$legacy['input']['folder_key']=$parent;CbmlStore::write($data.'/browse.json',$legacy);$scopeRepair=DuplexBrowse::tick($duplex,'',$context);
check($scopeRepair['handler_string_id']===CHANGE_BEHAVIOUR_ACTION_ID&&empty($scopeRepair['data']['post_action']),'a correctly published native panel is not repainted merely to repair private routing state');
DuplexBrowse::cachedInfo($nativeInput,$duplex);
$stableScope=DuplexBrowse::tick($duplex,'',$context);check($stableScope['handler_string_id']==='change_behaviour','scope recovery does not repeatedly repaint unchanged artwork');
unset($context['selected_item_id']);
$context['selected_header']='1';$tick=DuplexBrowse::tick($duplex,'',$context);check(empty($tick['data']['post_action']),'category navigation does not redraw movie info');unset($context['selected_header']);
$context['topmenu_root_id']='plugin:shell_ext:tv';
check(DuplexBrowse::tick($duplex,'',$context)===null,'late movie timer cannot alter the TV tab');
$context['topmenu_root_id']='plugin:shell_ext:movies_all';$context['parent_media_url']='a2w:movie';
check(DuplexBrowse::tick($duplex,'',$context)===null,'late browse timer cannot alter an open info sheet');
$logo='https://image.tmdb.org/t/p/w780/RussianTitle.png';
$localLogo=$a->data.'/logo-'.sha1($logo).'.png';file_put_contents($localLogo,$qr[0]);
$a->card['sources']=array('IMDB'=>'tt1234567');$a->card['year']=2020;$a->card['is_series']=false;$a->card['logo']='';
@mkdir(mel_data_dir(),0700,true);$tile=array('id'=>'tt1234567','type'=>'movie','name'=>$a->card['name'],'year'=>2020,'imdb_id'=>'tt1234567','logoLang'=>'ru','logo'=>preg_replace('~stremio/$~','',MEL_CAT_BASE).'poster-cache/logo/'.$logo,'background'=>preg_replace('~stremio/$~','',MEL_CAT_BASE).'poster-cache/background/https://image.tmdb.org/t/p/w1280/FixtureBackground123.jpg');mel_cat_cache_write('tile:movie:tt1234567',1,array($tile));$header=DuplexMelange::card($a->card);
check(empty($header['logo'])&&strpos(json_encode($header),'RussianTitle.png')===false,'a cached graphical title is not displayed in the text-title version');
$artMeta=array('type'=>'series','id'=>'tt1234567','year'=>2020,'logoLang'=>'ru','logo'=>$logo);
$seriesArt=CbmlA2Source::artFields($artMeta,'tt1234567',2020,'series');check(!empty($seriesArt['logo']),'series artwork accepts matching source and year');
check(CbmlA2Source::artFields($artMeta,'tt9999999',2020,'series')===array()&&CbmlA2Source::artFields($artMeta,'tt1234567',2025,'series')===array(),'artwork rejects another title or year');
$dp=new DuplexPaths($base.'/dirty-fixture',$plugin);@mkdir($dp->firmware.'/common',0700,true);
file_put_contents($dp->firmware.'/common/ui_dirty.php','<?php class FixtureDirty {const EPFS_DIRTY_PATH = "/tmp/ui/dirty/epfs"; const MC_DIRTY_ON_BOOT_PATH = "/flashdata/plugins_epfs/shell_ext/mc_boot_dirty"; const FLAG_MC_SINGLE=1; const FLAG_MC_SERIES=2; const FLAG_ALL_SINGLE=16; const FLAG_ALL_SERIES=32; const FLAG_OTHER_SINGLE=64; const FLAG_OTHER_SERIES=128; const FLAG_TV=1024;}');
@mkdir($dp->base.'/tmp/ui/dirty',0700,true);file_put_contents($dp->base.'/tmp/ui/dirty/epfs','3072');
DuplexPatcher::invalidateMovieViews($dp);$dirty=(int)file_get_contents($dp->base.'/tmp/ui/dirty/epfs');
check($dirty===(3072|243),'rollback invalidates movie views while preserving existing TV and Home flags');


/* v1.0.1: full composition rectangle, reversible prepared views and fast Enter. */
$originalRect=array('x'=>640,'y'=>0,'w'=>1280,'h'=>720);
$prepared=array('view_kind'=>'view_rows','data'=>array('pane'=>array('vod_r'=>$originalRect)));
$wide=DuplexBrowse::watchView($prepared,json_encode(array('screen_id'=>'movies')));
check($wide['data']['pane']['vod_r']==array('x'=>0,'y'=>0,'w'=>1920,'h'=>1080),'native compositor receives full-screen fanart rectangle');
check($wide['data']['pane']['info_r']['x']===MEL_CATV_PANE_X,'missing native header_enabled uses the firmware default rather than adding a second left margin');
check($wide['data']['_duplex_original_vod_r']===$originalRect,'live view remembers its stock composition rectangle');
$epfs=$dp->base.'/flashdata/plugins_epfs/shell_ext';@mkdir($epfs,0700,true);
foreach(array('movies_all.json','series_all.json','tv_all.json')as$n)DuplexStore::write($epfs.'/'.$n,$prepared);
$tvBytes=file_get_contents($epfs.'/tv_all.json');
DuplexPatcher::prepareMovieGeometry($dp,true);DuplexPatcher::prepareMovieGeometry($dp,true);
foreach(array('movies_all.json','series_all.json')as$n){$v=DuplexStore::read($epfs.'/'.$n);check($v['data']['pane']['vod_r']==$wide['data']['pane']['vod_r']&&$v['data']['_duplex_original_vod_r']===$originalRect,'prepared geometry changes before first restart: '.$n);}
DuplexPatcher::prepareMovieGeometry($dp,false);
check(DuplexStore::read($epfs.'/movies_all.json')===$prepared&&DuplexStore::read($epfs.'/series_all.json')===$prepared,'disable restores both original rectangles without leftover markers');
check(file_get_contents($epfs.'/tv_all.json')===$tvBytes,'TV geometry stays byte-for-byte unchanged');
$idxPath=$data.'/native-index.json';$idxBefore=DuplexNative::index();
DuplexNative::beginIndexBatch();$extraMovie=clone $movie;$extraMovie->id=str_repeat('8',24);list($extraSeed)=DuplexNative::record($extraMovie);
check(DuplexNative::entry($extraSeed['id'])!==null,'uncommitted batch exposes its mapping to same request');
check(json_decode(file_get_contents($idxPath),true)===$idxBefore,'batch does not rewrite index for each related movie');
DuplexNative::endIndexBatch();$checkIdx=DuplexNative::index();check(isset($checkIdx['ids'][$extraMovie->id]),'batch commit persists new native mapping');
$idx=DuplexNative::index();$idx['external_fixture']='one';CbmlStore::write($idxPath,$idx);$checkIdx=DuplexNative::index();check($checkIdx['external_fixture']==='one','index notices another writer');
$idx['external_fixture']='two';CbmlStore::write($idxPath,$idx);$checkIdx=DuplexNative::index();check($checkIdx['external_fixture']==='two','same-length atomic replacement invalidates index cache');
DuplexNative::beginIndexBatch();$cancelled=clone $movie;$cancelled->id=str_repeat('9',24);DuplexNative::record($cancelled);DuplexNative::endIndexBatch(false);
$checkIdx=DuplexNative::index();check(!isset($checkIdx['ids'][$cancelled->id]),'aborted batch releases lock without publishing partial mapping');
class DunemdbCache {static function get_instance(){return new self();}function get_short_movie($id){return $id===$GLOBALS['movie']->id?$GLOBALS['movie']:null;}}
class RowsScreenCommon {static function get_item_media_url($in){return MediaURL::decode($GLOBALS['original']);}static function parse_item_id($id){$p=explode(':',$id);return array($p[0]==='icon'?'movie':$p[0],end($p));}}
$fast=(object)array('handler_id'=>'movies','control_id'=>'enter','parent_media_url'=>json_encode(array('screen_id'=>'movies','filter'=>'all')),'selected_media_url'=>$original);
$result=$duplex->handle_user_input($fast,$cookies);
$openedCid=substr(cbml_get($result['data'],'media_url',''),strlen('a2v19:'));$openedEntry=DuplexNative::entry($openedCid);check(strpos($result['data']['media_url'],'a2v19:')===0&&json_decode($openedEntry['url'],true)===json_decode($original,true),'fast grid Enter opens Duplex directly and retains the complete native playback context');
unset($fast->selected_media_url);$result=$duplex->handle_user_input($fast,$cookies);$rowCid=substr($result['data']['media_url'],strlen('a2v19:'));$rowEntry=DuplexNative::entry($rowCid);check(strpos($result['data']['media_url'],'a2v19:')===0&&json_decode($rowEntry['url'],true)===json_decode($original,true),'fast row Enter resolves the same Duplex card and native playback context');
$fast->selected_row_id='movies:'.json_encode(array('screen_id'=>'movies','filter'=>'continue'));$result=$duplex->handle_user_input($fast,$cookies);check(isset($result['native']),'Continue keeps its native behavior');
unset($fast->selected_row_id);$fast->control_id='play';$result=$duplex->handle_user_input($fast,$cookies);check(isset($result['native']),'Play keeps native playback behavior');
class Favorites {public static $fav_movies=array();static function ensure_loaded(){}static function movie_is_favorite($id){return isset(self::$fav_movies[$id]);}static function person_is_favorite($id){return false;}static function add_movie($m,$noPoster){self::$fav_movies[$m->id]=$m;}}
class ActionFactory {
 static function update_rows_info($defs,$bg=null,$nl=null,$mask=null,$poster=false,$playback=null,$post=null){return array('handler_string_id'=>'plugin_update_rows_info','data'=>array('info'=>array('info_defs'=>$defs,'bg_url'=>$bg,'nl_bg_url'=>$nl,'mask_url'=>$mask,'bg_poster_mode'=>$poster,'playback_urls'=>$playback),'post_action'=>$post));}
 static function update_special_favorite_folder($n,$delete,$post){return array('handler_string_id'=>'update_special_favorite_folder','data'=>array('name'=>$n,'delete'=>$delete,'post_action'=>$post));}
}
$mark=(object)array('handler_id'=>'duplex','control_id'=>'a2_enter','card'=>'a2v19:'.$cid,'parent_sel_state'=>'[0,2,0,0,"",0]');
$result=$duplex->handle_user_input($mark,$cookies);check(Favorites::movie_is_favorite($movie->id),'actual Enter dispatch writes native favorite immediately');
check($result['handler_string_id']==='composite'&&strpos(json_encode($result),'update_special_favorite_folder')!==false,'first favorite prepares its native folder without network poster acquisition');
$a->pos=array(0,0);$off=$a->buttonNodes(false,false);$on=$a->buttonNodes(true,true);check($off[2]['specific_def']['children'][0]['specific_def']['url']!==$on[2]['specific_def']['children'][0]['specific_def']['url']&&$off[3]['specific_def']['children'][0]['specific_def']['url']!==$on[3]['specific_def']['children'][0]['specific_def']['url']&&strpos(json_encode($on),'mark_indicator')===false,'favorite and watched statuses stay visible independently of focus');
$mark->parent_sel_state='[0,3,0,0,"",0]';$result=$duplex->handle_user_input($mark,$cookies);check($result['handler_string_id']==='composite'&&strpos(json_encode($result),'update_watched_marks')!==false,'actual watched Enter repaints button and delegates canonical history writer');

/* v1.0.2: provider EPF aliases and stale callbacks must not restart fanart. */
foreach(array('Netflix2','Max','AppleTV','AmazonPrimeVideo','DisneyPlus','Future.Service-2:NL')as$providerName)foreach(array('movies'=>0,'series'=>1)as$tab=>$isSeries){
    $alias=$tab.'_'.$providerName;$resolved=DuplexBrowse::parentURL(array('folder_key'=>'shell_ext:'.$alias));$query=json_decode($resolved,true);
    check($query['screen_id']==='genre_rows'&&$query['subsection']===$providerName&&$query['series']===$isSeries&&DuplexBrowse::movieList($duplex,$alias),'service alias retains its provider and content type: '.$alias);
}
check(DuplexBrowse::covers($rounded)===$rounded,'repeated cover decoration never nests image-proxy URLs');
$objectRows=array('rows'=>array((object)array('id'=>'icon:0:0:'.$movie->id,'icon_url'=>'https://example.invalid/object-poster.jpg')));$objectResult=DuplexBrowse::covers($objectRows);
check(strpos($objectResult['rows'][0]['icon_url'],'/cgi-bin/plugins/duplex/image?i=')!==false,'nested native objects receive the same mask as array rows');
$a->card['logo']='file://'.$localLogo;CbmlStore::write($a->path,$a->card);
$providerParent=GenreRowsScreen::get_media_url_str_for_mdb('Netflix2',0);
$providerInput=array('folder_key'=>'shell_ext:movies_Netflix2','item_id'=>'icon:0:0:'.$movie->id);
$baseInfo=array('handler_string_id'=>'update_rows_info','data'=>array('info'=>array('bg_url'=>'https://example.invalid/native-background.jpg')));
$priorArt=$base.'/previous-ribbon.png';copy($plugin.'/icons/plugin.png',$priorArt);
CbmlStore::write($data.'/browse.json',array('bg'=>'file://'.$priorArt));
$decorated=DuplexBrowse::info($baseInfo,$providerInput,null,false);
check($decorated['data']['info']['bg_url']==='file://'.$priorArt,'cold selection keeps the previous ready background in the native row reply');
check(isset($decorated['data']['info']['info_defs'][0]['id'])&&$decorated['data']['info']['info_defs'][0]['id']==='info_pane','short native movie is sufficient to decorate a service header');
check(DuplexArtworkScene::isRemote($decorated['data']['info']['bg_url'])||strpos(json_encode($decorated),'info_title')!==false,'first service header has the imported image or its readable title fallback');
CbmlStore::write($data.'/browse-actions-'.sha1($providerParent).'.json',array('key_enter'=>array('handler_string_id'=>'native-enter')));
CbmlStore::write($data.'/browse.json',array('input'=>$providerInput,'cid'=>$cid,'token'=>'provider-fixture','until'=>microtime(true)-120,'groups'=>array('title'=>'old','details'=>'old'),'bg'=>$decorated['data']['info']['bg_url']));
$providerContext=array('browse_parent'=>$providerParent,'parent_media_url'=>'movies_Netflix2','folder_key'=>'shell_ext:movies_Netflix2','topmenu_root_id'=>'plugin:shell_ext:movies_Netflix2','selected_item_id'=>$providerInput['item_id']);
$tick=DuplexBrowse::tick($duplex,'provider-fixture',$providerContext);
check($tick['handler_string_id']===CHANGE_BEHAVIOUR_ACTION_ID&&!empty($tick['data']['post_action']['data']['clear_cache']),'expired service metadata uses the original Melange requery rather than ignored timer payload');
$requeried=DuplexBrowse::cachedInfo($providerInput,$duplex);check($requeried['data']['info']['bg_url']===$decorated['data']['info']['bg_url'],'metadata-only requery preserves the exact fanart URL');
$tick=DuplexBrowse::tick($duplex,'provider-fixture',$providerContext);check(empty($tick['data']['post_action']),'unchanged service metadata does not redraw');
/* A selected cold image is published only after the detached worker prepares it. */
CbmlStore::write($data.'/browse.json',array('bg'=>'file://'.$priorArt));
$traceDir=$base.'/diagnostic-trace';@mkdir($traceDir,0700,true);DuplexLog::$path=$traceDir;
$waiting=DuplexBrowse::cachedInfo($providerInput,$duplex);
check($waiting['data']['info']['bg_url']==='file://'.$priorArt,'native row keeps the previous file while its new image is pending');
$traceLog=file_get_contents($traceDir.'/duplex.log');
check(strpos($traceLog,'BG_ROW_REPLY')!==false&&strpos($traceLog,'phase=pending')!==false&&strpos($traceLog,'status=held')!==false,'cold reply records the held background');
$beforePreview=CbmlStore::read($data.'/browse.json');
$otherPreviewInput=$providerInput;$otherPreviewInput['folder_key']='shell_ext:movies_Max';
$previewOnly=DuplexBrowse::cachedInfo($otherPreviewInput,$duplex,false);
check(is_array($previewOnly),'a preview is prepared for the other folder');
check(CbmlStore::read($data.'/browse.json')===$beforePreview,'an unpublished preview does not replace the state of the last row reply');
check(substr_count(file_get_contents($traceDir.'/duplex.log'),'BG_ROW_REPLY')===substr_count($traceLog,'BG_ROW_REPLY'),'an unpublished preview is not logged as a row reply');
$collectionInput=$providerInput;$collectionInput['folder_key']='shell_ext:movies_my_collection';
$collectionReply=DuplexBrowse::cachedInfo($collectionInput,$duplex);
check(is_array($collectionReply),'my collection row reply is available');
check(strpos(file_get_contents($traceDir.'/duplex.log'),'scope=collection')!==false,'collection background is identified');
check(DuplexBrowse::backgroundScope(array('parent_media_url'=>json_encode(array('screen_id'=>'genre_movies','filter'=>'folder','folder_id'=>'7'))))==='linked','linked collection is classified without exposing the folder name');
$collectionState=CbmlStore::read($data.'/browse.json');
$freshInput=$providerInput;$freshInput['folder_key']='shell_ext:movies_FreshProvider';
$freshContext=array('browse_parent'=>GenreRowsScreen::get_media_url_str_for_mdb('FreshProvider',0),'parent_media_url'=>'movies_FreshProvider','folder_key'=>$freshInput['folder_key'],'topmenu_root_id'=>'plugin:shell_ext:movies_FreshProvider','selected_item_id'=>$freshInput['item_id']);
$providerPreview=DuplexBrowse::cachedInfo($freshInput,$duplex,false);
check(is_array($providerPreview)&&CbmlStore::read($data.'/browse.json')===$collectionState,'another folder preview cannot replace the collection reply');
$providerTick=DuplexBrowse::tick($duplex,'',$freshContext);
check(!empty($providerTick['data']['post_action']['data']['clear_cache']),'an unseen folder requests a native requery');
check(strpos(file_get_contents($traceDir.'/duplex.log'),'BG_REFRESH_REQUEST status=requested phase=selection')!==false,'selection requery is logged without claiming it was applied');
check(CbmlStore::read($data.'/browse.json')===$collectionState,'requesting a requery does not claim that it has been applied');
$providerReply=DuplexBrowse::cachedInfo($freshInput,$duplex);
$afterReply=CbmlStore::read($data.'/browse.json');
check(cbml_get(cbml_get($afterReply,'input',array()),'folder_key')===$freshInput['folder_key'],'the actual row callback records the newly returned reply');
$providerReply=DuplexBrowse::cachedInfo($providerInput,$duplex);
$traceState=CbmlStore::read($data.'/browse.json');$trace=cbml_get($traceState,'diag_trace','');
check((bool)preg_match('/^[a-f0-9]{12}$/D',$trace)&&cbml_get($traceState,'diag_phase')==='pending','cold selection has a short independent trace');
list($pendingData,$pendingMeta)=DuplexNative::record($movie,null,true);
$pendingCard=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$pendingData['id']);
DuplexBrowse::nativePresentation($pendingCard,$pendingData,$pendingMeta);
$targetReply=DuplexMelange::info($providerInput,$pendingCard->card,true);
$target=$targetReply['data']['info']['bg_url'];
check((bool)preg_match('~^https?://~',$target),'cold fixture has an unprepared remote source');
$preparedFile=CbmlA2Images::dir().'/source-'.sha1($target).'.bin';@mkdir(dirname($preparedFile),0700,true);copy($plugin.'/icons/plugin.png',$preparedFile);
$tick=DuplexBrowse::tick($duplex,'',$providerContext);
check(!empty($tick['data']['post_action']['data']['clear_cache']),'ready image triggers a native row requery');
$traceLog=file_get_contents($traceDir.'/duplex.log');
check((bool)preg_match('/BG_REFRESH_REQUEST status=requested trace='.preg_quote($trace,'/').' phase=ready/',$traceLog),'ready image requery is logged as a request');
$ready=DuplexBrowse::cachedInfo($providerInput,$duplex);
check($ready['data']['info']['bg_url']==='file://'.$preparedFile,'the selected row receives the prepared image');
$readyState=CbmlStore::read($data.'/browse.json');$phase='';
check(!empty($readyState['bg_owned'])&&DuplexBrowse::visibleBackground(MEL_CATV_IMG.'card0.jpg',$readyState,$phase,$providerInput)==='file://'.$preparedFile,'published image remains associated with its movie during a transient fallback');
$traceLog=file_get_contents($traceDir.'/duplex.log');
check((bool)preg_match('/BG_ROW_REPLY status=changed trace='.preg_quote($trace,'/').' phase=ready/',$traceLog),'actual ready row response is correlated to the cold selection');
check(strpos($traceLog,'title="'.$movie->title.'"')!==false&&strpos($traceLog,'https://')===false&&strpos($traceLog,$base)===false,'background diagnostics identify the movie without URLs or file paths');
$tick=DuplexBrowse::tick($duplex,'',$providerContext);check(empty($tick['data']['post_action']),'the same prepared background does not trigger another redraw');
@unlink($preparedFile);
$lost=DuplexBrowse::cachedInfo($providerInput,$duplex);
$traceLog=file_get_contents($traceDir.'/duplex.log');
check((bool)preg_match('/BG_ROW_REPLY status=changed trace='.preg_quote($trace,'/').' phase=pending[^\n]*sent=placeholder/',$traceLog),'a later fallback from a ready image is visible in the same trace');
$providerContext['selected_item_id']='icon:0:0:'.str_repeat('f',24);$clears=0;
for($i=0;$i<8;$i++){$tick=DuplexBrowse::tick($duplex,'',$providerContext);if(!empty($tick['data']['post_action']['data']['clear_cache']))$clears++;}
check($clears===0,'repeated stale callbacks never invalidate the native image cache');
$settings=$fw->settings();$buttonNames=array();foreach($settings['data']['defs']as$def)if($def['kind']==='button')$buttonNames[]=$def['name'];
check(count($buttonNames)===5&&array_slice($buttonNames,0,2)===array('about','kinopoisk')&&array_slice($buttonNames,-2)===array('reset','restart')&&!in_array('franchise_toggle',$buttonNames,true),'settings omit the franchise switch while retaining other controls');
check(count(array_intersect($buttonNames,array('enable','disable')))===1,'settings contain one on/off control');
check(strpos(json_encode($settings),substr(json_encode('Применить к текущей прошивке'),1,-1))===false,'settings do not expose a manual firmware-apply step');
check(strpos(json_encode($settings['data']['defs'][0]),$fw->version())!==false,'status uses the installed manifest version');
$kpSettings=$fw->input(array('control_id'=>'kinopoisk'));check($kpSettings['handler_string_id']==='show_dialog'&&strpos(json_encode($kpSettings),'kp_toggle')!==false&&strpos(json_encode($kpSettings),'phone')!==false,'Kinopoisk still offers phone input and the independent source switch');


$neighborPath=$data.'/neighbor-header-fixture.json';$fullCard=array('name'=>'Full card','seasons'=>array(array('number'=>2)),'tech'=>array('4k'),'logo'=>'old','sources'=>array('IMDB'=>'tt42'));
CbmlStore::write($neighborPath,$fullCard);CbmlA2Banner::mergeNeighborHeader($neighborPath,array('logo'=>'file://'.$localLogo,'director'=>'Cached director','sources'=>array('TheMovieDB'=>'42'),'seasons'=>array(),'tech'=>array()));$merged=CbmlStore::read($neighborPath);
check($merged['seasons']===$fullCard['seasons']&&$merged['tech']===$fullCard['tech']&&$merged['logo']==='file://'.$localLogo&&$merged['sources']['IMDB']==='tt42'&&$merged['sources']['TheMovieDB']==='42','neighbor metadata updates an existing header without replacing seasons, file tags or native sources');
CbmlA2Banner::mergeNeighborHeader($neighborPath,array('logo'=>'','director'=>''));check(CbmlStore::read($neighborPath)===$merged,'empty neighbor metadata does not erase a ready title or rewrite the revision');
foreach(array('movies_Netflix2','series_Max','movies_Future.Service-2:NL')as$alias){$fast->control_id='enter';$fast->parent_media_url=$alias;$fast->selected_media_url=$original;$result=$duplex->handle_user_input($fast,$cookies);$aliasCid=substr(cbml_get($result['data'],'media_url',''),strlen('a2v19:'));$aliasEntry=DuplexNative::entry($aliasCid);check(strpos($result['data']['media_url'],'a2v19:')===0&&json_decode($aliasEntry['url'],true)===json_decode($original,true),'fast Enter opens Duplex and preserves native context in service EPF aliases: '.$alias);}

$savedHeader=$a->card;$a->card['logo']='https://example.invalid/uncached-title102.png';$a->card['sources']=array();$safeHeader=DuplexMelange::info(array('item_id'=>'icon:0:0:fixture','folder_key'=>'shell_ext:movies_all'),$a->card,true);check(strpos(json_encode($safeHeader),'uncached-title102')===false,'native row prepaint never requests an uncached remote title');$a->card=$savedHeader;
$dialogFw=new DuplexFw();$prompt=$dialogFw->restartPrompt('Restart the interface after applying the settings.');
check($prompt['data']['initial_sel_ndx']===0,'restart dialog focuses its first selectable button, excluding labels');
$close=cbml_action('close_dialog_and_run',array('post_action'=>cbml_input('phone')));
check(!isset($close['plugin_name'])&&$close['data']['post_action']['params']['control_id']==='phone','native dialog close remains unqualified and preserves the phone action');
$fileAction=array('handler_string_id'=>'composite','data'=>array('actions'=>array(array('handler_string_id'=>'plugin_open_folder','data'=>array('media_url'=>$original,'keep_osd_context'=>true)),array('handler_string_id'=>'plugin_handle_user_input','params'=>array('media_url'=>$original)))));
$fileFull=DuplexShellPlugin::fullscreenFileContext($fileAction);$fileURL=json_decode($fileFull['data']['actions'][0]['data']['media_url'],true);$originalURL=json_decode($original,true);
check($fileFull['data']['actions'][0]['data']['keep_osd_context']===false&&$fileURL['path']===$originalURL['path']&&$fileURL['folder_id']===$originalURL['folder_id']&&$fileURL['tags']===$originalURL['tags'],'linked file card clears the previous OSD while retaining its physical file context');
$tvAction=array('data'=>array('media_url'=>json_encode(array('screen_id'=>'tv','channel_id'=>7))));check(DuplexShellPlugin::fullscreenFileContext($tvAction)===$tvAction,'file-card context cannot alter a TV URL');
$paint=CbmlA2Load::firstPaint($a);$paintText=json_encode($paint);check(strpos($paintText,'button_caption')!==false&&strpos($paintText,'backdrop')===false&&strpos($paintText,'clear_cache')===false,'file-card first-paint repair keeps the fanart and image objects intact');
$a->nodes=array();$a->img('tmdb-rating',0,0,100,42);$badge=$a->nodes[0]['specific_def']['children'][0];$g=$badge['geom_def'];$natural=getimagesize($plugin.'/a2/tmdb-rating.png');check(abs($g['w']/$g['h']-$natural[0]/$natural[1])<.0001&&abs($g['h']/88*82-42)<.0001,'TMDb visible badge height matches IMDb and KP without changing its aspect ratio');
$savedMovie=$movie;$movie=clone $movie;$movie->id=str_repeat('9',24);$movie->imdb_id='tt99887766';list($pendingSeed,$pendingMeta)=DuplexNative::record($movie);$pendingA=new CbmlA2($data,DuplexNative::SCOPE,'a2v19:'.$pendingSeed['id']);$pendingA->card=$a->card;$pendingA->card['sources']=array('IMDB'=>'tt99887766');$pendingA->card['logo']='';unset($pendingA->card['_logo_url']);$pendingA->card['bg']=array('https://image.tmdb.org/t/p/w1280/PendingMetadataFixture.jpg');CbmlStore::write($pendingA->path,$pendingA->card);
$pendingInput=array('item_id'=>'icon:pending:0:'.$movie->id,'folder_key'=>'shell_ext:movies_all');$pending=DuplexBrowse::cachedInfo($pendingInput,$duplex);$wait=CbmlStore::read($data.'/browse.json');
check($pending['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID&&empty($wait['waiting'])&&isset($pending['data']['info']),'first focus returns a readable panel immediately while detached metadata is pending');
$wait['lookup_started']=microtime(true)-3;CbmlStore::write($data.'/browse.json',$wait);$fallback=DuplexBrowse::cachedInfo($pendingInput,$duplex);
check($fallback['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,'unavailable metadata has a bounded readable-text fallback');
$againFallback=DuplexBrowse::cachedInfo($pendingInput,$duplex);check($againFallback['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,'the fallback deadline is not restarted by the native requery');
$movie=clone $savedMovie;$movie->id=str_repeat('8',24);$movie->imdb_id='tt99887765';list($readySeed,$readyMeta)=DuplexNative::record($movie);$readyInput=array('item_id'=>'icon:pending-ready:0:'.$movie->id,'folder_key'=>'shell_ext:movies_all');$initialPending=DuplexBrowse::cachedInfo($readyInput,$duplex);check($initialPending['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,'unknown first tile does not hold a native input callback');
$server=preg_replace('~stremio/$~','',MEL_CAT_BASE);$readyTile=array('id'=>'tt99887765','imdb_id'=>'tt99887765','type'=>'movie','name'=>$movie->title,'year'=>2020,'logoLang'=>'ru','logo'=>$server.'poster-cache/logo/https://image.tmdb.org/t/p/original/PendingReadyLogo123.png','background'=>$server.'poster-cache/background/https://image.tmdb.org/t/p/w1280/PendingReadyBackdrop123.jpg');mel_cat_cache_write('tile:movie:tt99887765',1,array($readyTile));
$readyReply=DuplexBrowse::cachedInfo($readyInput,$duplex);$readyInfo=json_encode($readyReply);check($readyReply['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID&&strpos($readyInfo,'PendingReadyLogo123.png')===false&&strpos($readyInfo,'PendingReadyBackdrop123.jpg')===false,'external Melange composite and graphical title are not used in the native pane');
$movie=$savedMovie;
// One native info adapter for every provider namespace, not per-brand fixes.
$movie=clone $savedMovie;$movie->id=str_repeat('8',24);$movie->imdb_id='tt99887765';
foreach(array('movies_all','movies_my_collection','movies_Max','movies_DisneyPlus','movies_Netflix','movies_FutureProvider','series_Max','series_DisneyPlus')as$route){
 $routeInput=$readyInput;$routeInput['folder_key']='shell_ext:'.$route;$reply=DuplexBrowse::cachedInfo($routeInput,$duplex);
 check($reply['handler_string_id']===PLUGIN_UPDATE_ROWS_INFO_ACTION_ID&&strpos(json_encode($reply),'PendingReadyLogo123.png')===false,'native text-title pane works without external compositor in route '.$route);
}
$movie=$savedMovie;
// Every ribbon keeps its own order, including neighbours absent from Dune RAM.
$rowParent=json_encode(array('screen_id'=>'genre_rows','filter'=>'mdb','subsection'=>'future-service','series'=>0));
$qa=str_repeat('b',24);$qb=str_repeat('c',24);$qc=str_repeat('d',24);
$rows=array(array('id'=>'icon:mel24-c-5:0:'.$qa,'caption'=>'First'),array('id'=>'icon:mel24-c-5:0:'.$qb,'caption'=>'Uncached neighbour'),array('id'=>'icon:mel24-c-6:0:'.$qa,'caption'=>'First'),array('id'=>'icon:mel24-c-6:0:'.$qc,'caption'=>'Different row'));
$batchCalls=0;CbmlA2Source::$nativeBatchTransport=function($ids)use(&$batchCalls,$qa,$qb){$batchCalls++;$out=array();foreach(array_reverse($ids)as$id)$out[]=array('id'=>$id,'type'=>'single','title'=>array('ru'=>'Prepared title'),'year'=>2025,'sources'=>array('TheMovieDB'=>$id===$qa?'4001':'4002'),'imgLogo'=>array('ru'=>'https://image.tmdb.org/t/p/original/NativeBatchTitle123.png'),'imgBackdrops'=>array('https://image.tmdb.org/t/p/original/NativeBatchBackdrop123.jpg'));return $out;};
DuplexBrowse::rememberRows($rows,$rowParent);DuplexBrowse::neighbors($qa,$rowParent,'icon:mel24-c-5:0:'.$qa);
$queued=CbmlStore::read($data.'/a2/'.DuplexNative::SCOPE.'/.neighbors100');$ids=array();foreach($queued['queue']as$item)$ids[]=$item['native_id'];
check($batchCalls===0,'capturing and selecting an uncached ribbon never calls the network');
check($ids===array($qa,$qb),'neighbours are retained when none are in native RAM');
DuplexBrowse::neighbors($qa,$rowParent,'icon:mel24-c-6:0:'.$qa);$other=CbmlStore::read($data.'/a2/'.DuplexNative::SCOPE.'/.neighbors100');
check($other['queue'][1]['native_id']===$qc,'duplicate film in another ribbon keeps that ribbon neighbours');
$prepared=DuplexNative::artworkQueue($queued['queue']);check($batchCalls===1&&count($prepared)===2,'one detached native batch resolves all uncached neighbours');
check($prepared[0]['meta']['sources']['TheMovieDB']==='4001'&&$prepared[1]['meta']['sources']['TheMovieDB']==='4002','out of order native replies are matched by native identity');
DuplexNative::artworkQueue($queued['queue']);check($batchCalls===1,'prepared native metadata is reused without a second request');
$registered=DuplexNative::remember($qa,DuplexNative::movieURL($qa),$queued['queue'][0]['d'],array());$registeredSeed=DuplexNative::entry($registered);$offline=new DuplexMetadata($base,$data);$cached=$offline->cached($registeredSeed['seed']);
check(CbmlPreview::seriesLogo($cached)!==''&&$cached['sources']['TheMovieDB']==='4001','ribbon and card read the same prepared metadata without opening the film first');
$qs=str_repeat('e',24);$seriesItem=array('native_id'=>$qs,'d'=>array('id'=>'1','name'=>'Series','tab'=>'series'),'meta'=>array());
CbmlA2Source::$nativeBatchTransport=function($ids)use($qs){return array(array('id'=>$qs,'type'=>'series','title'=>array('ru'=>'Series'),'sources'=>array('TheMovieDBTV'=>'9001')));};$preparedSeries=DuplexNative::artworkQueue(array($seriesItem));
check(count($preparedSeries)===1&&$preparedSeries[0]['meta']['sources']['TheMovieDBTV']==='9001','series retain their separate TMDb identity in the common adapter');
$missing=str_repeat('f',24);$miss=array('native_id'=>$missing,'d'=>array('id'=>'1','name'=>'Missing','tab'=>'movies'),'meta'=>array());$failedCalls=0;
CbmlA2Source::$nativeBatchTransport=function($ids)use(&$failedCalls){$failedCalls++;return array();};DuplexNative::artworkQueue(array($miss));DuplexNative::artworkQueue(array($miss));check($failedCalls===1,'unavailable native identity has a short shared backoff instead of a request on every focus');
$qr=str_repeat('9',24);$race=array('native_id'=>$qr,'d'=>array('id'=>'1','name'=>'Concurrent','tab'=>'movies'),'meta'=>array());
CbmlA2Source::$nativeBatchTransport=function($ids)use($qr,$qa,$data){CbmlStore::write($data.'/native-meta-'.sha1($qr).'.json',array('until'=>time()+600,'value'=>array('id'=>$qr,'recommendations'=>array(array('id'=>$qa)),'seasons'=>array(array('number'=>1)))));return array(array('id'=>$qr,'type'=>'single','title'=>array('ru'=>'Concurrent'),'sources'=>array('TheMovieDB'=>'9100'),'recommendations'=>array(),'seasons'=>array()));};
DuplexNative::artworkQueue(array($race));$rich=CbmlStore::read($data.'/native-meta-'.sha1($qr).'.json');
check(count($rich['value']['recommendations'])===1&&count($rich['value']['seasons'])===1,'header batch cannot erase recommendations or seasons published by a concurrent card worker');
CbmlA2Source::$nativeBatchTransport=null;
// A brief native placeholder must not shadow the already cached full overview.
$descMovie=clone $savedMovie;$descMovie->id='0123456789abcdef01234567';$descMovie->imdb_id='tt88776655';$descMovie->description='x';
list($descData,$descMeta)=DuplexNative::record($descMovie,null,true);$overview='Полное описание из уже подготовленного кэша.';
$descView=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$descData['id']);$descView->buildCard($descData,$descMeta,null,false,false);$descView->card['desc']='x';
CbmlStore::write($data.'/native-meta-'.sha1($descMovie->id).'.json',array('until'=>time()+600,'value'=>array('id'=>$descMovie->id,'description'=>array('ru'=>$overview))));
DuplexBrowse::nativePresentation($descView,$descData,$descMeta);
check($descView->card['desc']===$overview,'every native ribbon uses cached full overview instead of a short-record placeholder');
$descProvider=new DuplexMetadata($base,$data);$fullMeta=$descProvider->cached($descData);$descView->buildCard($descData,$fullMeta,null,false,false);
check($descView->card['desc']===$overview,'card and ribbon select the same cached overview');
check(CbmlA2::description(array('description'=>' х '),array('description'=>array('ru'=>$overview)))===$overview,'Cyrillic placeholder also falls back to localized metadata');
check(CbmlA2::description(array('description'=>'x'),array(),'Previous complete description')==='Previous complete description','incomplete refresh preserves the displayed full description');
check(CbmlA2::description(array('description'=>'Хороший фильм.'))==='Хороший фильм.','valid text beginning with the same letter is retained');
check(CbmlA2::description(array('description'=>'Native overview'),array('tmdb_details'=>array('overview'=>'TMDb overview')))==='TMDb overview','existing card overview source priority is retained');
check(CbmlA2::description(array('description'=>'x'))==='','unresolved placeholder is never displayed as a synopsis');
// Exercise the real rendered glyphs and dispatched windows in both card classes.
CbmlStore::write($descView->path,$descView->card);
$seriesButtons=new CbmlA2Series($data,DuplexNative::SCOPE,'a2v19:'.$descData['id']);
foreach(array('movie'=>$descView,'series'=>$seriesButtons)as$kind=>$buttons){
 $buttons->card['is_series']=$kind==='series';CbmlStore::write($buttons->path,$buttons->card);
 $buttons->pos=array(0,1);$bn=$buttons->buttonNodes(false,false);$labels=$buttons->buttonLabels();
 check($labels[1]==='Информация'&&$labels[4]==='Трейлеры','swapped captions match the new '.$kind.' positions');
 check($bn[1]['specific_def']['children'][2]===$buttons->buttonGlyph(4,92)&&$bn[4]['specific_def']['children'][2]===$buttons->buttonGlyph(1,92),'rendered info and trailer pictograms match '.$kind.' captions');
 $opened=$buttons->input('enter');$sheet=new CbmlA2Window($data,DuplexNative::SCOPE,$opened['data']['media_url']);
 check($sheet->spec['type']==='movie','second '.$kind.' button opens the actual information sheet');
 $buttons->pos=array(0,4);$opened=$buttons->input('enter');$sheet=new CbmlA2Window($data,DuplexNative::SCOPE,$opened['data']['media_url']);
 check($sheet->spec['type']==='trailers','fifth '.$kind.' button opens actual trailers');
}

// An unreachable rounding CGI must leave the original poster available.
$wasEnabled=CbmlA2Images::$enabled;CbmlA2Images::$enabled=true;
$posterSource='https://example.invalid/original-poster.jpg';$posterNode=CbmlA2Skin::roundedImage($posterSource,0,0,195,292,16);
$posterProps=$posterNode['specific_def']['children'][0]['specific_def'];
check(cbml_get($posterProps,'load_failed_url')===$posterSource,'CGI failure falls back to original poster URL');
$oldPosterURL=cbml_get($posterProps,'url','');
CbmlA2Images::$enabled=false;$oldPosterList=DuplexBrowse::covers(array('id'=>'icon:0:0:fixture','icon_url'=>$oldPosterURL));
check(cbml_get($oldPosterList,'icon_url')===$posterSource,'saved CGI poster links recover their original URL when helper is unavailable');
$posterFallback=CbmlA2Skin::roundedImage($oldPosterURL,0,0,195,292,16);
check(strpos(json_encode($posterFallback),'/cgi-bin/plugins/duplex/image')===false&&strpos(json_encode($posterFallback),'original-poster.jpg')!==false,'unavailable image pipeline bypasses CGI');
CbmlA2Images::$enabled=$wasEnabled;
$nested=DuplexNative::backdrops($movie->id,array(array('ru'=>array('https://example.invalid/nested-dune.jpg'))));
check(in_array('https://example.invalid/nested-dune.jpg',$nested,true),'localized Dune backdrop arrays are flattened without mixing sources');
$coverSquare=CbmlA2::coverRect(1000,1000);$coverWide=CbmlA2::coverRect(1600,900);
check($coverSquare===array(0,-420,1920,1920)&&$coverWide===array(0,0,1920,1080),'known artwork covers the full screen without aspect distortion');
// Franchise is inserted independently of similar, while a late arrival keeps
// the selected later row visible and reserves space for reviews/facts.
$fr=new CbmlA2($data,DuplexNative::SCOPE,'a2v19:'.$descData['id']);
$fr->card=$descView->card;$fr->card['is_series']=false;
$fr->card['cast']=array(array('Person','Role','',str_repeat('a',24)));
$fr->card['similar']=array(array('Related','https://example.invalid/related.jpg',$descData['id']));
$fr->card['franchise']=array(array('Part 1','https://example.invalid/one.jpg',null,'',2020,array('source'=>'tmdb','type'=>'movie','id'=>'20','name'=>'Part 1')),array('Part 2','https://example.invalid/two.jpg',null,'',2021,array('source'=>'tmdb','type'=>'movie','id'=>'21','name'=>'Part 2')));
DuplexFranchise::setEnabled($fr->data,true);
$fr->pos=array(1,0);$fr->move('down');check($fr->pos===array(5,0),'franchise follows cast');$fr->move('down');check($fr->pos===array(2,0),'similar follows franchise');
check($fr->contentHeight()>=3070&&strpos(json_encode($fr->browseNodes()),'franchise_strip')!==false,'franchise and other rows fit in the reserved scrolling area');
$fr->pos=array(2,0);$fr->franchiseViewShift=0;$fr->seenRevision='old';$fr->card['_revision']='new';$fr->hadBackdrop=true;$fr->priorScene108=null;
$changed=CbmlA2Load::refresh($fr);$hasShift=false;foreach($changed['data']['change_defs']as$def)if(cbml_get($def,'id')==='browse'&&cbml_get(cbml_get($def,'view_position',array()),'y')===550)$hasShift=true;
check($hasShift&&$fr->franchiseViewShift===550,'late franchise arrival preserves the selected similar-row position');
DuplexFranchise::setEnabled($fr->data,false);check(count($fr->franchise())===2&&count($fr->card['similar'])===1,'old disabled setting keeps the franchise and similar rows available');DuplexFranchise::setEnabled($fr->data,true);
DuplexPatcher::purgeTree($base,$base);
echo 'UI, settings, phone, native IDs and TV: '.$checks." checks passed\n";
