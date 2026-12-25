<?php
$native=getenv('DUPLEX_CURRENT_FIRMWARE');
if(!$native||DIRECTORY_SEPARATOR==='\\'){echo "Current firmware integration: optional isolated native-device check\n";exit;}
$plugin=$argv[1];require $plugin.'/lib/patcher.php';require $plugin.'/lib/early.php';
$base=sys_get_temp_dir().'/duplex-current-firmware-'.getmypid();@mkdir($base.'/firmware_ext/plugins',0700,true);
symlink($native,$base.'/firmware_ext/plugins/shell_ext');
$p=new DuplexPaths($base,$plugin);$before=array();foreach(array('main.php','main_plugin.php')as$n)$before[$n]=hash_file('sha256',$native.'/'.$n);
@mkdir(dirname($p->overlay),0700,true);
define('DUPLEX_TEST_PHP',getenv('DUPLEX_LINT_PHP'));
$s=DuplexPatcher::enable($p);
if(!DuplexEarly::allowed($base,$p->overlay,$plugin))throw new Exception('Native-source activation guard failed');
$m=DuplexPatcher::inspectOwned($p->overlay);
if(count($m['files'])!==2||!is_link($p->overlay.'/tv'))throw new Exception('Native-source overlay must contain exactly two generated PHP files and live firmware links');
foreach($before as$n=>$hash)if(hash_file('sha256',$native.'/'.$n)!==$hash)throw new Exception('Firmware was modified');
$arch=preg_match('/aarch64|arm64|armv8/',strtolower(php_uname('m')))?'arm64':'arm';$out=$base.'/rounded.png';$status=1;$lines=array();
exec(escapeshellarg($plugin.'/bin/a2_image_'.$arch).' --in '.escapeshellarg($plugin.'/icons/plugin.png').' --out '.escapeshellarg($out).' --w 240 --h 360 --r 16 --fit cover 2>&1',$lines,$status);
if($status!==0||!is_file($out))throw new Exception('Native ARM image helper failed');
$size=getimagesize($out);if(!$size||$size[0]!==240||$size[1]!==360)throw new Exception('Native mask dimensions failed');
DuplexPatcher::reset($p);DuplexPatcher::purgeTree($base,$base);
echo "Current device firmware: exact patches, PHP 5.3 syntax, ownership, live TV links, reset and ARM mask passed in isolated directory\n";
