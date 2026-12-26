<?php
/* Keep Dune's favorites and watch-history as the single source of truth. */
class DuplexMarks {
    static function favorite($a){
        if(!class_exists('Favorites',false))return false;
        Favorites::ensure_loaded();
        return $a->pid?Favorites::person_is_favorite($a->pid):Favorites::movie_is_favorite($a->mid);
    }
    static function repaint($a){
        if($a->pid)return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'page','children'=>$a->draw(),'transition'=>'none')),'sel_state'=>$a->serialState()));
        return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'buttons','children'=>$a->buttonNodes(),'transition'=>'none')),'sel_state'=>$a->serialState()));
    }
    static function input($in){
        $a=CbmlA2::restore(DuplexNative::data(),DuplexNative::SCOPE,cbml_get($in,'card',''),$in);
        if(cbml_get($in,'control_id')==='favorite_done'){
            if(class_exists('Favorites',false))Favorites::reload();
            return self::repaint($a);
        }
        $type=$a->pid?'person':'movie';$id=$a->pid?$a->pid:$a->mid;
        if($a->pid&&$a->person&&class_exists('MdbPerson',false)){
            $cache=DunemdbCache::get_instance();
            if(!isset($cache->person_by_id[$id])){$p=new MdbPerson(true,$id);$p->name=$a->person['name'];$p->photo_url=$a->person['photo'];$p->birthday=null;$p->motherlang='';$cache->person_by_id[$id]=$p;}
        }
        $after=cbml_input('favorite_done',array('card'=>$a->url,'parent_sel_state'=>$a->serialState()));
        $helper=MainHelper::$movie_helper;
        $remove=self::favorite($a);
        if($type==='person')$action=$remove?$helper->remove_favorite_person($id,$after):$helper->add_favorite_person($id,$after);
        else $action=$remove?$helper->remove_favorite_movie($id,$after):$helper->add_favorite_movie($id,$after);
        if(class_exists('UiDirty',false))UiDirty::add_to_epfs_state(UiDirty::mc_flags()|UiDirty::mdb_flags());
        return $action?self::postAction($action,$after):$after;
    }
    static function postAction($action,$after){
        if(!is_array($action))return $action;
        if(cbml_get(cbml_get($action,'params',array()),'control_id')==='add_special_favorite')$action['params']['post_update_action']=json_encode($after);
        foreach($action as$k=>$v)if(is_array($v))$action[$k]=self::postAction($v,$after);return $action;
    }
}
