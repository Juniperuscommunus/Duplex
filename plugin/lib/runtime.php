<?php
if(!defined('DUPLEX_UI_HOST'))define('DUPLEX_UI_HOST','shell_ext');
if(!defined('DUPLEX_REQUIRE_ENABLED'))define('DUPLEX_REQUIRE_ENABLED',true);
require_once dirname(__FILE__).'/ui_bootstrap.php';
require_once dirname(__FILE__).'/browse.php';
require_once dirname(__FILE__).'/folder_links.php';
class DuplexShellPlugin extends MainPlugin {
    function __construct(){
        parent::__construct();
        $p=new DuplexPaths(null,dirname(dirname(__FILE__)));$s=DuplexStore::read($p->data.'/state.json',array());
        /* Optional state must never stop the native shell when storage is full. */
        try{if(class_exists('UiDirty',false)&&!empty($s['enabled'])){$style=duplex_get($s,'integration').':browse29-cached-overview';$path=$p->data.'/browse-style.json';$old=DuplexStore::read($path);if(duplex_get($old,'style')!==$style){UiDirty::add_to_epfs_state(UiDirty::mc_flags()|UiDirty::mdb_flags());DuplexStore::write($path,array('style'=>$style));}}}catch(Exception $e){DuplexLog::event('BROWSE_STATE_WRITE_FAILED');}
        try{DuplexStore::write($p->data.'/active.json',array('integration'=>duplex_get($s,'integration'),'pid'=>getmypid(),'at'=>time()));}catch(Exception $e){DuplexLog::event('ACTIVE_STATE_WRITE_FAILED');}
    }
    private function ownURL($url){return is_string($url)&&($url==='duplex_people'||strpos($url,'a2v19:')===0||strpos($url,'a2e19:')===0||strpos($url,'a2w:')===0);}
    private function enabled(){$s=DuplexStore::read(DuplexNative::data().'/state.json');return !empty($s['enabled']);}
    private function ownView($url,$sel){
        if($url==='duplex_people')return DuplexPeopleFavorites::view((int)$sel);
        $input=array('parent_sel_state'=>$sel);$data=DuplexNative::data();
        if(strpos($url,'a2w:')===0){$w=new CbmlA2Window($data,DuplexNative::SCOPE,$url,$input);return $w->view();}
        $a=CbmlA2::restore($data,DuplexNative::SCOPE,$url,$input);if(!$a->card)throw new Exception('CARD_MISSING');
        CbmlA2Load::reactivate($a);CbmlA2Prefetch::start($a);$v=$a->view();$origin=CbmlStore::read($data.'/people-origin.json');if($a->pid&&cbml_get($origin,'card')===$url)$v['data']['actions']['key_return']=cbml_input('people_return');return $v;
    }
    private function movieView($url,$sel,&$cookies){
        $u=MediaURL::decode($url);OpHooks::fire_before_get_view($u);
        /* Opening a card must not call MainStack::ensure_movie(), which makes
           a synchronous full MDB request. The row already loaded its seed. */
        $cache=DunemdbCache::get_instance();$movie=$cache->get_short_movie(HD::get($u,'movie_id',''));
        if(!$movie)throw new Exception('NATIVE_MISSING');
        list($d,$meta)=DuplexNative::record($movie,$url);$data=DuplexNative::data();@unlink($data.'/people-origin.json');
        CbmlA2Load::begin(rtrim(getenv('FS_PREFIX'),'/'),$data,new DuplexApi(),$d,$meta,array('items'=>array($d['id']=>$d),'tabs'=>array()));
        $a=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$d['id'],array('parent_sel_state'=>$sel));
        $nativeLogo=CbmlPreview::seriesLogo($meta);if($nativeLogo){$a->card['logo']=$nativeLogo;$a->card['_logo_source']='dune';}$a->card=DuplexArtwork::select($a->data,array_merge($a->card,array('_native_id'=>$a->mid)),$meta);
        /* Keep the selected ribbon artwork when fuller native data arrives. */
        $shown=CbmlStore::read($data.'/browse.json');$bg=cbml_get($shown,'source_bg',cbml_get($shown,'bg',''));
        /* Presentation URLs already contain the logo and mask. Feeding one back
         * to the compositor would recursively request its own CGI endpoint. */
        if(is_string($bg)&&strpos($bg,'/cgi-bin/plugins/duplex/card?')!==false)$bg='';
        if((string)cbml_get($shown,'cid')===(string)$d['id']&&is_string($bg)&&$bg!==''&&in_array($bg,cbml_get($a->card,'_duplex_native_bg',array()),true)){$a->card['bg']=array_values(array_unique(array_merge(array($bg),cbml_get($a->card,'bg',array()))));$a->pref[0]=0;}
        DuplexNative::applyTechnical($a,$d);DuplexNative::enrich($a,$movie);CbmlStore::write($a->path,$a->card);$v=$a->view();if(isset($u->path)){$v['data']['actions']['timer']=a2_key('paint_ready',$a->url);$v['data']['timer']=array('delay_ms'=>200);}return $v;
    }
    public function get_folder_view_v2($url,$sel,&$cookies){
        $s=DuplexStore::read(DuplexNative::data().'/state.json');
        if(empty($s['enabled'])&&!$this->ownURL($url))return parent::get_folder_view_v2($url,$sel,$cookies);
        if(empty($s['enabled']))return array('view_kind'=>'view_controls','multiple_views_supported'=>false,'data'=>array('defs'=>array(cbml_label('DuPlex выключен. Нажмите RETURN и перезапустите интерфейс.')),'initial_sel_ndx'=>-1));
        if($this->ownURL($url))return $this->ownView($url,$sel);
        $u=MediaURL::decode($url);
        if(HD::get($u,'screen_id')==='movie'&&!HD::get($u,'duplex_stock',false)){
            try{return $this->movieView($url,$sel,$cookies);}catch(Exception $e){$code=preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'CARD_ERROR';try{DuplexStore::write(DuplexNative::data().'/last-card-error.json',array('code'=>$code,'file'=>basename($e->getFile()),'line'=>$e->getLine(),'at'=>time()));}catch(Exception $ignored){}hd_print('Duplex: native card fallback '.$code);}
        }
        /* Direct Sources entries bypass the native genre-enter cache reset.
           Rebuild only this indexed folder's ID range; image caches stay warm. */
        if(HD::get($u,'screen_id')==='genre_movies'&&HD::get($u,'filter')==='folder')
            DuplexFolderLinks::prepareRange(rtrim(getenv('FS_PREFIX'),'/'),$url,$this->get_screen_by_url($u));
        $v=parent::get_folder_view_v2($url,$sel,$cookies);
        return DuplexBrowse::movieList($this,$url)?DuplexBrowse::watchView($v,$url):$v;
    }
    public function get_regular_folder_items($url,$from,&$cookies){if($url==='duplex_people')return DuplexPeopleFavorites::range();$v=parent::get_regular_folder_items($url,$from,$cookies);if($this->enabled()&&DuplexBrowse::movieList($this,$url)){DuplexBrowse::rememberRows($v,$url);return DuplexBrowse::covers($v);}return $v;}
    public function get_next_folder_view($url,&$cookies){$v=parent::get_next_folder_view($url,$cookies);return $this->enabled()&&DuplexBrowse::movieList($this,$url)?DuplexBrowse::watchView($v,$url):$v;}
    public function get_folder_rows($url,$ids){$v=parent::get_folder_rows($url,$ids);if($this->enabled()&&DuplexBrowse::movieList($this,$url)){DuplexBrowse::rememberRows($v,$url);return DuplexBrowse::covers($v);}return $v;}
    public function handle_user_input(&$user_input,&$cookies){
        $in=DuplexNative::plain($user_input);$handler=cbml_get($in,'handler_id');$id=cbml_get($in,'control_id','');
        $s=DuplexStore::read(DuplexNative::data().'/state.json');
        if(empty($s['enabled']))return $handler==='duplex'?cbml_action('close_and_run',array('post_action'=>null)):parent::handle_user_input($user_input,$cookies);
        if($id==='favorite_movies'&&cbml_get($in,'duplex_people')==1)return cbml_open('duplex_people',DuplexPeopleFavorites::NAME);
        if($id==='person'&&preg_match('/^[a-f0-9]{24}$/D',(string)cbml_get($in,'person_id',''))&&DuplexPeopleFavorites::has($in['person_id']))return DuplexPeopleFavorites::open($in['person_id']);
        if($id==='file_movie'&&isset($in['path'])&&empty($in['for_playback'])&&empty($in['resume_mode'])){
            $movie=DunemdbCache::get_instance()->get_short_movie(cbml_get($in,'movie_id',''));
            if($movie){$flags=empty($in['opaque_fanart'])?0:MovieScreen::MOVIE_OPT_OPAQUE_FANART;
                $url=MovieScreen::get_media_url_str('mdb',null,DataModel::ALL_GENRES_GENRE_ID,'',$in['movie_id'],$in['path'],cbml_get($in,'url'),cbml_get($in,'uid'),cbml_get($in,'tags'),$flags,cbml_get($in,'season',-1),cbml_get($in,'episode',-1),null,null,cbml_get($in,'inside_mc',0));
                $open=cbml_open($url,DuplexNative::text($movie->title));$open['data']['keep_osd_context']=false;return $open;}
            return self::fullscreenFileContext(parent::handle_user_input($user_input,$cookies));
        }
        if($handler==='duplex')return $this->duplexInput($in,$cookies);
        if($id==='enter'){$open=$this->quickOpen($user_input,$in);if($open)return $open;}
        if($id==='plugin_rows_info_update'){$cached=DuplexBrowse::cachedInfo($in,$this);if($cached)return $cached;}
        $launchIntent=isset($in['duplex_resume'])&&is_string($in['duplex_resume'])?json_decode($in['duplex_resume'],true):array();
        $directDiscovery=false;
        if(isset($in['duplex_resume'])&&in_array($id,array('play_online','play_local'),true))$directDiscovery=$id==='play_local'||!empty($in['ignore_play_action'])||!Suppliers::get_play_action(cbml_get($in,'sup_id'));
        if($directDiscovery&&isset($in['duplex_resume'])&&in_array($id,array('play_online','play_local'),true)&&((int)cbml_get($in,'e',-1)<0||!empty($launchIntent['initial']))){
            $start=DuplexPlayback::sourceStart(CurrentMovieFiles::get_instance(),$id==='play_online',cbml_get($in,'sup_id'));
            if($start){$user_input->s=$start[0];$user_input->e=$start[1];$in['s']=$start[0];$in['e']=$start[1];}
        }
        $a=parent::handle_user_input($user_input,$cookies);
        if(isset($in['duplex_resume'])&&is_string($in['duplex_resume'])){$resume=json_decode($in['duplex_resume'],true);if(is_array($resume))$a=DuplexPlayback::decorate($a,$resume);}
        $parent=DuplexBrowse::parentURL($in);
        if($id==='plugin_rows_info_update'&&$parent&&DuplexBrowse::movieList($this,$parent)){
            return DuplexBrowse::info($a,$in,$this);
        }
        return $a;
    }
    private function quickOpen($native,$in){
        $parent=DuplexBrowse::parentURL($in);if(!$parent||substr($parent,0,1)!=='{'||!DuplexBrowse::movieList($this,$parent))return null;
        $selected=cbml_get($in,'selected_media_url','');$row=cbml_get($in,'selected_row_id','');
        $rowURL=strpos($row,'movies:')===0?json_decode(substr($row,7),true):json_decode($parent,true);
        if(in_array(cbml_get($rowURL,'filter'),array('continue','all_continue'),true))return null;
        $u=$selected?MediaURL::decode($selected):RowsScreenCommon::get_item_media_url($native);
        $mid=HD::get($u,'movie_id','');if(!$mid||HD::get($u,'screen_id')!=='movie'||HD::get($u,'coll_id'))return null;
        $movie=DunemdbCache::get_instance()->get_short_movie($mid);if(!$movie)return null;
        /* Enter opens cached UI. Supplier discovery belongs to the Play action. */
        list($d,$meta)=DuplexNative::record($movie,MediaURL::encode($u->to_array()),true);return DuplexNative::openCard($d['id']);
    }
    private function duplexInput($in,&$cookies){
        $id=cbml_get($in,'control_id','');$data=DuplexNative::data();$scope=DuplexNative::SCOPE;
        if($id==='linked_files'){
            $r=DuplexFolderLinks::entry(rtrim(getenv('FS_PREFIX'),'/'),cbml_get($in,'folder_id',''));if(!$r)return null;
            $model=DataModel::get_instance();$model->ensure_loaded();$folder=$model->get_folder_by_id($r['folder_id']);if(!$folder)return null;
            $url=GuiCommon::get_instance()->get_playback_url_by_source_id($folder->source_id,$folder->path);
            return $url?ActionFactory::launch_media_url('embedded_app://{name=file_browser}{url='.$url.'}'):null;
        }
        if($id==='people_return'){$origin=CbmlStore::read($data.'/people-origin.json');@unlink($data.'/people-origin.json');return a2_action('close_and_run',array('post_action'=>cbml_input('people_refresh',array('index'=>cbml_get($origin,'index',0)))));}
        if($id==='people_refresh'||$id==='people_move')return DuplexPeopleFavorites::move(cbml_get($in,'index',0));
        if($id==='people_open'){$pid=cbml_get($in,'person_id','');if($pid)return DuplexPeopleFavorites::open($pid,true,cbml_get($in,'index',0));return null;}
        if($id==='browse_tick')return DuplexBrowse::decorate(DuplexBrowse::tick($this,cbml_get($in,'token',''),$in),$in);
        if($id==='native_play'){
            $url=DuplexNative::url(cbml_get($in,'movie_id',''));$params=json_decode($url,true);
            /* Keep path/folder/tags/history and use the live registry; always show method choices. */
            $cid=(string)cbml_get($in,'movie_id','');$entry=DuplexNative::entry($cid);if(strpos($entry['mid'],'duplex-tmdb-')===0)return cbml_message('В базе Дуни пока нет способа просмотра этого произведения.');
            $card=CbmlA2::restore($data,$scope,'a2v19:'.$cid);$target=DuplexPlayback::forCard($card,empty($in['duplex_main'])?(int)cbml_get($in,'season',-1):-1,empty($in['duplex_main'])?(int)cbml_get($in,'episode',-1):-1);
            $params['s']=$target['season'];$params['e']=$target['episode'];
            $playURL=MediaURL::encode($params);$u=MediaURL::decode($playURL);
            MainHelper::$stack->sync_current_folder($u,null);CurrentMovieFiles::get_instance()->sync_with_media_url($u);
            $cmf=CurrentMovieFiles::get_instance();$files=$u->e>=0?$cmf->get_episode_files($u->s,$u->e):$cmf->get_local_movie_files_by_ass_type(0);
            $wh=WatchHistory::get_instance()->get_movie_episode_items($u->movie_id);
            $historyKey=$u->e<0?'all':$u->s.'x'.$u->e;if(($target['restart']||$target['advanced'])&&isset($wh[$historyKey])){$wh[$historyKey]=clone $wh[$historyKey];$wh[$historyKey]->pos=0;}
            $a=MainHelper::$movie_helper->get_choose_play_type_action(MovieHelper::filter_is_mc($u->filter),$u->movie_id,$u->s,$u->e,count((array)$files),true,false,null,HD::get($u,'play_filter'),MainHelper::$movie_screen,$wh);
            $a=DuplexPlayback::decorate(DuplexPlayback::applyChoice($a,$target),$target);if(!empty($in['duplex_main'])){$known=DuplexPlayback::knownChoice($a,$target);if($known)$a=$known;}
            return self::nativeContext($a,$playURL);
        }
        if($id==='banner_return')return DuplexBrowse::resume($this,$in);
        if($id==='favorite_toggle'||$id==='favorite_done')return DuplexMarks::input($in);
        if($id==='selected'){
            if(!preg_match('/^movie:([0-9]{1,12})/D',cbml_get($in,'selected_item_id',''),$m))return null;
            return DuplexNative::openCard($m[1]);
        }
        if(strpos($id,'a2w_')===0){$w=new CbmlA2Window($data,$scope,cbml_get($in,'sheet',''),$in);return $w->input(substr($id,4),DuplexNative::catalog());}
        if(strpos($id,'a2_')===0){
            $a=CbmlA2::restore($data,$scope,cbml_get($in,'card',''),$in);
            if($id==='a2_enter'&&$a->pos[0]===0){if(($a->pid&&$a->pos[1]===0)||(!$a->pid&&$a->pos[1]===2))return DuplexMarks::toggleFavorite($a);if(!$a->pid&&$a->pos[1]===3)return DuplexMarks::toggleWatched($a);}
            if($id==='a2_tick')return CbmlA2Load::tick($a);
            if($id==='a2_paint_ready')return CbmlA2Load::firstPaint($a);
            if($id==='a2_return'){DuplexMarks::flush();return $a->input('return');}
            if($id==='a2_favorite')return DuplexMarks::toggleFavorite($a);
            if($id==='a2_watched')return DuplexMarks::toggleWatched($a);
            if($id==='a2_marked0'||$id==='a2_marked1')return DuplexMarks::repaint($a,null,$id==='a2_marked1');
            if($id==='a2_resume_cache'){CbmlA2Prefetch::start($a);return CbmlA2Load::tick($a);}
            $active=CbmlStore::read($a->data.'/.images21');if(cbml_get($active,'token')!==substr(sha1($a->url),0,20))CbmlA2Prefetch::start($a);
            $refresh=CbmlA2Load::refresh($a);return CbmlA2Load::decorate($a,$refresh,$a->input(substr($id,3),DuplexNative::catalog()));
        }return null;
    }
    static function fullscreenFileContext($action){
        if(!is_array($action))return $action;
        if(cbml_get($action,'handler_string_id')==='plugin_open_folder'){$u=json_decode(cbml_get(cbml_get($action,'data',array()),'media_url',''),true);if(cbml_get($u,'screen_id')==='movie')$action['data']['keep_osd_context']=false;}
        foreach($action as$k=>$v)if(is_array($v))$action[$k]=self::fullscreenFileContext($v);return $action;
    }
    static function nativeContext($a,$url){
        if(!is_array($a))return $a;
        if(cbml_get($a,'handler_string_id')==='plugin_handle_user_input'&&in_array(cbml_get(cbml_get($a,'params',array()),'handler_id'),array('entry','gcomps_movie','movie_helper'),true)){$a['params']['parent_media_url']=$url;$a['params']['parent_sel_state']='';}
        foreach($a as$k=>$v)if(is_array($v))$a[$k]=self::nativeContext($v,$url);return $a;
    }
}
