<?php
require_once dirname(__FILE__).'/a2_images.php';
/* Read the live cut-image descriptor, preserving its own colors and extents. */
class CbmlA2Skin {
    static function selection($base=null) {
        if($base===null)$base=rtrim(getenv('FS_PREFIX'),'/');
        $skin='/firmware/skin';
        $txt=(string)@file_get_contents($base.'/tmp/dune_skin_dir.txt');
        if(preg_match('/^\s*skin_dir\s*=\s*(.+?)\s*$/m',$txt,$m))$skin=trim($m[1]);
        if(substr($skin,0,1)!=='/'||strpos($skin,'..')!==false)$skin='/firmware/skin';
        $file=$base.$skin.'/cut_images/selection/selection.txt';
        $r=array('ext'=>'aai','left'=>37,'top'=>37,'right'=>38,'bottom'=>37,
            'left_extent'=>13,'top_extent'=>14,'right_extent'=>14,'bottom_extent'=>12);
        foreach(preg_split('/\r?\n/',(string)@file_get_contents($file)) as $line) {
            if(!preg_match('/^\s*([a-z_]+)\s*=\s*([a-z0-9]+)\s*$/D',$line,$m)||!array_key_exists($m[1],$r))continue;
            if($m[1]==='ext') {if(in_array($m[2],array('png','aai'),true))$r['ext']=$m[2];}
            else {$n=(int)$m[2];if($n>=0&&$n<=160)$r[$m[1]]=$n;}
        }
        return $r;
    }
    static function frame($x,$y,$w,$h,$id='rim',$base=null) {
        $s=self::selection($base);
        $l=$s['left'];$r=$s['right'];$t=$s['top'];$b=$s['bottom'];
        $le=$s['left_extent'];$re=$s['right_extent'];$te=$s['top_extent'];$be=$s['bottom_extent'];
        $ww=$w+$le+$re;$hh=$h+$te+$be;
        $cw=max(1,$ww-$l-$r);$ch=max(1,$hh-$t-$b);
        $rects=array('top_left'=>array(0,0,$l,$t),'top'=>array($l,0,$cw,$t),
            'top_right'=>array($ww-$r,0,$r,$t),'left'=>array(0,$t,$l,$ch),
            'right'=>array($ww-$r,$t,$r,$ch),'bottom_left'=>array(0,$hh-$b,$l,$b),
            'bottom'=>array($l,$hh-$b,$cw,$b),'bottom_right'=>array($ww-$r,$hh-$b,$r,$b));
        $kids=array();
        foreach($rects as $part=>$g)$kids[]=a2_node('image',$g[0],$g[1],$g[2],$g[3],
            array('alpha'=>255,'url'=>'gui_skin://cut_images/selection/selection_'.$part.'.'.$s['ext'],
                'keep_aspect_ratio'=>false,'upscale_enabled'=>true));
        return a2_node('panel',$x-$le,$y-$te,$ww,$hh,array('alpha'=>255,'children'=>$kids),$id);
    }
    static function dialog($base=null) {
        if($base===null)$base=rtrim(getenv('FS_PREFIX'),'/');
        $txt=(string)@file_get_contents($base.'/tmp/dune_skin_dir.txt');
        $skin='/firmware/skin';
        if(preg_match('/^\s*skin_dir\s*=\s*(.+?)\s*$/m',$txt,$m))$skin=trim($m[1]);
        if(substr($skin,0,1)!=='/'||strpos($skin,'..')!==false)$skin='/firmware/skin';
        $s=array('ext'=>'aai','left'=>18,'top'=>18,'right'=>18,'bottom'=>18,'has_center_icon'=>0,'center_color'=>'#10182A');
        foreach(preg_split('/\r?\n/',(string)@file_get_contents($base.$skin.'/cut_images/dialog_background/dialog_background.txt')) as $line){
            if(!preg_match('/^\s*([a-z_]+)\s*=\s*([#a-zA-Z0-9]+)\s*$/D',$line,$m)||!array_key_exists($m[1],$s))continue;
            if($m[1]==='ext'){if(in_array($m[2],array('png','aai'),true))$s['ext']=$m[2];}
            elseif($m[1]==='center_color'){if(preg_match('/^#[a-fA-F0-9]{6}$/D',$m[2]))$s[$m[1]]=$m[2];}
            else $s[$m[1]]=max(0,min(160,(int)$m[2]));
        }
        return $s;
    }
    static function dialogFrame($x,$y,$w,$h,$s) {
        $l=$s['left'];$r=$s['right'];$t=$s['top'];$b=$s['bottom'];$cw=$w-$l-$r;$ch=$h-$t-$b;
        $rects=array('top_left'=>array(0,0,$l,$t),'top'=>array($l,0,$cw,$t),
            'top_right'=>array($w-$r,0,$r,$t),'left'=>array(0,$t,$l,$ch),'center'=>array($l,$t,$cw,$ch),
            'right'=>array($w-$r,$t,$r,$ch),'bottom_left'=>array(0,$h-$b,$l,$b),
            'bottom'=>array($l,$h-$b,$cw,$b),'bottom_right'=>array($w-$r,$h-$b,$r,$b));
        $kids=array();
        foreach($rects as $part=>$g){
            if($g[2]<1||$g[3]<1)continue;
            if($part==='center'&&!$s['has_center_icon'])$kids[]=a2_node('rect',$g[0],$g[1],$g[2],$g[3],array('color'=>'#C0'.substr($s['center_color'],1)));
            else $kids[]=a2_node('image',$g[0],$g[1],$g[2],$g[3],array('url'=>'gui_skin://cut_images/dialog_background/dialog_background_'.$part.'.'.$s['ext'],'alpha'=>210,'keep_aspect_ratio'=>false,'upscale_enabled'=>true));
        }
        return a2_node('panel',$x,$y,$w,$h,array('alpha'=>255,'children'=>$kids),'theme_dialog');
    }
    public static $roundBands=array();
    // Coverage at the curve is fractional, rather than a staircase of opaque pixels.
    static function roundedBands($w,$h,$radius){
        $key=$w.':'.$h.':'.$radius;if(isset(self::$roundBands[$key]))return self::$roundBands[$key];
        if(!$radius)return array(array(0,0,$w,$h,255));
        $top=array();$last=array();
        $add=function($x,$y,$width,$alpha)use(&$top,&$last){
            if($width<1||$alpha<1)return;$key=$x.':'.$width.':'.$alpha;
            if(isset($last[$key])){$i=$last[$key];if($top[$i][1]+$top[$i][3]===$y){$top[$i][3]++;return;}}
            $last[$key]=count($top);$top[]=array($x,$y,$width,1,$alpha);
        };
        for($row=0;$row<$radius;$row++){
            $dy=$radius-$row;$full=(int)ceil($radius-sqrt(max(0,$radius*$radius-$dy*$dy)));
            $dy=$radius-$row-1;$first=max(0,(int)floor($radius-sqrt(max(0,$radius*$radius-$dy*$dy))));
            $edges=array();for($sample=0;$sample<16;$sample++){$dy=$radius-$row-($sample+.5)/16;$edges[]=$radius-sqrt(max(0,$radius*$radius-$dy*$dy));}
            $add($full,$row,$w-2*$full,255);
            for($col=$first;$col<$full;$col++){
                $coverage=0;foreach($edges as $edge)$coverage+=max(0,min(1,$col+1-$edge));
                $alpha=(int)round(255*$coverage/16);$add($col,$row,1,$alpha);$add($w-1-$col,$row,1,$alpha);
            }
        }
        $bands=$top;foreach($top as $g){$g[1]=$h-$g[1]-$g[3];$bands[]=$g;}
        if($h>2*$radius)$bands[]=array(0,$radius,$w,$h-2*$radius,255);
        return self::$roundBands[$key]=$bands;
    }
    static function roundedImage($url,$x,$y,$w,$h,$radius,$id=null,$alpha=255,$cover=false,$fallback='',$fit=null) {
        $radius=max(0,min((int)$radius,(int)($w/2),(int)($h/2)));$kids=array();
        $original=CbmlA2Images::original($url);if($original!=='')$url=$original;
        $mode=$fit==='portrait'?'portrait':'cover';
        $masked=CbmlA2Images::url($url,$w,$h,$radius,$mode);
        if($masked!==''){
            $props=array('url'=>$masked,'alpha'=>$alpha,'keep_aspect_ratio'=>false,'upscale_enabled'=>true);
            if($fallback){$failed=CbmlA2Images::url($fallback,$w,$h,$radius,$mode);if($failed&&$failed!==$masked)$props['load_failed_url']=$failed;}
            elseif($url!==''&&$url!==$masked)$props['load_failed_url']=$url;
            return a2_node('panel',$x,$y,$w,$h,array('alpha'=>255,'children'=>array(a2_node('image',0,0,$w,$h,$props))),$id);
        }
        $iw=$w;$ih=$h;
        $ix=(int)(($w-$iw)/2);$iy=(int)(($h-$ih)/2);
        if($fit==='portrait'){$iw=$w;$ih=(int)round($w*1.5);$ix=0;$iy=-(int)round($w*.2);}
        foreach(self::roundedBands($w,$h,$radius) as $g){
            $props=array('url'=>$url,'alpha'=>(int)round($alpha*$g[4]/255),'keep_aspect_ratio'=>true,'upscale_enabled'=>true);
            if($fallback)$props['load_failed_url']=$fallback;
            $kids[]=a2_node('panel',$g[0],$g[1],$g[2],$g[3],array('alpha'=>255,'children'=>array(a2_node('image',$ix-$g[0],$iy-$g[1],$iw,$ih,$props))));
        }
        return a2_node('panel',$x,$y,$w,$h,array('alpha'=>255,'children'=>$kids),$id);
    }
}
