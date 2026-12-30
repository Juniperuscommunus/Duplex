<?php
/* Provider season/episode numbers remain the playback identity. Metadata may
   enrich those entries, but never adds unavailable or future episodes. */
class CbmlA2SeriesSource {
 static function local($v,$lang=null){
  if(is_string($v))return CbmlA2Extra::plain($v);
  if(!is_array($v))return '';
  if($lang!==null)return self::local(cbml_get($v,$lang,''));
  foreach(array('ru','en','ww') as $k){$s=self::local(cbml_get($v,$k,''));if($s!=='')return $s;}
  foreach($v as $s)if(is_string($s)&&trim($s)!=='')return CbmlA2Extra::plain($s);return '';
 }
 static function first($values){foreach($values as $v){$v=self::local($v);if($v!=='')return $v;}return '';}
 static function image($values,$portrait=false){
  foreach($values as $v){if(is_array($v)){foreach(array('ru','en','ww') as $lang)if(!empty($v[$lang])){$u=self::image(array($v[$lang]),$portrait);if($u)return $u;}foreach($v as $s){$u=self::image(array($s),$portrait);if($u)return $u;}continue;}
   $u=CbmlMetadata::url($v);if(!$u)continue;$parts=parse_url($u);
   if(strtolower($parts['host'])==='image.tmdb.org'){
    if(!preg_match('~^/t/p/(?:original|w[0-9]+)/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))$~iD',cbml_get($parts,'path',''),$m))continue;
    $u='https://image.tmdb.org/t/p/'.($portrait?'w342':(preg_match('/\.png$/i',$m[1])?'w500':'w300')).'/'.$m[1];
   }return $u;
  }return '';
 }
 static function byNumber($items,$key='number'){
  $out=array();foreach((array)$items as $item){if(!is_array($item)||!isset($item[$key])||!is_numeric($item[$key]))continue;$n=(int)$item[$key];if($n<0||$n>100000)continue;$out[$n]=$item;}return $out;
 }
 static function crew($people,$native,$staff){
  $out=$people;$indices=array();$counts=array(1=>0,2=>0);$names=array();$maps=array();$priority=array();
  foreach($out as $i=>$p){$type=(int)cbml_get($p,'type',-1);if($type===1||$type===2){$indices[$p['id'].':'.$type]=$i;$counts[$type]++;}}
  foreach($native as $p){if(!is_array($p)||!preg_match('/^[a-f0-9]{24}$/D',(string)cbml_get($p,'id','')))continue;
   foreach((array)cbml_get($p,'name',array()) as $name){$key=CbmlMatch::normalize($name);if($key!=='')$names[$key][$p['id']]=$p;}
   $role=strtolower(self::local(cbml_get($p,'role')));$type=in_array($role,array('director','series director'),true)?1:(in_array($role,array('writer','screenplay','teleplay','staff writer','story','novel'),true)?2:0);
   if($type&&!isset($indices[$p['id'].':'.$type])&&$counts[$type]<8){$p['type']=$type;$indices[$p['id'].':'.$type]=count($out);$out[]=$p;$counts[$type]++;}
  }
  foreach((array)$staff as $s){$job=cbml_get($s,'professionKey');$type=$job==='DIRECTOR'?1:($job==='WRITER'?2:0);$sid=(string)cbml_get($s,'staffId','');
   if(!$type||!ctype_digit($sid)||strlen($sid)>12)continue;
   $ru=self::local(cbml_get($s,'nameRu'));$en=self::local(cbml_get($s,'nameEn'));if($ru===''&&$en==='')continue;$matches=array();
   foreach(array($ru,$en) as $name){$key=CbmlMatch::normalize($name);foreach(cbml_get($names,$key,array()) as $id=>$p)$matches[$id]=$p;}
   $p=count($matches)===1?reset($matches):array();$nativeId=cbml_get($p,'id','');$id=$nativeId?$nativeId:substr(sha1('kinopoisk-person:'.$sid),0,24);$key=$id.':'.$type;
   if(!isset($indices[$key])&&$counts[$type]>=8)continue;
   if(isset($indices[$key]))$p=$out[$indices[$key]];
   $p['id']=$id;$p['type']=$type;$pn=cbml_get($p,'name',array());if($ru!=='')$pn['ru']=$ru;if($en!=='')$pn['en']=$en;$p['name']=$pn;
   $photo=CbmlA2Source::photoUrl(self::image(array(cbml_get($p,'imgPhoto'))));if(!$photo)$photo=CbmlMetadata::url(cbml_get($s,'posterUrl',''));if($photo)$p['imgPhoto']=array('ru'=>$photo);
   if(isset($indices[$key]))$out[$indices[$key]]=$p;else{$indices[$key]=count($out);$out[]=$p;$counts[$type]++;}
   $priority[$key]=count($priority);
   if(!$nativeId)$maps[$id]=array('kp_staff_id'=>$sid,'nameRu'=>$ru,'nameEn'=>$en,'photo'=>$photo);
  }
  foreach(array(1,2) as $type){$positions=array();$group=array();foreach($out as $i=>$p)if((int)$p['type']===$type){$positions[]=$i;$group[]=array($p,cbml_get($priority,$p['id'].':'.$type,100000+$i));}
   usort($group,function($a,$b){return $a[1]-$b[1];});foreach($positions as $i=>$at)$out[$at]=$group[$i][0];}
  return array('people'=>$out,'maps'=>$maps);
 }
 static function merge($provider,$native,$kp){
  $ns=self::byNumber(cbml_get($native,'seasons',array()));$agg=self::byNumber(cbml_get($native,'seasonsAggregated',array()));$ks=self::byNumber(cbml_get($kp,'items',array()));$out=array();
  $seasons=self::byNumber(cbml_get($provider,'seasons',array()));ksort($seasons,SORT_NUMERIC);if(isset($seasons[0])){$special=$seasons[0];unset($seasons[0]);$seasons[0]=$special;}
  foreach($seasons as $number=>$p){
   $n=cbml_get($ns,$number,array());$a=cbml_get($agg,$number,array());$k=cbml_get($ks,$number,array());
   $s=array('number'=>$number,'title'=>self::first(array(cbml_get($n,'title'),cbml_get($p,'name'),'Сезон '.$number)),
    'description'=>self::first(array(self::local(cbml_get($n,'description'),'ru'),cbml_get($k,'synopsis'),cbml_get($k,'description'),cbml_get($p,'description'),cbml_get($n,'description'))),
    'poster'=>self::image(array(cbml_get($n,'imgPoster'),cbml_get($a,'imgPoster'),cbml_get($p,'poster'),cbml_get($k,'posterUrlPreview'),cbml_get($k,'previewUrl'),cbml_get($k,'posterUrl'),cbml_get($k,'imageUrl')),true),
    'year'=>(int)cbml_get($n,'year',cbml_get($a,'year',0)),'episodes'=>array());
   $ne=self::byNumber(cbml_get($n,'episodes',array()));$ke=self::byNumber(cbml_get($k,'episodes',array()),'episodeNumber');$pe=self::byNumber(cbml_get($p,'series',cbml_get($p,'episodes',array())));ksort($pe,SORT_NUMERIC);
   foreach($pe as $epnum=>$ep){$dn=cbml_get($ne,$epnum,array());$dk=cbml_get($ke,$epnum,array());
    $s['episodes'][]=array('number'=>$epnum,'season'=>$number,
     'title'=>self::first(array(self::local(cbml_get($dn,'title'),'ru'),cbml_get($dk,'nameRu'),cbml_get($dn,'title'),cbml_get($dk,'nameEn'),cbml_get($ep,'name'),'Серия '.$epnum)),
     'description'=>self::first(array(self::local(cbml_get($dn,'description'),'ru'),cbml_get($dk,'synopsis'),cbml_get($ep,'description'),cbml_get($dn,'description'))),
     'image'=>self::image(array(cbml_get($dn,'imgThumbnail'),cbml_get($dn,'imgBackdrops'),cbml_get($dk,'previewUrl'),cbml_get($dk,'posterUrlPreview'),cbml_get($dk,'imageUrl'),cbml_get($dk,'posterUrl'),cbml_get($ep,'poster'))),
     'premiered'=>self::first(array(cbml_get($dn,'premiered'),cbml_get($dk,'releaseDate'))));
   }
   if($number===0)$s['title']='Спецвыпуски';
   elseif(preg_match('/^(?:Season|Сезон)\s*\d+$/iu',$s['title']))$s['title']='Сезон '.$number;
   if($s['episodes'])$out[]=$s;
  }return self::seasonPosters($out,self::image(array(cbml_get(cbml_get($ns,1,array()),'imgPoster'),cbml_get(cbml_get($agg,1,array()),'imgPoster'),cbml_get(cbml_get($seasons,1,array()),'poster'),cbml_get(cbml_get($ks,1,array()),'posterUrlPreview'),cbml_get(cbml_get($ks,1,array()),'posterUrl')),true));
 }
 static function seasonPosters($seasons,$first=''){
  foreach($seasons as$s)if((int)cbml_get($s,'number',-1)===1&&!empty($s['poster'])){$first=$s['poster'];break;}
  if($first)foreach($seasons as&$s)if(empty($s['poster']))$s['poster']=$first;unset($s);return $seasons;
 }
 static function supplement($native,$extra){
  if(!is_array($native))return $native!==''&&$native!==null?$native:$extra;
  foreach($extra as$k=>$v){if($k==='episodes'){$known=self::byNumber(cbml_get($native,$k,array()));foreach($v as$ep){$n=$ep['number'];$known[$n]=self::supplement(cbml_get($known,$n,array()),$ep);}$native[$k]=array_values($known);}
   elseif(is_array($v))$native[$k]=self::supplement(cbml_get($native,$k,array()),$v);elseif(!isset($native[$k])||$native[$k]===''||$native[$k]===null)$native[$k]=$v;}return $native;
 }
}
class CbmlA2Series extends CbmlA2 {
 public $seasonIndex=0,$viewOffset=0;
 function __construct($data,$scope,$url,$input=array()){
  parent::__construct($data,$scope,$url,$input);if($this->pid)return;
  $state=json_decode(cbml_get($input,'parent_sel_state',cbml_get($input,'sel_state','')),true);
  $saved=(int)CbmlStore::read($this->path.'.season');
  $this->seasonIndex=max(0,min(max(0,count($this->seasons())-1),is_array($state)&&count($state)>=3?(int)$state[2]:$saved));
  if(is_array($state)&&count($state)>=2){$this->pos=array(max(0,min(6,(int)$state[0])),max(0,(int)$state[1]));}
  if($this->pos[0]===5&&isset($state[5])&&$state[5]!==CbmlA2Reviews::offset($this))$this->pos[1]=CbmlA2Reviews::offset($this)?1:0;
  $counts=$this->rowCounts();if(empty($counts[$this->pos[0]]))$this->pos=array(0,0);else $this->pos[1]=min($this->pos[1],$counts[$this->pos[0]]-1);
  $this->viewOffset=is_array($state)&&count($state)>=4?max(0,min(4096,(int)$state[3])):$this->browseOffset($this->pos[0]);
 }
 static function canOpenSeries($data,$d){return CbmlMetadata::isSeries($d)&&!is_file($data.'/a2/off.json');}
 function prepareSeries($d,$meta,$catalog,$metadata,$base=null,$online=true,$store=true){
  $raw=$metadata->seriesDetails($d,$online);if($raw){foreach(CbmlMetadata::sanitize($raw) as $k=>$v)if($v)$meta[$k]=$v;if(!empty($raw['year']))$d['year']=(int)$raw['year'];if($metadata instanceof DuplexMetadata&&$metadata->nativeSeasons($d)&&!empty($raw['seasons']))$d['seasons']=$raw['seasons'];}$seed=array('sources'=>cbml_get($meta,'sources',array()),'year'=>(int)cbml_get($d,'year',0));
  $seed['name']=CbmlMetadata::seriesTitle($d['name']);$seed['is_series']=true;$seed['title_verified']=!empty($raw['id']);
  $record=CbmlA2Extra::record($this->data,$seed,$online);
  if(ctype_digit((string)cbml_get($record,'kinopoiskId',''))){$seed['sources']['Kinopoisk']=(string)$record['kinopoiskId'];$meta['sources']['Kinopoisk']=(string)$record['kinopoiskId'];}
  $kp=CbmlA2Extra::seasons($this->data,$seed,$online);
  $nativeMeta=$meta;$kid=CbmlA2Extra::filmId($seed,$this->data,$online);$staff=$kid?CbmlA2Extra::cached($this->data,'/api/v1/staff?filmId='.$kid,$online):array();
  $credits=CbmlA2SeriesSource::crew(cbml_get($meta,'people',array()),cbml_get($raw,'people',array()),$staff);$meta['people']=$credits['people'];
  foreach($credits['maps'] as $pid=>$profile)CbmlStore::write($this->data.'/kp-credit-'.$pid.'.json',$profile);
  $d['description']=CbmlA2SeriesSource::first(array(cbml_get($d,'description'),CbmlA2SeriesSource::local(cbml_get($raw,'description'),'ru'),cbml_get($record,'description'),cbml_get($raw,'description')));
  if(empty($d['poster']))$d['poster']=CbmlA2SeriesSource::image(array(cbml_get($raw,'imgPoster'),cbml_get($record,'posterUrl')),true);
  $official=DuplexTmdb::seasons($this->data,$seed,$d,false);
  if(!empty($official['seasons'])){$known=CbmlA2SeriesSource::byNumber(cbml_get($raw,'seasons',array()));foreach($official['seasons']as$s)$known[$s['number']]=CbmlA2SeriesSource::supplement(cbml_get($known,$s['number'],array()),$s);$raw['seasons']=array_values($known);}
  $seasons=CbmlA2SeriesSource::merge($d,$raw,$kp);
  if($base===null)$base=rtrim(getenv('FS_PREFIX'),'/');$native=$online?CbmlNative::open($base,substr(basename($this->data),0,12),$d,$nativeMeta):cbml_open($this->url,$d['name']);
  $result=parent::prepare($d,$meta,$catalog,$native,true,$online,$store);
  $this->card['is_series']=true;$this->card['title_verified']=!empty($raw['id']);$this->card['seasons']=$seasons;$this->card['name']=CbmlMetadata::seriesTitle($d['name']);
  if(!empty($this->card['directors'])){$headerNames=array();foreach(array_slice($this->card['directors'],0,3) as $p)$headerNames[]=$p[0];$this->card['director']=implode(', ',$headerNames);}
  $logo=CbmlA2SeriesSource::image(array(cbml_get(cbml_get($raw,'imgLogo',array()),'ru','')));
  $this->card=DuplexArtwork::select($this->data,$this->card,$meta);
  $related=DuplexNative::recommendations($raw);if($related)$this->card['similar']=$related;
  $this->card=CbmlA2Editor::apply($this,$this->card);if($store)CbmlStore::write($this->path,$this->card);return $result;
 }
 function relatedSeries($catalog,$d){
  $scores=array();$groups=cbml_get(cbml_get($catalog,'tabs',array()),'series',array());$genres=array();
  foreach(cbml_get($d,'genres',array()) as $genre)$genres[]=CbmlMatch::normalize(is_array($genre)?cbml_get($genre,'title',cbml_get($genre,'name','')):$genre);
  foreach($groups as $g){if(empty($g['id'])||(!in_array($this->cid,cbml_get($g,'items',array()))&&!in_array(CbmlMatch::normalize(cbml_get($g,'name','')),$genres,true)))continue;
   foreach($g['items'] as $id){if((string)$id===$this->cid)continue;$scores[$id]=cbml_get($scores,$id,0)+100;}}
  arsort($scores);$out=array();foreach($scores as $id=>$score){$item=cbml_get($catalog['items'],$id,array());if(empty($item['poster']))continue;$out[]=array(CbmlMetadata::cleanTitle($item['name']),$item['poster'],(string)$id);if(count($out)>=10)break;}return $out;
 }
 function seasons(){return CbmlA2SeriesSource::seasonPosters(cbml_get($this->card,'seasons',array()));}
 function seasonData($index=null){$s=$this->seasons();return cbml_get($s,$index===null?$this->seasonIndex:$index,array());}
 function episodes(){return cbml_get($this->seasonData(),'episodes',array());}
 function rowCounts(){return array(8,count(cbml_get($this->card,'cast',array())),count($this->seasons())>1?count($this->seasons()):0,count($this->episodes()),count(cbml_get($this->card,'similar',array())),count($this->reviews()),min(7,count($this->facts())));}
 function serialState(){return json_encode(array($this->pos[0],$this->pos[1],$this->seasonIndex,$this->viewOffset,$this->seenRevision,CbmlA2Reviews::offset($this),$this->hadBackdrop,$this->preparedScene()));}
 function stateAction($action){
  if(!is_array($action))return $action;
  if(cbml_get($action,'handler_string_id')==='change_gcomps'){$action['data']['sel_state']=$this->serialState();if(isset($action['data']['post_action']))$action['data']['post_action']=$this->stateAction($action['data']['post_action']);}
  return $action;
 }
 function layout(){
  $tops=array(1=>0);$y=384;$hasDescription=false;foreach($this->seasons() as $s)if(trim(cbml_get($s,'description',''))!=='')$hasDescription=true;
  if(count($this->seasons())>1){$tops[2]=$y;$y+=$hasDescription?590:500;}
  if($this->episodes()){$tops[3]=$y;$y+=560;}
  if(!empty($this->card['similar'])){$tops[4]=$y;$y+=576;}
  if($this->reviews()){$tops[5]=$y;$y+=690;}
  if($this->facts()){$tops[6]=$y;$y+=690;}
  $tops['height']=4096;return $tops;
 }
 function browseOffset($row){if($row<=1)return 0;$t=$this->layout();return max(0,cbml_get($t,$row,0)-15);}
 function browseHint(){
  if($this->person)return parent::browseHint();$counts=$this->rowCounts();$r=$this->pos[0];if($r<1)return '';
  for($next=$r+1;$next<7;$next++)if($counts[$next]){if($next===3)return 'Эпизоды · ВНИЗ';if($next===5)return 'Отзывы · '.$this->reviewSource().' · ВНИЗ';if($next===6)return 'Интересная информация · ВНИЗ';return '';}
  return '';
 }
  function placeholder($item,$wide,$left,$top,$w,$h,$id){
   $rect=$wide?array(637,173,568,333):array(118,62,405,529);
   $kids=array($this->atlas('season-episode-template',$rect,0,0,$w,$h));
   $number=sprintf($wide?'%02d':'%d',(int)cbml_get($item,'number',1));$saved=$this->nodes;$this->nodes=array();
   // No font_face: the native text renderer follows the currently selected UI font.
   // A single text run keeps every figure on the same baseline; only the outline
   // shadow and faint upper-left highlight are offset, leaving the face flat.
   $yy=$wide?40:76;$hh=$wide?86:122;$size=$wide?100:148;
   foreach(array(array(0,3,'#10000000'),array(1,2,'#33000000'),array(-1,-1,'#18FFFFFF'),array(0,0,$wide?'#FFA6B4C0':'#FFEAE4D1'))as$layer){
    $label=a2_node('ttf_label',16+$layer[0],$yy+$layer[1],$w-32,$hh,array('text'=>$number,'text_color'=>$layer[2],'font_size'=>$size,'min_font_size'=>$wide?44:56,'max_num_lines'=>1,'line_spacing'=>0,'halign'=>1,'valign'=>1,'fit'=>'crop'));
    $label['options']=0x3000; // Native TTF_LAYOUT_FIX | TTF_COMPACT_HEIGHT, as label_v2.
    $this->nodes[]=$label;
   }
   $this->txt($wide?'ЭПИЗОД':((int)cbml_get($item,'number',1)===0?'СПЕЦВЫПУСКИ':'СЕЗОН'),0,$wide?126:210,$w,32,$wide?16:21,'#FFAFBDD0',1,'center');
   $kids=array_merge($kids,$this->nodes);$this->nodes=$saved;return a2_node('panel',$left,$top,$w,$h,array('children'=>$kids),$id);
  }
  function coverStrip($items,$row,$top,$prefix,$wide=false){
   $active=$this->pos[0]===$row;$x=$active?$this->pos[1]:0;$slots=$wide?5:8;$step=$wide?352:219;$w=$wide?320:195;$h=$wide?180:292;
   $saved=$this->nodes;$this->nodes=array();
   foreach($items as $i=>$item){$left=96+$step*$i;$url=$wide?cbml_get($item,'image',''):cbml_get($item,'poster','');
    $this->nodes[]=$url?CbmlA2Skin::roundedImage($url,$left,14,$w,$h,16,$prefix.'_image_'.$i,255,true):$this->placeholder($item,$wide,$left,14,$w,$h,$prefix.'_image_'.$i);
    $caption=$wide?'Серия '.$item['number']:$item['title'];$this->txt($caption,$left-6,14+$h+12,$w+12,42,25,($active&&$i===$x)?self::ACCENT:'#FFE9ECF1',1,'center');$this->nodes[count($this->nodes)-1]['id']=$prefix.'_label_'.$i;
   }
   if($active&&isset($items[$x]))$this->nodes[]=CbmlA2Skin::frame(96+$step*$x,14,$w,$h,$prefix.'_rim');
   $kids=$this->nodes;$this->nodes=$saved;$this->nodes[]=$this->horizontalPane($prefix,$kids,$top-14,$h+82,count($items),$step,$slots,$x);
  }
 function episodeInfoNodes($top){
  $saved=$this->nodes;$this->nodes=array();$ep=cbml_get($this->episodes(),$this->pos[0]===3?$this->pos[1]:0,array());
  $this->txt(cbml_get($ep,'title',''),96,$top+330,1728,46,30,'#FFE9ECF1');$this->txt(cbml_get($ep,'description','')!==''?$ep['description']:'Описание эпизода пока недоступно.',96,$top+384,1728,82,27,'#FFB8C0CC',2);
  $kids=$this->nodes;$this->nodes=$saved;return $kids;
 }
 function seasonInfoNodes($top){
  $saved=$this->nodes;$this->nodes=array();$season=$this->seasonData();$description=trim(cbml_get($season,'description',''));
  if($description!=='')$this->txt($description,96,$top+445,1728,82,27,'#FFB8C0CC',2);
  $kids=$this->nodes;$this->nodes=$saved;return $kids;
 }
 function episodeHeading(){
  $season=$this->seasonData();$episodes=$this->episodes();$count=count($episodes);$label=(int)cbml_get($season,'number',1)===0?'Спецвыпуски':'Сезон '.cbml_get($season,'number',1);
  if(!$count)return $label;$first=$episodes[0]['number'];$last=$episodes[$count-1]['number'];
  return $label.' · '.($count===1?'Серия '.$first:'Серии '.$first.'-'.$last);
 }
 function sectionNodes($section){
  $saved=$this->nodes;$this->nodes=array();$tops=$this->layout();if(!isset($tops[$section])){$this->nodes=$saved;return array();}$y=$tops[$section];
  if($section===2){$this->txt('Сезоны',96,$y,1500,54,36,'#FFE9ECF1');$this->coverStrip($this->seasons(),2,$y+77,'season');$this->nodes[]=a2_node('panel',0,0,1920,4096,array('children'=>$this->seasonInfoNodes($y)),'season_info');}
  if($section===3){$season=$this->seasonData();$this->txt($this->episodeHeading(),96,$y,1728,54,36,'#FFE9ECF1');$this->coverStrip($this->episodes(),3,$y+77,'episode',true);$this->nodes[]=a2_node('panel',0,0,1920,4096,array('children'=>$this->episodeInfoNodes($y)),'episode_info');}
  if($section===4){$items=array();foreach($this->card['similar'] as $m)$items[]=array('title'=>$m[0],'poster'=>$m[1]);$this->txt('Похожие',96,$y,1500,54,36,'#FFE9ECF1');$this->coverStrip($items,4,$y+77,'related');}
  if($section===5){$r=$this->reviews();$this->txt('Отзывы',96,$y,1500,54,36,'#FFE9ECF1');$this->txt(cbml_get($r[0],'demo',false)?'ТЕСТОВЫЕ ТЕКСТЫ · предпросмотр оформления':'Отзывы · '.$this->reviewSource(),96,$y+55,1728,38,23,'#FFB8C0CC');$this->articleStrip($r,5,$y+115,'reviews');}
  if($section===6){$this->txt('Интересная информация',96,$y,1600,54,36,'#FFE9ECF1');$this->txt('А знаете ли вы, что… · Кинопоиск',96,$y+55,1728,38,23,'#FFB8C0CC');$this->articleStrip($this->facts(),6,$y+115,'facts');}
  $kids=$this->nodes;$this->nodes=$saved;return $kids;
 }
 function browseNodes(){
  if($this->person)return parent::browseNodes();$this->nodes=array();list($row,$x)=$this->pos;$this->castNodes(11,$row===1,$row===1?$x:0);if(!$row)return $this->nodes;
  foreach(array(2,3,4,5,6) as $section){$kids=$this->sectionNodes($section);if($kids)$this->nodes[]=a2_node('panel',0,0,1920,4096,array('children'=>$kids),'series_section_'.$section);}return $this->nodes;
 }
 function draw(){
  if($this->person)return parent::draw();$row=$this->pos[0];$background=$this->backdropNodes();$header=$this->headerNodes();$buttons=$this->buttonNodes();$kids=$this->browseNodes();$layout=$this->layout();
  $this->nodes=array(a2_node('panel',0,0,1920,1080,array('alpha'=>255,'children'=>$background),'backdrop'),a2_node('panel',0,$row?-590:0,1920,590,array('alpha'=>255,'children'=>$header),'header'),a2_node('panel',0,$row?20:590,1920,136,array('alpha'=>255,'children'=>$buttons),'buttons'));
  $content=a2_node('panel',0,0,1920,$layout['height'],array('alpha'=>255,'children'=>$kids),'browse_content');
  $this->nodes[]=a2_node('scroll_pane',0,$row?150:692,1920,$row?858:388,array('panel'=>array('children'=>array($content)),'view_width'=>1920,'view_height'=>$layout['height'],'view_position'=>array('x'=>0,'y'=>$this->browseOffset($row))),'browse');
  $this->nodes[]=a2_node('panel',96,1021,1728,40,array('children'=>$this->hintNodes()),'browse_hint');return $this->nodes;
 }
 function view(){$v=parent::view();if(!$this->person)$v['data']['sel_state']=$this->serialState();return $v;}
 function move($key){
  if($this->person)return parent::move($key);list($row,$x)=$this->pos;$counts=$this->rowCounts();
  if($key==='down'||$key==='up'){$step=$key==='down'?1:-1;for($r=$row+$step;$r>=0&&$r<7;$r+=$step)if($counts[$r]){$row=$r;$x=$r===2?$this->seasonIndex:0;break;}}
  else $x=max(0,min($counts[$row]-1,$x+($key==='right'?1:-1)));
  return $this->moveTo($row,$x);
 }
 function moveTo($row,$x){
  if($this->person)return parent::moveTo($row,$x);$old=$this->pos;
  if($row===0||$old[0]===0||($row===1&&$old[0]===1)){$this->viewOffset=$this->browseOffset($row);return $this->stateAction(parent::moveTo($row,$x));}
  $this->pos=array($row,$x);if($row===2&&$this->seasonIndex!==$x){$this->seasonIndex=$x;CbmlStore::write($this->path.'.season',$x);CbmlA2Prefetch::start($this);}
  if($row===$old[0]&&($row===5||$row===6)){
   $prefix=$row===5?'reviews':'facts';$changes=array();foreach(array_unique(array($old[1],$x)) as $i){$active=$i===$x;
    $changes[]=array('id'=>$prefix.'_on_'.$i,'props'=>array('alpha'=>$active?255:0),'transition'=>'default');
    $changes[]=array('id'=>$prefix.'_off_'.$i,'props'=>array('alpha'=>$active?0:255),'transition'=>'default');
    $changes[]=array('id'=>$prefix.'_more_'.$i,'props'=>array('color'=>$active?self::ACCENT:'#FFE9ECF1'),'transition'=>'default');
   }return a2_scroll($prefix.'_strip',$prefix.'_content',$this->stripOffset($x)-$this->stripOffset($old[1]),0,max(1920,192+584*count($row===5?$this->reviews():$this->facts())),474,$this->serialState(),$changes);
  }
   if($row===$old[0]&&$row>=2&&$row<=4){
    $tops=$this->layout();$wide=$row===3;$slots=$wide?5:8;$prefix=$row===2?'season':($wide?'episode':'related');$step=$wide?352:219;$w=$wide?320:195;$h=$wide?180:292;
    $items=$row===2?$this->seasons():($wide?$this->episodes():$this->card['similar']);
    $rim=CbmlA2Skin::frame(96+$step*$x,14,$w,$h,$prefix.'_rim');$changes=array(array('id'=>$prefix.'_rim','geom_def'=>$rim['geom_def'],'transition'=>'default'));
    foreach(array_unique(array($old[1],$x)) as $i)$changes[]=array('id'=>$prefix.'_label_'.$i,'props'=>array('color'=>$i===$x?self::ACCENT:'#FFE9ECF1'),'transition'=>'default');
    if($row===2){$changes[]=array('id'=>'season_info','children'=>$this->seasonInfoNodes($tops[2]),'transition'=>'none');$changes[]=array('id'=>'series_section_3','children'=>$this->sectionNodes(3),'transition'=>'none');}
    if($row===3)$changes[]=array('id'=>'episode_info','children'=>$this->episodeInfoNodes($tops[3]),'transition'=>'none');
    return $this->horizontalMove($prefix,$old[1],$x,count($items),$step,$slots,$h+82,$changes);
   }
  $children=$this->browseNodes();$layout=$this->layout();$delta=$this->browseOffset($row)-$this->viewOffset;$this->viewOffset=$this->browseOffset($row);
  return a2_scroll('browse','browse_content',0,$delta,1920,$layout['height'],$this->serialState(),array(array('id'=>'browse_content','children'=>$children,'transition'=>'none'),array('id'=>'browse_hint','children'=>$this->hintNodes(),'transition'=>'none')));
 }
 function nativeEpisode($season=-1,$episode=-1){CbmlA2Prefetch::cancel($this);return DuplexNative::play($this,$season,$episode);}

 function nativePlay(){CbmlA2Prefetch::cancel($this);return $this->nativeEpisode();}
 function more(){$a=parent::more();$a['data']['menu_items'][0]['caption']='Изменить данные о сериале';return $a;}
 function input($key,$catalog=null){
  if($this->pid)return parent::input($key,$catalog);list($row,$x)=$this->pos;
  if(in_array($key,array('left','right','down','up'),true))return $this->move($key);
  if($key==='play'&&$row===3){$ep=cbml_get($this->episodes(),$x,array());return $ep?$this->nativeEpisode($ep['season'],$ep['number']):null;}
  if($key==='enter'&&$row===0){$specs=self::buttonSpecs();$key=$specs[$x][0];}
  if($key==='enter'){
   if($row===2)return CbmlA2Window::open($this,'season',$x);
   if($row===3){$ep=cbml_get($this->episodes(),$x,array());return $ep?$this->nativeEpisode($ep['season'],$ep['number']):null;}
   if($row===4){$m=$this->card['similar'][$x];return cbml_input('selected',array('selected_item_id'=>'movie:'.$m[2]));}
   if($row===5){$r=$this->reviews();return !empty($r[$x]['_prev'])?CbmlA2Reviews::previous($this):(!empty($r[$x]['_next'])?CbmlA2Reviews::next($this):CbmlA2Window::open($this,'review',$x));}
   if($row===6)return CbmlA2Window::open($this,'fact',$x);
  }
  if($key==='favorite')return cbml_input('favorite_toggle',array('card'=>$this->url,'parent_sel_state'=>$this->serialState()));
  return $this->stateAction(parent::input($key,$catalog));
 }
}
