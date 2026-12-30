<?php
require_once dirname(__FILE__).'/storage.php';
function cbml_get($a,$k,$d=null){return is_array($a)&&isset($a[$k])?$a[$k]:$d;}
function cbml_action($id,$data=null,$params=null){$a=array('handler_string_id'=>$id,'data'=>$data,'params'=>$params);if($id!=='close_dialog_and_run')$a['plugin_name']=defined('DUPLEX_UI_HOST')?DUPLEX_UI_HOST:'duplex';return $a;}
function cbml_input($id,$params=array()){return cbml_action('plugin_handle_user_input',array('operation_timeout'=>in_array($id,array('enable','disable','reset'),true)?120000:30000),array_merge(array('handler_id'=>'duplex','control_id'=>$id),$params));}
function cbml_open($url,$caption){return cbml_action('plugin_open_folder',array('media_url'=>$url,'caption'=>$caption));}
function cbml_label($text){return array('name'=>'','title'=>null,'kind'=>'label','specific_def'=>array('caption'=>$text),'params'=>null);}
function cbml_labels($text,$limit=52){
    $out=array();foreach(explode("\n",$text)as$paragraph){$line='';foreach(preg_split('/\s+/u',$paragraph)as$word){
        preg_match_all('/./us',$line.($line?' ':'').$word,$chars);if($line&&count($chars[0])>$limit){$out[]=cbml_label($line);$line='';}$line.=($line?' ':'').$word;
    }$out[]=cbml_label($line);}return $out;
}
function cbml_button($id,$text,$action){return array('name'=>$id,'title'=>null,'kind'=>'button','specific_def'=>array('caption'=>$text,'width'=>1000,'push_action'=>$action),'params'=>array('button_caption_centered'=>true));}
function cbml_message($text){$defs=cbml_labels($text);$n=count($defs);$defs[]=cbml_button('close','OK',cbml_action('close_dialog_and_run',array('post_action'=>null)));return cbml_action('show_dialog',array('title'=>'DuPlex','defs'=>$defs,'close_by_return'=>true,'initial_sel_ndx'=>$n,'preferred_width'=>1200));}
class CbmlMenu {
    const PLUGIN='duplex';
    static function assertMutable($path){
        $p=str_replace('\\','/',(string)$path);
        if(strpos('/'.$p.'/','/../')!==false||strpos($p,"\0")!==false||preg_match('~(?:^|/)(?:firmware|firmware_ext|system)(?:/|$)~',$p))throw new Exception('READ_ONLY_PATH');
        if(defined('DUPLEX_REQUIRE_ENABLED')&&DUPLEX_REQUIRE_ENABLED){
            $s=DuplexStore::read(rtrim(getenv('FS_PREFIX'),'/').'/flashdata/plugins_data/duplex/state.json');
            if(empty($s['enabled']))throw new Exception('DUPLEX_DISABLED');
        }
    }
}
