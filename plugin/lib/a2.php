<?php
require_once dirname(__FILE__).'/a2_source.php';
require_once dirname(__FILE__).'/artwork.php';
require_once dirname(__FILE__).'/playback.php';
require_once dirname(__FILE__).'/filmography.php';
require_once dirname(__FILE__).'/franchise.php';
require_once dirname(__FILE__).'/a2_extra.php';
require_once dirname(__FILE__).'/a2_skin.php';
require_once dirname(__FILE__).'/a2_window.php';
function a2_action($id,$data=null,$params=null,$plugin='duplex'){
 if($plugin==='duplex'&&defined('DUPLEX_UI_HOST'))$plugin=DUPLEX_UI_HOST;
 if($id==='change_gcomps'&&isset($data['change_defs'])){foreach($data['change_defs'] as &$d)if(isset($d['children']))$d['children']=a2_lazy_images($d['children']);unset($d);}
 return array('handler_string_id'=>$id,'plugin_name'=>$plugin,'data'=>$data,'params'=>$params);
}
function a2_key($key,$url){return a2_action('plugin_handle_user_input',array('operation_timeout'=>30000),array('handler_id'=>'duplex','control_id'=>'a2_'.$key,'card'=>$url));}
// Scroll-pane interpolation uses a wrong origin in r25. Translate a compensated
// content panel instead; the pane itself only receives an atomic relative delta.
function a2_scroll($pane,$content,$dx,$dy,$w,$h,$state,$extra=array()){
 if(!$dx&&!$dy)return a2_action('change_gcomps',array('duration_multiplier'=>.8,'num_steps'=>10,'interrupt_disabled'=>true,'change_defs'=>$extra,'sel_state'=>$state));
 $defs=$animated=array();foreach($extra as $change){if(in_array(cbml_get($change,'transition'),array('default','fade'),true))$animated[]=$change;else $defs[]=$change;}$defs[]=array('id'=>$pane,'view_position'=>array('x'=>$dx,'y'=>$dy),'transition'=>'none');
 $defs[]=array('id'=>$content,'geom_def'=>array('w'=>$w,'h'=>$h,'align_def'=>array('x'=>$dx,'y'=>$dy)),'transition'=>'none');
 $after=a2_action('change_gcomps',array('duration_multiplier'=>.9,'num_steps'=>12,'interrupt_disabled'=>true,
  'change_defs'=>array_merge(array(array('id'=>$content,'geom_def'=>array('w'=>$w,'h'=>$h,'align_def'=>array('x'=>0,'y'=>0)),'transition'=>'default')),$animated),'sel_state'=>$state));
 return a2_action('change_gcomps',array('num_steps'=>1,'interrupt_disabled'=>true,'change_defs'=>$defs,'sel_state'=>$state,'post_action'=>($dx||$dy)?$after:null));
}
// Heavy image requests must not hold the native window's opening operation.
function a2_lazy_images($nodes){
 foreach($nodes as &$n){
  if(cbml_get($n,'kind')==='image'){$url=cbml_get(cbml_get($n,'specific_def',array()),'url','');if(preg_match('~^https?://|^file:///(?:tmp/mnt|storage|mnt)/~i',$url))$n['options']=(cbml_get($n,'options',0)|2)&~1;}
  if(isset($n['specific_def']['children']))$n['specific_def']['children']=a2_lazy_images($n['specific_def']['children']);
  if(isset($n['specific_def']['panel']['children']))$n['specific_def']['panel']['children']=a2_lazy_images($n['specific_def']['panel']['children']);
 }unset($n);return $nodes;
}
function a2_dialog($title,$body){
 $defs=array(array('kind'=>'label','specific_def'=>array('caption'=>$body),'params'=>array('max_lines'=>15)),
 array('kind'=>'button','name'=>'close','specific_def'=>array('caption'=>'OK','width'=>360,'push_action'=>a2_action('close_dialog_and_run',array('post_action'=>null)))));
 return a2_action('show_dialog',array('title'=>$title,'defs'=>$defs,'close_by_return'=>true,'initial_sel_ndx'=>1,'preferred_width'=>1350));
}
function a2_node($kind,$x,$y,$w,$h,$def,$id=null){
 return array('kind'=>$kind,'id'=>$id,'geom_def'=>array('w'=>$w,'h'=>$h,'align_def'=>array('x'=>$x,'y'=>$y)),'specific_def'=>$def);
}
function a2_local($s){return is_array($s)?cbml_get($s,'ru',cbml_get($s,'en',reset($s))):$s;}
class CbmlA2 {
 const ACCENT='#FFA69DE6';
 static function scene($bg,$chosen,$page){
  if(!$bg)return '';
  if($page==2 && count($bg)>2){
   $main=(int)$chosen%count($bg);
   foreach($bg as $i=>$url)if($i!=$main && $i!=($main+1)%count($bg))return $url;
  }
  return $bg[((int)$chosen+$page)%count($bg)];
 }
 static function formats($d,$file){
  $raw=array();
  foreach(array('quality','resolution','codec','video_codec','hdr','audio_codec','audio','audio_channels','channels','sound','format','video_format','audio_format') as $k){
   $v=cbml_get($file,$k,cbml_get($d,$k));
   if($k==='hdr'&&($v===true||$v===1||$v==='1'))$v='HDR';
   if(is_scalar($v)&&strlen((string)$v)<96&&!preg_match('~[?&]|://~',$v))$raw[]=(string)$v;
  }
  if(!empty($file['native']))$raw[]=cbml_get($file,'native_tags','');
  else $raw[]=cbml_get($d,'name','');
  $t=strtoupper(implode(' ',$raw));$out=array();
  $rules=array(
    array('8k'=>'8K|4320P','4k'=>'4K|2160P|3840X2160','uhd'=>'UHD|ULTRA HD','1080'=>'1080P?|1920X1080|FULL HD','2k'=>'2K','720'=>'720P|1280X720'),
    array('hdrplus'=>'HDR[ -]?10\+|HDR[ -]?10 PLUS','hdr10'=>'HDR[ -]?10','hdr'=>'HDR'),
    array('dv'=>'DOLBY[ -]?VISION|DOVI|DV'),
    array('hevc'=>'HEVC|H\.?265|X265','avc'=>'AVC|H\.?264|X264','av1'=>'AV1'),
    array('atmos'=>'ATMOS','truehd'=>'TRUE[ -]?HD','ddp'=>'DOLBY DIGITAL PLUS|DOLBY DIGITAL\+|DD\+|E-?AC-?3|DDP','dd'=>'AC-?3|DOLBY DIGITAL|DD','dtsx'=>'DTS:X','dtshd'=>'DTS[ -]?HD','dts'=>'DTS','aac'=>'AAC','flac'=>'FLAC'),
    array('71'=>'7[.,]1','51'=>'5[.,]1','20'=>'2[.,]0'),
    array('bluray'=>'BLU[ -]?RAY'));
  foreach($rules as $group)foreach($group as $id=>$re){
   if(preg_match('~(?<![A-Z0-9])(?:'.$re.')(?![A-Z0-9])~',$t)){$out[]=(string)$id;break;}
  }
  if(preg_match('~\bDOLBY\b~',$t)&&!preg_match('~DOLBY[ -]?(VISION|DIGITAL|ATMOS|TRUEHD)~',$t))$out[]='dolby';
  if(!empty($file['container']))array_unshift($out,strtolower($file['container']));
  if(!empty($file['dv_profile'])&&!in_array('dv',$out,true))$out[]='dv';
  if(!empty($file['dv_profile']))foreach($out as&$tag)if($tag==='dv')$tag='dv-p'.(int)$file['dv_profile'];unset($tag);
  return array_values(array_unique($out));
 }
 function tech($c){
  $x=96;$widths=CbmlStore::read(dirname(__FILE__).'/../a2/tech.json');
  foreach(cbml_get($c,'tech',array()) as $key){
   if(!isset($widths[$key]))continue;
   $w=$widths[$key];if($x+$w>1060)break;
   $this->img('tech-'.($key==='4k'?'4k-outline':$key),$x,538,$w,42);$x+=$w+14;
  }
  if(!empty($c['language'])&&is_string($c['language'])&&$x<920)$this->txt($c['language'],$x,533,1060-$x,47,25,'#FFAFAFA0');
 }

 public $pid,$person,$preparedScene107=null,$priorScene108=null;
 function preparedScene(){ $c=$this->card;$c['_art_index']=$this->pref[0];$r=DuplexMelange::card($c);$this->preparedScene107=$r['bg'];return $r['bg']; }
 public $base,$data,$original,$url,$card,$nodes,$pos,$pref;
 function img($url,$x,$y,$w,$h){
  if(!$url)return;
  if($url==='tmdb-rating'){
   /* The 200x88 artwork has transparent margins: its visible bounds are (2,4)-(197,86). */
   $scale=$h/82;$image=a2_node('image',-2*$scale,-4*$scale,200*$scale,88*$scale,array('url'=>'plugin_file://%duplex%/a2/tmdb-rating.png','alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true));
   $this->nodes[]=a2_node('panel',$x,$y,$w,$h,array('children'=>array($image)));return;
  }
  if(preg_match('/^(?:focus|b[0-5]1)$/D',$url))$url='lav-'.$url;
  if(strpos($url,'://')===false)$url='plugin_file://%duplex%/a2/'.$url.'.png';
  $this->nodes[]=a2_node('image',$x,$y,$w,$h,array('url'=>$url,'alpha'=>255,'keep_aspect_ratio'=>false,'upscale_enabled'=>true));
 }
 function txt($t,$x,$y,$w,$h,$size,$color='#FFFFFFE0',$lines=1,$align='left'){
  if(class_exists('DuplexNative',false))$t=DuplexNative::text($t);
  if($t!=='')$this->nodes[]=a2_node('ttf_label',$x,$y,$w,$h,array('text'=>(string)$t,'text_color'=>$color,'font_size'=>$size,'max_num_lines'=>$lines,'halign'=>$align==='center'?1:0,'fit'=>'insert_ellipsis'));
 }
 function __construct($data,$scope,$url,$in=array()){
  if(!preg_match('/^a2(?:v19|e19|v18|e18|v17|e17|v16|e16|v15|e15|v14|e14|v13|e13|e)?:([0-9]{1,12})(?::([a-f0-9]{24})(?::([012]))?)?$/D',$url,$m))throw new Exception('A2_ID');
  $this->url=$url;$this->cid=$m[1];$this->editorHost=strpos($url,'a2e')===0&&empty($m[2]);$this->data=$data.'/a2/'.$scope;
  $this->mid=CbmlNative::id($scope,$m[1]);$this->path=$this->data.'/'.$m[1].'.json';
  $this->card=CbmlStore::read($this->path);
  $this->pref=CbmlStore::read($this->path.'.prefs');if(!$this->pref)$this->pref=array(0,0);
  $this->pid=cbml_get($m,2);$this->job=(int)cbml_get($m,3,0);
  if($this->pid)$this->person=CbmlStore::read($this->data.'/'.($this->job===2?'writer-':($this->job?'director-':'actor-')).$this->pid.'.json');
  $s=json_decode(cbml_get($in,'parent_sel_state',cbml_get($in,'sel_state','')),true);
  $this->hadBackdrop=is_array($s)&&isset($s[6])?(bool)$s[6]:!empty($this->card['bg']);
  $this->seenRevision=is_array($s)?(string)cbml_get($s,4,cbml_get($this->card,'_revision','')):cbml_get($this->card,'_revision','');
  $this->seenHeaderHash=is_array($s)?(string)cbml_get($s,8,''):'';
  $this->pos=array(0,0);if(is_array($s)&&isset($s[7])){$this->preparedScene107=(string)$s[7];$this->priorScene108=(string)$s[7];}
  $this->franchiseViewShift=is_array($s)&&isset($s[9])?(int)$s[9]:$this->franchiseShift();
  if(is_array($s)&&isset($s[0],$s[1])&&is_int($s[0])&&is_int($s[1])&&$this->card){
   $n=$this->person?array($this->bioOverflow()?2:1,0,count($this->person['films'])):array(8,count($this->card['cast']),count($this->card['similar']),count($this->reviews()),min(7,count($this->facts())),count($this->franchise()));
   if(isset($n[$s[0]])&&$s[1]>=0&&$s[1]<$n[$s[0]])$this->pos=array($s[0],$s[1]);
   if($this->pos[0]===3&&isset($s[5])&&$s[5]!==CbmlA2Reviews::offset($this))$this->pos[1]=CbmlA2Reviews::offset($this)?1:0;
  }
 }
 public $seenRevision='',$seenHeaderHash='',$hadBackdrop=false,$franchiseViewShift=0;
 public $mid,$path,$cid,$editorHost=false,$job=0,$reviewRows=null,$factRows=null;
 static function restore($data,$scope,$url,$input=array()){
  $a=new self($data,$scope,$url,$input);
  return !empty($a->card['is_series'])?new CbmlA2Series($data,$scope,$url,$input):$a;
 }
 static function canOpen($data,$d,$in){
  return !CbmlMetadata::isSeries($d)&&!is_file($data.'/a2/off.json')&&
   !preg_match('/^(cat:series:|cbml_series|series_all)/',cbml_get($in,'selected_row_id',''))&&
   !preg_match('/^(cat:series:|cbml_series|series_all)/',cbml_get($in,'parent_media_url',''));
 }
 // One cached overview choice for cards and native ribbons. No I/O or lookup.
 static function description($d,$meta=array(),$previous=''){
  foreach(array(cbml_get(cbml_get($meta,'tmdb_details',array()),'overview',''),cbml_get($d,'description',''),cbml_get($meta,'description',''),$previous)as$value){
   $text=trim(strip_tags(html_entity_decode(a2_local($value),ENT_QUOTES,'UTF-8')));
   if($text!==''&&!preg_match('~^(?:x|х|[-—]+|[.]{2,}|n/a|null)$~iuD',$text))return $text;
  }return '';
 }
 function buildCard($d,$meta,$catalog,$allowSeries=false,$online=true){
  $previous=$this->card;$nativeArtwork=$meta;
  $tmdbSeed=array('name'=>$d['name'],'year'=>cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($d));
  $meta=DuplexTmdb::metadata($this->data,$tmdbSeed,$meta,false);
  $d['description']=self::description($d,$meta,cbml_get($previous,'desc',''));
  if(!empty($meta['tmdb_details']['runtime']))$d['time']=$meta['tmdb_details']['runtime'];
  if(!empty($meta['tmdb_details']['genres']))$d['genres']=$meta['genres'];
  if((empty($d['year'])||CbmlMetadata::isSeries($d))&&!empty($meta['year']))$d['year']=$meta['year'];
  if(empty($d['time'])&&!empty($meta['duration']))$d['time']=$meta['duration'];
  if(empty($d['genres'])&&!empty($meta['genres']))$d['genres']=$meta['genres'];
  if(empty($d['country'])&&!empty($meta['countries']))$d['country']=implode(', ',$meta['countries']);
  $seed=array('name'=>CbmlMetadata::seriesTitle($d['name']),'year'=>(int)cbml_get($d,'year',0),'sources'=>cbml_get($meta,'sources',array()),'is_series'=>CbmlMetadata::isSeries($d));
  $kid=CbmlA2Extra::filmId($seed,$this->data,false);
  if($kid&&class_exists('CbmlA2SeriesSource')){
   $staff=CbmlA2Extra::cached($this->data,'/api/v1/staff?filmId='.$kid,false);
   $credits=CbmlA2SeriesSource::crew(cbml_get($meta,'people',array()),array(),$staff);$meta['people']=$credits['people'];
   foreach($credits['maps'] as $pid=>$profile)CbmlStore::write($this->data.'/kp-credit-'.$pid.'.json',$profile);
  }
  $cast=$dirs=$directors=$writers=$genres=$ratings=$spec=$similar=array();
  $seenPeople=array();
  foreach(cbml_get($meta,'people',array()) as $p){
   $name=a2_local(cbml_get($p,'name',''));$personId=(string)cbml_get($p,'id','');
   $personKey=cbml_get($p,'type',-1).':'.CbmlMatch::normalize($name);if(isset($seenPeople[$personKey]))continue;$seenPeople[$personKey]=true;
   if(cbml_get($p,'type',-1)==1){$dirs[]=$name;if($personId!=='')$directors[]=array($name,'Режиссёр',a2_local(cbml_get($p,'imgPhoto','')),$personId);}
   if(cbml_get($p,'type',-1)==2&&$personId!=='')$writers[]=array($name,'Сценарист',a2_local(cbml_get($p,'imgPhoto','')),$personId);
   if(cbml_get($p,'type',-1)==0&&$personId!==''&&count($cast)<60)$cast[]=array($name,a2_local(cbml_get($p,'role','')),a2_local(cbml_get($p,'imgPhoto','')),$personId);
  }
  $director=implode(', ',$dirs);
  if(!$director&&is_string(cbml_get($d,'director')))$director=$d['director'];
  foreach(cbml_get($d,'genres',array()) as $g){
   $t=is_array($g)?cbml_get($g,'title',cbml_get($g,'name','')):$g;
   if(is_string($t)&&$t!==''&&!ctype_digit($t)&&!preg_match('/^[a-f0-9]{24}$/iD',$t))$genres[]=$t;
  }
  $time=(int)cbml_get($d,'time',0);$year=(int)cbml_get($d,'year',0);
  $line=array($year,$time?floor($time/60).' ч '.($time%60).' мин':'',implode(', ',array_slice($genres,0,2)),cbml_get($d,'age',''));
  foreach(array('imdb'=>'IMDb','kp'=>'КП') as $id=>$label)if(isset($meta['rating'][$id]['rating']))$ratings[]=$label.'  '.str_replace('.',',',sprintf('%.1f',$meta['rating'][$id]['rating']));
  if(!$ratings&&!empty($d['rating']))$ratings[]='Рейтинг  '.$d['rating'];

  $names=array();if(is_string(cbml_get($d,'country')))foreach(explode(',',$d['country']) as $v)$names[]=self::countryName(trim($v));
  if($names)$ratings[]=implode(', ',$names);
  if(!empty($d['studio'])&&is_string($d['studio']))$ratings[]=$d['studio'];
  $file=isset($d['files'][0])?$d['files'][0]:array();
  foreach(array('quality','resolution','codec','hdr','audio_codec','language') as $k){
   $v=cbml_get($file,$k,cbml_get($d,$k));if(is_string($v)&&strlen($v)<45&&!preg_match('~[/?&]~',$v))$spec[]=$v;
  }
  if(preg_match_all('/\b(4K|UHD|HDR10|HDR|2160p|1080p|Dolby Vision|HEVC|Blu-Ray)\b/iu',$d['name'],$m))$spec=array_merge($spec,$m[0]);
  $groups=isset($catalog['tabs']['movies'])?$catalog['tabs']['movies']:array();
  $scores=array();
  foreach($groups as $g){
   if(empty($g['id'])||!in_array($d['id'],$g['items']))continue;
   foreach($g['items'] as $id){
    if($id==$d['id']||empty($catalog['items'][$id]['poster']))continue;
    $s=$catalog['items'][$id];
    if(cbml_get($s,'tab','movies')!=='movies')continue;
    $scores[$id]=cbml_get($scores,$id,0)+100+min(10,(float)cbml_get($s,'rating',0));
   }
  }
  arsort($scores);
  // Catalogue IDs identify playable versions; title/poster are shared by FHD and 4K.
  foreach(array_keys($scores) as $id){
   $s=$catalog['items'][$id];$name=CbmlMetadata::cleanTitle($s['name']);
   $similar[]=array($name,$s['poster'],(string)$id);
   if(count($similar)===10)break;
  }
  $nativeRelated=DuplexNative::cachedRecommendations($d);if($nativeRelated)$similar=$nativeRelated;
  $logo=CbmlMetadata::url(cbml_get($d,'logo',''));$bg=cbml_get($meta,'imgBackdrops',array());
  {
   $nativeLogo=CbmlPreview::seriesLogo($meta);
   $art=array();
   if($nativeLogo!=='')$logo=$nativeLogo;
   if($nativeLogo==='')$logo=cbml_get($art,'logo',$logo);
   if(count($bg)<3&&!empty($art['background'])){
    $same=false;
    foreach($bg as $v)if(basename(parse_url($v,PHP_URL_PATH))===basename($art['background']))$same=true;
    if(!$same)$bg[]=$art['background'];
   }
   if(empty($d['studio'])&&!empty($art['studio']))$ratings[]=$art['studio'];
  }
  
  $this->card=array('name'=>CbmlMetadata::isSeries($d)?CbmlMetadata::seriesTitle($d['name']):CbmlMetadata::cleanTitle($d['name']),'year'=>$year,'line'=>implode('    •    ',array_filter($line)),
   'duration'=>$time,'genres'=>$genres,'age'=>cbml_get($d,'age',''),'original'=>(string)cbml_get($d,'original_name',''),'ratings'=>implode('     •     ',$ratings),'desc'=>trim(strip_tags(cbml_get($d,'description',a2_local(cbml_get($meta,'description',''))))),'director'=>$director,'directors'=>$directors,'writers'=>$writers,'cast'=>$cast,'names'=>CbmlPreview::actors($d,$meta),
   'tech'=>self::formats($d,$file),'dv_profile'=>(int)cbml_get($file,'dv_profile',0),'language'=>cbml_get($file,'language',cbml_get($d,'language','')),
   'poster'=>CbmlA2Images::url(cbml_get($d,'poster',''),240,360,16,'cover')?:CbmlMetadata::url(cbml_get($d,'poster','')),'sources'=>cbml_get($meta,'sources',array()),
   '_native_id'=>$this->mid,'_logo_source'=>cbml_get($meta,'_duplex_logo_source',$nativeLogo?'dune':'legacy'),'similar'=>$similar,'bg'=>array_values(array_unique($bg)),'logo'=>$logo,'spec'=>implode('     ',array_unique($spec)));
  $this->card=DuplexArtwork::select($this->data,DuplexTmdb::enrichCard($this->data,CbmlA2Extra::enrichCard($this->data,$this->card,false)),$nativeArtwork,$previous);$this->card['franchise']=DuplexFranchise::items($this->data,$this->card,false);$this->reviewRows=$this->factRows=null;
  if($previous&&CbmlMatch::normalize(CbmlMetadata::seriesTitle($previous['name']))===CbmlMatch::normalize(CbmlMetadata::seriesTitle($this->card['name']))&&(!cbml_get($previous,'year')||!$year||abs($previous['year']-$year)<=1)){
   foreach(array('logo','poster','desc','cast','directors','writers','director','names','similar')as $field)if(empty($this->card[$field])&&!empty($previous[$field]))$this->card[$field]=$previous[$field];

   $this->card['sources']=array_merge(cbml_get($previous,'sources',array()),$this->card['sources']);
   if(!preg_match('/КП\s+/u',$this->card['ratings'])&&preg_match('/КП  [0-9,]+/u',cbml_get($previous,'ratings',''),$kp))$this->card['ratings']=$kp[0].'     •     '.$this->card['ratings'];
  }
  $this->card=CbmlA2Editor::apply($this,$this->card);return $this->card;
 }
 function prepare($d,$meta,$catalog,$native,$allowSeries=false,$online=true,$store=true){
  if(CbmlMetadata::isSeries($d)&&!$allowSeries)return $native;
  $this->buildCard($d,$meta,$catalog,$allowSeries,$online);
  if($store)CbmlStore::write($this->path,$this->card);
  if($online&&$store)CbmlA2Extra::warm($this->data,$this->path);
  $open=cbml_open($this->url,$d['name']);
  if($native['handler_string_id']==='composite'){
   $k=count($native['data']['actions'])-1;
   if(cbml_get($native['data']['actions'][$k]['params'],'control_id')!=='file_movie')return $native;
   $native['data']['actions'][$k]=$open;return $native;
  }
  return $open;
 }
 function native(){return CbmlNative::shell('entry','file_movie',array('movie_id'=>$this->mid));}
 function openActor($p,$catalog,$job=0){
  $fallback=CbmlNative::shell('entry','person',array('person_id'=>$p[3]));
  if(!preg_match('/^[a-f0-9]{24}$/D',$p[3]))return $fallback;
  try{
   $a=CbmlA2Source::person($p[3],$this->data,$p,$catalog,$job);
   if(!$a)return $fallback;
   $a=CbmlA2Extra::enrichPerson($this->data,$this->card,$a,$job);
   CbmlStore::write($this->data.'/'.($job===2?'writer-':($job?'director-':'actor-')).$p[3].'.json',$a);
   $profile=self::restore(dirname(dirname($this->data)),basename($this->data),$this->url.':'.$p[3].($job?':'.$job:''));CbmlA2Prefetch::start($profile);
   return cbml_open($this->url.':'.$p[3].($job?':'.$job:''),$a['name']);
  }catch(Exception $e){return $fallback;}
 }
 function personDraw(){
  $a=$this->person;$c=$this->card;$this->nodes=array();list($row,$x)=$this->pos;
  if(!$c['bg'])$this->img('gui_skin://images/bg.jpg',0,0,1920,1080);
  if($c['bg']){
   $this->img(self::scene($c['bg'],$this->pref[0],2),0,0,1920,1080);
   $this->img('cast-shade',0,0,1920,1080);
   $this->img('window-dim',0,0,1920,1080);
  }
  if(!$c['bg'])$this->img('actor-shade',0,0,1920,1080);
  $this->photo($a['photo'],96,77,294,441);
  $this->txt($a['name'],436,56,1230,98,66);
  $sub=$a['original']!==$a['name']?$a['original']:'';
  if($a['info'])$sub.=($sub?'    •    ':'').$a['info'];
  $this->txt($sub,440,156,1170,56,30,'#FFFFFF40');
  $preview=$this->bioLines();
  foreach(array_slice($preview,0,5) as $i=>$line)$this->txt($line.($i===4&&count($preview)>5?'…':''),440,226+40*$i,1040,40,31);
  $this->nodes[]=$this->personButton(2,!$row&&$x===0,434,463);
  if($this->bioOverflow())$this->nodes[]=$this->personButton(4,!$row&&$x===1,552,463);
  if($a['films']){
   $this->txt('Фильмы',96,582,900,60,37,'#FFE9ECF1');
   $this->posters($a['films'],$row===2,$x,665);
  }
  return $this->nodes;
 }
 function personInput($key){
  list($row,$x)=$this->pos;$a=$this->person;
  if($key==='info')return CbmlA2Window::open($this,'actor');
  if($key==='popup_menu')return $this->actorNative();
  if($key==='enter'||$key==='play'){
   if(!$row){if($key==='play')return null;if($x===1)return CbmlA2Window::open($this,'actor');return cbml_input('favorite_toggle',array('card'=>$this->url,'parent_sel_state'=>$this->serialState()));}
   $m=$a['films'][$x];
   return DuplexFilmography::open($this,$m);
  }
  if($key==='down'&&!$row&&$a['films']){$row=2;$x=0;}
  elseif($key==='up'){$row=0;$x=0;}
  elseif($row&&$key==='right')$x=min($x+1,count($a['films'])-1);
  elseif(!$row&&$key==='right')$x=min($this->bioOverflow()?1:0,$x+1);
  elseif($key==='left')$x=max(0,$x-1);
  return $this->moveTo($row,$x);
 }
 function actorNative(){return CbmlNative::shell('entry','person',array('person_id'=>$this->pid));}
 function frame($left,$y){return CbmlA2Skin::frame($left,$y,195,292);}
 function photo($url,$x,$y,$w,$h){
  $url=CbmlA2Source::photoUrl($url);
  $fallback='plugin_file://%duplex%/a2/avatar-portrait.png';
  if(!$url)$url=$fallback;
  if(strpos($url,'://')===false)$url='plugin_file://%duplex%/a2/'.$url.'.png';
  $this->nodes[]=CbmlA2Skin::roundedImage($url,$x,$y,$w,$h,12,null,255,true,$fallback);
 }
 function portrait($url,$x,$y,$diameter=166){
  $url=CbmlA2Source::photoUrl($url);$diameter=max(32,min(332,(int)$diameter));
  $fallback='plugin_file://%duplex%/a2/avatar-portrait.png';if(!$url)$url=$fallback;
  $this->nodes[]=CbmlA2Skin::roundedImage($url,$x,$y,$diameter,$diameter,(int)($diameter/2),null,255,false,$fallback,'portrait');
 }
 function bioLines(){return $this->person?CbmlA2Window::lines(trim(preg_replace('/\s+/u',' ',$this->person['facts'])),1040,31):array();}
 function bioOverflow(){return count($this->bioLines())>5;}
 function reviews($online=false){if($online)CbmlA2Extra::reviews($this->data,$this->card,true);if($online||$this->reviewRows===null)$this->reviewRows=CbmlA2Reviews::batch($this);return $this->reviewRows;}
 function reviewSource(){foreach($this->reviews()as$r)if(empty($r['_prev'])&&empty($r['_next']))return cbml_get($r,'source','Кинопоиск');return '';}
 function facts($online=false){if($online||$this->factRows===null)$this->factRows=CbmlA2Extra::facts($this->data,$this->card,$online);return $this->factRows;}
 function franchise(){return empty($this->card['is_series'])&&DuplexFranchise::enabled($this->data)?cbml_get($this->card,'franchise',array()):array();}
 function franchiseShift(){return $this->franchise()?550:0;}
 /* Reserve the extra row before async franchise metadata arrives. */
 function contentHeight(){return 3070;}
 function factsTop(){return ($this->reviews()?1650:960)+$this->franchiseShift();}
 function browseHint(){
  $row=$this->pos[0];if($row===5){if(!empty($this->card['similar']))return '';if($this->reviews())return 'Отзывы · '.$this->reviewSource().' · ВНИЗ';return $this->facts()?'Интересная информация · ВНИЗ':'';}if($row<1||$row>=4)return '';
  if($row===1&&($this->franchise()||$this->card['similar']))return '';
  if($row<3&&$this->reviews())return 'Отзывы · '.$this->reviewSource().' · ВНИЗ';
  if($this->facts())return 'Интересная информация · ВНИЗ';
  return '';
 }
 function hintNodes(){
  $old=$this->nodes;$this->nodes=array();$this->txt($this->browseHint(),0,0,1728,40,27,'#FFE9ECF1',1,'center');$kids=$this->nodes;$this->nodes=$old;return $kids;
 }
 function cardAsset($name){if(preg_match('/^(b[0-5]1|focus)$/',$name))$name='lav-'.$name;return 'plugin_file://%duplex%/a2/'.$name.'.png';}
 function buttonBox($index){return array(86+108*$index+($index?52:0),$index?92:144);}
 function stripOffset($x){return max(0,$x-2)*584;}
 static function excerpt($text,$limit=360){
  $text=(string)$text;if(!preg_match('/^(.{'.(int)$limit.'})(.)/us',$text,$m))return $text;
  $short=$m[1];$space=strrpos($short,' ');if($space!==false&&$space>strlen($short)/2)$short=substr($short,0,$space);return rtrim($short).'…';
 }
 function articleStrip($data,$row,$top,$prefix){
  $saved=$this->nodes;$this->nodes=array();$selected=$this->pos[0]===$row?$this->pos[1]:-1;
  foreach($data as $i=>$item){
   $left=96+584*$i;$active=$selected===$i;
   $this->nodes[]=a2_node('panel',$left,0,558,470,array('children'=>array(
    a2_node('image',0,0,558,470,array('url'=>$this->cardAsset('review-panel'),'alpha'=>$active?0:255),$prefix.'_off_'.$i),
    a2_node('image',0,0,558,470,array('url'=>$this->cardAsset('review-selected'),'alpha'=>$active?255:0),$prefix.'_on_'.$i))),$prefix.'_bg_'.$i);
   if(!empty($item['_next'])||!empty($item['_prev'])){
    $previous=!empty($item['_prev']);$reviewFailed=!$previous&&CbmlA2Reviews::failed($this,$item['offset']);
    $this->kpLogo($left+199,46,160);
    $this->txt('КИНОПОИСК',$left+28,230,502,45,29,'#FFF1F3F7',1,'center');
    $this->txt($previous?'Читать предыдущие отзывы':(CbmlA2Reviews::pending($this)?'Загрузка отзывов…':($reviewFailed?'Кинопоиск не ответил':'Читать следующие отзывы')),$left+28,300,502,94,34,'#FFE9ECF1',2,'center');
    $this->txt($previous?'OK · Назад':($reviewFailed?'OK · Повторить':'OK · Продолжить'),$left+28,405,502,40,25,$active?self::ACCENT:'#FFE9ECF1',1,'center');$this->nodes[count($this->nodes)-1]['id']=$prefix.'_more_'.$i;continue;
   }
   $fact=$prefix==='facts';$color=$fact?'#FFB7C7DA':(cbml_get($item,'type')==='POSITIVE'?'#FF92C2AC':(cbml_get($item,'type')==='NEGATIVE'?'#FFD5A0A0':'#FFB7C7DA'));
   $this->txt($fact?($i+1).' из '.count($data):cbml_get($item,'author',''),$left+28,26,502,38,22,$color);
   $this->txt(cbml_get($item,'title',$fact?'Факт':'Отзыв'),$left+28,76,502,88,31,'#FFE9ECF1',2);
   $text=cbml_get($item,'text','');if($fact&&cbml_get($item,'spoiler'))$text='Содержит спойлер. Нажмите OK, чтобы прочитать.';
   $this->txt(self::excerpt($text),$left+28,175,502,204,27,'#FFCBD3DE',5);
   $this->txt('Читать полностью  ›',$left+28,405,502,40,25,$active?self::ACCENT:'#FFE9ECF1');$this->nodes[count($this->nodes)-1]['id']=$prefix.'_more_'.$i;
  }
  $kids=$this->nodes;$this->nodes=$saved;
  $this->nodes[]=a2_node('scroll_pane',0,$top,1920,474,array('panel'=>array('children'=>array(a2_node('panel',0,0,max(1920,192+584*count($data)),474,array('children'=>$kids,'alpha'=>255),$prefix.'_content'))),'view_width'=>max(1920,192+584*count($data)),'view_height'=>474,'view_position'=>array('x'=>$this->stripOffset(max(0,$selected)),'y'=>0)),$prefix.'_strip');
 }
 function watched(){
  if(class_exists('WatchHistory',false)){$wh=WatchHistory::get_instance();$wh->ensure_loaded();if(method_exists($wh,'get_movie_display_item')){$state=null;$item=$wh->get_movie_display_item($this->mid,$state);return $state?$wh->movie_item_is_watched($state,$item):$wh->movie_is_watched($this->mid);}return $wh->movie_is_watched($this->mid);}
  $base=rtrim(getenv('FS_PREFIX'),'/');$marks=$base.'/config/watch_history/watched_movies.txt';
  if(is_file($marks)){
   foreach(preg_split('/\r?\n/',(string)@file_get_contents($marks)) as $line){
    if($line===''||$line[0]==='-')continue;
    $parts=explode("\t",$line,2);$id=count($parts)>1?$parts[1]:$parts[0];
    if($id===$this->mid&&(count($parts)===1||(int)$parts[0]>0))return true;
   }
   return false;
  }
  return (bool)CbmlStore::read($this->path.'.watched');
 }
 function nativePlay(){CbmlA2Prefetch::cancel($this);return DuplexNative::play($this);}

 function browseOffset($row){$shift=$this->franchiseShift();return $row===5?373:($row===2?373+$shift:($row===3?945+$shift:($row===4?$this->factsTop()-15:0)));}
 function posterLabel($title){
  return a2_node('ttf_label',0,0,1728,65,array('text'=>$title,'font_size'=>29,'text_color'=>'#FFFFFFE0','halign'=>1,'max_num_lines'=>1,'fit'=>'insert_ellipsis'));
 }
 function moveTo($row,$x){
  $old=$this->pos;$this->pos=array($row,$x);
  if(!$this->person&&$row===0&&$old[0]===0){
   $labels=$this->buttonLabels();
   $changes=array();foreach(array_unique(array($old[1],$x)) as $i){
    $active=$i===$x;
    $changes[]=array('id'=>'button_on_'.$i,'props'=>array('alpha'=>$active?255:0),'transition'=>'default');
    $changes[]=array('id'=>'button_off_'.$i,'props'=>array('alpha'=>$active?0:255),'transition'=>'default');
   }
   $box=$this->buttonBox($x);$changes[]=array('id'=>'button_caption','geom_def'=>array('w'=>300,'h'=>32,'align_def'=>array('x'=>$box[0]+$box[1]/2-150,'y'=>107)),'children'=>array($this->buttonCaption($labels[$x])),'transition'=>'none');
   return a2_action('change_gcomps',array('duration_multiplier'=>.65,'num_steps'=>10,'interrupt_disabled'=>true,'change_defs'=>$changes,'sel_state'=>$this->serialState()));
  }
  if(!$this->person&&(($row===0)!==($old[0]===0))){
   /* Split the already visible prepared frame into identical layers before
    * moving the header, so its title follows the existing animation. */
   if(!DuplexArtworkScene::remote($this->card,$this->pref[0]))$this->preparedScene107='';
   $nodes=a2_lazy_images($this->draw());
   foreach($nodes as &$node){
    if($node['id']==='buttons')$node['geom_def']['align_def']['y']=$old[0]?20:590;
    if($node['id']==='browse'){$node['geom_def']['align_def']['y']=$old[0]?150:692;$node['geom_def']['h']=$old[0]?858:388;}
    if($node['id']==='header')$node['geom_def']['align_def']['y']=$old[0]?-590:0;
   }unset($node);
   $animate=a2_action('change_gcomps',array('duration_multiplier'=>1.2,'num_steps'=>18,'interrupt_disabled'=>true,'change_defs'=>array(
    array('id'=>'buttons','geom_def'=>array('w'=>1920,'h'=>136,'align_def'=>array('x'=>0,'y'=>$row?20:590)),'transition'=>'default'),
    array('id'=>'browse','geom_def'=>array('w'=>1920,'h'=>$row?858:388,'align_def'=>array('x'=>0,'y'=>$row?150:692)),'transition'=>'default'),
    array('id'=>'header','geom_def'=>array('w'=>1920,'h'=>590,'align_def'=>array('x'=>0,'y'=>$row?-590:0)),'transition'=>'default')),'sel_state'=>$this->serialState()));
   return a2_action('change_gcomps',array('change_defs'=>array(array('id'=>'page','children'=>$nodes,'transition'=>'none')),'sel_state'=>$this->serialState(),'post_action'=>$animate));
  }
  if(!$this->person&&$row===$old[0]&&($row===3||$row===4)){
   $prefix=$row===3?'reviews':'facts';$changes=array();
   foreach(array_unique(array($old[1],$x)) as $i){$active=$i===$x;
    $changes[]=array('id'=>$prefix.'_on_'.$i,'props'=>array('alpha'=>$active?255:0),'transition'=>'default');
    $changes[]=array('id'=>$prefix.'_off_'.$i,'props'=>array('alpha'=>$active?0:255),'transition'=>'default');
    $changes[]=array('id'=>$prefix.'_more_'.$i,'props'=>array('color'=>$active?self::ACCENT:'#FFE9ECF1'),'transition'=>'default');
   }
   return a2_scroll($prefix.'_strip',$prefix.'_content',$this->stripOffset($x)-$this->stripOffset($old[1]),0,max(1920,192+584*count($row===3?$this->reviews():$this->facts())),474,$this->serialState(),$changes);
  }
  if(!$this->person&&$row===1&&$old[0]===1){
   $changes=array(array('id'=>'portrait_focus','geom_def'=>array('w'=>190,'h'=>190,'align_def'=>array('x'=>117+249*$x,'y'=>0)),'transition'=>'default'));
   foreach(array_unique(array($old[1],$x)) as $i)$changes[]=array('id'=>'actor'.$i,'props'=>array('color'=>$i===$x?self::ACCENT:'#FFFFFFE0'),'transition'=>'default');
   return $this->horizontalMove('cast',$old[1],$x,count($this->card['cast']),249,7,280,$changes);
  }
  if(!$this->person&&$row===5&&$old[0]===5){
   $films=$this->franchise();$rim=$this->frame(96+219*$x,14);
   return $this->horizontalMove('franchise',$old[1],$x,count($films),219,8,324,array(
    array('id'=>'franchise_rim','geom_def'=>$rim['geom_def'],'transition'=>'default'),
    array('id'=>'franchise_caption','children'=>array($this->posterLabel($films[$x][0])),'transition'=>'none')));
  }
  if(!$this->person&&$row===2&&$old[0]===2){
   $rim=$this->frame(96+219*$x,14);return $this->horizontalMove('posters',$old[1],$x,count($this->card['similar']),219,8,324,array(array('id'=>'rim','geom_def'=>$rim['geom_def'],'transition'=>'default'),array('id'=>'caption','children'=>array($this->posterLabel($this->card['similar'][$x][0])),'transition'=>'none')));
  }
  if(!$this->person&&$row>0&&$old[0]>0){
   $kids=$this->browseNodes();
   return a2_scroll('browse','browse_content',0,$this->browseOffset($row)-$this->browseOffset($old[0]),1920,$this->contentHeight(),$this->serialState(),array(
    array('id'=>'browse_content','children'=>$kids,'transition'=>'none'),
    array('id'=>'browse_hint','children'=>$this->hintNodes(),'transition'=>'none')));
  }
  if($this->person&&$row===2&&$old[0]===2){
   $rim=$this->frame(96+219*$x,14);return $this->horizontalMove('posters',$old[1],$x,count($this->person['films']),219,8,324,array(array('id'=>'rim','geom_def'=>$rim['geom_def'],'transition'=>'default'),array('id'=>'caption','children'=>array($this->posterLabel($this->person['films'][$x][0])),'transition'=>'none')));
  }
  return $this->update($old[0]!==$row);
 }
  function posters($films,$focus,$x,$y,$prefix='posters'){
   $saved=$this->nodes;$this->nodes=array();$stem=$prefix==='posters'?'poster':$prefix.'_poster';
   foreach($films as$i=>$m)$this->nodes[]=CbmlA2Skin::roundedImage($m[1],96+219*$i,14,195,292,16,$stem.$i,255,true);
   if($focus&&isset($films[$x])){$rim=$this->frame(96+219*$x,14);if($prefix!=='posters')$rim['id']=$prefix.'_rim';$this->nodes[]=$rim;}
   $kids=$this->nodes;$this->nodes=$saved;$this->nodes[]=$this->horizontalPane($prefix,$kids,$y-14,324,count($films),219,8,$focus?$x:0);
   if($focus&&isset($films[$x]))$this->nodes[]=a2_node('panel',96,$y+309,1728,65,array('children'=>array($this->posterLabel($films[$x][0])),'alpha'=>255),$prefix==='posters'?'caption':$prefix.'_caption');
  }
 static function countryName($name){
  $countries=array('US'=>'США','RU'=>'Россия','GB'=>'Великобритания','CN'=>'Китай','JP'=>'Япония','KR'=>'Южная Корея','FR'=>'Франция','DE'=>'Германия','CA'=>'Канада','IT'=>'Италия','ES'=>'Испания','AU'=>'Австралия','IN'=>'Индия','South Korea'=>'Южная Корея','Russia'=>'Россия','USA'=>'США','United States'=>'США','United States of America'=>'США','UK'=>'Великобритания','France'=>'Франция','Germany'=>'Германия','Canada'=>'Канада','China'=>'Китай','Japan'=>'Япония','United Kingdom'=>'Великобритания','Italy'=>'Италия','Spain'=>'Испания','Australia'=>'Австралия','India'=>'Индия');
  return cbml_get($countries,$name,$name);
 }
 static function displayLine($line){$parts=explode('    •    ',$line);$out=array();foreach($parts as $part)if(!preg_match('/\b[a-f0-9]{24}\b/i',$part))$out[]=$part;return implode('    •    ',$out);}
  function kpLogo($x,$y,$size){$this->img($size<=64?'kp-orange-84':'kp-orange-512',$x,$y,$size,$size);}
  function headerNodes($prepared=null){ $c=$this->card;$c['_art_index']=$this->pref[0];$page=DuplexMelange::header($c);return $page['defs']; }
 /* Fit known local artwork to cover the screen without changing its aspect ratio.
    Unknown remote dimensions are left to the firmware, without synchronous I/O. */
 static function coverRect($w,$h){
  $w=(int)$w;$h=(int)$h;if($w<1||$h<1)return array(0,0,1920,1080);
  $scale=max(1920/$w,1080/$h);$dw=(int)ceil($w*$scale);$dh=(int)ceil($h*$scale);
  return array((int)floor((1920-$dw)/2),(int)floor((1080-$dh)/2),$dw,$dh);
 }
 static function backdropRect($url){
  $file='';$source=CbmlA2Images::source($url);
  if(is_string($source)&&substr($source,0,1)==='/'&&is_file($source))$file=$source;
  elseif(strpos($url,'file://')===0){
   $local=substr($url,7);$prefix=CbmlA2Images::dir().'/source-';
   if(strpos($local,$prefix)===0&&preg_match('~source-[a-f0-9]{40}[.]bin$~D',$local)&&is_file($local))$file=$local;
  }
  $size=$file!==''?@getimagesize($file):false;
  return $size?self::coverRect($size[0],$size[1]):array(0,0,1920,1080);
 }
 function backdropImage($url,$fallback=null){
  $g=self::backdropRect($url);
  return a2_node('image',$g[0],$g[1],$g[2],$g[3],array('url'=>$url,'not_loaded_url'=>$fallback,'load_failed_url'=>$fallback,'alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true),'backdrop_main');
 }
 function backdropNodes(){
  $c=$this->card;$c['_art_index']=$this->pref[0];$this->nodes=array();$row=$this->pos[0];
  if(!$row){
   $cardBack=DuplexMelange::card($c);$prepared=$cardBack['bg'];
   if($prepared||$c['bg'])$this->nodes[]=$this->backdropImage($prepared?$prepared:$c['bg'][$this->pref[0]%count($c['bg'])],$cardBack['nl']);
   if($cardBack['mask']){$this->img($cardBack['mask'],0,0,1920,1080);$this->nodes[count($this->nodes)-1]['id']='backdrop_mask';}
   else $this->nodes[]=a2_node('panel',0,0,1920,1080,array('children'=>array(),'alpha'=>0),'backdrop_mask');
  }elseif($c['bg']||DuplexArtworkScene::remote($c,$this->pref[0])){
   $bg=DuplexArtworkScene::plain($c,$this->pref[0]);$this->nodes[]=$this->backdropImage($bg);
   $this->img('cast-shade',0,0,1920,1080);$this->img('window-dim',0,0,1920,1080);
  }
  return $this->nodes;
 }
  function atlas($name,$rect,$x,$y,$w,$h,$id=null){
   $sx=$w/$rect[2];$sy=$h/$rect[3];return a2_node('panel',$x,$y,$w,$h,array('children'=>array(a2_node('image',-$rect[0]*$sx,-$rect[1]*$sy,1254*$sx,1254*$sy,array('url'=>$this->cardAsset($name),'alpha'=>255,'keep_aspect_ratio'=>false,'upscale_enabled'=>true)))),$id);
  }
  static function buttonSpecs(){return array(array('play','',0),array('info','Информация',4),array('favorite','Избранное',2),array('watched','Просмотрено',3),array('trailers','Трейлеры',1),array('edit','Редактировать данные',5),array('art','Сменить фан-арт',6),array('extras','Дополнительные материалы',7));}
  function buttonLabels(){$labels=array();foreach(self::buttonSpecs()as$s)$labels[]=$s[1];$labels[0]=DuplexPlayback::caption($this);return $labels;}
  function buttonNodes($favorite=null,$watched=null){
   $this->nodes=array();list($row,$x)=$this->pos;if($watched===null)$watched=$this->watched();if($favorite===null)$favorite=DuplexMarks::favorite($this);

   for($i=0;$i<8;$i++){
    $box=$this->buttonBox($i);$selected=!$row&&$i===$x;$kids=array();
    foreach(array(0,1) as $on)$kids[]=a2_node('image',0,0,$box[1],92,array('url'=>$this->cardAsset('button-'.$box[1].'-'.$on.'-'.(($i===3&&$watched)||($i===2&&$favorite)?1:0)),'alpha'=>$on===(int)$selected?255:0,'keep_aspect_ratio'=>false,'upscale_enabled'=>true),'button_'.($on?'on_':'off_').$i);
    $specs=self::buttonSpecs();$kids[]=$this->buttonGlyph($specs[$i][2],$box[1]);
    $this->nodes[]=a2_node('panel',$box[0],6,$box[1],92,array('children'=>$kids),'button_'.$i);
   }
   $labels=$this->buttonLabels();
   if($favorite)$labels[2]='В избранном';if(!$watched)$labels[3]='Отметить просмотренным';
   $box=$this->buttonBox($x);$this->nodes[]=a2_node('panel',$box[0]+$box[1]/2-150,107,300,32,array('children'=>array($this->buttonCaption(!$row?$labels[$x]:''))),'button_caption');return $this->nodes;
  }
  function buttonGlyph($i,$width=92){
   $rects=array(array(88,255,170,199,151.5,354.0),array(351,225,238,239,468.9,369.1),array(671,245,222,212,782.3,359.5),array(980,268,218,177,1089.7,361.4),array(120,793,65,230,155.4,914.3),array(350,811,243,188,468.7,890.3),array(643,802,256,229,763.4,914.6),array(954,807,250,199,1083.3,910.4));
   if($i===2)return a2_node('image',($width-36)/2,28,36,36,array('url'=>$this->cardAsset('thumb-up'),'alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true));
   $r=$rects[$i];$scale=36/max($r[2],$r[3]);$iw=$r[2]*$scale;$ih=$r[3]*$scale;return $this->atlas('buttons-atlas',$r,($width-$iw)/2,(92-$ih)/2,$iw,$ih);
  }
  function personButton($index,$selected,$left,$top,$favorite=null){
   if($favorite===null)$favorite=DuplexMarks::favorite($this);
   $kids=array(a2_node('image',0,0,92,92,array('url'=>$this->cardAsset('button-92-'.($selected?1:0).'-'.($index===2&&$favorite?1:0)),'alpha'=>255,'keep_aspect_ratio'=>false,'upscale_enabled'=>true)),$this->buttonGlyph($index));
   return a2_node('panel',$left,$top,92,92,array('children'=>$kids),'person_button_'.$index);
  }
  function buttonCaption($text){return a2_node('ttf_label',0,0,300,32,array('text'=>$text,'font_size'=>20,'text_color'=>'#FFBCC4CF','max_num_lines'=>1,'halign'=>1,'fit'=>'insert_ellipsis'));}
 function draw(){
  if($this->person)return $this->personDraw();

  $row=$this->pos[0];$this->franchiseViewShift=$this->franchiseShift();$background=$this->backdropNodes();$header=$this->headerNodes();$this->seenHeaderHash=sha1(json_encode($header));$buttons=$this->buttonNodes();$kids=$this->browseNodes();
  $this->nodes=array(a2_node('panel',0,0,1920,1080,array('alpha'=>255,'children'=>$background),'backdrop'),
   a2_node('panel',0,$row?-590:0,1920,590,array('alpha'=>255,'children'=>$header),'header'),
   a2_node('panel',0,$row?20:590,1920,136,array('alpha'=>255,'children'=>$buttons),'buttons'));
  $height=$this->contentHeight();$content=a2_node('panel',0,0,1920,$height,array('alpha'=>255,'children'=>$kids),'browse_content');
  $this->nodes[]=a2_node('scroll_pane',0,$row?150:692,1920,$row?858:388,array('panel'=>array('children'=>array($content)),'view_width'=>1920,'view_height'=>$height,'view_position'=>array('x'=>0,'y'=>$this->browseOffset($row))),'browse');
  $this->nodes[]=a2_node('panel',96,1021,1728,40,array('children'=>$this->hintNodes()),'browse_hint');
  return $this->nodes;
 }
  function horizontalPane($prefix,$kids,$top,$height,$count,$step,$slots,$x){
   $width=max(1920,192+$step*$count);$offset=max(0,$x-$slots+1)*$step;
   return a2_node('scroll_pane',0,$top,1920,$height,array('panel'=>array('children'=>array(a2_node('panel',0,0,$width,$height,array('children'=>$kids,'alpha'=>255),$prefix.'_content'))),'view_width'=>$width,'view_height'=>$height,'view_position'=>array('x'=>$offset,'y'=>0)),$prefix.'_strip');
  }
  function horizontalMove($prefix,$old,$x,$count,$step,$slots,$height,$changes){
   $delta=(max(0,$x-$slots+1)-max(0,$old-$slots+1))*$step;
   if($delta)return a2_scroll($prefix.'_strip',$prefix.'_content',$delta,0,max(1920,192+$step*$count),$height,$this->serialState(),$changes);
   return a2_action('change_gcomps',array('duration_multiplier'=>.8,'num_steps'=>10,'interrupt_disabled'=>true,'change_defs'=>$changes,'sel_state'=>$this->serialState()));
  }
  function castNodes($y,$focus,$x){
   $c=$this->card;if(!$c['cast'])return;$this->txt('В ролях',96,$y+($this->pos[0]===0?26:0),750,50,$this->pos[0]===0?32:36,'#FFE9ECF1');
   $saved=$this->nodes;$this->nodes=array();
   foreach($c['cast'] as $i=>$p){$cx=212+249*$i;$sel=$focus&&$i===$x;
    $this->portrait($p[2],$cx-83,12);$this->nodes[count($this->nodes)-1]['id']='cast_photo'.$i;
    $this->txt($p[0],$cx-123,195,246,39,24,$sel?self::ACCENT:'#FFFFFFE0',1,'center');$this->nodes[count($this->nodes)-1]['id']='actor'.$i;
    $this->txt($p[1],$cx-123,233,246,38,23,'#FFB8C0CC',1,'center');
   }
   if($focus){$this->img('focus',117+249*$x,0,190,190);$this->nodes[count($this->nodes)-1]['id']='portrait_focus';}
   $kids=$this->nodes;$this->nodes=$saved;$this->nodes[]=$this->horizontalPane('cast',$kids,$y+60,280,count($c['cast']),249,7,$focus?$x:0);
  }
 function browseNodes(){
  $this->nodes=array();list($row,$x)=$this->pos;$this->castNodes(11,$row===1,$row===1?$x:0);
  if(!$row)return $this->nodes;
  $shift=$this->franchiseShift();$parts=$this->franchise();
  if($parts){$this->txt(DuplexFranchise::heading($parts),96,384,1000,54,36,'#FFE9ECF1');$this->posters($parts,$row===5,$x,461,'franchise');}
  if($this->card['similar']){$this->txt('Похожие',96,384+$shift,1000,54,36,'#FFE9ECF1');$this->posters($this->card['similar'],$row===2,$x,461+$shift);}
  $reviews=$this->reviews();
  if($reviews){
   $this->txt('Отзывы',96,960+$shift,900,54,36,'#FFE9ECF1');
   $this->txt(cbml_get($reviews[0],'demo',false)?'ТЕСТОВЫЕ ТЕКСТЫ · предпросмотр оформления':'Отзывы · '.$this->reviewSource(),96,1015+$shift,1650,38,23,'#FFB8C0CC');
   $this->articleStrip($reviews,3,1075+$shift,'reviews');
  }
  $facts=$this->facts();
  if($facts){$y=$this->factsTop();$this->txt('Интересная информация',96,$y,1600,54,36,'#FFE9ECF1');$this->txt('А знаете ли вы, что… · Кинопоиск',96,$y+55,1650,38,23,'#FFB8C0CC');$this->articleStrip($facts,4,$y+115,'facts');}
  return $this->nodes;
 }
 function serialState(){return json_encode(array($this->pos[0],$this->pos[1],0,0,$this->seenRevision,CbmlA2Reviews::offset($this),$this->hadBackdrop,$this->preparedScene(),$this->seenHeaderHash,$this->franchiseViewShift));}
 function actions(){
  $actions=array();foreach(array('left','right','down','up','enter','popup_menu','info','play') as $key)$actions['key_'.$key]=a2_key($key,$this->url);
  if($this->editorHost)$actions['key_return']=a2_action('close_and_run',array('post_action'=>a2_action('close_and_run',array('post_action'=>null))));
  if(!$this->editorHost)$actions['key_return']=a2_key('return',$this->url);
  $actions['timer']=a2_key('tick',$this->url);return $actions;
 }
 function view(){
  $this->hadBackdrop=!empty($this->card['bg'])||DuplexArtworkScene::isRemote($this->preparedScene());
  $actions=$this->actions();
  return array('view_kind'=>'view_gcomps','multiple_views_supported'=>false,'data'=>array('window_def'=>array('focus'=>array('type'=>'default_cut_image','type2'=>'none'),'background_color'=>$this->person&&!$this->card['bg']?null:'#FF08111C','playback_bg_alpha'=>-1,'comp_defs'=>array(a2_node('panel',0,0,1920,1080,array('children'=>a2_lazy_images($this->draw()),'alpha'=>255),'page'))),'sel_state'=>$this->serialState(),'actions'=>$actions,'timer'=>!$this->pid&&CbmlA2Load::pending($this)?array('delay_ms'=>400):null));
 }
 function update($fade=true){
  return a2_action('change_gcomps',array('duration_multiplier'=>0.55,'num_steps'=>5,'change_defs'=>array(array('id'=>'page','children'=>a2_lazy_images($this->draw()),'transition'=>$fade?'fade':'none')),'sel_state'=>$this->serialState()));
 }
 function move($key){
  list($row,$x)=$this->pos;$online=false;
  $reviews=$this->reviews($online);$facts=$this->facts($online);
  $n=array(8,count($this->card['cast']),count($this->card['similar']),count($reviews),min(7,count($facts)),count($this->franchise()));
  if($key==='down'||$key==='up'){
   $order=array(0,1,5,2,3,4);$at=array_search($row,$order,true);if($at===false)$at=0;
   $step=$key==='down'?1:-1;for($i=$at+$step;$i>=0&&$i<count($order);$i+=$step)if($n[$order[$i]]){$row=$order[$i];$x=0;break;}
  }else $x=max(0,min($n[$row]-1,$x+($key==='right'?1:-1)));
  return $this->moveTo($row,$x);
 }
 function more(){
  $items=array();foreach(array('edit'=>'Изменить данные о фильме','art'=>'Сменить фанарт','extras'=>'Дополнительные материалы') as $key=>$name)$items[]=array('caption'=>$name,'action'=>a2_key($key,$this->url));
  return a2_action('show_popup_menu',array('menu_items'=>$items));
 }
 function input($key,$catalog=null){
  if($key==='return'){
   CbmlA2Prefetch::cancel($this);$after=$this->pid?a2_key('resume_cache',preg_replace('/:[a-f0-9]{24}(?::[012])?$/D','',$this->url)):cbml_input('banner_return',array('movie_id'=>$this->cid));
   return a2_action('close_and_run',array('post_action'=>$after));
  }

  if($this->pid)return $this->person?$this->personInput($key):$this->actorNative();
  list($row,$x)=$this->pos;
  if(in_array($key,array('left','right','down','up'),true))return $this->move($key);
  $c=$this->card;
  if($key==='enter'){
   if($row===1){$p=$c['cast'][$x];return $this->openActor($p,$catalog);}
   if($row===2){$m=$c['similar'][$x];return cbml_input('selected',array('selected_item_id'=>'movie:'.$m[2]));}
   if($row===5){$parts=$this->franchise();return isset($parts[$x])?DuplexFilmography::open($this,$parts[$x]):null;}
   if($row===3){$r=$this->reviews();return !empty($r[$x]['_prev'])?CbmlA2Reviews::previous($this):(!empty($r[$x]['_next'])?CbmlA2Reviews::next($this):CbmlA2Window::open($this,'review',$x));}
   if($row===4)return CbmlA2Window::open($this,'fact',$x);
   $specs=self::buttonSpecs();$key=$specs[$x][0];
  }
  if($key==='info')return CbmlA2Window::open($this,'movie');
  if($key==='edited'){$this->seenRevision=cbml_get($this->card,'_revision','');return $this->update(false);}
  if($key==='edit'){if($this->editorHost)return a2_action('close_and_run',array('post_action'=>a2_action('close_and_run',array('post_action'=>a2_key('edit','a2v19:'.$this->cid)))));CbmlA2Prefetch::cancel($this);return CbmlA2Window::open($this,'editor');}
  if($key==='extras'||$key==='trailers')return CbmlA2Window::open($this,$key);
  if($key==='popup_menu')return $this->more();
  if($key==='disable'){CbmlStore::write(dirname($this->data).'/off.json',true);return $this->native();}
  if($key==='art'||$key==='color'){
   if($key==='art'){
    if(count($c['bg'])<2)return cbml_message('Другого фанарта пока нет.');
    $this->pref[0]=($this->pref[0]+1)%count($c['bg']);$this->preparedScene107=null;
   }else $this->pref[1]=1-$this->pref[1];
   CbmlStore::write($this->path.'.prefs',$this->pref);return $this->update();
  }
  if($key==='play'||$key==='resume')return $this->nativePlay();
  if($key==='marked0'||$key==='marked1'){
   CbmlStore::write($this->path.'.watched',$key==='marked1');return DuplexMarks::repaint($this);
  }
  if($key==='favorite')return cbml_input('favorite_toggle',array('card'=>$this->url,'parent_sel_state'=>$this->serialState()));
  if($key==='watched'){
   $on=!$this->watched();
   return a2_action('update_watched_marks',array('movie_ids'=>array($this->mid),'watched'=>$on,'post_action'=>a2_key('marked'.($on?1:0),$this->url)));
  }
  return $this->native();
 }
}

require_once dirname(__FILE__).'/a2_series.php';

require_once dirname(__FILE__).'/a2_load.php';

require_once dirname(__FILE__).'/a2_async.php';
require_once dirname(__FILE__).'/a2_editor.php';
