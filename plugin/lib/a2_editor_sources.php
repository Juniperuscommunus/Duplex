<?php
/* Image sources are enumerated by a detached worker. UI callbacks only read its result. */
class CbmlA2EditorSources {
 const CACHE_VERSION=2;
 static function clean($s){return trim(preg_replace('/[\x00-\x1f\x7f]/u',' ',(string)$s));}
 static function folders($text=null){
  if($text===null)$text=@file_get_contents(rtrim(getenv('FS_PREFIX'),'/').'/config/network_folders.properties');
  $rows=array();foreach(explode("\n",substr((string)$text,0,1048576)) as $line)
   if(preg_match('/^\s*(name|server|directory|type|protocol)\.([0-9]+)\s*=\s*(.*?)\s*$/D',$line,$m))$rows[$m[2]][$m[1]]=$m[3];
  $out=array();foreach($rows as $id=>$row)if(!empty($row['name'])&&!empty($row['server'])&&!empty($row['directory'])){$row['id']=(string)$id;$row['name']=self::clean($row['name']);$out[]=$row;}return $out;
 }
 static function mounts($text=null){
  if($text===null)$text=@file_get_contents('/proc/mounts');$out=array();
  $decode=function($s){return preg_replace_callback('/\\\\([0-7]{3})/',function($m){return chr(octdec($m[1]));},$s);};
  foreach(explode("\n",(string)$text) as $line){$p=preg_split('/\s+/',trim($line));if(count($p)<3)continue;
   $source=$decode($p[0]);$path=$decode($p[1]);$type=strtolower($p[2]);$host=$dir='';
   if(preg_match('~^(?:smb:)?//(?:[^/@]*@)?([^/]+)/(.+)$~i',$source,$m)){$host=strtolower($m[1]);$dir=strtolower(trim($m[2],'/'));}
   elseif(preg_match('~^([^/:]+):(/.*)$~D',$source,$m)){$host=strtolower($m[1]);$dir=trim($m[2],'/');}
   if($host!==''&&in_array($type,array('cifs','smbfs','nfs','nfs4','fuse.smb','fuse.smbnetfs'),true))$out[]=array('path'=>$path,'server'=>$host,'directory'=>$dir,'type'=>$type);
  }return $out;
 }
 static function diskLabels($text=null){
  if($text===null){$text='';if(DIRECTORY_SEPARATOR==='/'&&is_executable('/system/bin/dumpsys'))$text=(string)@shell_exec('/system/bin/dumpsys mount 2>/dev/null');}
  $out=array();foreach(preg_split('/VolumeInfo\{/',$text) as $block){$block=preg_split('/\n\s*\n/',$block,2);$block=$block[0];
   if(preg_match('/\bfsLabel=([^\r\n]+)/',$block,$n)&&preg_match('~\bpath=(/[^\s]+)~',$block,$p)){ $label=self::clean($n[1]);if(!in_array(strtolower($label),array('','null','none'),true))$out[$p[1]]=$label; }
  }return $out;
 }
 static function places($folders=null,$mounts=null,$labels=null){
  if($folders===null)$folders=self::folders();if($mounts===null)$mounts=self::mounts();if($labels===null)$labels=self::diskLabels();
  $roots=array();$seen=array();$add=function($path,$name,$kind,$id=null)use(&$roots,&$seen){$real=$path!==''&&$kind!=='Сетевая папка'?@realpath($path):'';$identity=$real?$real:$path;if($id===null&&$identity!==''&&isset($seen[$identity]))return;if($identity!=='')$seen[$identity]=true;$key=$id!==null?'net-'.$id:substr(sha1($path),0,16);$roots[$key]=array('path'=>$real?$real:$path,'name'=>CbmlA2EditorSources::clean($name),'kind'=>$kind,'native_id'=>$id);};
  foreach(array('/storage/emulated/0','/storage/self/primary','/mnt/sdcard',rtrim(getenv('FS_PREFIX'),'/').'/flashdata') as $path)if(is_dir($path)){$add($path,'Встроенная память','Память устройства');break;}
  foreach($folders as $folder){$path='';foreach($mounts as $m)if(strtolower(rtrim($folder['server'],'.'))===strtolower(rtrim($m['server'],'.'))&&strtolower(trim(str_replace('\\','/',$folder['directory']),'/'))===strtolower($m['directory'])){$path=$m['path'];break;}
   if(!$path)foreach($mounts as $m)if(preg_match('~/(?:smb|nfs|network_folders)/'.preg_quote($folder['id'],'~').'$~D',$m['path'])){$path=$m['path'];break;}
   $add($path,$folder['name'],'Сетевая папка',$folder['id']);$roots['net-'.$folder['id']]['server']=$folder['server'];
  }
  $paths=array_keys($labels);foreach(array('/storage/*','/tmp/mnt/storage/*') as $pattern)foreach((array)glob($pattern,GLOB_ONLYDIR) as $p){$name=basename($p);if(in_array($name,array('emulated','self','legacy','primary'),true))continue;$paths[]=$p;}
  $disk=0;foreach(array_unique($paths) as $path)if(is_dir($path)){$disk++;$name=cbml_get($labels,$path,'');if($name==='')$name='USB-диск '.$disk;$add($path,$name,'Подключённый диск');}
  foreach($mounts as $m)$add($m['path'],$m['server'].' / '.basename($m['directory']),'Сетевая папка');
  $rows=array();foreach($roots as $id=>$r)$rows[]=array('place:'.$id,$r['name'],$r['kind'],'');
  $rows[]=array('network','Браузер сети','SMB и NFS','');$rows[]=array('new_network','Подключить сетевую папку...','','');
  return array('rows'=>$rows,'roots'=>$roots);
 }
 static function fileTypes(){return '/\.(png|jpe?g|webp|gif|bmp|aai|djpg|dpng|dbmp)$/iD';}
 static function within($path,$root){return $path===$root||strpos($path,rtrim($root,'/').'/')===0;}
 static function directory($root,$relative='',$offset=0){
  $base=@realpath(cbml_get($root,'path',''));if(!$base||!is_dir($base))return array('rows'=>array(),'error'=>'Папка недоступна. Проверьте подключение.');
  $dir=@realpath($base.($relative!==''?'/'.$relative:''));if(!$dir||!self::within($dir,$base)||!is_dir($dir))return array('rows'=>array(),'error'=>'Папка недоступна.');
  $names=(array)@scandir($dir);$dirs=$images=array();
  foreach($names as $name){if(!is_string($name)||$name===''||$name[0]==='.')continue;$path=$dir.'/'.$name;$rel=ltrim(substr($path,strlen($base)),'/');
   if(is_dir($path))$dirs[]=array('dir:'.$rel,$name,'Папка','');
   elseif(preg_match(self::fileTypes(),$name)&&is_file($path))$images[]=array('img:file://'.$path,$name,'Изображение','file://'.$path);
  }
  $sort=function($a,$b){return strnatcasecmp($a[1],$b[1]);};usort($dirs,$sort);usort($images,$sort);$all=array_merge($dirs,$images);$rows=array();
  if($relative!=='')$rows[]=array('dir:'.(dirname($relative)==='.'?'':dirname($relative)),'На уровень выше','','');
  if($offset>0)$rows[]=array('file_page:'.max(0,$offset-250),'Предыдущие файлы...','','');$rows=array_merge($rows,array_slice($all,max(0,(int)$offset),250));if($offset+250<count($all))$rows[]=array('file_page:'.($offset+250),'Следующие файлы...','','');
  return array('rows'=>$rows,'breadcrumb'=>cbml_get($root,'name','Папка').($relative!==''?' / '.$relative:''),'total'=>count($all));
 }
 static function gallery($w,$page=1){
  $a=$w->parent;$field=$w->spec['image_field'][0];$obj=CbmlA2Editor::object($w);$rows=array();$seen=array();
  $add=function($url,$caption,$preview='')use(&$rows,&$seen){if(!CbmlMetadata::url($url)||isset($seen[$url]))return;$seen[$url]=true;$rows[]=array('img:'.$url,$caption,'Из Интернета',$preview!==''?$preview:$url);};
  if($page>1)$rows[]=array('gallery_page:'.($page-1),'Предыдущие изображения...','','');
  if($page===1){$urls=$field==='bg'?cbml_get($obj,'bg',array()):array(cbml_get($obj,$field,''));foreach((array)$urls as $url)$add($url,'Текущее изображение');
   if($field==='poster')$add(cbml_get($a->card,'poster',''),'Постер из каталога');
  }
  $kid=CbmlA2Extra::filmId($a->card,$a->data,false);if(!$kid){$film=CbmlA2Extra::record($a->data,$a->card,true);$kid=(string)cbml_get($film,'kinopoiskId','');}
  if(!$kid)return array('rows'=>$rows,'error'=>'Дополнительные изображения пока не найдены.');
  $main=false;if($page===1){$film=CbmlA2Extra::cached($a->data,'/api/v2.2/films/'.$kid,true);$primary=cbml_get($film,$field==='poster'?'posterUrl':($field==='bg'?'coverUrl':'__none'),'');if(CbmlMetadata::url($primary)){$add($primary,'Изображение с Кинопоиска',$field==='poster'?cbml_get($film,'posterUrlPreview',''):'');$main=true;}}
  $type=$field==='poster'?'POSTER':($field==='bg'?'FAN_ART':'STILL');$path='/api/v2.2/films/'.$kid.'/images?type='.$type.'&page='.max(1,(int)$page);
  CbmlA2Extra::prefetch($a->data,array($path));$result=CbmlA2Extra::cached($a->data,$path,false);
  if(empty($result['items'])&&$type==='FAN_ART'){$path='/api/v2.2/films/'.$kid.'/images?type=WALLPAPER&page='.max(1,(int)$page);CbmlA2Extra::prefetch($a->data,array($path));$result=CbmlA2Extra::cached($a->data,$path,false);}
  foreach(cbml_get($result,'items',array()) as $i=>$item)$add(cbml_get($item,'imageUrl',''),'Изображение '.(($page-1)*20+$i+1),cbml_get($item,'previewUrl',''));
  if($page<(int)cbml_get($result,'totalPages',1))$rows[]=array('gallery_page:'.($page+1),'Следующие изображения...','','');
  return array('rows'=>$rows,'error'=>($main||!empty($result['items']))?'':'Другие изображения пока недоступны. Можно выбрать файл или ввести ссылку.');
 }
 static function request($w,$type,$args=array(),$force=false){
  $key=sha1(json_encode(array(self::CACHE_VERSION,$w->parent->cid,cbml_get(cbml_get($w->spec,'image_field',array()),0,''),$type,$args)));$cachePath=$w->parent->data.'/editor-source-'.$key.'.json';$cache=CbmlStore::read($cachePath);
  $token=substr(sha1(uniqid('',true).mt_rand()),0,20);$w->spec['query']=array('type'=>$type,'args'=>$args,'token'=>$token,'cache'=>$key,'at'=>microtime(true));unset($w->spec['query_rows'],$w->spec['query_error'],$w->spec['query_done']);$w->spec['cursor']=0;
  if(is_array($cache)){foreach(array('rows'=>'query_rows','error'=>'query_error','roots'=>'roots','breadcrumb'=>'breadcrumb') as $from=>$to)if(isset($cache[$from]))$w->spec[$to]=$cache[$from];
   if(!$force&&cbml_get($cache,'until',0)>time()){$w->spec['query_done']=$token;CbmlA2Editor::store($w);return;}
  }
  if($type==='gallery'&&(int)cbml_get($args,'page',1)===1&&empty($w->spec['query_rows'])){$obj=CbmlA2Editor::object($w);$field=$w->spec['image_field'][0];$urls=$field==='bg'?cbml_get($obj,'bg',array()):array(cbml_get($obj,$field,''));$seed=array();foreach((array)$urls as $url)if(CbmlMetadata::url($url))$seed[]=array('img:'.$url,'Текущее изображение','',$url);$w->spec['query_rows']=$seed;}
  CbmlA2Editor::store($w);$job=substr($w->url,strrpos($w->url,':')+1);CbmlA2Load::spawn($w->parent->path,'editor',$job);
 }
 static function pull($w){
  $q=cbml_get($w->spec,'query',array());$r=CbmlStore::read($w->specPath.'.query21');if(!$q||cbml_get($r,'token')!==cbml_get($q,'token')||cbml_get($w->spec,'query_done')===$q['token'])return false;
  $oldRows=cbml_get($w->spec,'query_rows',array());$oldCmd=cbml_get(cbml_get($oldRows,(int)cbml_get($w->spec,'cursor',0),array()),0,'');$w->spec['cursor']=0;foreach(cbml_get($r,'rows',array()) as $i=>$row)if($row[0]===$oldCmd){$w->spec['cursor']=$i;break;}$w->spec['query_done']=$q['token'];$w->spec['query_rows']=cbml_get($r,'rows',array());$w->spec['query_error']=cbml_get($r,'error','');
  foreach(array('roots','breadcrumb') as $k)if(isset($r[$k]))$w->spec[$k]=$r[$k];CbmlA2Editor::store($w);return true;
 }
 static function pending($w){$q=cbml_get($w->spec,'query',array());return $q&&cbml_get($w->spec,'query_done')!==cbml_get($q,'token')&&microtime(true)-cbml_get($q,'at',0)<35;}
 static function rows($w){
  self::pull($w);if(self::pending($w)){$rows=cbml_get($w->spec,'query_rows',array());$rows[]=array('waiting','Загрузка...','Можно вернуться назад','');return $rows;}
  $out=cbml_get($w->spec,'query_rows',array());if(!$out)$out[]=array('retry',cbml_get($w->spec,'query_error','Папка не ответила вовремя.'),'Повторить попытку','');return $out;
 }
 static function run($data,$scope,$cid,$job){
  $w=new CbmlA2Window($data,$scope,'a2w:'.$cid.':'.$job);if($w->spec['type']!=='editor')return;
  $gate=@fopen($w->specPath.'.query21.lock','c');if(!$gate||!flock($gate,LOCK_EX|LOCK_NB)){if($gate)fclose($gate);return;}
  $last='';$deadline=microtime(true)+30;$background=CbmlA2Extra::$background;CbmlA2Extra::$background=true;
  do{
   $w->spec=CbmlStore::read($w->specPath);$q=cbml_get($w->spec,'query',array());if(!$q||cbml_get($q,'token')===$last)break;$last=$q['token'];$args=cbml_get($q,'args',array());
   try{
    if($q['type']==='places')$r=self::places();
    elseif($q['type']==='files')$r=self::directory(cbml_get($args,'root',array()),cbml_get($args,'relative',''),cbml_get($args,'offset',0));
    elseif($q['type']==='gallery')$r=self::gallery($w,(int)cbml_get($args,'page',1));
    elseif($q['type']==='network')$r=self::network($args);
    else $r=array('rows'=>array(),'error'=>'Не удалось открыть источник.');
   }catch(Exception $e){$r=array('rows'=>array(),'error'=>'Источник недоступен. Повторите попытку.');}
   $s=CbmlStore::read($w->specPath);if(cbml_get(cbml_get($s,'query',array()),'token')===$last){$r['token']=$last;CbmlStore::write($w->specPath.'.query21',$r);$cache=$r;$cache['until']=time()+(empty($r['error'])?($q['type']==='gallery'?3600:15):5);if(preg_match('/^[a-f0-9]{40}$/D',cbml_get($q,'cache','')))CbmlStore::write($w->parent->data.'/editor-source-'.$q['cache'].'.json',$cache);}
  }while(microtime(true)<$deadline);
  CbmlA2Extra::$background=$background;flock($gate,LOCK_UN);fclose($gate);
 }
 static function network($args){
  $rows=array();$server=cbml_get($args,'server','');$folders=self::folders();
  if($server!==''){$selected=array();foreach($folders as $f)if(strtolower($f['server'])===strtolower($server))$selected[]=$f;$places=self::places($selected,null,array());$roots=array();foreach($places['roots'] as $id=>$r)if(strpos($id,'net-')===0){$roots[$id]=$r;$rows[]=array('place:'.$id,$r['name'],'Сетевая папка','');}$rows[]=array('new_network:'.$server,'Подключить другую папку...','','');return array('rows'=>$rows,'roots'=>$roots,'breadcrumb'=>$server);}
  $seen=array();foreach($folders as $f){$server=cbml_get($f,'server','');if($server===''||isset($seen[$server]))continue;$seen[$server]=true;$rows[]=array('network_host:'.$server,$server,'Сетевой сервер','');}
  $rows[]=array('new_network','Подключить сетевую папку...','SMB или NFS','');return array('rows'=>$rows,'breadcrumb'=>'Браузер сети');
 }
}
