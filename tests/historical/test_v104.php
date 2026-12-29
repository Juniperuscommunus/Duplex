<?php
error_reporting(E_ALL);
$plugin=$argv[1];$base=str_replace('\\','/',getenv('DUPLEX_TEST_TMP')?getenv('DUPLEX_TEST_TMP'):sys_get_temp_dir()).'/duplex-v104-'.getmypid();@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
abstract class DunePluginFw {public static $instance;abstract function call_plugin($json);}
class DuneSystem {public static $properties=array();}
DuneSystem::$properties=array('install_dir_path'=>$plugin);require $plugin.'/main.php';
$checks=0;function verify104($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);$GLOBALS['checks']++;}
$fw=DunePluginFw::$instance;$settings=json_encode($fw->settings());verify104(strpos($settings,'TMDb')===false,'settings do not show built-in TMDb key status');
$own=$base.'/fixture-plugin';@mkdir($own,0700,true);copy($plugin.'/dune_plugin.xml',$own.'/dune_plugin.xml');$originalManifest=file_get_contents($own.'/dune_plugin.xml');$p=new DuplexPaths($base,$own);
@mkdir($base.'/config',0700,true);$properties="id.0=NF001\nname.0=Series\ntype.0=0\nid.1=NF002\nname.1=Films & More\ntype.1=1\nid.2=NF003\nname.2=General NAS\ntype.2=0\nid.3=NF004\nname.3=Hidden\ntype.3=0\nuser.0=SECRET_DO_NOT_COPY\npassword.0=SECRET_DO_NOT_COPY\n";
file_put_contents($base.'/config/network_folders.properties',$properties);
file_put_contents($base.'/config/movie_index_config.xml','<config><folders><folder id="1" source_id="network_folder_id://NF001" path="/"/><folder id="2" source_id="network_folder_id://NF002" path="/"/><folder id="3" source_id="network_folder_id://NF003" path="/Media"/><folder id="4" source_id="network_folder_id://NF004" path="/"/></folders></config>');
$config=DuplexFolderLinks::config($p);
$originalConfig="native-order\n---\n-smb://NF004\n-smb://FOREIGN\n";file_put_contents($config,$originalConfig);
DuplexStore::write($p->data.'/state.json',array('enabled'=>true));$found=DuplexFolderLinks::discover($p);verify104(count($found)===3&&!isset($found[3]),'general NAS roots with only an indexed subdirectory stay native');
DuplexFolderLinks::sync($p);$journal=DuplexStore::read(DuplexFolderLinks::journal($p));$mf=file_get_contents($own.'/dune_plugin.xml');$cfg=file_get_contents($config);
verify104(count($journal['roots'])===2&&!isset($journal['roots'][4]),'originally hidden sources are not reintroduced');
verify104(strpos($mf,'Films &amp; More')!==false&&strpos($mf,'root://sources')!==false,'indexed roots receive escaped native Files entry points');
verify104(strpos($mf,'SECRET_DO_NOT_COPY')===false&&strpos(json_encode($journal),'SECRET_DO_NOT_COPY')===false,'network credentials are not copied to the manifest or journal');
verify104(strpos($cfg,'-smb://NF001')!==false&&strpos($cfg,'-nfs://NF002')!==false&&strpos($cfg,'-smb://FOREIGN')!==false,'only matching original roots are hidden and foreign visibility is retained');
DuplexFolderLinks::sync($p);verify104(file_get_contents($config)===$cfg&&file_get_contents($own.'/dune_plugin.xml')===$mf,'repeated preparation is idempotent');
$open=DuplexFolderLinks::open($p,'2');$url=json_decode($open['data']['media_url'],true);
verify104($open['plugin_name']==='shell_ext'&&$url['screen_id']==='genre_movies'&&$url['genre_id']==='__all_genres__'&&$url['filter']==='folder'&&(string)$url['folder_id']==='2'&&$url['series']===-1&&$open['data']['keep_osd_context']===false,'folder opens a scoped movie range rather than the global history and new-release rows');
$files=DuplexFolderLinks::open($p,'2',true);verify104($files['plugin_name']==='shell_ext'&&$files['params']['control_id']==='linked_files','native file-browser fallback stays available');
class FolderRange104 {public $resets=0;function reset_list_cache(){$this->resets++;}}
$range=new FolderRange104();DuplexFolderLinks::prepareRange($base,$open['data']['media_url'],$range);
$otherFolder=DuplexFolderLinks::open($p,'1');DuplexFolderLinks::prepareRange($base,$otherFolder['data']['media_url'],$range);
verify104($range->resets===2,'successive linked-folder opens reset the native ID range instead of reusing the previous folder');
foreach(array(array('screen_id'=>'tv','filter'=>'folder','folder_id'=>'2'),array('screen_id'=>'genre_movies','filter'=>'all','folder_id'=>'2'),array('screen_id'=>'genre_movies','filter'=>'folder','folder_id'=>'99'))as$foreign)DuplexFolderLinks::prepareRange($base,json_encode($foreign),$range);
verify104($range->resets===2,'unrelated folders, global catalogs and TV retain their native cache behavior');
verify104(DuplexFolderLinks::context($open['data']['media_url'],'section:sources')&&!DuplexFolderLinks::context($open['data']['media_url'],'plugin:shell_ext:tv'),'folder title polling is allowed in Sources and remains excluded from TV');
/* A normal update replaces the manifest before the plugin's update callback. */
file_put_contents($own.'/dune_plugin.xml',$originalManifest);DuplexFolderLinks::sync($p);verify104(strpos(file_get_contents($own.'/dune_plugin.xml'),'linked_folder_2')!==false,'reinstallation recreates replacements without losing original visibility state');
DuplexFolderLinks::restore($p);verify104(file_get_contents($config)===$originalConfig&&file_get_contents($own.'/dune_plugin.xml')===$originalManifest,'disable restores the original manifest and source list byte for byte');
DuplexFolderLinks::sync($p);file_put_contents($config,"-smb://NEW_FOREIGN\n",FILE_APPEND);DuplexFolderLinks::restore($p);$after=file_get_contents($config);
verify104(strpos($after,'-smb://NEW_FOREIGN')!==false&&strpos($after,'-smb://NF001')===false&&strpos($after,'-nfs://NF002')===false,'disable preserves changes made to unrelated sources while enabled');
unlink($config);DuplexFolderLinks::sync($p);DuplexFolderLinks::restore($p);verify104(!is_file($config),'a source list created only by Duplex is removed on restore');
if(DIRECTORY_SEPARATOR!=='\\'){
 $target=$base.'/config/foreign.txt';file_put_contents($target,$originalConfig);symlink($target,$config);$caught=false;try{DuplexFolderLinks::sync($p);}catch(Exception $e){$caught=true;}
 verify104($caught&&is_link($config)&&file_get_contents($target)===$originalConfig&&file_get_contents($own.'/dune_plugin.xml')===$originalManifest,'failed preparation preserves foreign links and rolls back replacement entries');unlink($config);
}
/* Dune graphics must be published even when an unrelated backdrop and providers
   are absent. An unexpected metadata request fails this test. */
$data=DuplexNative::data();$dir=$data.'/a2/'.DuplexNative::SCOPE;@mkdir($dir,0700,true);
CbmlA2Source::$metadataTransport=function($u,$ms){throw new Exception('Unexpected provider request before Dune image');};
$events=array();$image=file_get_contents($plugin.'/a2/imdb.png');CbmlA2Source::$imageTransport=function($u)use(&$events,$image){$events[]=$u;return $image;};
$mid=str_repeat('1',24);$meta=array('imgLogo'=>array('ru'=>'http://image.tmdb.org/t/p/original/nativeTitle.png'),'sources'=>array('TheMovieDB'=>'101'));
$seed=array('name'=>'Native film','year'=>2020,'tab'=>'movies','poster'=>'','description'=>'Native description');$cid=DuplexNative::remember($mid,DuplexNative::movieURL($mid),$seed,$meta);$seed['id']=$cid;
CbmlStore::write($base.'/flashdata/dunemdb_cache/movies/'.$mid.'.json',array('result'=>array_merge(array('id'=>$mid),$meta)));
$cardPath=$dir.'/'.$cid.'.json';$card=array('name'=>'Native film','seasons'=>array('keep'),'similar'=>array('keep'),'bg'=>array('keep.jpg'));CbmlStore::write($cardPath,$card);
CbmlA2Banner::primeNative($base,$data,DuplexNative::SCOPE,$seed,$meta,true);$ready=CbmlStore::read($cardPath);
verify104(count($events)===1&&$events[0]==='https://image.tmdb.org/t/p/w780/nativeTitle.png'&&strpos($ready['logo'],'file://')===0,'known Dune logo is downloaded and published before any provider or backdrop lookup');
verify104($ready['seasons']===$card['seasons']&&$ready['similar']===$card['similar']&&$ready['bg']===$card['bg'],'early logo publication preserves seasons, recommendations and the current backdrop');
$a=CbmlA2::restore($data,DuplexNative::SCOPE,'a2v19:'.$cid);$a->buildCard($seed,$meta,null,true,false);
$other='https://image.tmdb.org/t/p/w780/provider-title.png';file_put_contents($dir.'/logo-'.sha1($other).'.png',$image);
CbmlStore::write($dir.'/art-v3-movie-tmdb-101.json',array('value'=>array('logo'=>$other)));
$a->card['logo']=$ready['logo'];$paint=json_encode($a->headerNodes(false));
verify104(strpos($paint,str_replace('/','\\/',$ready['logo']))!==false,'header keeps the selected native logo instead of replacing it from another provider cache');
$a->card['logo']='https://image.tmdb.org/t/p/w780/not-downloaded.png';$paint=json_encode($a->headerNodes());
verify104(strpos($paint,'not-downloaded.png')===false&&count($events)===1,'foreground header uses text until the logo is local and never downloads an image');
$mid2=str_repeat('2',24);$meta2=array('imgLogo'=>array('ru'=>'http://image.tmdb.org/t/p/original/secondTitle.png'),'sources'=>array('TheMovieDB'=>'102'));
$seed2=$seed;$seed2['name']='Second film';$cid2=DuplexNative::remember($mid2,DuplexNative::movieURL($mid2),$seed2,$meta2);$seed2['id']=$cid2;
CbmlStore::write($base.'/flashdata/dunemdb_cache/movies/'.$mid2.'.json',array('result'=>array_merge(array('id'=>$mid2),$meta2)));
$providerCalls=0;DuplexTmdb::$transport=function($path,$params)use(&$providerCalls,$dir){$providerCalls++;foreach(array('nativeTitle','secondTitle')as$n){$f=$dir.'/logo-'.sha1('https://image.tmdb.org/t/p/w780/'.$n.'.png').'.png';if(!is_file($f))throw new Exception('Provider started before all native neighbor titles');}return null;};
CbmlStore::write($dir.'/.neighbors100',array('token'=>'queue','queue'=>array(array('d'=>$seed,'meta'=>$meta),array('d'=>$seed2,'meta'=>$meta2)),'at'=>microtime(true)-2));
CbmlA2Banner::neighborsRun($base,$data,DuplexNative::SCOPE);verify104(is_file($dir.'/logo-'.sha1('https://image.tmdb.org/t/p/w780/secondTitle.png').'.png'),'all native neighbor titles are cached without requiring optional provider requests');
CbmlStore::write($dir.'/.artwork-running104',array('pid'=>2147483647,'until'=>time()+65));verify104(!CbmlA2Banner::leaseLive($dir,'artwork'),'a stale process lease cannot delay images after restart');
if(DIRECTORY_SEPARATOR!=='\\'){CbmlA2Banner::lease($dir,'artwork',true);verify104(CbmlA2Banner::leaseLive($dir,'artwork'),'a live worker retains its lease');CbmlA2Banner::release($dir,'artwork');verify104(!CbmlA2Banner::leaseLive($dir,'artwork'),'worker completion releases the lease');}
CbmlA2Source::$imageTransport=null;CbmlA2Source::$metadataTransport=null;DuplexTmdb::$transport=null;
DuplexPatcher::purgeTree($base,$base);echo "Version 1.0.4: $checks folder lifecycle and native-artwork checks passed\n";
