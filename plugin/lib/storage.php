<?php
function duplex_get($value,$key,$default=null){return is_array($value)&&array_key_exists($key,$value)?$value[$key]:$default;}
class DuplexStore {
    static function read($path,$default=null){$bytes=@file_get_contents($path);if($bytes===false)return $default;$value=json_decode($bytes,true);return json_last_error()===JSON_ERROR_NONE?$value:$default;}
    static function write($path,$value,$mode=0600){
        $dir=dirname($path);if(!is_dir($dir)&&!@mkdir($dir,0700,true))throw new Exception('Не удалось создать каталог данных.');
        $json=json_encode($value);if($json===false)throw new Exception('Не удалось сохранить данные.');
        $tmp=tempnam($dir,'.duplex-');if($tmp===false)throw new Exception('Не удалось создать временный файл.');
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,$mode)||!rename($tmp,$path)){@unlink($tmp);throw new Exception('Не удалось сохранить данные.');}
    }
}
class DuplexPaths {
    public $base,$firmware,$overlay,$data,$plugin;
    function __construct($base=null,$plugin=null){
        $this->base=rtrim($base===null?(string)getenv('FS_PREFIX'):$base,'/');
        $this->firmware=$this->base.'/firmware_ext/plugins/shell_ext';
        $this->overlay=$this->base.'/flashdata/plugins/shell_ext';
        $this->data=$this->base.'/flashdata/plugins_data/duplex';
        $this->plugin=$plugin===null?dirname(dirname(__FILE__)):$plugin;
    }
}
