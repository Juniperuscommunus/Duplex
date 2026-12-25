<?php
/* Scrollable A2 information sheets. Payloads stay in the current account cache. */
class CbmlA2Window {
    const CHOICE_TEXT_COLOR='#FFFFFFE0';
    const CHOICE_SUBTITLE_COLOR='#FFB8C6D5';
    const CHOICE_TITLE_SIZE=31;
    const CHOICE_SUBTITLE_SIZE=22;
    // Reuse the Extras focus bitmap without thinning its border on narrow controls.
    static function choiceFocus($a,$x,$y,$w,$h){
        $w=(int)$w;$h=(int)$h;
        if($w===1400&&$h===91){$a->img('video-focus',$x,$y,$w,$h);return;}
        $edge=min(18,(int)($w/2),(int)($h/2));
        $sx=array(0,18,1382);$sy=array(0,18,73);
        $sw=array(18,1364,18);$sh=array(18,55,18);
        $dx=array(0,$edge,$w-$edge);$dy=array(0,$edge,$h-$edge);
        $dw=array($edge,$w-2*$edge,$edge);$dh=array($edge,$h-2*$edge,$edge);
        $parts=array();
        for($row=0;$row<3;$row++)for($col=0;$col<3;$col++){
            if($dw[$col]<1||$dh[$row]<1)continue;
            $iw=(int)round(1400*$dw[$col]/$sw[$col]);$ih=(int)round(91*$dh[$row]/$sh[$row]);
            $ix=-(int)round($sx[$col]*$iw/1400);$iy=-(int)round($sy[$row]*$ih/91);
            $image=a2_node('image',$ix,$iy,$iw,$ih,array('url'=>$a->cardAsset('video-focus'),'alpha'=>255,'keep_aspect_ratio'=>false,'upscale_enabled'=>true));
            $parts[]=a2_node('panel',$dx[$col],$dy[$row],$dw[$col],$dh[$row],array('alpha'=>255,'children'=>array($image)));
        }
        $a->nodes[]=a2_node('panel',$x,$y,$w,$h,array('alpha'=>255,'children'=>$parts));
    }
    public $parent,$spec,$url,$offset=0,$selected=0,$height=640,$links=array(),$crew=array(),$layoutPath='',$specPath='',$statePath='',$seenRevision='';
    static function open($a,$type,$index=0) {
        if(!in_array($type,array('movie','actor','review','fact','season','trailers','extras','editor'),true))throw new Exception('A2_WINDOW');
        $spec=array('parent'=>$a->url,'pos'=>$a->pos,'type'=>$type,'index'=>(int)$index,'theme'=>CbmlA2Skin::dialog(),'renderer'=>20,'content'=>sha1(json_encode($type==='actor'?$a->person:$a->card)));
        if($type==='movie')$spec['details']=CbmlA2Extra::details($a->data,$a->card,false);
        if($type==='review')$spec['review']=cbml_get($a->reviews(false),(int)$index,array());
        if($type==='season')$spec['season']=$a->seasonData((int)$index);
        if($type==='fact')$spec['fact']=cbml_get($a->facts(false),(int)$index,array());
        if($type==='trailers'||$type==='extras')$spec['links']=CbmlA2Extra::videos($a->data,$a->card,$type==='trailers',false);
        $token=substr(sha1(json_encode($spec)),0,20);
        CbmlStore::write($a->data.'/window-'.$token.'.json',$spec);
        return cbml_open('a2w:'.$a->cid.':'.$token,'Информация');
    }
    function __construct($data,$scope,$url,$in=array()) {
        if(!preg_match('/^a2w:([0-9]{1,12}):([a-f0-9]{20})$/D',$url,$m))throw new Exception('A2_WINDOW');
        $this->url=$url;$dir=$data.'/a2/'.$scope;$this->layoutPath=$dir.'/layout-'.$m[2].'-20.json';
        $this->specPath=$dir.'/window-'.$m[2].'.json';$this->statePath=$this->specPath.'.load20';
        $this->spec=CbmlStore::read($this->specPath);
        if(!$this->spec||!preg_match('/^a2(?:v19|e19|v18|e18|v17|e17|v16|e16|v15|e15|v14|e14|v13|e13|e)?:'.$m[1].'(?::[a-f0-9]{24}(?::[012])?)?$/D',cbml_get($this->spec,'parent','')))throw new Exception('A2_WINDOW_MISSING');
        $this->parent=CbmlA2::restore($data,$scope,$this->spec['parent'],array('parent_sel_state'=>json_encode($this->spec['pos'])));
        if(!$this->parent->card)throw new Exception('A2_MISSING');
        $s=json_decode(cbml_get($in,'parent_sel_state',cbml_get($in,'sel_state','')),true);
        if(is_array($s)&&count($s)>=2&&is_int($s[0])&&is_int($s[1])){
            $this->offset=max(0,min(100000,$s[0]));$this->selected=max(0,min(19,$s[1]));
            $this->seenRevision=(string)cbml_get($s,2,'');
        }
    }
    function serialState(){return json_encode(array($this->offset,$this->selected,$this->seenRevision));}
    static function paths($id,$type){
        if(!preg_match('/^[0-9]{1,12}$/D',(string)$id))return array();$p='/api/v2.2/films/'.$id;
        if($type==='movie')return array($p.'/distributions',$p.'/box_office',$p.'/awards');
        if($type==='review')return array($p.'/reviews?page=1&order=USER_POSITIVE_RATING_DESC');
        if($type==='fact')return array($p.'/facts');
        if($type==='trailers'||$type==='extras')return array($p.'/videos');return array();
    }
    static function parentPending($w){
        $a=$w->parent;if($a->pid||!CbmlA2Load::pending($a))return false;$s=CbmlA2Load::status($a);
        return CbmlA2Load::active($a->data,$a->cid,cbml_get($s,'job'));
    }
    static function pending($w){
        if($w->spec['type']==='editor')return CbmlA2Editor::pending($w);
        $s=CbmlStore::read($w->statePath);$own=in_array(cbml_get($s,'stage'),array('queued','loading'),true)&&time()-cbml_get($s,'started',0)<70;
        return $own||self::parentPending($w);
    }
    static function request($w){
        $a=$w->parent;$type=$w->spec['type'];if(!in_array($type,array('movie','review','fact','trailers','extras'),true)||(!CbmlA2Extra::key($a->data)&&!CbmlA2Extra::$transport))return;
        if(self::pending($w))return;$s=CbmlStore::read($w->statePath);if(cbml_get($s,'until',0)>time())return;
        $id=CbmlA2Extra::filmId($a->card,$a->data,false);$paths=self::paths($id,$type);
        if($paths){$needed=false;foreach($paths as $p){$cache=CbmlStore::read($a->data.'/kp-'.sha1($p).'.json');if(cbml_get($cache,'until',0)<=time()||(cbml_get($cache,'status')!==null&&cbml_get($cache,'background_budget',0)<15000))$needed=true;}if(!$needed)return;}
        else{
            $sources=cbml_get($a->card,'sources',array());$imdb=(string)cbml_get($sources,'IMDB','');
            if(!preg_match('/^(?:tt)?[0-9]{5,12}$/D',$imdb)&&(empty($a->card['is_series'])||empty($a->card['title_verified'])||empty($a->card['year'])))return;
        }
        $job=substr($w->url,strrpos($w->url,':')+1);CbmlStore::write($w->statePath,array('stage'=>'queued','started'=>time()));
        if(!CbmlA2Load::spawn($a->path,'sheet',$job))CbmlStore::write($w->statePath,array('stage'=>'error','until'=>time()+30,'error'=>'WORKER_UNAVAILABLE'));
    }
    // Only the detached worker calls external services; UI callbacks read caches.
    static function load($data,$scope,$id,$job){
        $w=new self($data,$scope,'a2w:'.$id.':'.$job);$lock=@fopen($w->statePath.'.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return;}
        $background=CbmlA2Extra::$background;$s=CbmlStore::read($w->statePath);$s['stage']='loading';$s['started']=cbml_get($s,'started',time());CbmlStore::write($w->statePath,$s);
        try{
            CbmlA2Extra::$background=true;$a=$w->parent;$kid=CbmlA2Extra::filmId($a->card,$a->data,false);
            if(!$kid){$film=CbmlA2Extra::record($a->data,$a->card,true);$kid=(string)cbml_get($film,'kinopoiskId','');}
            $paths=self::paths($kid,$w->spec['type']);$failures=$paths?CbmlA2Extra::prefetch($a->data,$paths):1;
            $s['stage']=$failures?'error':'done';$s['until']=time()+($failures?120:900);$s['api_errors']=$failures;
        }catch(Exception $e){$s['stage']='error';$s['until']=time()+30;$s['error']='SHEET_LOAD_FAILED';}
        CbmlA2Extra::$background=$background;$s['finished']=microtime(true);CbmlStore::write($w->statePath,$s);flock($lock,LOCK_UN);fclose($lock);
    }
    function hydrate(){
        $old=$this->spec;$a=$this->parent;$type=$old['type'];
        if($type==='movie')$this->spec['details']=CbmlA2Extra::details($a->data,$a->card,false);
        // Keep the full text the user selected even when review order changes.
        elseif($type==='review'&&empty($old['review']['text']))$this->spec['review']=cbml_get(CbmlA2Extra::reviews($a->data,$a->card,false),$old['index'],array());
        elseif($type==='fact'&&empty($old['fact']['text']))$this->spec['fact']=cbml_get(CbmlA2Extra::facts($a->data,$a->card,false),$old['index'],array());
        elseif($type==='trailers'||$type==='extras'){
            $oldLink=cbml_get(cbml_get($old,'links',array()),$this->selected,array());
            $this->spec['links']=CbmlA2Extra::videos($a->data,$a->card,$type==='trailers',false);
            foreach($this->spec['links'] as $i=>$link)if($link===$oldLink){$this->selected=$i;break;}
        }
        if($old!==$this->spec)CbmlStore::write($this->specPath,$this->spec);
    }
    function revision(){return sha1(json_encode(array($this->spec,$this->parent->card,$this->parent->person,self::pending($this))));}
    function refresh(){
        $layout=CbmlStore::read($this->layoutPath);$oldCredit=cbml_get(cbml_get($layout,'crew',array()),$this->selected,array());
        self::request($this);$this->hydrate();$revision=$this->revision();
        if($this->seenRevision===''){$this->seenRevision=$revision;return null;}if($this->seenRevision===$revision)return null;
        if($this->spec['type']==='movie'&&$oldCredit){$index=0;$c=$this->parent->card;
            foreach(array(1=>'directors',2=>'writers')as $job=>$field)foreach(array_slice(cbml_get($c,$field,array()),0,2)as $p){if($job===cbml_get($oldCredit,'job')&&cbml_get($p,3)===cbml_get(cbml_get($oldCredit,'person',array()),3))$this->selected=$index;$index++;}}
        $this->seenRevision=$revision;$nodes=a2_lazy_images($this->draw());
        return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(array('id'=>'sheet','children'=>$nodes,'transition'=>'none')),'sel_state'=>$this->serialState()));
    }
    function tick(){
        $update=$this->refresh();$poll=self::pending($this);$timer=a2_action('change_behaviour',array('actions'=>$this->actions(),'timer'=>$poll?array('delay_ms'=>500):null));
        return CbmlA2Load::chain(array($update,$timer));
    }
    function input($key,$catalog=null){
        if($this->spec['type']==='editor')return CbmlA2Editor::input($this,$key);
        if($key==='tick')return $this->tick();
        if(in_array($key,array('up','down','p_plus','p_minus'),true))return $this->navigate($key,$catalog);
        $update=$this->refresh();$action=$this->navigate($key,$catalog);
        return $update?CbmlA2Load::chain(array($update,$action)):$action;
    }

    static function lines($text,$width,$font=29) {
        $lines=array();$line='';$used=0;
        foreach(preg_split('/\n/u',str_replace("\r",'',(string)$text)) as $paragraph){
            if(trim($paragraph)===''){if($lines&&end($lines)!=='')$lines[]='';continue;}
            foreach(preg_split('/\s+/u',trim($paragraph),-1,PREG_SPLIT_NO_EMPTY) as $word){
                $chars=preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY);$size=0;
                foreach($chars as $ch)$size+=$font*(preg_match('/[ilI1.,:;!|\x27]/u',$ch)?.28:(preg_match('/[ШЩЖМW@]/u',$ch)?.87:.55));
                if($line!==''&&$used+$font*.3+$size>$width){$lines[]=$line;$line='';$used=0;}
                /* Split unbroken URLs/words rather than losing their end. */
                if($size>$width){
                    foreach($chars as $ch){if($used+$font*.65>$width){$lines[]=$line;$line='';$used=0;}$line.=$ch;$used+=$font*.65;}
                }else{$line.=($line===''?'':' ').$word;$used+=$size+$font*.3;}
            }
            if($line!=='')$lines[]=$line;
            $line='';$used=0;
        }
        while($lines&&end($lines)==='')array_pop($lines);
        return $lines;
    }
    static function flow($a,$text,$photo) {
        $y=0;$remaining=(string)$text;$withPhoto=(bool)$photo;
        if($withPhoto)$a->photo($photo,0,0,230,345);
        $narrow=self::lines($remaining,$withPhoto?1120:1400);
        if(!$withPhoto){foreach($narrow as $line){$a->txt($line,0,$y,1400,40,29);$y+=40;}return $y;}
        /* Reflow the remainder after the photo, preserving paragraphs. */
        $first=array_slice($narrow,0,9);
        foreach($first as $line){$a->txt($line,276,$y,1120,40,29);$y+=40;}
        $rest=implode("\n",array_slice($narrow,9));
        $rest=preg_replace('/(?<!\n)\n(?!\n)/u',' ',$rest);
        $y=max(365,$y);
        foreach(self::lines($rest,1400) as $line){$a->txt($line,0,$y,1400,40,29);$y+=40;}
        return $y;
    }
    function body() {
        if($this->spec['type']==='editor')return CbmlA2Editor::body($this);
        $a=$this->parent;$c=$a->card;$a->nodes=array();$type=$this->spec['type'];$y=0;$this->crew=array();
        if($type==='movie') {
            $y=self::flow($a,$c['desc'],cbml_get($c,'poster',''));
            $groups=array();
            foreach(array(1=>'directors',2=>'writers') as $job=>$field){
                $people=array_slice(cbml_get($c,$field,array()),0,2);if($people)$groups[]=array($job,$people);
            }
            $numCredits=0;foreach($groups as $g)$numCredits+=count($g[1]);$this->selected=min($this->selected,max(0,$numCredits-1));
            if($groups){
                $a->img('divider',0,$y+20,1400,2);$y+=48;$baseY=$y;$bottom=$y;
                $columnWidth=count($groups)>1?670:1400;
                foreach($groups as $column=>$group){
                    $left=$column*730;$rowY=$baseY+54;$job=$group[0];
                    $a->txt($job===2?'Сценарист':'Режиссёр',$left+12,$baseY,$columnWidth-12,40,27,'#FFB8C6D5');
                    foreach($group[1] as $p){
                        $index=count($this->crew);$this->crew[]=array('person'=>$p,'job'=>$job,'y'=>$rowY);
                        $a->portrait($p[2],$left+12,$rowY,144);
                        if($index===$this->selected)$a->img('focus',$left,$rowY-12,168,168);
                        $a->txt($p[0],$left+186,$rowY+12,$columnWidth-186,80,31,$index===$this->selected?CbmlA2::ACCENT:'#FFE9ECF1',2);
                        $a->txt($index===$this->selected?'OK · Фильмография':'Фильмография',$left+186,$rowY+103,$columnWidth-186,38,25,'#FFB8C6D5');
                        $rowY+=180;
                    }
                    $bottom=max($bottom,$rowY);
                }
                $y=$bottom;$this->selected=min($this->selected,count($this->crew)-1);
            }
            $details=cbml_get($this->spec,'details',array());$facts=cbml_get($details,'facts',array());
            $awards=cbml_get($details,'awards',array());
            if($facts){$a->img('divider',0,$y+20,1400,2);$y+=50;
                foreach($facts as $f){$a->txt($f[0],0,$y,480,45,28,'#FFB8C6D5');$a->txt($f[1],490,$y,900,45,29);$y+=54;}}
            if($awards){$a->img('divider',0,$y+20,1400,2);$y+=52;$a->txt('Награды и номинации',0,$y,1400,50,33);$y+=66;
                foreach($awards as $award)foreach(self::lines($award,1400) as $line){$a->txt($line,0,$y,1400,40,29);$y+=40;}}
            if(!$facts&&!$awards){$y+=28;$note=CbmlA2Extra::key($a->data)?(self::pending($this)?'Дополнительные сведения загружаются…':'Дополнительные сведения пока недоступны.'):'Премьеры, бюджет, сборы и награды появятся после добавления API-ключа Кинопоиска в настройках Медиатеки.';
                foreach(self::lines($note,1400,26) as $line){$a->txt($line,0,$y,1400,38,26,'#FFB8C6D5');$y+=38;}}
        } elseif($type==='actor') {
            $p=$a->person;$text=trim($p['facts']);if(!$text)$text='Биография пока недоступна.';
            $y=self::flow($a,$text,$p['photo']?$p['photo']:'avatar-portrait');
        } elseif($type==='season') {
            $season=cbml_get($this->spec,'season',array());$text=cbml_get($season,'description','');
            if($text===''){$text=!empty($c['desc'])?"О сериале\n\n".$c['desc']:'';}
            $poster=cbml_get($season,'poster',cbml_get($c,'poster',''));$y=self::flow($a,$text,$poster);
            $a->img('divider',0,$y+20,1400,2);$y+=50;
            $a->txt('Эпизодов: '.count(cbml_get($season,'episodes',array())),0,$y,1400,42,29);$y+=50;
            if(!empty($season['year'])){$a->txt('Год: '.$season['year'],0,$y,1400,42,29);$y+=50;}
        } elseif($type==='review') {
            $r=cbml_get($this->spec,'review',array());
            $a->txt(cbml_get($r,'author',''),0,0,1400,46,26,'#FFB8C6D5');$y=64;
            if(cbml_get($r,'demo')){$a->txt('ТЕСТОВЫЙ ТЕКСТ · макет оформления',0,$y,1400,40,24,'#FFD4C8AB');$y+=60;}
            foreach(self::lines(cbml_get($r,'text',''),1400) as $line){$a->txt($line,0,$y,1400,40,29);$y+=40;}
        } elseif($type==='fact') {
            $fact=cbml_get($this->spec,'fact',array());
            $a->txt('Кинопоиск · А знаете ли вы, что…',0,0,1400,45,26,'#FFB8C6D5');$y=64;
            if(cbml_get($fact,'spoiler')){$a->txt('Содержит спойлер',0,$y,1400,40,25,'#FFD4C8AB');$y+=54;}
            foreach(self::lines(cbml_get($fact,'text',''),1400) as $line){$a->txt($line,0,$y,1400,40,29);$y+=40;}
        } else {
            $this->links=cbml_get($this->spec,'links',array());$this->selected=min($this->selected,max(0,count($this->links)-1));
            $a->txt('YouTube',0,0,1400,40,27,'#FFB8C6D5');$y=62;
            foreach($this->links as $i=>$link){
                if($i===$this->selected)self::choiceFocus($a,0,$y,1400,91);
                $a->txt($link['title'],28,$y+9,1340,48,self::CHOICE_TITLE_SIZE,self::CHOICE_TEXT_COLOR);
                $a->txt(isset($link['youtube'])?'Открыть видео':'Открыть результаты поиска на YouTube',28,$y+52,1340,32,self::CHOICE_SUBTITLE_SIZE,self::CHOICE_SUBTITLE_COLOR);
                $y+=108;
            }
        }
        $this->height=max(640,$y+20);$this->offset=min($this->offset,$this->height-640);
        CbmlStore::write($this->layoutPath,array('height'=>$this->height,'crew'=>$this->crew));
        return $a->nodes;
    }
    function ensureLayout(){
        $cached=CbmlStore::read($this->layoutPath);
        if(!is_array($cached)||!isset($cached['height'])||$cached['height']<640){$this->body();return;}
        $this->height=(int)$cached['height'];$this->offset=min($this->offset,$this->height-640);
        $this->crew=cbml_get($cached,'crew',array());$this->links=cbml_get($this->spec,'links',array());
        if($this->crew)$this->selected=min($this->selected,count($this->crew)-1);
        if($this->links)$this->selected=min($this->selected,count($this->links)-1);
    }
    function key($key) {return a2_action('plugin_handle_user_input',null,array('handler_id'=>'duplex','control_id'=>'a2w_'.$key,'sheet'=>$this->url));}
    function draw() {
        $a=$this->parent;$c=$a->card;$body=$this->body();
        $a->nodes=array();
        if($c['bg'])$a->nodes[]=CbmlA2Skin::roundedImage($c['bg'][$a->pref[0]%count($c['bg'])],0,0,1920,1080,0,null,255,true);
        $a->img('window-dim',0,0,1920,1080);
        $theme=CbmlA2Skin::dialog();
        if($this->spec['type']!=='actor'&&$c['bg']){
            $radius=min($theme['left'],$theme['right'],$theme['top'],$theme['bottom']);
            $a->nodes[]=CbmlA2Skin::roundedImage(CbmlA2::scene($c['bg'],$a->pref[0],$a->pos[0]?2:1),160,70,1600,940,$radius,'sheet_fanart',255,true);
        }
        $a->nodes[]=CbmlA2Skin::dialogFrame(160,70,1600,940,$theme);
        $type=$this->spec['type'];$title=$c['name'];
        if($type==='editor')$title=CbmlA2Editor::title($this);
        elseif($type==='actor')$title=$a->person['name'];
        elseif($type==='review')$title=cbml_get(cbml_get($this->spec,'review',array()),'title','Отзыв');
        elseif($type==='season')$title=$c['name'].' · '.cbml_get(cbml_get($this->spec,'season',array()),'title','Сезон');
        elseif($type==='fact')$title=cbml_get(cbml_get($this->spec,'fact',array()),'title','Интересная информация');
        elseif($type==='trailers')$title='Трейлеры · '.$title;
        elseif($type==='extras')$title='Дополнительные материалы · '.$title;
        if($type==='movie'&&!empty($c['logo']))$a->nodes[]=a2_node('image',224,101,1250,120,array('url'=>$c['logo'],'alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true));
        else $a->txt($title,224,112,1410,112,45,'#FFF1F3F7',2);
        $a->img('divider',224,241,1400,2);
        $a->nodes[]=a2_node('scroll_pane',224,270,1430,640,array('panel'=>array('children'=>array(a2_node('panel',0,0,1430,$this->height,array('children'=>$body,'alpha'=>255),'sheet_content'))),'view_width'=>1430,'view_height'=>$this->height,'view_position'=>array('x'=>0,'y'=>$this->offset)),'sheet_body');
        if($this->height>640)$a->nodes[]=a2_node('scrollbar',1680,278,10,625,array('scroll_pane_id'=>'sheet_body','vertical'=>true));
        $a->txt($type==='editor'?'Вверх/вниз · Выбор    P+/P- · Страница    OK · Изменить    RETURN · Назад':($this->links?'Вверх/вниз · Видео   P+/P- · Страница     OK · Открыть     RETURN · Закрыть':($type==='movie'&&$this->crew?'Вверх/вниз · Прокрутка   P+/P- · Страница     Влево/вправо · Автор     OK · Фильмы     RETURN · Закрыть':'Вверх/вниз · Прокрутка   P+/P- · Страница     RETURN · Закрыть')),224,951,1400,34,23,'#FFB8C6D5');
        return $a->nodes;
    }
    function actions(){
        $actions=array();foreach(array('up','down','left','right','enter','play','p_plus','p_minus') as $key)$actions['key_'.$key]=$this->key($key);
        if($this->spec['type']==='editor'){$actions['key_return']=$this->key('return');$actions['key_popup_menu']=$this->key('popup_menu');}
        $actions['timer']=$this->key('tick');return $actions;
    }
    function view() {
        self::request($this);$poll=self::pending($this);$this->hydrate();$nodes=a2_lazy_images($this->draw());$this->seenRevision=$this->revision();
        return array('view_kind'=>'view_gcomps','multiple_views_supported'=>false,'data'=>array('window_def'=>array('background_color'=>'#FF08111C','comp_defs'=>array(a2_node('panel',0,0,1920,1080,array('children'=>$nodes),'sheet'))),'sel_state'=>$this->serialState(),'actions'=>$this->actions(),'timer'=>$poll?array('delay_ms'=>500):null));
    }
    function navigate($key,$catalog=null) {
        if($this->spec['type']==='editor')return CbmlA2Editor::input($this,$key);
        $this->ensureLayout();$old=$this->offset;$page=$key==='p_plus'||$key==='p_minus';
        if($this->spec['type']==='movie'&&$this->crew){
            if($key==='enter'||$key==='play'){
                $credit=$this->crew[$this->selected];
                return $this->parent->openActor($credit['person'],$catalog,$credit['job']);
            }
            if($key==='left'||$key==='right'){
                $this->selected=max(0,min(count($this->crew)-1,$this->selected+($key==='right'?1:-1)));
                $this->offset=max(0,min($this->height-640,$this->crew[$this->selected]['y']-110));
                return a2_action('change_gcomps',array('change_defs'=>array(array('id'=>'sheet','children'=>a2_lazy_images($this->draw()),'transition'=>'none')),'sel_state'=>$this->serialState()));
            }
        }
        if(($key==='enter'||$key==='play')&&$this->links){
            $link=$this->links[$this->selected];$id=cbml_get($link,'youtube','');
            if($id&&!preg_match('/^[A-Za-z0-9_-]{11}$/D',$id))return null;
            $query=preg_replace('/[{}\\\\\x00-\x1f]/u',' ',cbml_get($link,'query',''));
            return ActionFactory::launch_media_url('plugin_launcher://{name=android_apps}{keep_position=1}{action_id=launch_youtube}{app_param_youtube_id='.($id?$id:'search').'}'.($id?'':'{app_param_search_query='.$query.'}'));
        }
        if($this->links&&!$page){
            $this->selected=max(0,min(count($this->links)-1,$this->selected+($key==='down'||$key==='right'?1:($key==='up'||$key==='left'?-1:0))));
            $this->offset=max(0,min($this->height-640,62+108*$this->selected-220));
            return a2_action('change_gcomps',array('change_defs'=>array(array('id'=>'sheet','children'=>a2_lazy_images($this->draw()),'transition'=>'none')),'sel_state'=>$this->serialState()));
        }
        $step=$page||$key==='left'||$key==='right'?520:40;
        $this->offset=max(0,min($this->height-640,$old+($key==='down'||$key==='right'||$key==='p_minus'?$step:($key==='up'||$key==='left'||$key==='p_plus'?-$step:0))));
        $delta=$this->offset-$old;$state=$this->serialState();
        if(!$delta)return a2_action('change_gcomps',array('num_steps'=>1,'change_defs'=>array(),'sel_state'=>$state));
        return a2_scroll('sheet_body','sheet_content',0,$delta,1430,$this->height,$state);
    }
}
