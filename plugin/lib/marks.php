<?php
/* Keep Dune's favorites and watch-history as the single source of truth. */
class DuplexMarks {
    static function favorite($a){
        if(!class_exists('Favorites',false))return false;
        Favorites::ensure_loaded();
        return $a->pid?Favorites::person_is_favorite($a->pid):Favorites::movie_is_favorite($a->mid);
    }
    static function repaint($a,$favorite=null,$watched=null){
        if($a->pid){$n=$a->personButton(2,!$a->pos[0]&&$a->pos[1]===0,0,0,$favorite);$change=array('id'=>'person_button_2','children'=>$n['specific_def']['children'],'transition'=>'none');}
        else $change=array('id'=>'buttons','children'=>$a->buttonNodes($favorite,$watched),'transition'=>'none');
        return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array($change),'sel_state'=>$a->serialState()));
    }
    static function dirty(){CbmlStore::write(DuplexNative::data().'/marks-dirty101.json',true);}
    static function flush(){
        $p=DuplexNative::data().'/marks-dirty101.json';if(!is_file($p))return;
        if(class_exists('UiDirty',false))UiDirty::add_to_epfs_state(UiDirty::mc_flags()|UiDirty::mdb_flags());@unlink($p);
    }
    static function toggleWatched($a){$on=!$a->watched();self::dirty();return CbmlA2Load::chain(array(self::repaint($a,null,$on),a2_action('update_watched_marks',array('movie_ids'=>array($a->mid),'watched'=>$on,'post_action'=>a2_key('marked'.($on?1:0),$a->url)))));}
    static function toggleFavorite($a){
        $id=$a->pid?$a->pid:$a->mid;$remove=self::favorite($a);$after=cbml_input('favorite_done',array('card'=>$a->url,'parent_sel_state'=>$a->serialState()));
        $helper=MainHelper::$movie_helper;self::dirty();
        if(!$a->pid&&!$remove&&!is_file(rtrim(getenv('FS_PREFIX'),'/').'/config/fav_movie_to_root_folder')&&method_exists('Favorites','add_movie')){
            $movie=DunemdbCache::get_instance()->get_short_movie($id);if($movie){/* The stock GUI creates @Movies only after this callback. Prepare its data directory before the canonical writer. */
                if(defined('Favorites::MOVIES_DIR'))@mkdir(Favorites::MOVIES_DIR,0755,true);
                Favorites::add_movie($movie,false);$paint=self::repaint($a,true);if(count(Favorites::$fav_movies)===1)return CbmlA2Load::chain(array($paint,ActionFactory::update_special_favorite_folder('@Movies',false,$after)));return $paint;}
        }
        if($a->pid&&$a->person&&class_exists('MdbPerson',false)){$cache=DunemdbCache::get_instance();if(!isset($cache->person_by_id[$id])){$p=new MdbPerson(true,$id);$p->name=$a->person['name'];$p->photo_url=$a->person['photo'];$p->birthday=null;$p->motherlang='';$cache->person_by_id[$id]=$p;}}
        $action=$a->pid?($remove?$helper->remove_favorite_person($id,$after):$helper->add_favorite_person($id,$after)):($remove?$helper->remove_favorite_movie($id,$after):$helper->add_favorite_movie($id,$after));
        if(!$remove)$action=self::localIcons($action,$a);
        return CbmlA2Load::chain(array(self::repaint($a,!$remove),$action?self::postAction($action,$after):$after));
    }
    static function localIcons($action,$a){
        if(!is_array($action))return $action;
        foreach($action as$k=>$v){if($k==='icon_url'&&is_string($v)){$url=$a->pid?cbml_get($a->person,'photo',''):cbml_get($a->card,'poster','');$local='';if(preg_match('~[?&]i=([a-f0-9]{40})~',$url,$m)){$f=$a->data.'/../images/'.$m[1].'.png';if(is_file($f))$local='file://'.$f;}if($local===''&&class_exists('CbmlA2Images',false)){$f=CbmlA2Images::source($url,false);if(is_string($f)&&is_file($f))$local='file://'.$f;}$action[$k]=$local!==''?$local:'plugin_file://%duplex%/icons/plugin.png';}elseif(is_array($v))$action[$k]=self::localIcons($v,$a);}return $action;
    }
    static function input($in){
        $a=CbmlA2::restore(DuplexNative::data(),DuplexNative::SCOPE,cbml_get($in,'card',''),$in);
        if(cbml_get($in,'control_id')==='favorite_done'){
            if(class_exists('Favorites',false))Favorites::reload();
            return self::repaint($a);
        }
        return self::toggleFavorite($a);
    }
    static function postAction($action,$after){
        if(!is_array($action))return $action;
        if(cbml_get(cbml_get($action,'params',array()),'control_id')==='add_special_favorite')$action['params']['post_update_action']=json_encode($after);
        foreach($action as$k=>$v)if(is_array($v))$action[$k]=self::postAction($v,$after);return $action;
    }
}
