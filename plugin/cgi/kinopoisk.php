<?php
ini_set('display_errors','0');ini_set('log_errors','0');error_reporting(0);
$root=dirname(dirname(__FILE__));require_once $root.'/lib/helpers.php';require_once $root.'/lib/compat.php';require_once $root.'/lib/a2_extra.php';require_once $root.'/lib/a2_phone.php';
$base=rtrim(getenv('FS_PREFIX'),'/');if($base===''&&preg_match('~^(.*)/flashdata/plugins/~',$root,$m))$base=$m[1];
$data=$base.'/flashdata/plugins_data/'.CbmlMenu::PLUGIN;$token=cbml_get($_GET,'t','');$method=cbml_get($_SERVER,'REQUEST_METHOD','GET');
try{$r=CbmlA2Phone::receive($data,$token,$method,$_POST,cbml_get($_SERVER,'HTTP_HOST',''),cbml_get($_SERVER,'HTTP_ORIGIN',''),(int)cbml_get($_SERVER,'CONTENT_LENGTH',0));}
catch(Exception $e){$r=array(500,'Не удалось сохранить ключ. Откройте ввод ещё раз.');}
header('Status: '.$r[0]);header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$esc=function($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');};
echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ключ Кинопоиска</title><style>body{background:#10182a;color:#ecf0f7;font:18px system-ui;margin:0;padding:24px}main{max-width:560px;margin:6vh auto}h1{font-size:28px}input,button{box-sizing:border-box;font:inherit;width:100%;padding:16px;border-radius:12px;margin:10px 0;border:1px solid #60748b}input{background:#1c2a3b;color:white}button{background:#b4a7ed;color:#111827;font-weight:600}p{line-height:1.55}</style><main><h1>Ключ Кинопоиска</h1>';
if($r[1]!=='')echo '<p>'.$esc($r[1]).'</p>';
if(($r[0]===200&&$method==='GET')||$r[0]===400){
 echo '<p>Вставьте API-ключ kinopoiskapiunofficial.tech. Он сохранится только на Дуне.</p><form method="post" action="?t='.$esc($token).'"><label for="kp_key">API-ключ</label><input id="kp_key" name="kp_key" type="password" maxlength="128" minlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" required><button type="submit">Сохранить на Дуне</button></form>';
}
echo '</main></html>';
