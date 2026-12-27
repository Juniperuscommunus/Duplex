<?php
/* Keep Dune's favorites and watch-history as the single source of truth. */
class DuplexMarks {
    static function favorite($a){
        if($a->pid)return DuplexPeopleFavorites::has($a->pid);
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
        if($a->pid){$on=DuplexPeopleFavorites::toggle($a);self::dirty();$paint=self::repaint($a,$on);if($on&&!DuplexPeopleFavorites::linked()&&class_exists('ActionFactory',false))return CbmlA2Load::chain(array($paint,ActionFactory::add_to_favorites(DuplexPeopleFavorites::link(),DuplexPeopleFavorites::NAME,'file://'.DuplexPeopleFavorites::root().'/.folder.png',true,cbml_input('favorite_done',array('card'=>$a->url,'parent_sel_state'=>$a->serialState())),(object)array('badge_url'=>'plugin_file://%shell_ext%/icons/transparent.aai','icon_width'=>240,'icon_height'=>240))));return $paint;}
        $id=$a->pid?$a->pid:$a->mid;$remove=self::favorite($a);$after=cbml_input('favorite_done',array('card'=>$a->url,'parent_sel_state'=>$a->serialState()));
        $helper=MainHelper::$movie_helper;self::dirty();
        if(!$a->pid&&!$remove&&!is_file(rtrim(getenv('FS_PREFIX'),'/').'/config/fav_movie_to_root_folder')&&method_exists('Favorites','add_movie')){
            $movie=DunemdbCache::get_instance()->get_short_movie($id);if($movie){/* The stock GUI creates @Movies only after this callback. Prepare its data directory before the canonical writer. */
                if(defined('Favorites::MOVIES_DIR'))@mkdir(Favorites::MOVIES_DIR,0755,true);
                Favorites::add_movie($movie,false);$paint=self::repaint($a,true);if(count(Favorites::$fav_movies)===1)return CbmlA2Load::chain(array($paint,ActionFactory::update_special_favorite_folder('@Movies',false,$after)));return $paint;}
        }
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
            DuplexPeopleFavorites::fitFolderIcon();if(class_exists('Favorites',false))Favorites::reload();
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

/* Ordinary native Favorites folders: movie favorites retain their stock writer. */
class DuplexPeopleFavorites {
    const NAME='Избранные авторы и актеры';
    static function root(){return rtrim(getenv('FS_PREFIX'),'/').'/flashdata/duplex_people_favorites';}
    static function path($pid){if(!preg_match('/^[a-f0-9]{24}$/D',(string)$pid))throw new Exception('PERSON_ID');return self::root().'/duplex-'.$pid;}
    static function has($pid){$r=CbmlStore::read(self::path($pid).'/.duplex-person.json');return cbml_get($r,'person_id')===$pid;}
    static function writeText($path,$text){$tmp=$path.'.duplex-tmp';if(@file_put_contents($tmp,$text)===false||!@rename($tmp,$path))throw new Exception('FAVORITES_WRITE');@chmod($path,0644);}
    static function link(){return 'plugin_launcher://{name=shell_ext}{action_id=favorite_movies}{duplex_people=1}';}
    static function fitFolderIcon(){
        $base=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/main_screen_items';foreach((array)glob($base.'/*/dune_folder.txt')as$p){$txt=(string)@file_get_contents($p);if(strpos($txt,self::link())===false)continue;
            $txt=preg_replace('/^icon_fit_scale_factor\s*=.*$/m','icon_fit_scale_factor = 1.100000',$txt);if(strpos($txt,'icon_fit_scale_factor')===false)$txt.="icon_fit_scale_factor = 1.100000\n";self::writeText($p,$txt);}
    }
    static function items(){
        $items=array();foreach((array)glob(self::root().'/duplex-*/.duplex-person.json')as$p){$r=CbmlStore::read($p);$pid=cbml_get($r,'person_id','');if(!preg_match('/^[a-f0-9]{24}$/D',$pid))continue;
            $photo=dirname($p).'/photo.png';$profile=cbml_get($r,'profile',array());$url=is_file($photo)?'file://'.$photo:cbml_get($profile,'photo','');if(!$url)$url='plugin_file://%duplex%/a2/avatar-portrait.png';
            $masked=CbmlA2Images::url($url,240,360,16,'cover');$items[]=array('item_id'=>$pid,'media_url'=>cbml_get($r,'card',''),'caption'=>cbml_get($profile,'name','Персона'),'view_item_params'=>array('icon_path'=>$masked!==''?$masked:$url,'icon_fit_scale_factor'=>1));
        }return $items;
    }
    static function range(){return HD::create_regular_folder_range(self::items());}
    static function grid($index){
        $items=self::items();$count=count($items);$index=max(0,min(max(0,$count-1),(int)$index));$start=(int)floor($index/12)*12;$kids=array();
        foreach(array_slice($items,$start,12)as$i=>$item){$x=120+284*($i%6);$y=180+400*(int)floor($i/6);$photo=$item['view_item_params']['icon_path'];
            $kids[]=a2_node('image',$x,$y,200,300,array('url'=>$photo,'keep_aspect_ratio'=>true,'upscale_enabled'=>true,'load_failed_url'=>'plugin_file://%duplex%/a2/avatar-portrait.png'));
            if($start+$i===$index)$kids[]=CbmlA2Skin::frame($x,$y,200,300);
            $kids[]=a2_node('ttf_label',$x-30,$y+320,260,76,array('text'=>$item['caption'],'font_size'=>28,'text_color'=>$start+$i===$index?CbmlA2::ACCENT:'#FFE9ECF1','max_num_lines'=>2,'halign'=>1));
        }
        if(!$count)$kids[]=a2_node('ttf_label',120,300,1680,70,array('text'=>'Пока нет избранных персон','font_size'=>34,'text_color'=>'#FFBCC4CF'));
        $actions=array();foreach(array('left'=>-1,'right'=>1,'up'=>-6,'down'=>6,'page_up'=>-12,'page_down'=>12)as$key=>$step)$actions['key_'.$key]=cbml_input('people_move',array('index'=>max(0,min(max(0,$count-1),$index+$step))));
        if($count)$actions['key_enter']=cbml_input('people_open',array('person_id'=>$items[$index]['item_id'],'index'=>$index));
        $actions['key_return']=a2_action('close_and_run',array('post_action'=>null));return array($kids,$actions,$index);
    }
    static function view($index=0){
        list($kids,$actions,$index)=self::grid($index);
        $nodes=array(a2_node('image',0,0,1920,1080,array('url'=>GuiHelper::get_default_bg_url(),'keep_aspect_ratio'=>true,'upscale_enabled'=>true)),a2_node('ttf_label',120,66,1680,70,array('text'=>self::NAME,'font_size'=>44,'text_color'=>'#FFE9ECF1')),a2_node('panel',0,0,1920,1080,array('children'=>a2_lazy_images($kids)),'people_grid'));
        return array('view_kind'=>'view_gcomps','multiple_views_supported'=>false,'data'=>array('window_def'=>array('background_color'=>'#FF08111C','comp_defs'=>$nodes),'actions'=>$actions,'sel_state'=>(string)$index));
    }
    static function move($index){list($kids,$actions,$index)=self::grid($index);return CbmlA2Load::chain(array(a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'people_grid','children'=>a2_lazy_images($kids),'transition'=>'none')),'sel_state'=>(string)$index)),a2_action('change_behaviour',array('actions'=>$actions))));}
    static function linked(){
        $root=rtrim(getenv('FS_PREFIX'),'/').'/flashdata/main_screen_items';foreach((array)glob($root.'/*/dune_folder.txt')as$p){$txt=(string)@file_get_contents($p);if(strpos($txt,self::link())!==false)return true;}return false;
    }
    static function folder(){
        $dir=self::root();if(!is_dir($dir)&&!@mkdir($dir,0755,true))throw new Exception('FAVORITES_FOLDER');
        $source=dirname(dirname(__FILE__)).'/icons/people-favorites.png';
        if(!is_file($dir.'/.folder.png')&&!@copy($source,$dir.'/.folder.png'))throw new Exception('FAVORITES_ICON');
    }
    static function photo($a,$dir){
        $url=(string)cbml_get($a->person,'photo','');$source=CbmlA2Images::source($url,false);
        if(preg_match('~[?&]i=([a-f0-9]{40})~',$url,$m)&&is_file(CbmlA2Images::dir().'/'.$m[1].'.png'))$source=CbmlA2Images::dir().'/'.$m[1].'.png';
        $cached=CbmlA2Images::dir().'/source-'.sha1($source).'.bin';if(is_file($cached))$source=$cached;
        if(is_string($source)&&is_file($source)){if(!@copy($source,$dir.'/photo.png'))throw new Exception('FAVORITES_PHOTO');return 'photo.png';}
        /* The native folder loader can load public photos; no network request in the button callback. */
        if(preg_match('~^https?://[^\r\n]+$~D',$url))return $url;
        if(!@copy(dirname(dirname(__FILE__)).'/a2/avatar-portrait.png',$dir.'/photo.png'))throw new Exception('FAVORITES_PHOTO');return 'photo.png';
    }
    static function toggle($a){
        $dir=self::path($a->pid);
        if(self::has($a->pid)){foreach(array('dune_folder.txt','photo.png','.duplex-person.json','.duplex-person.json.lock')as$f)if(is_file($dir.'/'.$f))@unlink($dir.'/'.$f);@rmdir($dir);return false;}
        self::folder();if(is_dir($dir))throw new Exception('FAVORITES_CONFLICT');if(!@mkdir($dir,0755))throw new Exception('FAVORITES_FOLDER');
        $photo=self::photo($a,$dir);$name=str_replace(array("\r","\n"),' ',cbml_get($a->person,'name','Персона'));
        $url='plugin_launcher://{name=shell_ext}{action_id=person}{person_id='.$a->pid.'}';
        self::writeText($dir.'/dune_folder.txt',"media_url = ".$url."\nmedia_url_check = no\ncaption = ".$name."\nicon_path = ".$photo."\nitem_badge_icon_path = plugin_file://%shell_ext%/icons/transparent.aai\nitem_override_default_badge = yes\n");
        CbmlStore::write($dir.'/.duplex-person.json',array('person_id'=>$a->pid,'card'=>$a->url,'profile'=>$a->person,'entry'=>DuplexNative::entry($a->cid)));return true;
    }
    static function open($pid,$fromFolder=false,$index=0){
        $r=CbmlStore::read(self::path($pid).'/.duplex-person.json');if(cbml_get($r,'person_id')!==$pid)return null;
        $url=cbml_get($r,'card','');if(!preg_match('/^a2v19:([0-9]{1,12}):'.$pid.'(?::([012]))?$/D',$url,$m))return null;
        $job=(int)cbml_get($m,2,0);$e=cbml_get($r,'entry');if(!is_array($e)||empty($e['mid'])||empty($e['seed']))return null;
        $cid=DuplexNative::remember($e['mid'],$e['url'],$e['seed'],cbml_get($e,'meta',array()));$data=DuplexNative::data();$dir=$data.'/a2/'.DuplexNative::SCOPE;$url='a2v19:'.$cid.':'.$pid.':'.$job;
        $profilePath=$dir.'/'.($job===2?'writer-':($job?'director-':'actor-')).$pid.'.json';
        if(!is_file($profilePath)){$profile=$r['profile'];$photo=self::path($pid).'/photo.png';if(is_file($photo))$profile['photo']='file://'.$photo;
            foreach($profile['films']as&$film)if(!empty($film[2])){$mapped=DuplexNative::entry($film[2]);if(!$mapped||cbml_get($mapped,'mid')!==cbml_get($film,3))$film[2]=null;}unset($film);CbmlStore::write($profilePath,$profile);}
        if(!is_file($dir.'/'.$cid.'.json')){$a=new CbmlA2($data,DuplexNative::SCOPE,'a2v19:'.$cid);$d=$e['seed'];$d['id']=$cid;$a->buildCard($d,cbml_get($e,'meta',array()),DuplexNative::catalog(),true,false);CbmlStore::write($a->path,$a->card);}
        if($fromFolder)CbmlStore::write($data.'/people-origin.json',array('card'=>$url,'index'=>(int)$index));else @unlink($data.'/people-origin.json');
        return cbml_open($url,cbml_get(cbml_get($r,'profile',array()),'name','Персона'));
    }
}
