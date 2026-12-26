<?php
class DuplexBrowse {
    static function parentURL($input){
        $url=cbml_get($input,'parent_media_url','');if(!$url)$url=cbml_get($input,'folder_key','');
        if(strpos($url,'shell_ext:')===0)$url=substr($url,10);
        if(preg_match('/^(movies|series)_([A-Za-z0-9._:-]+)$/D',$url,$m))return $m[2]==='my_collection'?GenreRowsScreen::get_media_url_str_for_all($m[2],$m[1]==='series'?1:0):GenreRowsScreen::get_media_url_str_for_mdb($m[2],$m[1]==='series'?1:0);
        return $url;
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
        if(cbml_get($value,'view_kind')==='view_rows'&&isset($value['data']['pane'])){$pane=&$value['data']['pane'];$pane['min_header_width']=1;unset($pane);}
        /* Returned movie lists only. Do not mask focus, logos, stickers or TV icons. */
        $id=cbml_get($value,'id','');$url=cbml_get($value,'media_url','');$movie=$poster||(is_string($id)&&strpos($id,'icon:')===0);
        if(is_string($url)&&$url!==''){$u=json_decode($url,true);$movie=$movie||cbml_get($u,'screen_id')==='movie';}
        if($movie)foreach(array('icon_url','icon_path')as$k)if(!empty($value[$k])){
            $source=$value[$k];if(preg_match('~^http://127\.0\.0\.1(?::[0-9]+)?/cgi-bin/plugins/duplex/image\?i=[a-f0-9]{40}$~D',$source))continue;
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
    static function groups($nodes){
        $groups=array('title'=>array(),'details'=>array());foreach($nodes as$n){$y=cbml_get(cbml_get(cbml_get($n,'geom_def',array()),'align_def',array()),'y',0);$groups[$y<150?'title':'details'][]=$n;}return $groups;
    }
    static function groupPanel($nodes,$id){
        $pane=a2_node('panel',0,0,1100,590,array('children'=>$nodes),'duplex_paint_'.substr(sha1(json_encode(array($id,$nodes))),0,16));$pane['options']=1;return $pane;
    }
    static function headerPanel($nodes,$id){
        $children=array();foreach(self::groups($nodes)as$name=>$items)$children[]=a2_node('panel',0,0,1100,590,array('children'=>array(self::groupPanel($items,$id.':'.$name))),'duplex_live_'.$name);
        $pane=a2_node('panel',0,0,1100,590,array('children'=>$children),'duplex_info_root');
        $pane['extra_variant_defs']=array(array('ref_id'=>'info_inf_dimmed','geom_def'=>null,'props'=>array('alpha'=>64)));return $pane;
    }
    static function readyHeader($a){
        /* The native row prepaint must never wait for a remote title image. */
        $logo=cbml_get($a->card,'logo','');if(preg_match('~^https?://~i',$logo))$a->card['logo']=CbmlA2Source::cachedLogo($a->data,$logo,0,false);
        return $a->headerNodes();
    }
    static function info($action,$input,$plugin=null,$poll=true){
        if(!is_array($action))return $action;
        if(cbml_get($action,'handler_string_id')==='composite'){
            foreach($action['data']['actions']as$k=>$a)$action['data']['actions'][$k]=self::info($a,$input,$plugin,$poll);return $action;
        }
        if(!in_array(cbml_get($action,'handler_string_id'),array('update_rows_info','plugin_update_rows_info'),true))return $action;
        $id=cbml_get($input,'item_id',cbml_get($input,'selected_item_id',''));
        list($type,$mid)=RowsScreenCommon::parse_item_id($id);if($type!=='movie'||!$mid)return $action;
        $cache=DunemdbCache::get_instance();$m=$cache->get_short_movie($mid);if(!$m)return $action;
        list($d,$meta)=DuplexNative::record($m);$data=DuplexNative::data();$scope=DuplexNative::SCOPE;
        $a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);
        if(!$a->card){$a->buildCard($d,$meta,null,true,false);$a->card['is_series']=CbmlMetadata::isSeries($d);CbmlStore::write($a->path,$a->card);}
        $a->card=CbmlA2Extra::enrichCard($a->data,$a->card,false);DuplexNative::applyTechnical($a,$d);
        if($poll){CbmlA2Banner::schedule($data,$scope,$d,$meta);self::neighbors($mid,self::parentURL($input));}
        $nodes=self::readyHeader($a);
        /* Native pane is at (96,25); use the exact same header geometry as the card. */
        foreach($nodes as&$node){$node['geom_def']['align_def']['x']-=96;$node['geom_def']['align_def']['y']-=25;}unset($node);
        $info=&$action['data']['info'];$info['info_defs']=array(self::headerPanel($nodes,$id));
        $bg=cbml_get($a->card,'bg',array());$info['bg_url']=$bg?$bg[$a->pref[0]%count($bg)]:cbml_get($info,'bg_url');
        $prior=CbmlStore::read($data.'/browse.json');$info['folder_key']=cbml_get($input,'folder_key');$info['item_id']=$id;$info['nl_bg_url']=cbml_get($prior,'bg',$info['bg_url']);$info['mask_url']='plugin_file://%duplex%/a2/shade.png';$info['bg_poster_mode']=false;
        if($plugin&&self::parentURL($input)){
            $parent=self::parentURL($input);$actions=self::actions($plugin,$parent);
            $token=substr(sha1($id.$parent),0,20);$state=CbmlStore::read($data.'/browse.json');
            if($poll){$hashes=array();foreach(self::groups($nodes)as$name=>$items)$hashes[$name]=sha1(json_encode($items));$state=array('token'=>$token,'cid'=>$d['id'],'input'=>$input,'original'=>$action,'groups'=>$hashes,'header'=>sha1('duplex-prepaint2:'.json_encode($nodes)),'bg'=>$info['bg_url'],'until'=>microtime(true)+30);CbmlStore::write($data.'/browse.json',$state);}
            $running=cbml_get($state,'until',0)>microtime(true);
            if($running)$actions['timer']=cbml_input('browse_tick',array('token'=>$token));
            $behaviour=a2_action('change_behaviour',array('actions'=>$actions,'timer'=>$running?array('delay_ms'=>850):null));
            if(!$poll){$hash=sha1('duplex-prepaint2:'.json_encode($nodes));if(cbml_get($state,'header')===$hash)return $behaviour;$state['header']=$hash;CbmlStore::write($data.'/browse.json',$state);$info['bg_url']=cbml_get($state,'bg',$info['bg_url']);$info['nl_bg_url']=$info['bg_url'];}
            $action['data']['post_action']=$behaviour;
        }
        return $action;
    }
    static function watchView($view,$parent){
        self::rememberRows($view,$parent);
        $view=self::covers($view);if(cbml_get($view,'view_kind')!=='view_rows'||!isset($view['data']['pane']))return $view;
        /* Dune composites fanart into vod_r before creating its image node. */
        if(!isset($view['data']['_duplex_original_vod_r'])&&isset($view['data']['pane']['vod_r']))$view['data']['_duplex_original_vod_r']=$view['data']['pane']['vod_r'];
        $view['data']['pane']['vod_r']=array('x'=>0,'y'=>0,'w'=>1920,'h'=>1080);
        $path=DuplexNative::data().'/browse-actions-'.sha1($parent).'.json';$map=cbml_get($view['data'],'actions',array());if(CbmlStore::read($path)!==$map)CbmlStore::write($path,$map);
        $view['data']['actions']['timer']=cbml_input('browse_tick',array('browse_parent'=>$parent,'style_pending'=>true));
        $view['data']['timer']=array('delay_ms'=>850,'reset_on_keypress'=>true);return $view;
    }
    static function decorate($action,$context){
        if(!$action||empty($context['style_pending']))return $action;
        $geom=a2_node('image',0,0,1920,1080,array());$d=array('change_defs'=>array(array('id'=>'rows__header_bg','props'=>array('alpha'=>0),'transition'=>'none'),array('id'=>'rows__fanart','geom_def'=>$geom['geom_def'],'props'=>array('keep_aspect_ratio'=>true,'upscale_enabled'=>true),'transition'=>'none'),array('id'=>'rows__fanart_mask','geom_def'=>$geom['geom_def'],'transition'=>'none')),'num_steps'=>1,'post_action'=>$action);if(isset($context['parent_sel_state']))$d['sel_state']=$context['parent_sel_state'];
        return a2_action('change_gcomps',$d);
    }
    static function tick($plugin,$token,$context=array()){
        $data=DuplexNative::data();$s=CbmlStore::read($data.'/browse.json');$parent=cbml_get($context,'browse_parent','');if(!$parent&&$s)$parent=self::parentURL($s['input']);
        $folder=cbml_get($context,'folder_key','');if($folder&&!self::movieList($plugin,self::parentURL(array('folder_key'=>$folder))))return null;
        $root=cbml_get($context,'topmenu_root_id','');if($root!==''&&!preg_match('/^(?:plugin:shell_ext:)?(?:movies|series)(?:_|$)/D',$root))return null;
        $actual=cbml_get($context,'parent_media_url','');if(preg_match('/^a2(?:v19:|e19:|w:)/',$actual))return null;
        if(!$parent||!self::movieList($plugin,$parent))return null;
        $actions=self::actions($plugin,$parent);
        $actions['timer']=cbml_input('browse_tick',array('browse_parent'=>$parent));$behaviour=a2_action('change_behaviour',array('actions'=>$actions,'timer'=>array('delay_ms'=>850,'reset_on_keypress'=>true)));
        if((string)cbml_get($context,'selected_header','0')==='1')return $behaviour;
        $selected=cbml_get($context,'selected_item_id','');if($selected&&strpos($selected,'icon:')!==0)return $behaviour;
        if($selected&&(!$s||self::parentURL($s['input'])!==$parent||$selected!==cbml_get($s['input'],'item_id',''))){
            /* A missed callback may need one retry. Never repeatedly invalidate the
               whole native fanart while waiting for an unsupported/stale view. */
            $repair=array('parent'=>$parent,'item'=>$selected);$path=$data.'/browse-repair102.json';
            if(CbmlStore::read($path)===$repair)return $behaviour;CbmlStore::write($path,$repair);
            $behaviour['data']['post_action']=a2_action('plugin_update_rows_info',array('clear_cache'=>true,'post_action'=>null));return $behaviour;
        }
        /* Local group refresh also works after a long visit to the card. It never
           fetches metadata or changes the background, even after the initial poll. */
        if(!$s||($token&&cbml_get($s,'token')!==$token)||self::parentURL($s['input'])!==$parent)return $behaviour;
        $cid=cbml_get($s,'cid');if(!$cid)return $behaviour;$a=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$cid);if(!$a->card)return $behaviour;
        $a->card=CbmlA2Extra::enrichCard($a->data,$a->card,false);$nodes=self::readyHeader($a);foreach($nodes as&$node){$node['geom_def']['align_def']['x']-=96;$node['geom_def']['align_def']['y']-=25;}unset($node);
        $changes=array();foreach(self::groups($nodes)as$name=>$items){$hash=sha1(json_encode($items));if(cbml_get(cbml_get($s,'groups',array()),$name)!==$hash){$s['groups'][$name]=$hash;$changes[]=array('id'=>'duplex_live_'.$name,'children'=>array(self::groupPanel($items,$selected.':'.$name)),'transition'=>'none');}}
        if($changes){CbmlStore::write($data.'/browse.json',$s);return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>$changes,'post_action'=>$behaviour));}
        return $behaviour;
    }
    static function rememberRows($value,$parent){
        $ids=array();self::collectIds($value,$ids);if(!$ids)return;
        $path=DuplexNative::data().'/browse-neighbors-'.sha1($parent).'.json';$old=CbmlStore::read($path);if(!is_array($old))$old=array();$all=array_values(array_unique(array_merge($old,array_keys($ids))));if($old!==$all)CbmlStore::write($path,$all);
    }
    static function collectIds($value,&$ids){
        if(is_object($value))$value=DuplexNative::plain($value);if(!is_array($value))return;
        if(isset($value['id'])&&is_string($value['id'])&&strpos($value['id'],'icon:')===0){list($type,$mid)=RowsScreenCommon::parse_item_id($value['id']);if($type==='movie'&&$mid)$ids[$mid]=true;}
        foreach($value as$v)if(is_array($v)||is_object($v))self::collectIds($v,$ids);
    }
    static function neighbors($mid,$parent){
        $rows=CbmlStore::read(DuplexNative::data().'/browse-neighbors-'.sha1($parent).'.json');if(!is_array($rows))return;$i=array_search($mid,$rows,true);if($i===false)return;
        $queue=array();$cache=DunemdbCache::get_instance();foreach(array(1,-1,2,-2)as$step){$id=cbml_get($rows,$i+$step);$m=$id?$cache->get_short_movie($id):null;if(!$m)continue;list($d,$meta)=DuplexNative::record($m);$queue[]=array('d'=>$d,'meta'=>$meta);}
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
