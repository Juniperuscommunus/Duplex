<?php
class DuplexBrowse {
    const INFO_CACHE_VERSION='mel27';
    // Signatures actually returned to a native rows-info request, not merely
    // prepared by a timer. Artwork itself stays in the imported Melange cache.
    static $published=array();
    static function replyKey($input){return sha1(self::folderKey($input,self::parentURL($input)).'|'.cbml_get($input,'item_id',''));}
    static function replyHash($action){$info=$action['data']['info'];unset($info['nl_bg_url']);return sha1(json_encode($info));}
    static function published($input,$action){$key=self::replyKey($input);return isset(self::$published[$key])&&self::$published[$key]['hash']===self::replyHash($action);}

    /* A remote URL is not a ready texture. Publish only local, prepared art. */
    static function readyBackground($url){
        if(!is_string($url)||$url==='')return '';
        if(strpos($url,'aiometadata.kompotik.com')!==false||strpos($url,'/poster-cache/card/')!==false)return '';
        if(strpos($url,'plugin_file://')===0)return $url;
        if(strpos($url,'file://')===0)return is_file(substr($url,7))?$url:'';
        if(substr($url,0,1)==='/'&&is_file($url))return 'file://'.$url;
        $native=CbmlA2Images::nativeCache($url);if($native)return 'file://'.$native;
        $prepared=CbmlA2Images::dir().'/source-'.sha1($url).'.bin';clearstatcache(true,$prepared);
        if(is_file($prepared)&&filesize($prepared)>128)return 'file://'.$prepared;
        $source=CbmlA2Images::source($url);
        if($source!==''&&!preg_match('~^[A-Za-z][A-Za-z0-9+.-]*://~',$source)&&is_file($source))return 'file://'.$source;
        return '';
    }
    static function fallbackBackground($prior,$input,$neutral){
        $previousInput=cbml_get($prior,'input',array());
        if(!is_array($input)||!is_array($previousInput)||empty($prior['bg_owned'])||self::replyKey($previousInput)!==self::replyKey($input))return $neutral;
        $previous=self::readyBackground(cbml_get($prior,'bg',''));
        return $previous!==''?$previous:$neutral;
    }
    static function visibleBackground($target,$prior,&$phase=null,$input=null){
        $neutral=MEL_CATV_IMG.'card0.jpg';
        if(!is_string($target)||$target===''||$target===$neutral){$phase='missing';return self::fallbackBackground($prior,$input,$neutral);}
        $ready=self::readyBackground($target);if($ready!==''){$phase='ready';return $ready;}
        $source=CbmlA2Images::source($target,false);
        if(!preg_match('~^https?://~i',$target)&&!preg_match('~^https?://~i',$source)){$phase='missing';return self::fallbackBackground($prior,$input,$neutral);}
        $failed=CbmlA2Images::dir().'/source-'.sha1($target).'.bin.failed';clearstatcache(true,$failed);
        if(is_file($failed)&&time()-@filemtime($failed)<30){$phase='failed';return self::fallbackBackground($prior,$input,$neutral);}
        $phase='pending';
        $previous=self::readyBackground(cbml_get($prior,'bg',''));
        return $previous!==''?$previous:$neutral;
    }
    static function backgroundOrigin($url){
        if(!is_string($url)||$url==='')return 'other';
        if(strpos($url,'cached_image://')===0)return 'native';
        if(strpos($url,'file://')===0||substr($url,0,1)==='/')return 'file';
        if(preg_match('~^https?://~i',$url))return 'remote';
        if(strpos($url,'plugin_file://')===0)return 'placeholder';
        return 'other';
    }
    static function backgroundScope($input){
        $raw=(string)cbml_get($input,'folder_key','').' '.(string)cbml_get($input,'parent_media_url','');
        if(strpos($raw,'my_collection')!==false)return 'collection';
        $decoded=json_decode(self::parentURL($input),true);
        if(is_array($decoded)&&cbml_get($decoded,'filter')==='folder')return 'linked';
        return 'catalog';
    }

    static function refresh($input,$action,$behaviour){
        if(self::published($input,$action))return $behaviour;
        $key=self::replyKey($input);$hash=self::replyHash($action);$bg=cbml_get($action['data']['info'],'bg_url','');
        if(isset(self::$published[$key])){
            $old=self::$published[$key];if(isset($old['next'])&&$old['next']===$hash)return $behaviour;
            if(cbml_get($old,'bg')===$bg)return $behaviour;
            self::$published[$key]['next']=$hash;
        }
        return mel_srch_rows_clear($behaviour);
    }
    static function parentURL($input){
        $url=cbml_get($input,'parent_media_url','');if(!$url)$url=cbml_get($input,'folder_key','');
        if(strpos($url,'shell_ext:')===0)$url=substr($url,10);
        if(preg_match('/^(movies|series)_([A-Za-z0-9._:-]+)$/D',$url,$m))return $m[2]==='my_collection'?GenreRowsScreen::get_media_url_str_for_all($m[2],$m[1]==='series'?1:0):GenreRowsScreen::get_media_url_str_for_mdb($m[2],$m[1]==='series'?1:0);
        return $url;
    }
    static function folderKey($input,$parent=''){
        $key=cbml_get($input,'folder_key','');if($key!=='')return $key;
        // Metadata routing normalizes movies_all to a genre JSON URL, whereas
        // Dune's visible pane still belongs to shell_ext:movies_all.
        $url=cbml_get($input,'parent_media_url','');
        if($url===''){$root=cbml_get($input,'topmenu_root_id','');if(strpos($root,'plugin:shell_ext:')===0)return substr($root,7);$url=$parent;}
        return $url===''?'':(strpos($url,'shell_ext:')===0?$url:'shell_ext:'.$url);
    }
    static function movieList($plugin,$url){
        $url=self::parentURL(array('parent_media_url'=>$url));
        if(in_array($url,array('movies_all','movies_my_collection','series_all','series_my_collection'),true))return true;
        $u=MediaURL::decode($url);$id=HD::get($u,'screen_id','');
        if(in_array($id,array('embedded_tv','tv','channels','epg','radio','music'),true))return false;
        try{$s=$plugin->get_screen_by_url($u,true);return $s instanceof MovieListScreen||$s instanceof GenreRowsScreen;}catch(Exception $e){return false;}
    }
    static function covers($value,$poster=false){
        if(is_object($value))$value=DuplexNative::plain($value);
        if(!is_array($value))return $value;
        if(cbml_get($value,'view_kind')==='view_rows'&&isset($value['data']['pane'])){$pane=&$value['data']['pane'];unset($pane['min_header_width']);unset($pane);}
        /* Returned movie lists only. Do not mask focus, logos, stickers or TV icons. */
        $id=cbml_get($value,'id','');$url=cbml_get($value,'media_url','');$movie=$poster||(is_string($id)&&strpos($id,'icon:')===0);
        if(is_string($url)&&$url!==''){$u=json_decode($url,true);$movie=$movie||cbml_get($u,'screen_id')==='movie';}
        // Melange versions the native rows-info cache by its display mode.
        // Preserve Dune's type, size and movie-id fields; only scope its row key.
        if($movie&&is_string($id)&&preg_match('~^icon:([^:]*):~D',$id,$match)){
            $row=preg_replace('~^mel[0-9]+-[cf]-~','',$match[1]);
            $mode=mel_catv_tile_id($id);$value['id']='icon:'.self::INFO_CACHE_VERSION.'-'.$mode[0].'-'.$row.substr($id,strlen('icon:'.$match[1]));
        }
        if($movie)foreach(array('icon_url','icon_path')as$k)if(!empty($value[$k])){
            $source=$value[$k];if(preg_match('~^http://127[.]0[.]0[.]1(?::[0-9]+)?/cgi-bin/plugins/duplex/image[?]i=[a-f0-9]{40}$~D',$source)){
                if(!CbmlA2Images::enabled()){$original=CbmlA2Images::original($source);if($original!=='')$value[$k]=$original;}
                continue;
            }
            if(strpos($source,'plugin_file://icons/')===0)$source=str_replace('plugin_file://icons/','plugin_file://%shell_ext%/icons/',$source);
            $masked=CbmlA2Images::url($source,240,360,16,'cover');if($masked)$value[$k]=$masked;
        }
        foreach($value as$k=>$v)if(is_array($v)||is_object($v))$value[$k]=self::covers($v,$movie&&$k==='view_item_params');
        return $value;
    }
    static function actions($plugin,$parent){
        $cached=CbmlStore::read(DuplexNative::data().'/browse-actions-'.sha1($parent).'.json');if(is_array($cached))return $cached;
        $u=MediaURL::decode($parent);$cookies=$plugin->get_plugin_cookies();$screen=$plugin->get_screen_by_url($u);$actions=$screen->get_action_map($u,$cookies);if(class_exists('GlobalActionMap',false))GlobalActionMap::add_actions($actions);return $actions;
    }
    static function saveState($data,$state){CbmlStore::write($data.'/browse.json',$state);}
    static function nativePresentation($a,$d,$meta){
        $metadata=new DuplexMetadata(rtrim(getenv('FS_PREFIX'),'/'),DuplexNative::data());$meta=array_merge($meta,$metadata->cached($d));
        $a->card['desc']=CbmlA2::description($d,$meta,cbml_get($a->card,'desc',''));
        $nativeLogo=CbmlPreview::seriesLogo($meta);if($nativeLogo){$a->card['logo']=$nativeLogo;$a->card['_logo_source']='dune';}$a->card=DuplexArtwork::select($a->data,array_merge($a->card,array('_native_id'=>$a->mid)),$meta);
        $a->card=CbmlA2Extra::enrichCard($a->data,$a->card,false);DuplexNative::applyTechnical($a,$d);
    }
    static function cachedInfo($input,$plugin,$publish=true){
        $parent=self::parentURL($input);if(!$parent||!self::movieList($plugin,$parent))return null;
        if(empty($input['folder_key']))$input['folder_key']=self::folderKey($input,$parent);
        list($type,$mid)=RowsScreenCommon::parse_item_id(cbml_get($input,'item_id',cbml_get($input,'selected_item_id','')));
        $cache=DunemdbCache::get_instance();
        if($type!=='movie'||!$mid||!$cache->get_short_movie($mid))return null;
        if(method_exists($cache,'set_object_visited'))$cache->set_object_visited($mid);
        /* Stock rendering fetches full movie connections before first paint.
         * Render from the resident catalogue tile and prepared artwork instead. */
        $action=ActionFactory::update_rows_info(array(),null,null,null,false,null);
        return self::info($action,$input,$plugin,true,$publish);
    }
    static function info($action,$input,$plugin=null,$poll=true,$publish=true){
        if(!is_array($action))return $action;
        if(cbml_get($action,'handler_string_id')==='composite'){
            foreach($action['data']['actions']as$k=>$a)$action['data']['actions'][$k]=self::info($a,$input,$plugin,$poll,$publish);return $action;
        }
        if(!in_array(cbml_get($action,'handler_string_id'),array('update_rows_info','plugin_update_rows_info'),true))return $action;
        $id=cbml_get($input,'item_id',cbml_get($input,'selected_item_id',''));
        list($type,$mid)=RowsScreenCommon::parse_item_id($id);if($type!=='movie'||!$mid)return $action;
        $cache=DunemdbCache::get_instance();$m=$cache->get_short_movie($mid);if(!$m)return $action;
        list($d,$meta)=DuplexNative::record($m,null,true);$data=DuplexNative::data();$scope=DuplexNative::SCOPE;
        $a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);
        if(!$a->card){$a->buildCard($d,$meta,null,true,false);$a->card['is_series']=CbmlMetadata::isSeries($d);CbmlStore::write($a->path,$a->card);}
        self::nativePresentation($a,$d,$meta);
        if($poll)self::neighbors($mid,self::parentURL($input),$id);
        $prior=CbmlStore::read($data.'/browse.json');$now=microtime(true);$since=$now;
        $action=DuplexMelange::info($input,$a->card,true);$info=&$action['data']['info'];$nodes=$info['info_defs'];
        $prepared=$info['bg_url'];$bg=cbml_get($a->card,'bg',array());
        $phase='';$info['bg_url']=self::visibleBackground($prepared,$prior,$phase,$input);
        $previous=self::readyBackground(cbml_get($prior,'bg',''));
        $info['nl_bg_url']=$previous!==''&&$previous!==$info['bg_url']?$previous:$info['bg_url'];
        if($plugin&&self::parentURL($input)){
            $parent=self::parentURL($input);$actions=self::actions($plugin,$parent);
            $token=substr(sha1($id.$parent),0,20);$state=CbmlStore::read($data.'/browse.json');
            if($poll){
                $state=array('token'=>$token,'cid'=>$d['id'],'input'=>$input,'header'=>sha1('duplex-prepaint2:'.json_encode($nodes)),'bg'=>$info['bg_url'],'source_bg'=>$bg?$bg[$a->pref[0]%count($bg)]:'','prepared'=>(bool)$prepared,'until'=>microtime(true)+30,'started'=>microtime(true),'lookup_started'=>$since,'fast'=>empty($a->card['bg']));
                if($publish){
                    $oldInput=cbml_get($prior,'input',array());$same=is_array($oldInput)&&self::replyKey($oldInput)===self::replyKey($input);
                    $state['bg_owned']=$phase==='ready'||($same&&!empty($prior['bg_owned'])&&$info['bg_url']===cbml_get($prior,'bg',''));
                    $trace=$same?cbml_get($prior,'diag_trace',''):'';if(!preg_match('/^[a-f0-9]{12}$/D',$trace))$trace=substr(sha1(uniqid('',true).mt_rand()),0,12);
                    $changed=$info['bg_url']!==cbml_get($prior,'bg','');
                    $repeat=$same&&!$changed&&$phase===cbml_get($prior,'diag_phase')?(int)cbml_get($prior,'diag_repeat',0)+1:0;
                    $state['diag_track']=true;$state['diag_trace']=$trace;$state['diag_phase']=$phase;$state['diag_repeat']=$repeat;
                    if($repeat<2)DuplexLog::event('BG_ROW_REPLY',array('trace'=>$trace,'phase'=>$phase,'status'=>$changed?'changed':(in_array($phase,array('pending','failed','missing'),true)?'held':'same'),'origin'=>self::backgroundOrigin($prepared),'sent'=>self::backgroundOrigin($info['bg_url']),'scope'=>self::backgroundScope($input),'title'=>cbml_get($d,'name','')));
                    self::saveState($data,$state);
                }
            }
            $running=cbml_get($state,'until',0)>microtime(true);
            if($running)$actions['timer']=cbml_input('browse_tick',array('token'=>$token));
            $behaviour=a2_action('change_behaviour',array('timer'=>$running?array('delay_ms'=>!empty($state['fast'])?150:1000):null));
            if(!$poll){$hash=sha1('duplex-prepaint2:'.json_encode($nodes));if(cbml_get($state,'header')===$hash)return $behaviour;$state['header']=$hash;CbmlStore::write($data.'/browse.json',$state);$info['bg_url']=cbml_get($state,'bg',$info['bg_url']);$info['nl_bg_url']=$info['bg_url'];}
            $action['data']['post_action']=$behaviour;
            if($publish){self::$published[self::replyKey($input)]=array('hash'=>self::replyHash($action),'bg'=>$info['bg_url']);if(count(self::$published)>512)array_shift(self::$published);}
        }
        return $action;
    }
    static function resume($plugin,$input){
        $parent=self::parentURL($input);$selected=cbml_get($input,'selected_item_id','');
        if(!$parent||($selected!==''&&strpos($selected,'icon:')!==0)||!self::movieList($plugin,$parent))return null;
        $actions=self::actions($plugin,$parent);$actions['timer']=cbml_input('browse_tick',array('browse_parent'=>$parent));
        return a2_action('change_behaviour',array('actions'=>$actions,'timer'=>array('delay_ms'=>850,'reset_on_keypress'=>true)));
    }
    static function watchView($view,$parent){
        self::rememberRows($view,$parent);
        $view=self::covers($view);if(cbml_get($view,'view_kind')!=='view_rows'||!isset($view['data']['pane']))return $view;
        /* Dune composites fanart into vod_r before creating its image node. */
        if(!isset($view['data']['_duplex_original_vod_r'])&&isset($view['data']['pane']['vod_r']))$view['data']['_duplex_original_vod_r']=$view['data']['pane']['vod_r'];
        $r=mel_catv_pane_r(!isset($view['data']['pane']['header_enabled'])||!empty($view['data']['pane']['header_enabled']),true);
        $view['data']['pane']['vod_r']=$r['vod_r'];$view['data']['pane']['info_r']=$r['info_r'];
        $path=DuplexNative::data().'/browse-actions-'.sha1($parent).'.json';$map=cbml_get($view['data'],'actions',array());if(CbmlStore::read($path)!==$map)CbmlStore::write($path,$map);
        $view['data']['actions']['timer']=cbml_input('browse_tick',array('browse_parent'=>$parent));
        $view['data']['timer']=array('delay_ms'=>850,'reset_on_keypress'=>true);return $view;
    }
    static function decorate($action,$context){return $action;}
    static function tick($plugin,$token,$context=array()){
        $data=DuplexNative::data();$s=CbmlStore::read($data.'/browse.json');$parent=cbml_get($context,'browse_parent','');if(!$parent&&$s)$parent=self::parentURL($s['input']);
        $explicitFolder=cbml_get($context,'folder_key','');if($explicitFolder&&!self::movieList($plugin,self::parentURL(array('folder_key'=>$explicitFolder))))return null;
        $folder=self::folderKey($context,$parent);
        $root=cbml_get($context,'topmenu_root_id','');if($root!==''&&!preg_match('/^(?:plugin:shell_ext:)?(?:movies|series)(?:_|$)/D',$root)&&!DuplexFolderLinks::context($parent,$root))return null;
        $actual=cbml_get($context,'parent_media_url','');if(preg_match('/^a2(?:v19:|e19:|w:)/',$actual))return null;
        if(!$parent||!self::movieList($plugin,$parent))return null;
        $actions=self::actions($plugin,$parent);
        $actions['timer']=cbml_input('browse_tick',array('browse_parent'=>$parent));$behaviour=a2_action('change_behaviour',array('timer'=>array('delay_ms'=>!empty($s['fast'])&&cbml_get($s,'started',0)+3>microtime(true)?150:1000,'reset_on_keypress'=>true)));
        if((string)cbml_get($context,'selected_header','0')==='1')return $behaviour;
        $selected=cbml_get($context,'selected_item_id','');if($selected&&strpos($selected,'icon:')!==0)return $behaviour;
        if(!$selected)return $behaviour;
        if(!$s||!empty($s['waiting'])||self::parentURL($s['input'])!==$parent||$selected!==cbml_get($s['input'],'item_id','')){
            $input=array('item_id'=>$selected,'parent_media_url'=>$parent);
            if($folder!=='')$input['folder_key']=$folder;
            $action=self::cachedInfo($input,$plugin,false);
            // r25 ignores info embedded in a timer reply. Reuse Melange's
            // cache-clear/requery chain only if the cached panel is outdated.
            $result=$action&&isset($action['data']['info'])?self::refresh($input,$action,$behaviour):($action?$action:$behaviour);
            if(!empty($result['data']['post_action']['data']['clear_cache']))DuplexLog::event('BG_REFRESH_REQUEST',array('phase'=>'selection','status'=>'requested','scope'=>self::backgroundScope($input)));
            return $result;
        }
        /* Resolve the current native selection through the copied Melange handler. */
        if(!$s||($token&&cbml_get($s,'token')!==$token)||self::parentURL($s['input'])!==$parent)return $behaviour;
        $cid=cbml_get($s,'cid');if(!$cid)return $behaviour;$a=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$cid);if(!$a->card)return $behaviour;
        if(!empty($s['prepared'])&&DuplexArtworkScene::failed($a->data,$a->card,$a->pref[0])){
            /* An unavailable image falls back once to cached fanart/theme and
             * native text. Never cache an error bitmap at the composed URL. */
            return self::info(ActionFactory::update_rows_info(array(),null,null,null,false,null),$s['input'],$plugin,true);
        }
        $entry=DuplexNative::entry($cid);$d=cbml_get($entry,'seed',array());$d['id']=$cid;
        self::nativePresentation($a,$d,cbml_get($entry,'meta',array()));
        $input=$s['input'];unset($input['folder_key']);if($folder!=='')$input['folder_key']=$folder;
        $scopeChanged=cbml_get($s['input'],'folder_key','')!==cbml_get($input,'folder_key','');
        $preview=DuplexMelange::info($input,$a->card,true);
        $hash=sha1('duplex-prepaint2:'.json_encode($preview['data']['info']['info_defs']));
        $phase='';$shownBg=self::visibleBackground(cbml_get($preview['data']['info'],'bg_url',''),$s,$phase,$input);
        $preview['data']['info']['bg_url']=$shownBg;
        if($scopeChanged||$shownBg!==cbml_get($s,'bg')||$hash!==cbml_get($s,'header')){
            $result=self::refresh($input,$preview,$behaviour);
            if(!empty($s['diag_track'])&&!empty($result['data']['post_action']['data']['clear_cache']))DuplexLog::event('BG_REFRESH_REQUEST',array('trace'=>cbml_get($s,'diag_trace','unknown'),'phase'=>$phase,'status'=>'requested','scope'=>self::backgroundScope($input)));
            return $result;
        }
        return $behaviour;
    }
    static function rememberRows($value,$parent){
        $rows=array();self::collectRows($value,$rows);if(!$rows)return;
        $path=DuplexNative::data().'/browse-rows109-'.sha1($parent).'.json';$old=CbmlStore::read($path);if(!is_array($old))$old=array();$all=$old;
        foreach($rows as$row=>$items)$all[$row]=array_replace(cbml_get($old,$row,array()),$items);
        if($old!==$all){CbmlStore::write($path,$all);$row=(string)key($rows);$items=reset($rows);self::neighbors((string)key($items),$parent,'icon:'.$row.':0:'.key($items));}
    }
    static function rowKey($id){
        if(!is_string($id)||!preg_match('~^icon:([^:]*):~D',$id,$m))return '';
        return preg_replace('~^mel[0-9]+-[cf]-~','',$m[1]);
    }
    static function collectRows($value,&$rows){
        if(is_object($value))$value=DuplexNative::plain($value);if(!is_array($value))return;
        $id=cbml_get($value,'id','');$row=self::rowKey($id);if($row!==''){
            list($type,$mid)=RowsScreenCommon::parse_item_id($id);if($type==='movie'&&$mid)$rows[$row][$mid]=array('name'=>(string)cbml_get($value,'caption',''),'poster'=>(string)cbml_get($value,'icon_url',''));
        }
        foreach($value as$v)if(is_array($v)||is_object($v))self::collectRows($v,$rows);
    }
    static function collectIds($value,&$ids){
        if(is_object($value))$value=DuplexNative::plain($value);if(!is_array($value))return;
        if(isset($value['id'])&&is_string($value['id'])&&strpos($value['id'],'icon:')===0){list($type,$mid)=RowsScreenCommon::parse_item_id($value['id']);if($type==='movie'&&$mid)$ids[$mid]=true;}
        foreach($value as$v)if(is_array($v)||is_object($v))self::collectIds($v,$ids);
    }
    static function neighbors($mid,$parent,$item=''){
        $all=CbmlStore::read(DuplexNative::data().'/browse-rows109-'.sha1($parent).'.json');$row=self::rowKey($item);$items=cbml_get($all,$row,array());
        $rows=array_keys($items);$i=array_search($mid,$rows,true);if($i===false){array_unshift($rows,$mid);$i=0;}
        $u=MediaURL::decode($parent);$defaultSeries=(bool)HD::get($u,'series',0);
        $queue=array();$cache=DunemdbCache::get_instance();foreach(array(0,1,-1,2,-2,3,4,5,6,7,8,9)as$step){$id=cbml_get($rows,$i+$step);if(!$id)continue;$m=$cache->get_short_movie($id);/* Keep uncached native IDs too. Their batch resolution and image preparation belong to the detached worker. */
        $native=(string)$id;$series=$m?(bool)DuplexNative::get($m,'series_type',$defaultSeries):$defaultSeries;$stub=cbml_get($items,$native,array());
        $d=array('id'=>(string)(hexdec(substr(sha1($native),0,7))+1),'name'=>(string)DuplexNative::get($m,'title',cbml_get($stub,'name','')),'original_name'=>(string)DuplexNative::get($m,'native_title',''),'year'=>(int)DuplexNative::get($m,'year',0),'tab'=>$series?'series':'movies','poster'=>(string)DuplexNative::get($m,'poster_url',cbml_get($stub,'poster','')),'genres'=>array());
        $meta=array('id'=>$native,'sources'=>array(),'imgBackdrops'=>array());foreach(array('kp_id'=>'Kinopoisk','imdb_id'=>'IMDB','tmdb_id'=>'TheMovieDB','tmdbtv_id'=>'TheMovieDBTV')as$k=>$v){$value=DuplexNative::get($m,$k);if($value)$meta['sources'][$v]=(string)$value;}
        $queue[]=array('native_id'=>$native,'d'=>$d,'meta'=>$meta);}
        CbmlA2Banner::neighborsSchedule(DuplexNative::data(),DuplexNative::SCOPE,$queue);
    }

}

/* EPFs use the screen directly and bypass the plugin view callbacks. */
class DuplexGenreRowsScreen extends GenreRowsScreen {
    public function get_folder_view_for_epf($series,$subsection,&$cookies){
        $view=parent::get_folder_view_for_epf($series,$subsection,$cookies);
        $s=DuplexStore::read(DuplexNative::data().'/state.json');
        $parent=$subsection==='my_collection'?GenreRowsScreen::get_media_url_str_for_all($subsection,$series):GenreRowsScreen::get_media_url_str_for_mdb($subsection,$series);
        return !empty($s['enabled'])&&($series===0||$series===1)?DuplexBrowse::watchView($view,$parent):$view;
    }
}
