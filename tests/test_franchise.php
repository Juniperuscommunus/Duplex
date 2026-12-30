<?php
$plugin=$argv[1];$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex-franchise-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
require $plugin.'/lib/ui_bootstrap.php';
function frcheck($ok,$msg){if(!$ok)throw new Exception('FAIL: '.$msg);}
$dir=$base.'/flashdata/plugins_data/duplex/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
$GLOBALS['frCalls']=0;
DuplexTmdb::$transport=function($path,$params){
    $GLOBALS['frCalls']++;
    if($path==='/movie/20')return array('id'=>20,'belongs_to_collection'=>array('id'=>99));
    if($path==='/collection/99')return array('id'=>99,'parts'=>array(
        array('id'=>21,'title'=>'Second','release_date'=>'2018-01-01','poster_path'=>'/second.jpg'),
        array('id'=>20,'title'=>'First','release_date'=>'2010-03-01','poster_path'=>'/first.jpg'),
        array('id'=>22,'title'=>'Undated','release_date'=>'','poster_path'=>'/third.jpg'),
        array('id'=>21,'title'=>'Second duplicate','release_date'=>'2018-01-01','poster_path'=>'/second.jpg')));
    return null;
};
$card=array('name'=>'First','sources'=>array('TheMovieDB'=>'20'),'is_series'=>false);
$films=DuplexFranchise::items($dir,$card,true);
frcheck(count($films)===3&&$films[0][0]==='First'&&$films[1][0]==='Second'&&$films[2][0]==='Undated','Melange release-date ordering and deduplication');
frcheck($films[0][5]['source']==='tmdb'&&$films[0][5]['id']==='20','typed source ID preserved');
$before=$GLOBALS['frCalls'];$cached=DuplexFranchise::items($dir,$card,false);frcheck($cached===$films&&$GLOBALS['frCalls']===$before,'cached collection does not use network');
DuplexFranchise::setEnabled($dir,false);frcheck(count(DuplexFranchise::items($dir,$card,false))===3,'old disabled setting does not hide the retained row');
DuplexFranchise::setEnabled($dir,true);$series=$card;$series['is_series']=true;frcheck(DuplexFranchise::items($dir,$series,true)===array(),'film franchise row does not alter series');
echo "Franchise: source IDs, ordering, caching and retained row passed\n";
