<?php
/* This guard executes before the generated main_plugin.php, including after a
   firmware update or removal of Duplex. Never patch out firmware verification. */
class DuplexEarly {
    static function allowed($base,$overlay,$plugin){
        $data=$base.'/flashdata/plugins_data/duplex';
        $state=@json_decode(@file_get_contents($data.'/state.json'),true);
        if(!is_array($state)||empty($state['enabled'])||empty($state['integration']))return false;
        $manifest=@json_decode(@file_get_contents($overlay.'/.duplex-owner.json'),true);
        if(!is_array($manifest)||!isset($manifest['owner'])||$manifest['owner']!=='duplex'||!isset($manifest['integration'])||$manifest['integration']!==$state['integration'])return false;
        if(!isset($manifest['abi'])||$manifest['abi']!==1)return false;
        foreach(isset($manifest['firmware'])?$manifest['firmware']:array()as$name=>$hash){
            if(strpos($name,'..')!==false||substr($name,0,1)==='/'||@hash_file('sha256',$base.'/firmware_ext/plugins/shell_ext/'.$name)!==$hash)return false;
        }
        foreach(array('main.php','main_plugin.php')as$name){
            if(!isset($manifest['firmware'][$name])||@hash_file('sha256',$base.'/firmware_ext/plugins/shell_ext/'.$name)!==$manifest['firmware'][$name])return false;
            if(!isset($manifest['files'][$name])||@hash_file('sha256',$overlay.'/'.$name)!==$manifest['files'][$name])return false;
        }
        return is_file($plugin.'/lib/runtime.php')&&is_file($plugin.'/lib/ui_bootstrap.php');
    }
}
