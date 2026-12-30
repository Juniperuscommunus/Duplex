<?php
/* Local entry points for indexed network roots. NAS contents and credentials stay
   with the native collection. The journal only owns the visibility lines it adds. */
class DuplexFolderLinks {
    const START='<!-- DUPLEX_FOLDER_LINKS_V1 -->';
    const END='<!-- /DUPLEX_FOLDER_LINKS_V1 -->';
    static function journal($p){return $p->data.'/folder-links.json';}
    static function config($p){return $p->base.'/config/lcfg_sources.txt';}
    static function attrs($text){
        $out=array();preg_match_all('~([a-zA-Z_][a-zA-Z0-9_]*)\s*=\s*([\x22\x27])(.*?)\2~s',$text,$m,PREG_SET_ORDER);
        foreach($m as$a)$out[$a[1]]=html_entity_decode(str_replace('&apos;',"'",$a[3]),ENT_QUOTES,'UTF-8');return $out;
    }
    static function discover($p){
        $network=array();foreach((array)@file($p->base.'/config/network_folders.properties',FILE_IGNORE_NEW_LINES)as$l)
            if(preg_match('/^\s*(id|name|type)\.([0-9]+)\s*=\s*(.*?)\s*$/u',$l,$m))$network[$m[2]][$m[1]]=$m[3];
        $byId=array();foreach($network as$n)if(isset($n['id'],$n['name'],$n['type'])&&preg_match('/^[A-Za-z0-9_.-]{1,80}$/D',$n['id'])&&in_array($n['type'],array('0','1'),true))$byId[$n['id']]=$n;
        $xml=(string)@file_get_contents($p->base.'/config/movie_index_config.xml');$out=array();$seen=array();preg_match_all('~<folder\b([^>]*)>~s',$xml,$m);
        foreach($m[1]as$tag){$a=self::attrs($tag);$id=duplex_get($a,'id','');$source=duplex_get($a,'source_id','');
            if(!ctype_digit($id)||strlen($id)>10||duplex_get($a,'path')!=='/'||!preg_match('~^network_folder_id://([A-Za-z0-9_.-]+)$~D',$source,$s)||!isset($byId[$s[1]]))continue;
            if(isset($seen[$s[1]]))continue;$seen[$s[1]]=true;
            $n=$byId[$s[1]];$out[$id]=array('folder_id'=>$id,'caption'=>$n['name'],'native_id'=>($n['type']==='0'?'smb://':'nfs://').$s[1]);
        }return $out;
    }
    static function write($path,$text){
        if(is_link($path))throw new Exception('Служебный файл папок является сторонней ссылкой.');
        if(is_file($path)&&(string)file_get_contents($path)===$text)return;
        if(!is_dir(dirname($path)))@mkdir(dirname($path),0700,true);$mode=is_file($path)?fileperms($path)&0777:0644;
        $tmp=tempnam(dirname($path),'.duplex-folder-');if(!$tmp||file_put_contents($tmp,$text)!==strlen($text)||!chmod($tmp,$mode)||!rename($tmp,$path))throw new Exception('Не удалось подготовить оформление сетевых папок.');
    }
    static function baseManifest($xml){
        $a=substr_count($xml,self::START);$b=substr_count($xml,self::END);if(!$a&&!$b)return $xml;
        if($a!==1||$b!==1)throw new Exception('Повреждена разметка точек входа DuPlex.');
        return preg_replace('~\n?'.preg_quote(self::START,'~').'.*?'.preg_quote(self::END,'~').'\n?~s','',$xml);
    }
    static function baseConfig($text,$j){
        if(duplex_get($j,'owner')!=='duplex')return $text;
        if($text===duplex_get($j,'applied_config'))return (string)duplex_get($j,'original_config','');
        foreach(duplex_get($j,'added_hides',array())as$id)if(preg_match('~^(smb|nfs)://[A-Za-z0-9_.-]+$~D',$id))$text=preg_replace('~^-'.preg_quote($id,'~').'\r?\n?~m','',$text);
        return $text;
    }
    static function hidden($text,$id){return (bool)preg_match('~^-'.preg_quote($id,'~').'\s*$~m',$text);}
    static function entries($roots){
        $out='';foreach($roots as$r){$id=$r['folder_id'];$name=htmlspecialchars($r['caption'],ENT_QUOTES,'UTF-8');
            $params='<handler_id>duplex</handler_id><folder_id>'.$id.'</folder_id>';
            $out.='<entry_point><parent_media_url>root://sources</parent_media_url><media_url>linked_folder_'.$id.'</media_url><caption>'.$name.'</caption>'.
                '<icon_url>plugin_file://icons/cover-transparent.png</icon_url><badge_icon_url>plugin_file://icons/plugin.png</badge_icon_url><override_default_badge>yes</override_default_badge><show_by_default>yes</show_by_default>'.
                '<actions><key_enter><type>plugin_handle_user_input</type><params>'.$params.'<control_id>linked_folder</control_id></params></key_enter></actions>'.
                '<popup_menu><menu_items><menu_item><caption>Открыть в файловом браузере</caption><action><type>plugin_handle_user_input</type><params>'.$params.'<control_id>linked_files</control_id></params></action></menu_item></menu_items></popup_menu></entry_point>';
        }return $out;
    }
    static function sync($p){
        $path=self::journal($p);$old=DuplexStore::read($path,array());$cfg=self::config($p);$exists=is_file($cfg);$current=(string)@file_get_contents($cfg);$plain=self::baseConfig($current,$old);
        $roots=array();foreach(self::discover($p)as$id=>$r)if(!self::hidden($plain,$r['native_id']))$roots[$id]=$r;
        if(!$roots){self::restore($p);return false;}
        $mf=$p->plugin.'/dune_plugin.xml';$xml=self::baseManifest((string)@file_get_contents($mf));
        if(substr_count($xml,'</entry_points>')!==1)throw new Exception('Не найден раздел точек входа DuPlex.');
        $next=str_replace('</entry_points>',"\n".self::START.self::entries($roots).self::END."\n</entry_points>",$xml);
        $hides=array();$after=$plain;foreach($roots as$r){$hides[]=$r['native_id'];$after.=($after!==''&&substr($after,-1)!=="\n"?"\n":'').'-'.$r['native_id']."\n";}
        $originalExists=duplex_get($old,'owner')==='duplex'&&$current===duplex_get($old,'applied_config')?(bool)duplex_get($old,'original_exists'):$exists;
        $j=array('owner'=>'duplex','roots'=>$roots,'added_hides'=>$hides,'original_exists'=>$originalExists,'original_config'=>$plain,'applied_config'=>$after);
        /* Journal before hiding; publish replacements before hiding originals. */
        $prepared=$j;$prepared['added_hides']=array_values(array_unique(array_merge(duplex_get($old,'added_hides',array()),$hides)));DuplexStore::write($path,$prepared);
        try{self::write($mf,$next);self::write($cfg,$after);DuplexStore::write($path,$j);}catch(Exception $e){self::restore($p);throw $e;}
        return $current!==$after;
    }
    static function restore($p){
        $j=DuplexStore::read(self::journal($p),array());$cfg=self::config($p);
        if(duplex_get($j,'owner')==='duplex'){
            $current=(string)@file_get_contents($cfg);$plain=self::baseConfig($current,$j);
            if($current!==$plain){if(!duplex_get($j,'original_exists')&&$plain===''){if(is_file($cfg)&&!unlink($cfg))throw new Exception('Не удалось восстановить список сетевых папок.');}else self::write($cfg,$plain);}
        }
        $mf=$p->plugin.'/dune_plugin.xml';if(is_file($mf)){$xml=(string)file_get_contents($mf);$plain=self::baseManifest($xml);if($plain!==$xml)self::write($mf,$plain);}
        if(duplex_get($j,'owner')==='duplex')@unlink(self::journal($p));
    }
    static function entry($base,$id){$j=DuplexStore::read($base.'/flashdata/plugins_data/duplex/folder-links.json',array());return duplex_get(duplex_get($j,'roots',array()),(string)$id);}
    static function context($parent,$root){
        $u=json_decode($parent,true);$id=duplex_get($u,'folder_id');if(duplex_get($u,'filter')!=='folder'||!self::entry(rtrim(getenv('FS_PREFIX'),'/'),$id))return false;
        return in_array($root,array('','sources','root:sources','section:sources','root://sources'),true)||$root==='plugin:duplex:linked_folder_'.$id;
    }
    static function prepareRange($base,$url,$screen){
        $u=json_decode($url,true);
        if(duplex_get($u,'screen_id')==='genre_movies'&&duplex_get($u,'filter')==='folder'&&self::entry($base,duplex_get($u,'folder_id'))&&is_callable(array($screen,'reset_list_cache')))
            $screen->reset_list_cache();
    }
    static function open($p,$id,$files=false){
        $r=self::entry($p->base,$id);$s=DuplexStore::read($p->data.'/state.json',array());if(!$r||empty($s['enabled']))return cbml_message('Перезапустите интерфейс после изменения настроек DuPlex.');
        if($files){$a=cbml_input('linked_files',array('folder_id'=>$r['folder_id']));$a['plugin_name']='shell_ext';return $a;}
        /* GenreRows adds global history/new/tag rows even with a folder filter.
           GenreMovies applies the folder to the complete movie range. */
        $a=cbml_open(json_encode(array('screen_id'=>'genre_movies','filter'=>'folder','folder_id'=>$r['folder_id'],'genre_id'=>'__all_genres__','series'=>-1)),$r['caption']);$a['plugin_name']='shell_ext';$a['data']['keep_osd_context']=false;return $a;
    }
}
