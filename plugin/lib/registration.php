<?php
/* Preserve developer copies outside dune_plugins while the firmware overlay is active. */
class DuplexRegistration {
    static function journal($p){return $p->data.'/registration.json';}
    static function selected(){
        foreach((array)glob('/proc/[0-9]*/cmdline') as $f){
            if(!is_readable($f))continue;$raw=@file_get_contents($f);if(!$raw)continue;$args=explode("\0",$raw);
            if(count($args)>2&&basename($args[0])==='php_server'&&$args[1]==='shell_ext')return $args[2];
        }return '';
    }
    static function candidates($p){
        $dirs=array();
        foreach(array($p->base.'/tmp/mnt/*/dune_plugins/*/dune_plugin.xml')as$pattern)
            foreach((array)glob($pattern)as$f)$dirs[]=dirname($f);
        $out=array();
        foreach($dirs as$dir){
            if(is_link($dir))continue;$real=realpath($dir);if(!$real||basename(dirname($real))!=='dune_plugins')continue;
            $xml=@file_get_contents($real.'/dune_plugin.xml');
            if(!$xml||!preg_match('~<name>\s*shell_ext\s*</name>~',$xml)||!is_file($real.'/main.php'))continue;
            $out[$real]=array('original'=>$real,'xml'=>hash('sha256',$xml),'main'=>hash_file('sha256',$real.'/main.php'));
        }return array_values($out);
    }
    static function park($p){
        $records=DuplexStore::read(self::journal($p),array());
        foreach(self::candidates($p)as$item){
            $known=false;foreach($records as$r)if($r['original']===$item['original'])$known=true;if($known)continue;
            $item['parked']=dirname(dirname($item['original'])).'/.duplex-shell_ext-'.sha1(uniqid('',true));
            $records[]=$item;
        }
        if(!$records)return;DuplexStore::write(self::journal($p),$records);
        try{
            foreach($records as$r){
                if(is_dir($r['parked'])&&!file_exists($r['original']))continue;
                if(file_exists($r['parked'])||!is_dir($r['original'])||is_link($r['original'])||@hash_file('sha256',$r['original'].'/dune_plugin.xml')!==$r['xml']||@hash_file('sha256',$r['original'].'/main.php')!==$r['main'])throw new Exception('Копия shell_ext на накопителе изменилась. Она сохранена; переключение отменено.');
                if(!rename($r['original'],$r['parked']))throw new Exception('Не удалось временно отключить копию shell_ext на накопителе. Проверьте доступность накопителя.');
            }
        }catch(Exception $e){self::restore($p);throw $e;}
    }
    static function restore($p){
        $records=DuplexStore::read(self::journal($p),array());if(!$records)return;
        foreach(array_reverse($records)as$r){
            if(!is_array($r)||!isset($r['original'],$r['parked'],$r['xml'],$r['main'])||basename(dirname($r['original']))!=='dune_plugins'||dirname($r['parked'])!==dirname(dirname($r['original']))||!preg_match('/^\.duplex-shell_ext-[a-f0-9]{40}$/D',basename($r['parked'])))throw new Exception('Не удалось проверить журнал внешней оболочки. Файлы сохранены.');
            if(!file_exists($r['parked'])&&is_dir($r['original'])&&@hash_file('sha256',$r['original'].'/dune_plugin.xml')===$r['xml'])continue;
            if(file_exists($r['original'])||is_link($r['original']))throw new Exception('На накопителе появилась другая папка shell_ext. Обе копии сохранены.');
            if(!is_dir($r['parked'])||is_link($r['parked'])||@hash_file('sha256',$r['parked'].'/dune_plugin.xml')!==$r['xml'])throw new Exception('Для восстановления прежней оболочки подключите её накопитель. Данные DuPlex сохранены.');
            if(!rename($r['parked'],$r['original']))throw new Exception('Не удалось восстановить прежнюю оболочку на накопителе. Файлы сохранены.');
        }
        if(!unlink(self::journal($p)))throw new Exception('Не удалось завершить восстановление прежней оболочки.');
    }
}
