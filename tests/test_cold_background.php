<?php
/* Focused tests for the image shown while a Dune background is prepared. */
$plugin=$argv[1];
$base=str_replace('\\','/',sys_get_temp_dir()).'/duplex-cold-'.getmypid();
@mkdir($base,0700,true);putenv('FS_PREFIX='.$base);
require $plugin.'/lib/ui_bootstrap.php';
if(!class_exists('GenreRowsScreen',false)){class GenreRowsScreen{}}
require $plugin.'/lib/browse.php';
function coldcheck($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);}

$old=$base.'/old.png';
copy($plugin.'/icons/plugin.png',$old);
$previous='file://'.$old;
$target='https://example.invalid/new-fanart.jpg';
$neutral=MEL_CATV_IMG.'card0.jpg';
$prior=array('bg'=>$previous);
$choice=DuplexBrowse::visibleBackground($target,$prior);
coldcheck($choice===$previous,'retain the available image while the next file is pending');
coldcheck(DuplexBrowse::visibleBackground('', $prior)===$neutral,'missing art uses a neutral image');
coldcheck(DuplexBrowse::visibleBackground($target,array())===$neutral,'first pending image uses a neutral image');
$selection=array('item_id'=>'icon:row:0:movie1','folder_key'=>'fixture');
$selectedPrior=array('input'=>$selection,'bg'=>$previous,'bg_owned'=>true);
$phase='';
coldcheck(DuplexBrowse::visibleBackground('',$selectedPrior,$phase,$selection)===$previous&&$phase==='missing','retain this movie image when its next metadata reply is temporarily missing');
coldcheck(DuplexBrowse::visibleBackground($neutral,$selectedPrior,$phase,$selection)===$previous&&$phase==='missing','the neutral fallback cannot replace a valid image for the same movie');
$otherSelection=$selection;$otherSelection['item_id']='icon:row:0:movie2';
coldcheck(DuplexBrowse::visibleBackground('',$selectedPrior,$phase,$otherSelection)===$neutral,'do not retain a different movie image when art is missing');
$unowned=$selectedPrior;$unowned['bg_owned']=false;
coldcheck(DuplexBrowse::visibleBackground('',$unowned,$phase,$selection)===$neutral,'a pending old image is not mistaken for this movie');

$imageDir=CbmlA2Images::dir();@mkdir($imageDir,0700,true);
$prepared=$imageDir.'/source-'.sha1($target).'.bin';copy($plugin.'/icons/plugin.png',$prepared);
coldcheck(DuplexBrowse::visibleBackground($target,$prior)==='file://'.$prepared,'only publish the prepared image');
@unlink($prepared);@touch($prepared.'.failed');
coldcheck(DuplexBrowse::visibleBackground($target,$prior)===$neutral,'a failed preparation settles on the neutral image');
coldcheck(DuplexBrowse::visibleBackground($target,$selectedPrior,$phase,$selection)===$previous&&$phase==='failed','a failed replacement keeps this movie image if it is still available');
touch($prepared.'.failed',time()-31);
coldcheck(DuplexBrowse::visibleBackground($target,$prior)===$previous,'an expired failure permits a new pending attempt');
@unlink($prepared.'.failed');
$expired=array('bg'=>$previous,'target_bg'=>$target,'pending_since'=>microtime(true)-20);
coldcheck(DuplexBrowse::visibleBackground($target,$expired)===$previous,'a slow preparation keeps the previous image until its result is known');
$newTarget='https://example.invalid/another-film.jpg';
coldcheck(DuplexBrowse::visibleBackground($newTarget,$expired)===$previous,'a fresh selection receives its own waiting period');
$nativeUrl='https://native.example.invalid/path/background.jpg';
$nativeDir=$base.'/flashdata/image_cache/main';@mkdir($nativeDir,0700,true);
$nativeFile=$nativeDir.'/s.native.example.invalid@2Fpath@2Fbackground.jpg';copy($plugin.'/icons/plugin.png',$nativeFile);
coldcheck(DuplexBrowse::visibleBackground($nativeUrl,$prior)==='file://'.$nativeFile,'use the Dune native cache when its image is ready');
$wrapped='cached_image://mdb/movie_fanart/'.str_repeat('1',24).'.jpg:https://example.invalid/wrapped.jpg';
coldcheck(DuplexBrowse::visibleBackground($wrapped,$prior)===$previous,'a missing native cache entry keeps the previous image');
$wrappedFile=$imageDir.'/source-'.sha1($wrapped).'.bin';copy($plugin.'/icons/plugin.png',$wrappedFile);
coldcheck(DuplexBrowse::visibleBackground($wrapped,$prior)==='file://'.$wrappedFile,'a prepared wrapped native URL can be displayed');
@unlink($wrappedFile);
/* In a PHP without curl, a native wrapped URL fails without a network call. */
if(!function_exists('curl_init')){
    $wrappedCard=array('name'=>'Fixture','sources'=>array(),'is_series'=>false,'_native_id'=>'wrapped-native','_duplex_native_bg'=>array($wrapped));
    DuplexMelange::warmMany(array($wrappedCard));clearstatcache(true,$wrappedFile.'.failed');
    coldcheck(is_file($wrappedFile.'.failed'),'failed background preparation records its result');
    coldcheck(DuplexBrowse::visibleBackground($wrapped,$prior)===$neutral,'worker failure is reflected in the row');
    touch($wrappedFile.'.failed',time()-31);DuplexMelange::warmMany(array($wrappedCard));clearstatcache(true,$wrappedFile.'.failed');
    coldcheck(time()-filemtime($wrappedFile.'.failed')<5,'a failed retry refreshes the failure result');
    @unlink($wrappedFile.'.failed');
}
@unlink($nativeFile);
@unlink($old);
echo "Cold backgrounds: pending, ready, failure and selection passed\n";
