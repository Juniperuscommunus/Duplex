<?php
if(DIRECTORY_SEPARATOR==='\\'){echo "Lifecycle symlink tests run on Linux/native Dune PHP (Windows host skipped)\n";exit;}
$plugin=$argv[1];$base=sys_get_temp_dir().'/duplex-lifecycle-'.getmypid();@mkdir($base,0700,true);
require_once $plugin.'/lib/patcher.php';require_once $plugin.'/lib/early.php';
$php=getenv('DUPLEX_LINT_PHP');if(!$php)$php='/usr/bin/php';define('DUPLEX_TEST_PHP',$php);
if(isset($argv[2]))define('DUPLEX_TEST_FAILPOINT',$argv[2]);
$p=new DuplexPaths($base,$plugin);$checks=0;
function check($ok,$msg){if(!$ok)throw new Exception('FAIL: '.$msg);$GLOBALS['checks']++;}
function writefixture($name,$text){$path=$GLOBALS['p']->firmware.'/'.$name;@mkdir(dirname($path),0700,true);file_put_contents($path,$text);}
$source="<?php\nrequire_once 'lib/default_dune_plugin_fw.php';\nrequire_once 'dunelib/utils.php';\nrequire 'main_plugin.php';\nDefaultDunePluginFw::\$plugin_class_name = 'MainPlugin';\n";
writefixture('main.php',$source);
writefixture('main_plugin.php',"<?php\nclass MainPlugin extends DefaultDunePlugin {function __construct(){new MovieScreen();new GenreRowsScreen();}function get_screen_by_url(){}function handle_user_input(){}}\n");
writefixture('movies/movie_screen.php','<?php class MovieScreen {function get_normal_play_action(){}}');
writefixture('movies/movie_list_screen.php','<?php class MovieListScreen {}');
writefixture('movies/movie_helper.php','<?php class MovieHelper {}');
writefixture('movies/rows_screen_common.php','<?php class RowsScreenCommon {function update_rows_info(){} function parse_item_id(){}}');
writefixture('movies/dunemdb_cache.php','<?php class DunemdbCache {}');
writefixture('movies/custom_dunemdb.php','<?php class CustomDunemdb {}');
writefixture('main_stack.php','<?php class MainStack {function sync_current_folder(){}}');
writefixture('lib/default_dune_plugin.php','<?php class DefaultDunePlugin {function get_folder_view_v2(){} function get_folder_rows(){}}');
writefixture('tv/channel.php','TV sentinel');writefixture('icons/keep.txt','asset sentinel');
@mkdir($base.'/flashdata/plugins/another',0700,true);file_put_contents($base.'/flashdata/plugins/another/keep','foreign plugin');
@mkdir($base.'/flashdata/plugins_data/shell_ext',0700,true);file_put_contents($base.'/flashdata/plugins_data/shell_ext/history','history');
if(defined('DUPLEX_TEST_FAILPOINT')){
    /* Fail after an existing installation too: the complete previous pair must survive. */
    $generated=DuplexPatcher::generate($p,DuplexPatcher::source($p));$id=str_repeat('b',40);@mkdir($p->overlay,0700,true);$m=DuplexPatcher::manifest($p,$generated,DuplexPatcher::source($p),$id);
    foreach($generated as$n=>$s)file_put_contents($p->overlay.'/'.$n,$s);foreach($m['links']as$n=>$target)symlink($target,$p->overlay.'/'.$n);DuplexStore::write($p->overlay.'/.duplex-owner.json',$m);DuplexStore::write($p->data.'/state.json',array('enabled'=>true,'integration'=>$id));
    try{DuplexPatcher::enable($p);throw new Exception('missing injected failure');}catch(Exception $e){check(strpos($e->getMessage(),'TEST_FAIL_')===0,'failure injected');}
    check(DuplexEarly::allowed($base,$p->overlay,$plugin),'previous pair restored after '.DUPLEX_TEST_FAILPOINT);
    check(count(glob($p->data.'/stage-*'))===0,'stage cleaned after failure');
    DuplexPatcher::reset($p);DuplexPatcher::purgeTree($base,$base);echo 'Atomic failure '.DUPLEX_TEST_FAILPOINT.': '.$checks." checks passed\n";exit;
}
$state=DuplexPatcher::enable($p);check(DuplexEarly::allowed($base,$p->overlay,$plugin),'early guard accepts owned current pair');
check(file_get_contents($p->firmware.'/main.php')===$source,'firmware source remains byte-identical');
check(is_link($p->overlay.'/tv')&&realpath($p->overlay.'/tv')===realpath($p->firmware.'/tv'),'TV forwarded to actual current firmware');
check(strpos(file_get_contents($p->overlay.'/main.php'),'DUPLEX_EARLY_GUARD')<strpos(file_get_contents($p->overlay.'/main.php'),"require_once 'lib/"),'guard precedes modified module load');
$old=file_get_contents($p->firmware.'/main_plugin.php');file_put_contents($p->firmware.'/main_plugin.php',$old."\n// firmware update\n");
check(!DuplexEarly::allowed($base,$p->overlay,$plugin),'firmware update falls to current stock');
DuplexPatcher::enable($p);check(DuplexEarly::allowed($base,$p->overlay,$plugin),'rebase uses updated source');
check(strpos(file_get_contents($p->overlay.'/main_plugin.php'),'firmware update')!==false,'new firmware retained');
$helper=file_get_contents($p->firmware.'/movies/movie_helper.php');file_put_contents($p->firmware.'/movies/movie_helper.php',$helper."\n// dependency update\n");check(!DuplexEarly::allowed($base,$p->overlay,$plugin),'dependency update detected');DuplexPatcher::enable($p);
$before=hash_file('sha256',$p->overlay.'/main.php');file_put_contents($p->overlay.'/foreign.txt','do not delete');
try{DuplexPatcher::disable($p);check(false,'foreign file should block cleanup');}catch(Exception $e){check(is_file($p->overlay.'/foreign.txt')&&hash_file('sha256',$p->overlay.'/main.php')===$before,'foreign changes preserved');}unlink($p->overlay.'/foreign.txt');
for($i=0;$i<6;$i++){DuplexPatcher::enable($p);check(DuplexEarly::allowed($base,$p->overlay,$plugin),'repeat installation '.$i);DuplexPatcher::disable($p);check(!file_exists($p->overlay),'repeat disable '.$i);}
@mkdir($p->overlay,0700,true);file_put_contents($p->overlay.'/main.php','foreign shell');
try{DuplexPatcher::enable($p);check(false,'foreign overlay must block enable');}catch(Exception $e){check(file_get_contents($p->overlay.'/main.php')==='foreign shell','foreign overlay preserved');}unlink($p->overlay.'/main.php');rmdir($p->overlay);
DuplexPatcher::enable($p);DuplexStore::write($p->data.'/a2/kinopoisk.json',array('key'=>'test-only-key'));
DuplexPatcher::reset($p);check(!file_exists($p->data)&&!file_exists($p->overlay),'reset removes own overlay and all private data');
check(file_get_contents($base.'/flashdata/plugins_data/shell_ext/history')==='history','native history preserved');check(file_get_contents($base.'/flashdata/plugins/another/keep')==='foreign plugin','other plugin preserved');
DuplexPatcher::purgeTree($base,$base);echo 'Activation, firmware update, reinstall and reset: '.$checks." checks passed\n";
