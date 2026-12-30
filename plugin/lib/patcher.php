<?php
require_once dirname(__FILE__).'/storage.php';
require_once dirname(__FILE__).'/diagnostic.php';
require_once dirname(__FILE__).'/registration.php';
require_once dirname(__FILE__).'/folder_links.php';
class DuplexPatcher {
    const ABI=1;
    static function replaceOnce($s,$old,$new){if(substr_count($s,$old)!==1)throw new Exception('Структура текущего shell_ext пока не поддерживается.');return str_replace($old,$new,$s);}
    static function source($p){
        $out=array();foreach(array('main.php','main_plugin.php')as$n){$s=@file_get_contents($p->firmware.'/'.$n);if(!is_string($s)||strlen($s)<100)throw new Exception('Не найдены компоненты текущей прошивки.');$out[$n]=$s;}
        foreach(array('class MainPlugin extends DefaultDunePlugin','new MovieScreen(')as$a)if(substr_count($out['main_plugin.php'],$a)!==1)throw new Exception('Структура текущего shell_ext пока не поддерживается.');
        $contracts=array('movies/movie_screen.php'=>array('function get_normal_play_action'),'movies/movie_list_screen.php'=>array('class MovieListScreen'),'movies/rows_screen_common.php'=>array('function update_rows_info','function parse_item_id'),'main_stack.php'=>array('function sync_current_folder'),'lib/default_dune_plugin.php'=>array('function get_folder_view_v2','function get_folder_rows'));
        foreach($contracts as$n=>$tokens){$s=@file_get_contents($p->firmware.'/'.$n);foreach($tokens as$t)if(!$s||strpos($s,$t)===false){$reason=$t==='function get_normal_play_action'?'play_action':($t==='function get_folder_rows'?'folder_rows':'other');DuplexLog::event('CAPABILITY_MISSING',array('reason'=>$reason));throw new Exception('В прошивке отсутствует нужный интерфейс медиатеки ('.$reason.'). Подмена не установлена.');}}
        return $out;
    }
    static function generate($p,$source){
        $plugin=var_export($p->plugin,true);$fw=var_export($p->firmware,true);$overlay=var_export($p->overlay,true);
        $guard="\n/* DUPLEX_EARLY_GUARD_V1 */\n".
            '$duplex_base=rtrim((string)getenv(\'FS_PREFIX\'),\'/\');'."\n".
            '$duplex_fw='.$fw.';$duplex_plugin='.$plugin.';$duplex_overlay='.$overlay.';'."\n".
            'if(is_file($duplex_plugin.\'/lib/early.php\'))require_once $duplex_plugin.\'/lib/early.php\';'."\n".
            'if(!class_exists(\'DuplexEarly\',false)||!DuplexEarly::allowed($duplex_base,$duplex_overlay,$duplex_plugin)){'."\n".
            'chdir($duplex_fw);set_include_path($duplex_fw.PATH_SEPARATOR.get_include_path());require $duplex_fw.\'/main.php\';return;}'."\n".
            'chdir($duplex_fw);set_include_path($duplex_fw.PATH_SEPARATOR.get_include_path());'."\n";
        $main=self::replaceOnce($source['main.php'],'<?php','<?php'.$guard);
        $main=self::replaceOnce($main,"require 'main_plugin.php';",'require '.$overlay.'.\'/main_plugin.php\';');
        $main=self::replaceOnce($main,"DefaultDunePluginFw::\$plugin_class_name = 'MainPlugin';","DefaultDunePluginFw::\$plugin_class_name = 'DuplexShellPlugin';");
        $mp=self::replaceOnce($source['main_plugin.php'],'new GenreRowsScreen(','new DuplexGenreRowsScreen(');
        $mp=preg_replace('/\?>\s*$/D','',$mp);$mp.="\n/* DUPLEX_RUNTIME_V1 */\nrequire_once ".$plugin.".'/lib/runtime.php';\n";
        return array('main.php'=>$main,'main_plugin.php'=>$mp);
    }
    static function manifest($p,$generated,$source,$id){
        $m=array('owner'=>'duplex','abi'=>self::ABI,'integration'=>$id,'firmware'=>array(),'files'=>array(),'copies'=>array(),'links'=>array());
        foreach($source as$n=>$s)$m['firmware'][$n]=hash('sha256',$s);
        foreach(array('movies/movie_screen.php','movies/movie_helper.php','movies/movie_list_screen.php','movies/rows_screen_common.php','movies/dunemdb_cache.php','movies/custom_dunemdb.php','main_stack.php','lib/default_dune_plugin.php')as$n)$m['firmware'][$n]=hash_file('sha256',$p->firmware.'/'.$n);
        foreach($generated as$n=>$s)$m['files'][$n]=hash('sha256',$s);
        /* The native Android manifest reader does not follow plugin symlinks. Keep registration metadata byte-identical to the current firmware. */
        foreach(array('dune_plugin.xml','dune_plugin.sign','dune_plugin_signer_id.txt')as$n)if(is_file($p->firmware.'/'.$n)){$m['copies'][$n]=hash_file('sha256',$p->firmware.'/'.$n);$m['firmware'][$n]=$m['copies'][$n];}
        foreach(scandir($p->firmware)as$n){if($n==='.'||$n==='..'||isset($generated[$n])||isset($m['copies'][$n]))continue;$m['links'][$n]='../../../firmware_ext/plugins/shell_ext/'.$n;}
        return $m;
    }
    static function inspectOwned($dir){
        if(is_link($dir))throw new Exception('Каталог shell_ext является сторонней ссылкой. Он сохранён.');
        $m=DuplexStore::read($dir.'/.duplex-owner.json');
        if(!is_array($m)||duplex_get($m,'owner')!=='duplex'||duplex_get($m,'abi')!==self::ABI||!preg_match('/^[a-f0-9]{40}$/D',duplex_get($m,'integration','')))throw new Exception('Найдены чужие изменения shell_ext. DuPlex их не заменяет.');
        $keys=array_keys(duplex_get($m,'files',array()));sort($keys);if($keys!==array('main.php','main_plugin.php'))throw new Exception('Некорректный журнал подмены.');
        $expected=array('.duplex-owner.json'=>true);
        foreach($m['files']as$n=>$hash){if(is_link($dir.'/'.$n)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||@hash_file('sha256',$dir.'/'.$n)!==$hash)throw new Exception('Файлы shell_ext изменены вне DuPlex. Они сохранены.');$expected[$n]=true;}
        foreach(duplex_get($m,'copies',array())as$n=>$hash){
            if(!in_array($n,array('dune_plugin.xml','dune_plugin.sign','dune_plugin_signer_id.txt'),true)||isset($expected[$n])||is_link($dir.'/'.$n)||@hash_file('sha256',$dir.'/'.$n)!==$hash)throw new Exception('Регистрационные файлы оболочки изменены вне DuPlex. Они сохранены.');$expected[$n]=true;
        }
        foreach(duplex_get($m,'links',array())as$n=>$target){
            if(basename($n)!==$n||$n==='.'||$n==='..'||isset($expected[$n])||!is_link($dir.'/'.$n)||readlink($dir.'/'.$n)!==$target)throw new Exception('Локальные ссылки изменены вне DuPlex. Они сохранены.');$expected[$n]=true;
        }
        foreach(scandir($dir)as$n)if($n!=='.'&&$n!=='..'&&!isset($expected[$n]))throw new Exception('В подмене есть посторонние файлы. Они сохранены.');
        return $m;
    }
    static function removeOwned($dir){
        $m=self::inspectOwned($dir);
        foreach(array_keys($m['links'])as$n)if(!unlink($dir.'/'.$n))throw new Exception('Не удалось убрать собственную ссылку.');
        foreach(array_keys(duplex_get($m,'copies',array()))as$n)if(!unlink($dir.'/'.$n))throw new Exception('Не удалось убрать собственный регистрационный файл.');
        foreach(array_keys($m['files'])as$n)if(!unlink($dir.'/'.$n))throw new Exception('Не удалось убрать собственный файл.');
        if(!unlink($dir.'/.duplex-owner.json')||!rmdir($dir))throw new Exception('Не удалось завершить очистку.');
    }
    static function lint($path){
        if(!function_exists('exec')){DuplexLog::event('LINT_EXEC_DISABLED');throw new Exception('Проверка совместимости недоступна: запуск программ запрещён. Подмена не установлена.');}
        $base=rtrim((string)getenv('FS_PREFIX'),'/');
        $candidates=defined('DUPLEX_TEST_PHP')?array(DUPLEX_TEST_PHP):array($base.'/firmware_ext/php/php-cgi',$base.'/firmware/bin/php-cgi',$base.'/firmware/bin/php');
        $lib=$base.'/firmware_ext/php:'.getenv('LD_LIBRARY_PATH');$found=false;$lastStatus=null;
        foreach(array_unique($candidates)as$php){
            if(!is_file($php))continue;$found=true;
            if(!is_executable($php)){ $lastStatus=126;continue; }
            $out=array();$status=1;
            $cmd=(defined('DUPLEX_TEST_PHP')?'':'LD_LIBRARY_PATH='.escapeshellarg($lib).' ').escapeshellarg($php).' -n -l '.escapeshellarg($path).' 2>&1';
            @exec($cmd,$out,$status);if($status===0)return;
            $lastStatus=(int)$status;$detail=implode("\n",$out);
            if(preg_match('/(?:parse error|syntax error)/i',$detail)){DuplexLog::event('LINT_SYNTAX_ERROR');
                throw new Exception('В подготовленных файлах обнаружена ошибка синтаксиса PHP. Подмена не установлена.');}
            if($status===126||$status===127||preg_match('/(?:permission denied|not found|cannot execute|error while loading shared libraries|exec format error)/i',$detail))continue;
            DuplexLog::event('LINT_FAILED',array('status'=>(string)(int)$status));throw new Exception('Не удалось выполнить проверку PHP (код '.(int)$status.'). Подмена не установлена.');
        }
        if(!$found){DuplexLog::event('LINT_PHP_MISSING');throw new Exception('Не найден PHP для проверки совместимости. Подмена не установлена.');}
        DuplexLog::event('LINT_PHP_LAUNCH_FAILED',array('status'=>(string)(int)$lastStatus));throw new Exception('Не удалось запустить PHP для проверки совместимости'.($lastStatus!==null?' (код '.(int)$lastStatus.')':'').'. Подмена не установлена.');
    }
    static function lock($p){
        if(is_link($p->data))throw new Exception('Каталог DuPlex является сторонней ссылкой.');
        if(!is_dir($p->data)&&!mkdir($p->data,0700,true))throw new Exception('Не удалось создать каталог данных.');
        $l=fopen($p->data.'/integration.lock','c');if(!$l||!flock($l,LOCK_EX|LOCK_NB)){if($l)fclose($l);throw new Exception('Операция уже выполняется.');}return $l;
    }
    static function unlock($l){flock($l,LOCK_UN);fclose($l);}
    static function failpoint($where){if(defined('DUPLEX_TEST_FAILPOINT')&&DUPLEX_TEST_FAILPOINT===$where)throw new Exception('TEST_FAIL_'.$where);}
    static function recover($p){
        $j=DuplexStore::read($p->data.'/transaction.json');if(!$j)return;
        $s=DuplexStore::read($p->data.'/state.json',array());$s['enabled']=false;DuplexStore::write($p->data.'/state.json',$s);
        DuplexFolderLinks::restore($p);
        foreach(array('stage','old')as$k){$name=duplex_get($j,$k,'');if($name&&preg_match('/^(?:stage|old)-[a-f0-9]{40}$/D',$name)&&is_dir($p->data.'/'.$name))self::removeOwned($p->data.'/'.$name);}
        @unlink($p->data.'/transaction.json');
    }
    static function enable($p){
        DuplexLog::event('ENABLE_BEGIN',DuplexLog::system());
        try{$lock=self::lock($p);}catch(Exception $e){DuplexLog::event('ENABLE_LOCK_FAILED');throw $e;}$stage=null;$old=null;$moved=false;$installed=false;$previous=null;
        try{
            self::recover($p);if(file_exists($p->overlay)||is_link($p->overlay))self::inspectOwned($p->overlay);
            foreach(array('runtime.php','ui_bootstrap.php','native_adapter.php','browse.php')as$n)if(!is_file($p->plugin.'/lib/'.$n))throw new Exception('Установлен неполный плагин.');
            $source=self::source($p);DuplexLog::event('FIRMWARE_CAPABILITIES_OK');$generated=self::generate($p,$source);$id=sha1(uniqid('',true).mt_rand());
            $stage=$p->data.'/stage-'.$id;$old=$p->data.'/old-'.$id;if(!mkdir($stage,0700))throw new Exception('Не удалось подготовить подмену.');
            $m=self::manifest($p,$generated,$source,$id);
            foreach($generated as$n=>$s){if(file_put_contents($stage.'/'.$n,$s)!==strlen($s))throw new Exception('Не удалось записать подмену.');chmod($stage.'/'.$n,0644);self::lint($stage.'/'.$n);}
            foreach($m['copies']as$n=>$hash){$bytes=file_get_contents($p->firmware.'/'.$n);if(hash('sha256',$bytes)!==$hash||file_put_contents($stage.'/'.$n,$bytes)!==strlen($bytes))throw new Exception('Не удалось подготовить регистрацию оболочки.');chmod($stage.'/'.$n,0644);}
            foreach($m['links']as$n=>$target)if(!symlink($target,$stage.'/'.$n))throw new Exception('Устройство не поддерживает необходимые ссылки.');
            DuplexStore::write($stage.'/.duplex-owner.json',$m);self::inspectOwned($stage);self::failpoint('prepared');
            foreach(glob($p->plugin.'/lib/*.php')as$php)self::lint($php);DuplexLog::event('LINT_PASSED');
            $previous=DuplexStore::read($p->data.'/state.json',array());$state=$previous;$state['enabled']=false;DuplexStore::write($p->data.'/state.json',$state);
            DuplexStore::write($p->data.'/transaction.json',array('owner'=>'duplex','stage'=>basename($stage),'old'=>basename($old)));
            if(is_dir($p->overlay)){if(!rename($p->overlay,$old))throw new Exception('Не удалось подготовить замену.');$moved=true;}
            self::failpoint('retired');
            if(!rename($stage,$p->overlay))throw new Exception('Не удалось применить подмену.');$installed=true;self::failpoint('installed');
            unset($state['error']);$state['enabled']=true;$state['integration']=$id;$state['firmware']=$m['firmware'];$state['pending_restart']=true;
            DuplexStore::write($p->data.'/state.json',$state);
            $imageReady=null;
            if(class_exists('CbmlA2Images',false)){try{$imageReady=CbmlA2Images::refreshCapability();}catch(Exception $ignored){$imageReady=false;DuplexLog::event('IMAGE_PIPELINE_UNAVAILABLE',array('reason'=>'probe'));}}
            if($imageReady===false){try{self::invalidateMovieViews($p);}catch(Exception $ignored){DuplexLog::event('IMAGE_PIPELINE_UNAVAILABLE',array('reason'=>'list_restore'));}}
            self::prepareMovieGeometry($p,true);
            DuplexFolderLinks::sync($p);
            /* A cleanup failure must never roll a committed working pair back to a half-removed pair. */
            if($moved){try{self::removeOwned($old);}catch(Exception $cleanup){self::unlock($lock);return $state;}}
            @unlink($p->data.'/transaction.json');DuplexLog::event('ENABLE_COMMITTED');self::unlock($lock);return $state;
        }catch(Exception $e){
            DuplexLog::event('ENABLE_FAILED');
            if($installed&&is_dir($p->overlay))self::removeOwned($p->overlay);
            if($moved&&is_dir($old)&&!file_exists($p->overlay))rename($old,$p->overlay);
            if($previous!==null)DuplexStore::write($p->data.'/state.json',$previous);
            if($stage&&is_dir($stage)){
                if(is_file($stage.'/.duplex-owner.json'))self::removeOwned($stage);
                else {foreach(scandir($stage)as$n)if($n!=='.'&&$n!=='..'&&(is_file($stage.'/'.$n)||is_link($stage.'/'.$n)))unlink($stage.'/'.$n);rmdir($stage);}
            }
            @unlink($p->data.'/transaction.json');self::unlock($lock);throw $e;
        }
    }
    static function writePrepared($file,$value){
        $uid=@fileowner($file);$gid=@filegroup($file);$mode=@fileperms($file);DuplexStore::write($file,$value);
        if($uid!==false)@chown($file,$uid);if($gid!==false)@chgrp($file,$gid);if($mode!==false)@chmod($file,$mode&0777);
    }
    static function prepareMovieGeometry($p,$enabled){
        $dir=$p->base.'/flashdata/plugins_epfs/shell_ext';if(!is_dir($dir)||is_link($dir))return;
        foreach(glob($dir.'/*.json')as$file){
            if(is_link($file)||!preg_match('/^(movies|series)_.*\.json$/D',basename($file)))continue;
            $v=json_decode((string)@file_get_contents($file),true);if(!is_array($v)||!isset($v['data']['pane']['vod_r']))continue;
            $old=$v;if($enabled){if(!isset($v['data']['_duplex_original_vod_r']))$v['data']['_duplex_original_vod_r']=$v['data']['pane']['vod_r'];$v['data']['pane']['vod_r']=array('x'=>0,'y'=>0,'w'=>1920,'h'=>1080);}
            elseif(isset($v['data']['_duplex_original_vod_r'])){$v['data']['pane']['vod_r']=$v['data']['_duplex_original_vod_r'];unset($v['data']['_duplex_original_vod_r']);}
            if($old!==$v)self::writePrepared($file,$v);
        }
    }
    static function stockImages($value,$p,&$missing){
        if(is_array($value)){foreach($value as$k=>$v)$value[$k]=self::stockImages($v,$p,$missing);return $value;}
        if(is_string($value)&&preg_match('~^http://127\.0\.0\.1(?::[0-9]+)?/cgi-bin/plugins/duplex/image\?i=([a-f0-9]{40})$~D',$value,$m)){
            $spec=DuplexStore::read($p->data.'/a2/images/'.$m[1].'.json',array());$url=duplex_get($spec,'url','');
            if(is_string($url)&&$url!==''&&strpos($url,'/cgi-bin/plugins/duplex/image')===false)return $url;
            $missing=true;
        }return $value;
    }
    static function invalidateMovieViews($p){
        self::prepareMovieGeometry($p,false);
        /* Restore original poster URLs in prepared EPFs before a USB shell or
           an offline boot can reuse them. Keep unrelated native and TV data. */
        $cache=$p->base.'/flashdata/plugins_epfs/shell_ext';
        if(is_dir($cache)&&!is_link($cache))foreach(glob($cache.'/*.json')as$file){
            if(is_link($file)||!preg_match('/^(movies|series)_.*\.json$/D',basename($file)))continue;
            $raw=(string)@file_get_contents($file);
            if(strpos(str_replace('\\/','/',$raw),'/cgi-bin/plugins/duplex/image')===false)continue;
            $value=json_decode($raw,true);$missing=!is_array($value);$value=self::stockImages($value,$p,$missing);
            if($missing){if(!@unlink($file))throw new Exception('Не удалось обновить сохранённые списки фильмов.');}
            else self::writePrepared($file,$value);
        }
        $src=@file_get_contents($p->firmware.'/common/ui_dirty.php');if(!$src)return;
        if(!preg_match('~const\s+EPFS_DIRTY_PATH\s*=\s*"(/tmp/ui/dirty/[A-Za-z0-9_-]+)"~',$src,$path))return;
        $mask=0;foreach(array('MC_SINGLE','MC_SERIES','ALL_SINGLE','ALL_SERIES','OTHER_SINGLE','OTHER_SERIES')as$name){
            if(!preg_match('/const\s+FLAG_'.$name.'\s*=\s*(0x[0-9a-fA-F]+|[0-9]+)/',$src,$m))return;$mask|=intval($m[1],strpos($m[1],'0x')===0?16:10);
        }
        if(preg_match('/const\s+FLAG_TV\s*=\s*(0x[0-9a-fA-F]+|[0-9]+)/',$src,$m)&&($mask&intval($m[1],strpos($m[1],'0x')===0?16:10)))return;
        /* Native cold boot consumes this persistent marker after /tmp is gone. */
        if(preg_match('~const\s+MC_DIRTY_ON_BOOT_PATH\s*=\s*"(/flashdata/plugins_epfs/shell_ext/[A-Za-z0-9_-]+)"~',$src,$boot)){
            $persistent=$p->base.$boot[1];if(!is_dir(dirname($persistent)))@mkdir(dirname($persistent),0755,true);
            if(@file_put_contents($persistent,'')===false)throw new Exception('Не удалось пометить списки фильмов для восстановления.');
        }
        $dest=$p->base.$path[1];if(!is_dir(dirname($dest)))@mkdir(dirname($dest),0755,true);$fp=@fopen($dest,'c+');if(!$fp)return;
        if(flock($fp,LOCK_EX)){$raw=trim(stream_get_contents($fp));if($raw===''||ctype_digit($raw)){$value=((int)$raw)|$mask;rewind($fp);ftruncate($fp,0);fwrite($fp,(string)$value);fflush($fp);}flock($fp,LOCK_UN);}fclose($fp);
    }
    static function disable($p){
        $lock=self::lock($p);
        try{
            DuplexFolderLinks::restore($p);
            self::recover($p);if(file_exists($p->overlay)||is_link($p->overlay))self::inspectOwned($p->overlay);
            $s=DuplexStore::read($p->data.'/state.json',array());$s['enabled']=false;$s['pending_restart']=true;DuplexStore::write($p->data.'/state.json',$s);
            if(is_dir($p->overlay)){
                $id=sha1(uniqid('',true));$old=$p->data.'/old-'.$id;
                DuplexStore::write($p->data.'/transaction.json',array('owner'=>'duplex','old'=>basename($old)));
                if(!rename($p->overlay,$old))throw new Exception('Не удалось отключить подмену.');
                self::removeOwned($old);@unlink($p->data.'/transaction.json');
            }
            DuplexRegistration::restore($p);self::invalidateMovieViews($p);
            self::unlock($lock);return $s;
        }catch(Exception $e){self::unlock($lock);throw $e;}
    }
    static function purgeTree($dir,$root){
        if(is_link($dir)||realpath($dir)===false||strpos(realpath($dir).DIRECTORY_SEPARATOR,realpath($root).DIRECTORY_SEPARATOR)!==0)throw new Exception('Очистка вышла за каталог DuPlex.');
        foreach(scandir($dir)as$n){if($n==='.'||$n==='..')continue;$p=$dir.'/'.$n;if(is_link($p)||is_file($p)){if(!unlink($p))throw new Exception('Не удалось очистить данные DuPlex.');}else self::purgeTree($p,$root);}
        if(!rmdir($dir))throw new Exception('Не удалось удалить каталог DuPlex.');
    }
    static function reset($p){self::disable($p);if(is_dir($p->data))self::purgeTree($p->data,$p->data);}
    static function current($p){
        if(!is_dir($p->overlay)||is_link($p->overlay))return false;
        $m=DuplexStore::read($p->overlay.'/.duplex-owner.json');if(duplex_get($m,'owner')!=='duplex')return false;
        foreach(duplex_get($m,'firmware',array())as$n=>$hash)if(@hash_file('sha256',$p->firmware.'/'.$n)!==$hash)return false;return true;
    }
}
