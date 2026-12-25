<?php
/* Use the r25 MovieHelper renderer itself, including its adaptive title layout. */
class CbmlPreview {
    public static function actors($d,$metadata) {
        $names = array();
        foreach (cbml_get($metadata,'people',array()) as $p) {
            if ((int)cbml_get($p,'type',-1) !== 0) continue;
            $name = cbml_get($p,'name','');
            if (is_array($name)) $name = cbml_get($name,'ru',cbml_get($name,'en',cbml_get($name,'ww','')));
            if (is_string($name) && trim($name) !== '') $names[] = trim($name);
            $names = array_values(array_unique($names));
            if (count($names) === 3) break;
        }
        if (!$names) {
            $actors = cbml_get($d,'actors',array());
            if (is_string($actors)) $actors = preg_split('/\s*[,;]\s*/u',$actors);
            foreach ((array)$actors as $p) {
                $name = is_array($p) ? cbml_get($p,'name',cbml_get($p,'title','')) : $p;
                if (is_string($name) && trim($name) !== '') $names[] = trim($name);
                $names = array_values(array_unique($names));
                if (count($names) === 3) break;
            }
        }
        return implode(', ',$names);
    }
    public static function facts($d,$metadata) {
        $parts = array();
        if (!empty($d['year'])) $parts[] = (string)$d['year'];
        $country = cbml_get($d,'country','');
        $countries = array('Russia'=>'Россия','USA'=>'США','United States'=>'США','UK'=>'Великобритания');
        if (is_string($country) && $country !== '') $parts[] = cbml_get($countries,$country,$country);
        $genres = array();
        foreach ((array)cbml_get($d,'genres',array()) as $g) {
            $name = is_array($g) ? cbml_get($g,'title',cbml_get($g,'name','')) : $g;
            if (is_string($name) && $name !== '') $genres[] = $name;
            if (count($genres) === 2) break;
        }
        if ($genres) $parts[] = implode(', ',$genres);
        $duration = (int)cbml_get($d,'time',0);
        if ($duration > 0) $parts[] = (int)floor($duration/60).'ч '.($duration%60).'м';
        $ratings = cbml_get($metadata,'rating',array());
        if (isset($ratings['imdb']['rating'])) $parts[] = 'IMDb: '.sprintf('%.1f',(float)$ratings['imdb']['rating']);
        elseif (isset($ratings['kp']['rating'])) $parts[] = 'Кинопоиск: '.sprintf('%.1f',(float)$ratings['kp']['rating']);
        return implode(' | ',$parts);
    }
    public static function graphicTitle(&$defs,$logo) {
        foreach($defs as &$node) {
            if(cbml_get($node,'id')==='info_title') {
                $node['kind']='image';
                $node['specific_def']=array('url'=>$logo,'alpha'=>255,'keep_aspect_ratio'=>true,'upscale_enabled'=>true);
                return true;
            }
            if(isset($node['specific_def']['children'])&&self::graphicTitle($node['specific_def']['children'],$logo))return true;
        }
        return false;
    }
    public static function seriesLogo($metadata) {
        $logo=cbml_get(cbml_get($metadata,'imgLogo',array()),'ru','');
        if(preg_match('~^https?://image\.tmdb\.org/t/p/(?:original|w[0-9]+)/([A-Za-z0-9_-]+\.png)$~iD',(string)$logo,$m))
            return 'https://image.tmdb.org/t/p/w780/'.$m[1];
        return CbmlMetadata::url($logo);
    }
    public static function render($root,$d,$metadata,$artDir=null) {
        require_once dirname(__FILE__).'/a2.php';
        $parts=array();$valid=$artDir&&preg_match('~^(.*)/a2/([a-f0-9]{12})$~D',$artDir,$parts);
        $data=$valid?$parts[1]:$root.'/summary-cache';$scope=$valid?$parts[2]:'000000000000';$id=(string)cbml_get($d,'id','0');$d['id']=$id;$d['name']=cbml_get($d,'name','');
        $a=new CbmlA2($data,$scope,'a2v19:'.$id);$old=$a->card;$card=$a->buildCard($d,$metadata,null,CbmlMetadata::isSeries($d),false);
        if($old&&CbmlMatch::normalize(CbmlMetadata::seriesTitle($old['name']))===CbmlMatch::normalize(CbmlMetadata::seriesTitle($d['name'])))
            foreach(array('line','ratings','desc','director','directors','writers','cast','names','tech','language','spec')as $field)if(!empty($old[$field]))$card[$field]=$old[$field];
        $logo=self::seriesLogo($metadata);
        if(!$logo&&!CbmlMetadata::isSeries($d)&&$artDir){$art=CbmlA2Source::artwork($artDir,$metadata,(int)cbml_get($d,'year',0),900,false);$logo=cbml_get($art,'logo','');}
        if($logo&&$artDir){$local=CbmlA2Source::cachedLogo($artDir,$logo,1400,false);$card['logo']=$local!==''?$local:$logo;}
        $card['is_series']=CbmlMetadata::isSeries($d);$a->card=$card;$nodes=$a->headerNodes();
        foreach($nodes as &$node){$g=&$node['geom_def'];$g['align_def']['x']-=96;$g['align_def']['y']-=25;$g['w']=max(1,min($g['w'],950-$g['align_def']['x']));unset($g);}unset($node);
        if($valid)CbmlStore::write($artDir.'/'.$id.'.json.preview19',array('id'=>$id,'card'=>$card,'at'=>time()));
        $key=substr(sha1(json_encode(array($id,$nodes,cbml_get($metadata,'imgBackdrops',array())))),0,16);
        $pane=a2_node('panel',0,0,950,560,array('children'=>$nodes),'cbml_info_'.$key);$pane['options']=1;
        $pane['extra_variant_defs']=array(array('ref_id'=>'info_inf_dimmed','geom_def'=>null,'props'=>array('alpha'=>64)));
        return array($pane);
    }
}
