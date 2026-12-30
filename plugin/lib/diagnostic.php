<?php
/* Small, bounded diagnostic log. Never write URLs, keys, paths or filenames. */
class DuplexLog {
    const LIMIT=512000;
    static $path=null;
    static function usbRoots($mounts=null){
        if($mounts===null)$mounts=@file_get_contents('/proc/self/mountinfo');
        $out=array();
        foreach(explode("\n",(string)$mounts)as$line){
            $parts=explode(' ',$line);
            if(count($parts)<10||!preg_match('/^[0-9]+:[0-9]+$/D',$parts[2]))continue;
            $sys=@realpath('/sys/dev/block/'.$parts[2]);
            if(!$sys||stripos($sys,'/usb')===false)continue;
            $path=preg_replace_callback('/\\\\([0-7]{3})/',function($m){return chr(octdec($m[1]));},$parts[4]);
            if(!preg_match('~^/(?:storage|mnt/media_rw|tmp/mnt)/[^/]+$~D',$path))continue;
            if(preg_match('~^/storage/(?:emulated|self|legacy|primary)(?:/|$)~D',$path))continue;
            if(strpos($path,'/mnt/media_rw/')===0)$out[]='/storage/'.basename($path);
            $out[]=$path;
        }
        return array_values(array_unique($out));
    }
    static function storageRoots(){
        $base=rtrim((string)getenv('FS_PREFIX'),'/');
        return array_values(array_unique(array_merge(self::usbRoots(),array('/storage/emulated/0','/storage/self/primary','/mnt/sdcard',$base.'/flashdata'))));
    }
    static function prepareDir($root){
        if(!is_dir($root))return '';
        $dir=rtrim($root,'/').'/Duplex';
        if(is_link($dir))return '';
        /* Some mounts report unwritable although creating files succeeds. */
        if(!is_dir($dir)&&!@mkdir($dir,0755)&&!is_dir($dir))return '';
        return !is_link($dir.'/duplex.log')?$dir:'';
    }
    static function root(){
        foreach(self::storageRoots()as$root){$dir=self::prepareDir($root);if($dir!=='')return $dir;}
        return '';
    }
    static function safe($value){
        $value=trim((string)$value);
        if(preg_match('/^[a-f0-9]{24,}$/iD',$value))return 'unknown';return preg_match('/^[A-Za-z0-9_.+ -]{1,80}$/D',$value)?$value:'unknown';
    }
    static function title($value){
        $value=trim((string)$value);
        /* Titles make the selected movie identifiable; refuse paths and URLs. */
        if($value===''||preg_match('~[/\\\\@]~',$value)||preg_match('/\.(?:mkv|avi|mp4|m2ts|iso)$/iD',$value))return 'unknown';
        $value=preg_replace('/[\x00-\x1f\x7f"=]+/u',' ',$value);
        if(!is_string($value)||!preg_match('/^(.{1,100})/us',trim($value),$match))return 'unknown';
        return $match[1];
    }
    static function system(){
        $model='unknown';$firmware='unknown';
        if(class_exists('DuneSystem',false)&&isset(DuneSystem::$properties)){
            $p=DuneSystem::$properties;
            foreach(array('product_id','model','model_name')as$k)if(!empty($p[$k])){$model=self::safe($p[$k]);break;}
            foreach(array('firmware_version','fw_version')as$k)if(!empty($p[$k])){$firmware=self::safe($p[$k]);break;}
        }
        if($model==='unknown'&&is_file('/proc/device-tree/model'))$model=self::safe(str_replace("\0",'',substr((string)@file_get_contents('/proc/device-tree/model'),0,80)));
        if(is_executable('/system/bin/getprop')&&function_exists('exec')){
            if($model==='unknown'){$o=array();@exec('/system/bin/getprop ro.product.model 2>/dev/null',$o);if(!empty($o[0]))$model=self::safe($o[0]);}
            if($firmware==='unknown'){$o=array();@exec('/system/bin/getprop ro.build.display.id 2>/dev/null',$o);if(!empty($o[0]))$firmware=self::safe($o[0]);}
        }
        $version='unknown';$manifest=@file_get_contents(dirname(dirname(__FILE__)).'/dune_plugin.xml');
        if(is_string($manifest)&&preg_match('~<version>([0-9.]+)</version>~',$manifest,$match))$version=$match[1];
        return array('model'=>$model,'firmware'=>$firmware,'arch'=>self::safe(php_uname('m')),'version'=>$version);
    }
    static function writeAt($dir,$event,$attributes=array()){
        if(!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D',(string)$event)||!is_dir($dir)||is_link($dir.'/duplex.log'))return false;
        $clock=microtime(true);$seconds=(int)$clock;$ms=(int)(($clock-$seconds)*1000);
        $line=gmdate('Y-m-d\TH:i:s',$seconds).sprintf('.%03dZ',$ms).' '.$event;
        foreach(array('stage','reason','status','model','firmware','arch','version','trace','phase','origin','sent','scope')as$k)if(isset($attributes[$k]))$line.=' '.$k.'='.self::safe($attributes[$k]);
        if(isset($attributes['title']))$line.=' title="'.self::title($attributes['title']).'"';
        $line.="\n";
        /* Removable filesystems need not implement flock. Serialize through
           the local temporary filesystem instead of locking the USB file. */
        $lockPath=rtrim(sys_get_temp_dir(),'/\\').'/duplex-diagnostic.lock';
        if(is_link($lockPath))return false;
        $lock=@fopen($lockPath,'c+');if(!$lock)return false;
        $locked=false;for($i=0;$i<6;$i++){if(@flock($lock,LOCK_EX|LOCK_NB)){$locked=true;break;}usleep(10000);}
        if(!$locked){fclose($lock);return false;}
        $file=@fopen($dir.'/duplex.log','c+');
        if(!$file){flock($lock,LOCK_UN);fclose($lock);return false;}
        $stat=fstat($file);$size=isset($stat['size'])?(int)$stat['size']:self::LIMIT;
        $ok=false;
        if($size+strlen($line)>self::LIMIT){
            /* Keep complete recent lines and reserve space for new events. */
            $offset=max(0,$size-(int)(self::LIMIT/2));
            if(fseek($file,$offset,SEEK_SET)===0){
                if($offset>0)fgets($file);
                $tail=stream_get_contents($file,(int)(self::LIMIT/2));
                if(is_string($tail)&&ftruncate($file,0)&&fseek($file,0,SEEK_SET)===0){
                    $value=$tail.$line;$ok=fwrite($file,$value)===strlen($value);
                }
            }
        }elseif(fseek($file,0,SEEK_END)===0)$ok=fwrite($file,$line)===strlen($line);
        @fflush($file);fclose($file);flock($lock,LOCK_UN);fclose($lock);return $ok;
    }
    static function event($event,$attrs=array()){
        try{
            $tried=self::$path;
            if($tried!==null&&$tried!==''&&self::writeAt($tried,$event,$attrs))return true;
            foreach(self::storageRoots()as$root){
                $dir=self::prepareDir($root);if($dir===''||$dir===$tried)continue;
                if(self::writeAt($dir,$event,$attrs)){self::$path=$dir;return true;}
            }
            self::$path=null;return false;
        }catch(Exception $ignored){self::$path=null;return false;}
    }
    static function limited($event,$attrs=array()){
        if(!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D',(string)$event))return;
        $marker='/tmp/duplex-log-'.strtolower($event);clearstatcache(true,$marker);
        if(is_file($marker)&&time()-@filemtime($marker)<60)return;
        @touch($marker);self::event($event,$attrs);
    }
}
