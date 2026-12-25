<?php
require $argv[1].'/lib/storage.php';require $argv[1].'/lib/registration.php';
function ck($v,$m){if(!$v)throw new Exception($m);}
$b=sys_get_temp_dir().'/duplex-registration-'.uniqid();$p=new DuplexPaths($b,$argv[1]);
$src=$b.'/tmp/mnt/test/dune_plugins/shell_ext';mkdir($src,0700,true);
file_put_contents($src.'/dune_plugin.xml','<dune_plugin><name>shell_ext</name></dune_plugin>');file_put_contents($src.'/main.php','original');file_put_contents($src.'/keep.txt','preserve');
ck(count(DuplexRegistration::candidates($p))===1,'external discovery');
DuplexRegistration::park($p);$r=DuplexStore::read(DuplexRegistration::journal($p));$saved=$r[0]['parked'];
ck(!is_dir($src)&&file_get_contents($saved.'/keep.txt')==='preserve','park retains originals');
DuplexRegistration::park($p);ck(is_dir($saved),'idempotent park');
DuplexRegistration::restore($p);ck(is_dir($src)&&file_get_contents($src.'/main.php')==='original'&&!file_exists(DuplexRegistration::journal($p)),'restore exact original');
DuplexRegistration::park($p);$r=DuplexStore::read(DuplexRegistration::journal($p));$saved=$r[0]['parked'];mkdir($src);file_put_contents($src.'/foreign.txt','new');
$blocked=false;try{DuplexRegistration::restore($p);}catch(Exception $e){$blocked=true;}
ck($blocked&&is_file($src.'/foreign.txt')&&is_file($saved.'/keep.txt'),'conflicting replacement preserved');
unlink($src.'/foreign.txt');rmdir($src);DuplexRegistration::restore($p);
ck(is_file($src.'/keep.txt'),'recovery after conflict');
function clear_test($x){foreach(scandir($x)as$n){if($n==='.'||$n==='..')continue;$f=$x.'/'.$n;if(is_dir($f)&&!is_link($f))clear_test($f);else unlink($f);}rmdir($x);}
clear_test($b);echo "Registration: 6 checks passed\n";
