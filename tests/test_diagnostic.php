<?php
$plugin=$argv[1];require $plugin.'/lib/patcher.php';
define('DUPLEX_TEST_PHP',getenv('DUPLEX_LINT_PHP'));
function verify109($ok,$label){if(!$ok)throw new Exception('FAIL: '.$label);}
$dir=sys_get_temp_dir().'/duplex-log-test-'.getmypid();@mkdir($dir,0700,true);
verify109(DuplexLog::writeAt($dir,'ENABLE_BEGIN',array('model'=>'Dune HD','firmware'=>'r25','reason'=>'secret@example.invalid')), 'write log');
$log=file_get_contents($dir.'/duplex.log');
verify109(strpos($log,'model=Dune HD')!==false && strpos($log,'secret@example.invalid')===false,'whitelisted model and scrubbed address');
verify109((bool)preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z /',$log),'diagnostic time records milliseconds');
$system=DuplexLog::system();verify109(isset($system['version'])&&$system['version']==='1.1.0','startup diagnostic contains the actual plugin version');
verify109(DuplexLog::writeAt($dir,'BG_ROW_REPLY',array('trace'=>'1a2b3c4d5e6f','phase'=>'pending','status'=>'held','origin'=>'remote','scope'=>'collection','reason'=>'https://private.invalid/a.jpg')),'write sanitized background trace');
$log=file_get_contents($dir.'/duplex.log');
verify109(strpos($log,'trace=1a2b3c4d5e6f')!==false&&strpos($log,'phase=pending')!==false&&strpos($log,'scope=collection')!==false&&strpos($log,'private.invalid')===false,'background trace is useful without a source URL');
verify109(DuplexLog::safe(str_repeat('a',32))==='unknown','credential-like token omitted');
verify109(DuplexLog::safe('/private/path')==='unknown','personal path omitted');
verify109(DuplexLog::title('Тестовый фильм')==='Тестовый фильм','film title is readable');
verify109(DuplexLog::title('C:\\private\\movie.mkv')==='unknown'&&DuplexLog::title('https://private.invalid/a')==='unknown','a title cannot expose a path or URL');
file_put_contents($dir.'/duplex.log',str_repeat("older diagnostic line\n",(int)(DuplexLog::LIMIT/22)));
verify109(DuplexLog::writeAt($dir,'ENABLE_FAILED'),'a full log remains writable');
clearstatcache(true,$dir.'/duplex.log');
verify109(filesize($dir.'/duplex.log')<=DuplexLog::LIMIT,'the log remains within 500 KiB');
verify109(strpos(file_get_contents($dir.'/duplex.log'),'ENABLE_FAILED')!==false,'the most recent event is retained');
if(DIRECTORY_SEPARATOR==='/'){
    $externalLock=fopen($dir.'/duplex.log','c+');
    verify109(flock($externalLock,LOCK_EX|LOCK_NB),'fixture holds a lock on the destination file');
    verify109(DuplexLog::writeAt($dir,'LOCK_INDEPENDENT'),'logging does not require the removable file lock');
    flock($externalLock,LOCK_UN);fclose($externalLock);
}

/* A cached destination may become unavailable, e.g. after unplugging USB. */
$oldPrefix=getenv('FS_PREFIX');$fallback=$dir.'/fallback';@mkdir($fallback.'/flashdata',0700,true);
putenv('FS_PREFIX='.$fallback);DuplexLog::$path=$dir.'/unavailable';
DuplexLog::event('ENABLE_BEGIN',array('stage'=>'fallback'));
$fallbackLog=$fallback.'/flashdata/Duplex/duplex.log';
verify109(is_file($fallbackLog)&&strpos(file_get_contents($fallbackLog),'ENABLE_BEGIN')!==false,'failed destination falls back to writable internal storage');
@unlink($fallbackLog);@rmdir($fallback.'/flashdata/Duplex');@rmdir($fallback.'/flashdata');@rmdir($fallback);
putenv('FS_PREFIX='.(string)$oldPrefix);DuplexLog::$path=null;
$valid=$dir.'/valid.php';$invalid=$dir.'/invalid.php';file_put_contents($valid,'<?php echo 1;');file_put_contents($invalid,'<?php function bad( {');
DuplexPatcher::lint($valid);$caught=false;
try{DuplexPatcher::lint($invalid);}catch(Exception $e){$caught=strpos($e->getMessage(),'синтаксиса')!==false;}
verify109($caught,'real parse error distinguished');
$probePath=$dir.'/probe.php';$probeCode='<?php $_GET["probe"]="1"; require '.var_export($plugin.'/cgi/image.php',true).';';file_put_contents($probePath,$probeCode);
$out=array();$status=1;exec(escapeshellarg(DUPLEX_TEST_PHP).' -n '.escapeshellarg($probePath),$out,$status);
verify109($status===0&&implode("\n",$out)==='duplex-image-ready','CGI capability endpoint returns its expected marker');@unlink($probePath);

// A firmware lacking either required method must be rejected before staging.
$fwdir=$dir.'/firmware';@mkdir($fwdir.'/movies',0700,true);@mkdir($fwdir.'/lib',0700,true);
$stubs=array(
 'main.php'=>'<?php '.str_repeat(' ',120),
 'main_plugin.php'=>'<?php class MainPlugin extends DefaultDunePlugin { function a(){ new MovieScreen(); } } '.str_repeat(' ',120),
 'movies/movie_screen.php'=>'<?php',
 'movies/movie_list_screen.php'=>'<?php class MovieListScreen {}',
 'movies/rows_screen_common.php'=>'<?php function update_rows_info(){} function parse_item_id(){}',
 'main_stack.php'=>'<?php function sync_current_folder(){}',
 'lib/default_dune_plugin.php'=>'<?php function get_folder_view_v2(){} function get_folder_rows(){}');
foreach($stubs as$name=>$body)file_put_contents($fwdir.'/'.$name,$body);
$fixture=(object)array('firmware'=>$fwdir);$caught=false;
try{DuplexPatcher::source($fixture);}catch(Exception $e){$caught=strpos($e->getMessage(),'play_action')!==false;}
verify109($caught,'missing playback API is identified before patch installation');
file_put_contents($fwdir.'/movies/movie_screen.php','<?php function get_normal_play_action(){}');
file_put_contents($fwdir.'/lib/default_dune_plugin.php','<?php function get_folder_view_v2(){}');$caught=false;
try{DuplexPatcher::source($fixture);}catch(Exception $e){$caught=strpos($e->getMessage(),'folder_rows')!==false;}
verify109($caught,'missing folder-rows API is identified before patch installation');
file_put_contents($fwdir.'/lib/default_dune_plugin.php',$stubs['lib/default_dune_plugin.php']);
verify109(count(DuplexPatcher::source($fixture))===2,'required firmware capabilities accepted by the structural guard');
foreach($stubs as$name=>$body)@unlink($fwdir.'/'.$name);
@rmdir($fwdir.'/movies');@rmdir($fwdir.'/lib');@rmdir($fwdir);
@unlink($valid);@unlink($invalid);@unlink($dir.'/duplex.log');@rmdir($dir);
echo "DuPlex diagnostics: size, privacy, PHP lint and syntax classification passed\n";
