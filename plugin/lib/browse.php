<?php
class DuplexBrowse {
    static function movieList($plugin,$url){
        $u=MediaURL::decode($url);$id=HD::get($u,'screen_id','');
        if(in_array($id,array('embedded_tv','tv','channels','epg','radio','music'),true))return false;
        $s=$plugin->get_screen_by_url($u);return $s instanceof MovieListScreen||$s instanceof GenreRowsScreen;
    }
    static function covers($value,$poster=false){
        if(!is_array($value))return $value;
        /* Returned movie lists only. Do not mask focus, logos, stickers or TV icons. */
        $id=cbml_get($value,'id','');$url=cbml_get($value,'media_url','');$movie=$poster||(is_string($id)&&strpos($id,'icon:')===0);
        if(is_string($url)&&$url!==''){$u=json_decode($url,true);$movie=$movie||cbml_get($u,'screen_id')==='movie';}
        if($movie)foreach(array('icon_url','icon_path')as$k)if(!empty($value[$k])){
            $source=$value[$k];if(strpos($source,'plugin_file://icons/')===0)$source=str_replace('plugin_file://icons/','plugin_file://%shell_ext%/icons/',$source);
            $masked=CbmlA2Images::url($source,240,360,16,'cover');if($masked)$value[$k]=$masked;
        }
        foreach($value as$k=>$v)if(is_array($v))$value[$k]=self::covers($v,$movie&&$k==='view_item_params');
        return $value;
    }
    static function info($action,$input,$plugin=null,$poll=true){
        if(!is_array($action))return $action;
        if(cbml_get($action,'handler_string_id')==='composite'){
            foreach($action['data']['actions']as$k=>$a)$action['data']['actions'][$k]=self::info($a,$input,$plugin,$poll);return $action;
        }
        if(cbml_get($action,'handler_string_id')!=='update_rows_info')return $action;
        $id=cbml_get($input,'item_id',cbml_get($input,'selected_item_id',''));
        list($type,$mid)=RowsScreenCommon::parse_item_id($id);if($type!=='movie'||!$mid)return $action;
        $cache=DunemdbCache::get_instance();$m=DuplexNative::get($cache->movie_by_id,$mid);if(!$m)return $action;
        list($d,$meta)=DuplexNative::record($m);$data=DuplexNative::data();$scope=DuplexNative::SCOPE;
        $a=CbmlA2::restore($data,$scope,'a2v19:'.$d['id']);
        if(!$a->card){$a->buildCard($d,$meta,null,true,false);$a->card['is_series']=CbmlMetadata::isSeries($d);CbmlStore::write($a->path,$a->card);}
        if($poll)CbmlA2Banner::schedule($data,$scope,$d,$meta);
        $nodes=$a->headerNodes();
        /* Native pane is at (96,25); use the exact same header geometry as the card. */
        foreach($nodes as&$node){$node['geom_def']['align_def']['x']-=96;$node['geom_def']['align_def']['y']-=25;}unset($node);
        $info=&$action['data']['info'];$info['info_defs']=$nodes;
        $bg=cbml_get($a->card,'bg',array());$info['bg_url']=$bg?$bg[$a->pref[0]%count($bg)]:null;
        $info['nl_bg_url']=null;$info['mask_url']='plugin_file://%duplex%/a2/shade.png';$info['bg_poster_mode']=false;
        if($plugin){
            $parent=cbml_get($input,'parent_media_url','');$u=MediaURL::decode($parent);$cookies=$plugin->get_plugin_cookies();$screen=$plugin->get_screen_by_url($u);$actions=$screen->get_action_map($u,$cookies);
            $token=substr(sha1($id.$parent),0,20);$state=CbmlStore::read($data.'/browse.json');
            if($poll){$state=array('token'=>$token,'input'=>$input,'original'=>$action,'until'=>microtime(true)+20);CbmlStore::write($data.'/browse.json',$state);}
            $running=cbml_get($state,'until',0)>microtime(true);
            if($running)$actions['timer']=cbml_input('browse_tick',array('token'=>$token));
            $action['data']['post_action']=a2_action('change_behaviour',array('actions'=>$actions,'timer'=>$running?array('delay_ms'=>850):null));
        }
        return $action;
    }
    static function tick($plugin,$token){
        $s=CbmlStore::read(DuplexNative::data().'/browse.json');if(!$s||cbml_get($s,'token')!==$token)return null;
        return self::info($s['original'],$s['input'],$plugin,false);
    }
}
