<?php
require_once dirname(__FILE__).'/a2_editor_sources.php';
/* The editor keeps a private draft until OK; supplier IDs and playback publications stay intact. */
class CbmlA2Editor {
 static function apply($a,$card,$edits=null){
  if($edits===null)$edits=CbmlStore::read($a->path.'.edit21');if(!is_array($edits))return $card;
  foreach(array('name','year','desc','poster','bg','original') as $k)if(array_key_exists($k,$edits))$card[$k]=$edits[$k];
  if(isset($edits['year']))$card['line']=preg_replace('/^[0-9]{4}/',(string)$edits['year'],$card['line']);
  if(!empty($edits['name']))$card['logo']='';
  $seasons=array();foreach(cbml_get($card,'seasons',array()) as $s)$seasons[(string)$s['number']]=$s;
  foreach(cbml_get($edits,'seasons',array()) as $number=>$se){
   if(!empty($se['deleted'])){unset($seasons[$number]);continue;}
   if(!isset($seasons[$number])&&!empty($se['added']))$seasons[$number]=array('number'=>(int)$number,'title'=>'Сезон '.$number,'description'=>'','poster'=>'','episodes'=>array());
   if(!isset($seasons[$number]))continue;
   foreach(array('title','description','poster') as $k)if(array_key_exists($k,$se))$seasons[$number][$k]=$se[$k];
   $episodes=array();foreach(cbml_get($seasons[$number],'episodes',array()) as $e)$episodes[(string)$e['number']]=$e;
   foreach(cbml_get($se,'episodes',array()) as $n=>$ee){
    if(!empty($ee['deleted'])){unset($episodes[$n]);continue;}
    if(!isset($episodes[$n])&&!empty($ee['added']))$episodes[$n]=array('number'=>(int)$n,'season'=>(int)$number,'title'=>'Серия '.$n,'description'=>'','image'=>'');
    if(!isset($episodes[$n]))continue;foreach(array('title','description','image') as $k)if(array_key_exists($k,$ee))$episodes[$n][$k]=$ee[$k];
   }ksort($episodes,SORT_NUMERIC);$seasons[$number]['episodes']=array_values($episodes);
  }ksort($seasons,SORT_NUMERIC);if(isset($card['seasons'])||$seasons)$card['seasons']=array_values($seasons);return $card;
 }
 static function native($a){DuplexNative::editor($a);}

 static function init($w){
  if(isset($w->spec['draft'])){if(!isset($w->spec['stack']))$w->spec['stack']=array();if(!isset($w->spec['initial_draft']))$w->spec['initial_draft']=(array)CbmlStore::read($w->parent->path.'.edit21');return;}
  $w->spec['draft']=(array)CbmlStore::read($w->parent->path.'.edit21');$w->spec['initial_draft']=$w->spec['draft'];$w->spec['level']='movie';$w->spec['cursor']=0;$w->spec['season']=0;$w->spec['episode']=0;$w->spec['stack']=array();$w->spec['preview_revision']=cbml_get($w->parent->card,'_revision','');self::store($w);
 }
 static function store($w){CbmlStore::write($w->specPath,$w->spec);}
 static function edited($w){return self::apply($w->parent,$w->parent->card,$w->spec['draft']);}
 static function season($w){
  $c=self::edited($w);$list=cbml_get($c,'seasons',array());if(isset($w->spec['season_key']))foreach($list as $s)if((string)$s['number']===(string)$w->spec['season_key'])return $s;
  return cbml_get($list,(int)cbml_get($w->spec,'season',0),array());
 }
 static function object($w){
  if(cbml_get($w->spec,'level','movie')==='movie')return self::edited($w);$s=self::season($w);if($w->spec['level']!=='episode')return $s;
  if(isset($w->spec['episode_key']))foreach(cbml_get($s,'episodes',array()) as $e)if((string)$e['number']===(string)$w->spec['episode_key'])return $e;
  return cbml_get(cbml_get($s,'episodes',array()),(int)cbml_get($w->spec,'episode',0),array());
 }
 static function title($w){
  if(isset($w->spec['field']))return 'Изменить · '.$w->spec['field'][1];
  if(isset($w->spec['confirm']))return $w->spec['confirm']['title'];
  if(isset($w->spec['image_field']))return cbml_get($w->spec,'files',false)?cbml_get($w->spec,'breadcrumb','Выбор изображения'):'Изображение · '.$w->spec['image_field'][1];
  if($w->spec['level']==='network_form')return 'Подключение сетевой папки';
  if($w->spec['level']==='seasons')return 'Редактирование · Сезоны';
  if($w->spec['level']==='episodes'){$s=self::season($w);return 'Сезон '.cbml_get($s,'number',1).' · Эпизоды';}
  if($w->spec['level']==='season'){$s=self::season($w);return 'Редактирование · Сезон '.cbml_get($s,'number',1);}
  if($w->spec['level']==='episode'){$s=self::season($w);$e=self::object($w);return 'Сезон '.cbml_get($s,'number',1).' · Серия '.cbml_get($e,'number',1);}
  return 'Редактирование · '.$w->parent->card['name'];
 }
 static function roots(){return array('/storage','/mnt','/D','/tmp/mnt/smb','/tmp/mnt/nfs','/tmp/mnt/storage',rtrim(getenv('FS_PREFIX'),'/').'/flashdata',rtrim(getenv('FS_PREFIX'),'/').'/tmp/mnt/smb',rtrim(getenv('FS_PREFIX'),'/').'/tmp/mnt/nfs');}
 static function localImage($path,$validate=true){
  if(!is_string($path)||strpos($path,"\0")!==false||!preg_match(CbmlA2EditorSources::fileTypes(),$path)||substr($path,0,1)!=='/'||preg_match('~(?:^|/)\.\.(?:/|$)~',$path))return '';
  if(!$validate){foreach(self::roots() as $root)if(strpos($path,rtrim($root,'/').'/')===0)return 'file://'.$path;return '';}
  $real=@realpath($path);if(!$real||!is_file($real))return '';
  foreach(self::roots() as $root){$r=@realpath($root);if($r&&strpos($real,rtrim($r,'/').'/')===0)return 'file://'.$real;}return '';
 }
 static function enterLevel($w,$level){
  $snapshot=array();foreach(array('level','cursor','season','episode','season_key','episode_key','draft','image_field','files','query','query_rows','query_done','roots','root','directory','breadcrumb','image_cursor','file_source_cursor') as $k)if(isset($w->spec[$k]))$snapshot[$k]=$w->spec[$k];
  $w->spec['stack'][]=$snapshot;$w->spec['level']=$level;$w->spec['cursor']=0;
 }
 static function leave($w,$keep=true){
  $draft=$w->spec['draft'];$stack=&$w->spec['stack'];$old=$stack?array_pop($stack):array('level'=>'movie','cursor'=>0,'draft'=>$draft);
  foreach(array('season_key','episode_key','image_field','files','query','query_rows','query_done','roots','root','directory','breadcrumb','image_cursor','file_source_cursor') as $k)unset($w->spec[$k]);foreach($old as $k=>$v)$w->spec[$k]=$v;if($keep)$w->spec['draft']=$draft;
  unset($w->spec['error'],$w->spec['confirm']);
 }
 static function rows($w){
  if(isset($w->spec['confirm']))return array(array('confirm_no','Продолжить редактирование',''),array('confirm_yes',$w->spec['confirm']['button'],''));
  if(isset($w->spec['image_field'])){
   if(!empty($w->spec['files'])){$rows=CbmlA2EditorSources::rows($w);$rows[]=array('file_back','Назад','','');return $rows;}
   return array(array('file_open','Выбрать файл','Память, диски, подключённые папки'),array('file_gallery','Выбрать в Интернете...','Постеры и изображения'),array('file_url','Ввести ссылку',''),array('file_clear','Убрать изображение',''),array('file_back','Назад',''));
  }
  $level=$w->spec['level'];$c=self::edited($w);$obj=self::object($w);
  if($level==='network_form'){
   $net=cbml_get($w->spec,'network',array());return array(array('net:name','Название папки',cbml_get($net,'name','')),array('net:server','Сервер',cbml_get($net,'server','')),array('net:directory','Сетевая папка',cbml_get($net,'directory','')),array('net:protocol','Протокол',cbml_get($net,'protocol','SMB')),array('net:user','Имя пользователя',cbml_get($net,'user','')),array('net:password','Пароль',empty($net['password'])?'':'********'),array('net_save','Подключить',''),array('net_cancel','Отмена',''));
  }
  if($level==='seasons'){$out=array();foreach(cbml_get($c,'seasons',array()) as $s)$out[]=array('season:'.$s['number'],'Сезон '.$s['number'],$s['title']);$out[]=array('add_season','Добавить сезон...','');$out[]=array('level_ok','Назад','');return $out;}
  if($level==='episodes'){$out=array();$s=self::season($w);foreach(cbml_get($s,'episodes',array()) as $e)$out[]=array('episode:'.$e['number'],'Эпизод '.$e['number'],$e['title']);$out[]=array('add_episode','Добавить эпизод...','');$out[]=array('level_ok','Назад','');return $out;}
  $fields=$level==='movie'?array('poster'=>'Постер','bg'=>'Фан-арт','name'=>'Название','year'=>'Год','original'=>'Оригинальное название','desc'=>'Описание'):($level==='season'?array('poster'=>'Постер','title'=>'Название сезона','description'=>'Описание'):array('image'=>'Изображение','title'=>'Название эпизода','description'=>'Описание'));
  $out=array();foreach($fields as $key=>$name){$v=cbml_get($obj,$key,'');if($key==='bg')$v=cbml_get((array)$v,0,'');$out[]=array($key,$name,(string)$v);}
  if($level==='movie'&&!empty($c['is_series']))$out[]=array('seasons','Сезоны и эпизоды...','');if($level==='season')$out[]=array('episodes','Эпизоды...','');
  if($level!=='movie')$out[]=array('delete','Удалить '.($level==='season'?'сезон':'эпизод').'...','');
  $out[]=array($level==='movie'?'save':'level_ok','ОК — Сохранить','');$out[]=array($level==='movie'?'cancel':'level_cancel','Отмена','');return $out;
 }
 static function keyboard($w){
  if(!empty($w->spec['numeric']))return array_merge(str_split('1234567890'),array('Стереть','Готово','Отмена'));
  $caps=cbml_get($w->spec,'caps',false);$alphabet=cbml_get($w->spec,'latin',false)?($caps?'ABCDEFGHIJKLMNOPQRSTUVWXYZ':'abcdefghijklmnopqrstuvwxyz'):($caps?'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ':'абвгдеёжзийклмнопрстуфхцчшщъыьэюя');
  return array_merge(preg_split('//u',$alphabet,-1,PREG_SPLIT_NO_EMPTY),str_split('0123456789-.:/?=&_%@+!,()[]#'),array('Пробел','Стереть','Удалить','Влево','Вправо','Начало','Конец','RU/EN','Аа','Готово','Отмена'));
 }
 static function chars($s){return preg_split('//u',(string)$s,-1,PREG_SPLIT_NO_EMPTY);}
 static function preview($w,$rows){
  $a=$w->parent;$c=self::edited($w);$obj=self::object($w);$level=$w->spec['level'];$selected=cbml_get($rows,(int)$w->spec['cursor'],array());
  if($level==='network_form'){$a->txt('Укажите сервер и имя общей папки. Для SMB при необходимости введите имя пользователя и пароль.',744,40,630,300,32,'#FFBCC8D7',7);return;}
  if($level==='seasons'&&preg_match('/^season:([0-9]+)$/D',cbml_get($selected,0,''),$m)){foreach(cbml_get($c,'seasons',array()) as $s)if((int)$s['number']===(int)$m[1]){$obj=$s;$level='season';break;}}
  if($level==='episodes'&&preg_match('/^episode:([0-9]+)$/D',cbml_get($selected,0,''),$m)){$s=self::season($w);foreach(cbml_get($s,'episodes',array()) as $e)if((int)$e['number']===(int)$m[1]){$obj=$e;$level='episode';break;}}
  if(!empty($w->spec['files'])&&!empty($w->spec['query_error'])&&empty($selected[3])){$a->txt($w->spec['query_error'],744,36,630,350,31,'#FFFFB4A8',8);return;}
  $a->nodes[]=a2_node('rect',704,10,1,602,array('color'=>'#30BCC8D7'));
  if(isset($w->spec['image_field'])&&!empty($w->spec['files'])&&!empty($selected[3])){$a->nodes[]=a2_node('image',742,10,630,435,array('url'=>$selected[3],'alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true));$a->txt($selected[1],742,470,630,100,29,'#FFF1F3F7',3);return;}
  $poster=$level==='movie'?cbml_get($obj,'poster',''):($level==='season'?cbml_get($obj,'poster',''):cbml_get($c,'poster',''));
  $fanart=$level==='episode'?cbml_get($obj,'image',''):cbml_get(cbml_get($c,'bg',array()),0,'');
  if($poster!=='')$a->nodes[]=CbmlA2Skin::roundedImage($poster,740,16,194,290,16,null,255,true);
  else{$a->nodes[]=a2_node('rect',740,16,194,290,array('color'=>'#30354A60'));$a->txt('Постер',740,140,194,48,25,'#FFBCC8D7',1,'center');}
  if($fanart!=='')$a->nodes[]=CbmlA2Skin::roundedImage($fanart,958,16,426,240,16,null,255,true);
  else{$a->nodes[]=a2_node('rect',958,16,426,240,array('color'=>'#30354A60'));$a->txt($level==='episode'?'Изображение эпизода':'Фан-арт',974,114,394,48,25,'#FFBCC8D7',1,'center');}
  $title=$level==='movie'?$c['name']:cbml_get($obj,'title','');$a->txt($title.($level==='movie'&&!empty($c['year'])?' ('.$c['year'].')':''),740,338,644,90,31,'#FFF1F3F7',2);
  if($level==='movie')$a->txt(cbml_get($c,'original',''),740,431,644,76,27,'#FFBCC8D7',2);
  $desc=$level==='movie'?cbml_get($obj,'desc',''):cbml_get($obj,'description','');$a->txt($desc,740,517,644,104,26,'#FFBCC8D7',3);
 }
 static function body($w){
  self::init($w);$a=$w->parent;$a->nodes=array();$cursor=(int)$w->spec['cursor'];
  if(isset($w->spec['field'])){
   $chars=self::chars($w->spec['text']);$caret=max(0,min(count($chars),(int)cbml_get($w->spec,'caret',count($chars))));$before=implode('',array_slice($chars,max(0,$caret-100),min(100,$caret)));$after=implode('',array_slice($chars,$caret,180));
   if(!empty($w->spec['secret'])){$before=str_repeat('*',min(40,$caret));$after='';}
   $a->txt(($caret>100?'...':'').$before.'|'.$after,22,4,1350,96,CbmlA2Window::CHOICE_TITLE_SIZE,CbmlA2Window::CHOICE_TEXT_COLOR,2);$keys=self::keyboard($w);$columns=!empty($w->spec['numeric'])?3:11;$pitch=!empty($w->spec['numeric'])?160:124;$origin=!empty($w->spec['numeric'])?470:22;
   foreach($keys as $i=>$text){$x=$origin+($i%$columns)*$pitch;$y=125+floor($i/$columns)*67;
    if($i===$cursor)CbmlA2Window::choiceFocus($a,$x,$y,$pitch-10,57);
    else $a->nodes[]=a2_node('rect',$x,$y,$pitch-10,57,array('color'=>'#30354A60'));
    $a->txt($text,$x,$y+7,$pitch-10,43,count(self::chars($text))>1?CbmlA2Window::CHOICE_SUBTITLE_SIZE:CbmlA2Window::CHOICE_TITLE_SIZE,CbmlA2Window::CHOICE_TEXT_COLOR,1,'center');}
   if(!empty($w->spec['error']))$a->txt($w->spec['error'],22,602,1350,32,24,'#FFFFB4A8');$w->height=640;return $a->nodes;
  }
  $rows=self::rows($w);$cursor=max(0,min(max(0,count($rows)-1),$cursor));$w->spec['cursor']=$cursor;$start=max(0,$cursor-6);
  foreach(array_slice($rows,$start,7) as $j=>$r){$i=$start+$j;$y=8+86*$j;if($i===$cursor)CbmlA2Window::choiceFocus($a,12,$y,666,78);$a->txt($r[1],28,$y+4,632,42,CbmlA2Window::CHOICE_TITLE_SIZE,CbmlA2Window::CHOICE_TEXT_COLOR);
   $value=cbml_get($r,2,'');if(in_array($r[0],array('poster','bg','image'),true))$value=$value!==''?'Выбрать другое изображение':'Изображение не выбрано';$a->txt($value,28,$y+43,632,34,CbmlA2Window::CHOICE_SUBTITLE_SIZE,CbmlA2Window::CHOICE_SUBTITLE_COLOR);
  }
  if(isset($w->spec['confirm']))$a->txt($w->spec['confirm']['text'],744,36,630,400,32,'#FFF1F3F7',9);else self::preview($w,$rows);
  if(!empty($w->spec['error']))$a->txt($w->spec['error'],744,560,630,68,25,'#FFFFB4A8',2);
  $w->height=640;return $a->nodes;
 }
 static function pending($w){return CbmlA2EditorSources::pending($w)||CbmlA2Window::parentPending($w);}
 static function redraw($w){
  self::store($w);$draw=a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'sheet','children'=>a2_lazy_images($w->draw()),'transition'=>'none')),'sel_state'=>$w->serialState()));
  return CbmlA2Load::chain(array($draw,a2_action('change_behaviour',array('actions'=>$w->actions(),'timer'=>self::pending($w)?array('delay_ms'=>300):null))));
 }
 static function setValue($w,$field,$value){
  if(strpos($field,'net:')===0){$w->spec['network'][substr($field,4)]=$value;return;}
  $level=$w->spec['level'];$draft=&$w->spec['draft'];if($level==='movie'){$draft[$field]=$field==='bg'?($value===''?array():array($value)):($field==='year'?(int)$value:$value);return;}
  $s=self::season($w);$sn=$s['number'];if($level==='season')$draft['seasons'][$sn][$field]=$value;else{$e=self::object($w);$draft['seasons'][$sn]['episodes'][$e['number']][$field]=$value;}
 }
 static function editField($w,$row,$returnCursor=null){
  $w->spec['field_cursor']=$returnCursor!==null?$returnCursor:(int)$w->spec['cursor'];
  $w->spec['field']=$row;$value=$row[2];if($row[0]==='net:password')$value=cbml_get(cbml_get($w->spec,'network',array()),'password','');$w->spec['text']=$value;$w->spec['caret']=count(self::chars($value));$w->spec['numeric']=$row[0]==='year';$w->spec['secret']=$row[0]==='net:password';$w->spec['latin']=in_array($row[0],array('original','poster','bg','image','net:server','net:user','net:password'),true);$w->spec['cursor']=0;
 }
 static function finishField($w,$accept){
  if($accept){
   $field=$w->spec['field'][0];$value=trim($w->spec['text']);
   if($field==='year'&&$value!==''&&$value!=='0'&&(!ctype_digit($value)||(int)$value<1888||(int)$value>2200)){$w->spec['error']='Укажите год от 1888 до 2200.';return;}
   if(in_array($field,array('name','title'),true)&&$value===''){$w->spec['error']='Название не должно быть пустым.';return;}
   if(in_array($field,array('poster','bg','image'),true)&&$value!==''&&!CbmlMetadata::url($value)&&!self::localImage(substr($value,0,7)==='file://'?substr($value,7):$value,false)){$w->spec['error']='Укажите ссылку http/https или выберите изображение из файла.';return;}
   self::setValue($w,$field,$value);
  }
  unset($w->spec['field'],$w->spec['numeric'],$w->spec['secret'],$w->spec['error']);$w->spec['cursor']=(int)cbml_get($w->spec,'field_cursor',0);
 }
 static function keyboardInput($w,$key,$items){
  if($key==='return'){self::finishField($w,false);return;}
  $cursor=&$w->spec['cursor'];$columns=!empty($w->spec['numeric'])?3:11;
  if(in_array($key,array('up','down','left','right','p_plus','p_minus'),true)){$step=in_array($key,array('up','down','p_plus','p_minus'),true)?$columns:1;$cursor=max(0,min(count($items)-1,$cursor+(in_array($key,array('up','left','p_plus'),true)?-$step:$step)));return;}
  if($key!=='enter')return;$text=$items[$cursor];$chars=self::chars($w->spec['text']);$caret=max(0,min(count($chars),(int)cbml_get($w->spec,'caret',count($chars))));
  if($text==='Готово'){self::finishField($w,true);return;}if($text==='Отмена'){self::finishField($w,false);return;}
  if($text==='Аа'){$w->spec['caps']=!cbml_get($w->spec,'caps',false);$cursor=0;}
  elseif($text==='RU/EN'){$w->spec['latin']=!cbml_get($w->spec,'latin',false);$cursor=0;}
  elseif($text==='Влево')$caret=max(0,$caret-1);elseif($text==='Вправо')$caret=min(count($chars),$caret+1);elseif($text==='Начало')$caret=0;elseif($text==='Конец')$caret=count($chars);
  elseif($text==='Стереть'){if($caret>0){array_splice($chars,$caret-1,1);$caret--;}}
  elseif($text==='Удалить'){if($caret<count($chars))array_splice($chars,$caret,1);}
  elseif(count($chars)<12000){array_splice($chars,$caret,0,array($text==='Пробел'?' ':$text));$caret++;}
  $w->spec['text']=implode('',$chars);$w->spec['caret']=$caret;
 }
 static function filesRequest($w,$relative='',$offset=0){$w->spec['directory']=$relative;$root=cbml_get(cbml_get($w->spec,'roots',array()),cbml_get($w->spec,'root',''),array());CbmlA2EditorSources::request($w,'files',array('root'=>$root,'relative'=>$relative,'offset'=>$offset));}
 static function finishImage($w){$w->spec['cursor']=(int)cbml_get($w->spec,'image_cursor',0);unset($w->spec['image_field'],$w->spec['files'],$w->spec['query'],$w->spec['image_cursor'],$w->spec['file_source_cursor']);}
 static function fileBack($w){
  $q=cbml_get($w->spec,'query',array());$args=cbml_get($q,'args',array());$type=cbml_get($q,'type','');
  if($type==='files'){if(cbml_get($w->spec,'directory','')!==''){$parent=dirname($w->spec['directory']);self::filesRequest($w,$parent==='.'?'':$parent);}else CbmlA2EditorSources::request($w,'places');return;}
  if($type==='network'){CbmlA2EditorSources::request($w,empty($args['server'])?'places':'network');return;}
  unset($w->spec['files'],$w->spec['query']);$w->spec['cursor']=(int)cbml_get($w->spec,'file_source_cursor',0);
 }
 static function closeEditor($w){unset($w->spec['query']);self::store($w);return a2_action('close_and_run',array('post_action'=>a2_key('resume_cache',$w->parent->url)));}
 static function confirm($w,$action,$title,$text,$button){$w->spec['confirm']=array('action'=>$action,'title'=>$title,'text'=>$text,'button'=>$button);$w->spec['cursor']=0;}
 static function add($w,$episode){
  $c=self::edited($w);$s=self::season($w);$list=$episode?cbml_get($s,'episodes',array()):cbml_get($c,'seasons',array());$number=0;foreach($list as $item)$number=max($number,(int)$item['number']);$number++;
  self::enterLevel($w,$episode?'episode':'season');
  if($episode){$w->spec['episode_key']=$number;$w->spec['draft']['seasons'][$s['number']]['episodes'][$number]=array('added'=>true,'title'=>'Серия '.$number,'description'=>'','image'=>'');}
  else{$w->spec['season_key']=$number;$w->spec['draft']['seasons'][$number]=array('added'=>true,'title'=>'Сезон '.$number,'description'=>'','poster'=>'','episodes'=>array());}
 }
 static function save($w){
  $a=$w->parent;CbmlStore::write($a->path.'.edit21',$w->spec['draft']);$a->card=self::apply($a,$a->card,$w->spec['draft']);$a->card['_revision']=sha1(json_encode($a->card).microtime(true));CbmlStore::write($a->path,$a->card);self::native($a);
  unset($w->spec['query']);self::store($w);
  return CbmlA2Load::chain(array(CbmlNative::shell('gui_common','update_on_movie_change',array('movie_id'=>$a->mid,'movie_data_changed'=>1)),a2_action('close_and_run',array('post_action'=>a2_key('edited',$a->url)))));
 }
 static function networkSave($w){
  $n=cbml_get($w->spec,'network',array());$host=trim(cbml_get($n,'server',''));$dir=trim(cbml_get($n,'directory',''),'/');$name=trim(cbml_get($n,'name',''));
  if($name===''||$host===''||$dir===''||preg_match('/[\s\/@?#]/',$host)){$w->spec['error']='Укажите название, сервер и сетевую папку.';return self::redraw($w);}
  $path=implode('/',array_map('rawurlencode',explode('/',$dir)));$auth=cbml_get($n,'user','')!==''?rawurlencode($n['user']).':'.rawurlencode(cbml_get($n,'password','')).'@':'';
  $url=cbml_get($n,'protocol','SMB')==='NFS'?'nfs://'.$host.':/'.$path.':':'smb://'.$auth.$host.'/'.$path;
  return a2_action(CREATE_NETWORK_FOLDER_ACTION_ID,array('name'=>$name,'url'=>$url,'post_action'=>$w->key('net_created')));
 }
 static function input($w,$key){
  self::init($w);
  if($key==='tick'){$changed=CbmlA2EditorSources::pull($w);$revision=cbml_get($w->parent->card,'_revision','');if($revision!==cbml_get($w->spec,'preview_revision','')){$w->spec['preview_revision']=$revision;$changed=true;}if($changed)return self::redraw($w);return a2_action('change_behaviour',array('actions'=>$w->actions(),'timer'=>self::pending($w)?array('delay_ms'=>300):null));}
  if($key==='net_created'){unset($w->spec['network']);self::leave($w,true);$w->spec['files']=true;CbmlA2EditorSources::request($w,'places',array(),true);return self::redraw($w);}
  if($key==='source_woken'){CbmlA2EditorSources::request($w,'places',array(),true);return self::redraw($w);}
  if(isset($w->spec['field'])){self::keyboardInput($w,$key,self::keyboard($w));return self::redraw($w);}
  $rows=self::rows($w);$cursor=&$w->spec['cursor'];$cursor=max(0,min(max(0,count($rows)-1),(int)$cursor));
  if(in_array($key,array('up','down','left','right','p_plus','p_minus'),true)){$step=$key==='p_plus'||$key==='p_minus'?7:1;$cursor=max(0,min(count($rows)-1,$cursor+(in_array($key,array('up','left','p_plus'),true)?-$step:$step)));return self::redraw($w);}
  if($key==='return'){
   if(isset($w->spec['confirm'])){unset($w->spec['confirm']);$cursor=0;return self::redraw($w);}
   if(isset($w->spec['image_field'])){if(!empty($w->spec['files']))self::fileBack($w);else self::finishImage($w);return self::redraw($w);}
   if($w->spec['level']==='movie'){if($w->spec['draft']==cbml_get($w->spec,'initial_draft',array()))return self::closeEditor($w);self::confirm($w,'discard','Несохранённые изменения','Выйти из редактора без сохранения изменений?','Выйти без сохранения');return self::redraw($w);}
   self::leave($w,in_array($w->spec['level'],array('seasons','episodes'),true));return self::redraw($w);
  }
  if($key==='popup_menu'){
   if(in_array($w->spec['level'],array('season','episode'),true)){$key='delete';}
   elseif(preg_match('/^(season|episode):([0-9]+)$/D',$rows[$cursor][0],$m)){self::enterLevel($w,$m[1]);$w->spec[$m[1].'_key']=(int)$m[2];$key='delete';}else return null;
  }
  if($key!=='enter'&&$key!=='delete')return null;$row=$key==='delete'?array('delete'):$rows[$cursor];$cmd=$row[0];unset($w->spec['error']);
  if($cmd==='waiting')return null;
  if($cmd==='confirm_no'){unset($w->spec['confirm']);return self::redraw($w);}
  if($cmd==='confirm_yes'){$action=$w->spec['confirm']['action'];unset($w->spec['confirm']);if($action==='discard')return self::closeEditor($w);$s=self::season($w);if($w->spec['level']==='episode'){$e=self::object($w);$w->spec['draft']['seasons'][$s['number']]['episodes'][$e['number']]['deleted']=true;}else $w->spec['draft']['seasons'][$s['number']]['deleted']=true;self::leave($w,true);return self::redraw($w);}
  if($cmd==='save')return self::save($w);
  if($cmd==='cancel')return self::input($w,'return');
  if($cmd==='level_ok'||$cmd==='level_cancel'){self::leave($w,$cmd==='level_ok');return self::redraw($w);}
  if($cmd==='delete'){self::confirm($w,'delete','Удалить запись?','Будет удалена запись о '.($w->spec['level']==='season'?'сезоне':'серии').'. Файлы останутся на месте.','Удалить');return self::redraw($w);}
  if($cmd==='file_back'){if(!empty($w->spec['files']))self::fileBack($w);else self::finishImage($w);return self::redraw($w);}
  if($cmd==='file_clear'){self::setValue($w,$w->spec['image_field'][0],'');self::finishImage($w);return self::redraw($w);}
  if($cmd==='file_open'){$w->spec['file_source_cursor']=$cursor;$w->spec['files']=true;CbmlA2EditorSources::request($w,'places');return self::redraw($w);}
  if($cmd==='file_gallery'){$w->spec['file_source_cursor']=$cursor;$w->spec['files']=true;CbmlA2EditorSources::request($w,'gallery',array('page'=>1));return self::redraw($w);}
  if($cmd==='file_url'){self::editField($w,$w->spec['image_field'],(int)cbml_get($w->spec,'image_cursor',0));unset($w->spec['image_field'],$w->spec['files'],$w->spec['query']);return self::redraw($w);}
  if(strpos($cmd,'place:')===0){$id=substr($cmd,6);$root=cbml_get(cbml_get($w->spec,'roots',array()),$id,array());$w->spec['root']=$id;
   if(empty($root['path'])&&isset($root['native_id']))return a2_action(WAKE_NETWORK_FOLDER_ACTION_ID,array('folder_id'=>$root['native_id'],'post_action'=>$w->key('source_woken')));
   self::filesRequest($w);return self::redraw($w);
  }
  if(strpos($cmd,'dir:')===0){self::filesRequest($w,substr($cmd,4));return self::redraw($w);}
  if(strpos($cmd,'file_page:')===0){self::filesRequest($w,cbml_get($w->spec,'directory',''),(int)substr($cmd,10));return self::redraw($w);}
  if(strpos($cmd,'gallery_page:')===0){CbmlA2EditorSources::request($w,'gallery',array('page'=>(int)substr($cmd,13)));return self::redraw($w);}
  if(strpos($cmd,'img:')===0){self::setValue($w,$w->spec['image_field'][0],substr($cmd,4));self::finishImage($w);return self::redraw($w);}
  if($cmd==='retry'){$q=$w->spec['query'];CbmlA2EditorSources::request($w,$q['type'],$q['args'],true);return self::redraw($w);}
  if($cmd==='network'){CbmlA2EditorSources::request($w,'network');return self::redraw($w);}
  if(strpos($cmd,'network_host:')===0){CbmlA2EditorSources::request($w,'network',array('server'=>substr($cmd,13)));return self::redraw($w);}
  if($cmd==='new_network'||strpos($cmd,'new_network:')===0){self::enterLevel($w,'network_form');$w->spec['network']=array('protocol'=>'SMB','server'=>$cmd==='new_network'?'':substr($cmd,12));unset($w->spec['image_field'],$w->spec['files'],$w->spec['query']);return self::redraw($w);}
  if($cmd==='net_save')return self::networkSave($w);if($cmd==='net_cancel'){unset($w->spec['network']);self::leave($w,false);return self::redraw($w);}
  if($cmd==='net:protocol'){$old=cbml_get(cbml_get($w->spec,'network',array()),'protocol','SMB');$w->spec['network']['protocol']=$old==='SMB'?'NFS':'SMB';return self::redraw($w);}
  if($cmd==='add_season'||$cmd==='add_episode'){self::add($w,$cmd==='add_episode');return self::redraw($w);}
  if($cmd==='seasons'||$cmd==='episodes'){self::enterLevel($w,$cmd);return self::redraw($w);}
  if(preg_match('/^(season|episode):([0-9]+)$/D',$cmd,$m)){self::enterLevel($w,$m[1]);$w->spec[$m[1].'_key']=(int)$m[2];return self::redraw($w);}
  if(in_array($cmd,array('poster','bg','image'),true)){$w->spec['image_cursor']=$cursor;$w->spec['image_field']=$row;$cursor=0;unset($w->spec['files'],$w->spec['query']);return self::redraw($w);}
  self::editField($w,$row);return self::redraw($w);
 }
}
