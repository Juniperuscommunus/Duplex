<?php
/* One history target drives both the caption and the native launch. */
class DuplexPlayback {
    static function history($mid){
        if(!class_exists('WatchHistory',false))return array();
        $h=WatchHistory::get_instance();$h->ensure_loaded();return (array)$h->get_movie_episode_items($mid);
    }
    static function clock($seconds){$s=max(0,(int)$seconds);return $s>=3600?sprintf('%d:%02d:%02d',floor($s/3600),floor($s/60)%60,$s%60):sprintf('%d:%02d',floor($s/60),$s%60);}
    static function target($card,$history,$season=-1,$episode=-1){
        $explicit=$episode>=0;$series=!empty($card['is_series']);$wh=cbml_get($history,$explicit?$season.'x'.$episode:'all');
        $sourceHistory=$wh;$pos=max(0,(int)DuplexNative::get($wh,'pos',0));$len=max(0,(int)DuplexNative::get($wh,'len',0));
        $s=$explicit?(int)$season:(int)DuplexNative::get($wh,'s',-1);$e=$explicit?(int)$episode:(int)DuplexNative::get($wh,'e',-1);
        $restart=$len>0&&$pos/$len>.98;$advanced=false;$initial=$series&&!$explicit&&$e<0;
        if($series&&$restart&&!$explicit&&$e>=0){
            $pairs=array();foreach(cbml_get($card,'seasons',array())as$sn)foreach(cbml_get($sn,'episodes',array())as$ep){
                $ns=(int)cbml_get($sn,'number',-1);$ne=(int)cbml_get($ep,'number',-1);
                /* Specials never interrupt the ordinary season sequence. */
                if($ns<0||$ne<0||($s>0&&$ns===0))continue;$pairs[$ns.'x'.$ne]=array($ns,$ne);
            }
            usort($pairs,function($a,$b){return $a[0]===$b[0]?$a[1]-$b[1]:$a[0]-$b[0];});
            foreach($pairs as$p)if($p[0]>$s||($p[0]===$s&&$p[1]>$e)){$s=$p[0];$e=$p[1];$advanced=true;break;}
        }
        /* No history is a concrete start target, never the native season picker. */
        if($series&&!$explicit&&$e<0){
            $first=null;foreach(cbml_get($card,'seasons',array())as$sn){
                $ns=(int)cbml_get($sn,'number',-1);if($ns<=0)continue;
                foreach(cbml_get($sn,'episodes',array())as$ep){$ne=(int)cbml_get($ep,'number',-1);if($ne<1)continue;
                    if($first===null||$ns<$first[0]||($ns===$first[0]&&$ne<$first[1]))$first=array($ns,$ne);
                }
            }
            if($first!==null){$s=$first[0];$e=$first[1];$pos=0;}
        }
        if($restart)$pos=0;
        if($advanced)$wh=cbml_get($history,$s.'x'.$e);
        $caption='Просмотр';if($series&&$e>=0&&($pos>0||$advanced))$caption.=' S'.($s<0?1:$s).':E'.$e;
        if($pos>0)$caption.=' с '.self::clock($pos);
        return array('season'=>($series||$explicit)?$s:-1,'episode'=>($series||$explicit)?$e:-1,'position'=>$pos,'restart'=>$restart,'advanced'=>$advanced,'initial'=>$initial,'history'=>$wh,'source_history'=>$sourceHistory,'caption'=>$caption);
    }
    static function forCard($a,$season=-1,$episode=-1){return self::target($a->card,self::history($a->mid),$season,$episode);}
    static function caption($a){$t=self::forCard($a);return $t['caption'];}
    static function sourceStart($files,$online=false,$supplier=null){
        $seasons=(array)$files->get_seasons($online,$supplier);sort($seasons,SORT_NUMERIC);
        foreach($seasons as$s){if((int)$s<=0)continue;$eps=(array)$files->get_season_episodes($s,$online,$supplier);$numbers=array_keys($eps);sort($numbers,SORT_NUMERIC);
            foreach($numbers as$e)if((int)$e>0)return array((int)$s,(int)$e);
        }
        /* Some suppliers expose episodes without a season index. */
        if(!$seasons){$eps=(array)$files->get_season_episodes(-1,$online,$supplier);$numbers=array_keys($eps);sort($numbers,SORT_NUMERIC);foreach($numbers as$e)if((int)$e>0)return array(-1,(int)$e);}
        return null;
    }
    static function knownChoice($action,$target){
        $wh=cbml_get($target,'source_history');if(!$wh||!method_exists('WatchHistory','whi_sup_id')||($target['position']<=0&&!$target['restart']))return null;
        return self::findChoice($action,WatchHistory::whi_sup_id($wh));
    }
    static function findChoice($action,$supplier){
        if(!is_array($action)||!$supplier)return null;$p=cbml_get($action,'params',array());$control=cbml_get($p,'control_id');
        if(cbml_get($action,'handler_string_id')==='plugin_handle_user_input'&&(($supplier==='[local]'&&$control==='play_local')||($control==='play_online'&&cbml_get($p,'sup_id')===$supplier))){$action['params']['need_close_dialog']=0;return $action;}
        foreach($action as$v)if(is_array($v)){$found=self::findChoice($v,$supplier);if($found)return $found;}return null;
    }
    static function applyChoice($action,$target){
        if(!is_array($action))return $action;
        if(cbml_get($action,'handler_string_id')==='plugin_handle_user_input'&&isset($action['params'])&&in_array(cbml_get($action['params'],'control_id'),array('play_local','play_online'),true)){
            $action['params']['s']=$target['season'];$action['params']['e']=$target['episode'];$action['params']['play_default_directly']=1;
            $action['params']['duplex_resume']=json_encode(array('position'=>$target['position'],'restart'=>$target['restart'],'advanced'=>$target['advanced'],'initial'=>!empty($target['initial'])));
        }
        foreach($action as$k=>$v)if(is_array($v))$action[$k]=self::applyChoice($v,$target);return $action;
    }
    static function decorate($action,$target){
        if(!is_array($action))return $action;$id=cbml_get($action,'handler_string_id');
        if($id==='launch_media_url'){
            if(!isset($action['data']['params']))$action['data']['params']=array();
            $restart=!empty($target['restart'])||!empty($target['advanced']);
            if($restart){unset($action['data']['params']['play__continue_mode']);$action['data']['params']['play__skip_resume']=1;}
            elseif(cbml_get($target,'position',0)>0)$action['data']['params']['play__continue_mode']=1;
        }
        if($id==='plugin_handle_user_input'&&cbml_get($action,'plugin_name','shell_ext')==='shell_ext'&&isset($action['params'])){
            $action['params']['duplex_resume']=json_encode($target);
        }
        /* Supplier callbacks are JSON strings, outside the ordinary action tree.
         * Carry the launch intent across discovery, including future suppliers.
         * Do not change the supplier's own namespace or identifiers. */
        if(isset($action['params']['callback_action'])&&is_string($action['params']['callback_action'])){
            $cb=json_decode($action['params']['callback_action'],true);
            if(is_array($cb))$action['params']['callback_action']=json_encode(self::decorate(self::applyChoice($cb,$target),$target));
        }
        foreach($action as$k=>$v)if(is_array($v))$action[$k]=self::decorate($v,$target);return $action;
    }
}
