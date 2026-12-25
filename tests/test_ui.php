<?php
error_reporting(E_ALL);
$plugin=$argv[1];$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex-ui-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
function check($yes,$name){if(!$yes)throw new Exception('FAIL: '.$name);$GLOBALS['checks']++;}
$checks=0;
abstract class DunePluginFw {public static $instance;abstract function call_plugin($json);}
class DuneSystem {public static $properties=array();}
DuneSystem::$properties=array('install_dir_path'=>$plugin,'data_dir_path'=>$base.'/flashdata/plugins_data/duplex');
require $plugin.'/main.php';
$fw=DunePluginFw::$instance;
$initial=json_decode($fw->call_plugin(json_encode(array('op_type_code'=>'get_folder_view','input_data'=>array('media_url'=>'settings')))),true);
check(!$initial['is_error']&&$initial['data']['view_kind']==='view_controls','settings entry opens');
check($initial['data']['data']['defs'][5]['name']==='enable','first installation offers enable');
check(!is_dir($base.'/flashdata/plugins/shell_ext'),'opening settings does not install overlay');
check($fw->input(array('control_id'=>'install'))===null&&!is_dir($base.'/flashdata/plugins/shell_ext'),'install remains off');
$data=DuplexNative::data();DuplexStore::write($data.'/state.json',array('enabled'=>true,'integration'=>str_repeat('a',40)));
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
check(cbml_get(CbmlA2Phone::receive($data,$token,'GET',array(),'192.0.2.1'),0)===403,'phone token consumed once');
$qr=CbmlA2Phone::qr('http://192.0.2.1/one-time');check(substr($qr[0],0,8)==="\x89PNG\r\n\x1a\n",'QR renderer produces PNG');

/* Parent results are sentinel native structures; non-movie operations must be identical. */
if(getenv('DUPLEX_TEST_FIRMWARE_ROOT'))require getenv('DUPLEX_TEST_FIRMWARE_ROOT').'/lib/media_url.php';
else {class MediaURL {private $map;static function decode($s){$o=new self();$o->map=json_decode($s);return $o;}static function encode($u){return json_encode($u);}function __get($key){return isset($this->map->$key)?$this->map->$key:null;}function __isset($key){return isset($this->map->$key);}}}
class HD {static function get($v,$k,$d=null){return DuplexNative::get($v,$k,$d);}}
function hd_print($s){}
class MovieListScreen {function get_action_map($u,&$cookies){return array('key_enter'=>array('handler_string_id'=>'native-enter'));}}
class GenreRowsScreen extends MovieListScreen {}
class MovieHelper {static function get_movie_poster_url($m,$n){return $m->poster_url;}static function filter_is_mc($filter){return $filter==='folder';}}
class MainHelper {public static $stack,$movie_helper,$movie_screen;}
class TestStack {public $url;function sync_current_folder($u,$s){$this->url=$u;}}
class CurrentMovieFiles {static function get_instance(){static $o;if(!$o)$o=new self();return $o;}function sync_with_media_url($u){}function get_episode_files($s,$e){return array('episode-file');}function get_local_movie_files_by_ass_type($type){return array('local-file');}}
class WatchHistory {static function get_instance(){return new self();}function get_movie_episode_items($id){return array('history'=>$id);}}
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
DuplexPatcher::purgeTree($base,$base);
echo 'UI, settings, phone, native IDs and TV: '.$checks." checks passed\n";
