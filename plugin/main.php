<?php
require_once dirname(__FILE__).'/lib/ui_bootstrap.php';
require_once dirname(__FILE__).'/lib/patcher.php';
class DuplexFw extends DunePluginFw {
    private $paths;
    function paths(){
        if($this->paths)return $this->paths;
        $props=DuneSystem::$properties;$root=cbml_get($props,'install_dir_path',dirname(__FILE__));$base=rtrim(getenv('FS_PREFIX'),'/');
        if($base===''&&preg_match('~^(.*)/flashdata/plugins/~',$root,$m)){$base=$m[1];putenv('FS_PREFIX='.$base);}
        $this->paths=new DuplexPaths($base,$root);return $this->paths;
    }
    function restartPrompt($text){$labels=cbml_labels($text);return cbml_action('show_dialog',array('title'=>'Дуплекс','defs'=>array_merge($labels,array(cbml_button('restart','Перезапустить интерфейс',cbml_input('restart')),cbml_button('later','Позже',cbml_action('close_dialog_and_run',array('post_action'=>null))))),'close_by_return'=>true,'initial_sel_ndx'=>count($labels),'preferred_width'=>1200));}
    function settings(){
        $p=$this->paths();$s=DuplexStore::read($p->data.'/state.json',array());$a=DuplexStore::read($p->data.'/active.json',array());
        $enabled=!empty($s['enabled']);$current=$enabled&&DuplexPatcher::current($p);
        if($current&&cbml_get($a,'integration')===cbml_get($s,'integration')&&!empty($s['pending_restart'])){$s['pending_restart']=false;DuplexStore::write($p->data.'/state.json',$s);}
        $active=$current&&cbml_get($a,'integration')===cbml_get($s,'integration')&&empty($s['pending_restart']);
        $status=$active?'Включён':($enabled?'Подготовлен; требуется перезапуск интерфейса':'Выключен');
        if($enabled&&$current&&!$active&&DuplexRegistration::candidates($p))$status='Требуется переключить оболочку с USB: нажмите «Перезапустить интерфейс»';
        if($enabled&&!$current)$status='После обновления прошивки работает штатный интерфейс';
        $key=CbmlA2Extra::storedKey($p->data.'/a2/settings');
        $tmdb=DuplexTmdb::key($p->data.'/a2/settings');$kpOn=DuplexSources::kinopoisk($p->data.'/a2/settings');
        $defs=array(cbml_label('Дуплекс 1.0'),cbml_label('TMDb: '.(DuplexTmdb::userKey($p->data.'/a2/settings')!==''?'личный ключ сохранён':($tmdb!==''?'ключ приложения':'ключ не введён'))),cbml_button('phone_tmdb','Ввести ключ TMDb с телефона',cbml_input('phone_tmdb')),cbml_button('kp_toggle','Кинопоиск Unofficial: '.($kpOn?'включён':'выключен'),cbml_input('kp_toggle')),cbml_label('Фильмы и Сериалы: '.$status),cbml_label('Ключ Кинопоиска: '.($key!==''?'сохранён на устройстве':'не введён')),
            cbml_button('about','Информация и получение ключей',cbml_input('about')),
            cbml_button('phone','Ввести ключ Кинопоиска с телефона',cbml_input('phone')),
            cbml_button('enable',$enabled?'Применить к текущей прошивке':'Включить Дуплекс',cbml_input('enable')),
            cbml_button('disable','Выключить Дуплекс',cbml_input('disable')),
            cbml_button('reset','Вернуть штатный вид и подготовить к удалению',cbml_input('reset_confirm')),
            cbml_button('restart','Перезапустить интерфейс',cbml_input('restart')));
        if(!empty($s['error']))$defs[]=cbml_label($s['error']);
        return array('view_kind'=>'view_controls','multiple_views_supported'=>false,'data'=>array('defs'=>$defs,'initial_sel_ndx'=>3,'actions'=>null,'timer'=>null,'params'=>null));
    }
    function about(){return cbml_open('duplex_info:about','О Дуплексе');}
    function input($in){
        $p=$this->paths();$id=cbml_get($in,'control_id','');
        if($id==='about')return $this->about();
        if($id==='info_scroll')return DuplexInfo::scroll((int)cbml_get($in,'offset',0),(int)cbml_get($in,'previous',0));
        if($id==='phone_tmdb')return CbmlA2Phone::start($p->data,'tmdb');
        if($id==='kp_toggle'){DuplexSources::setKinopoisk($p->data.'/a2/settings',!DuplexSources::kinopoisk($p->data.'/a2/settings'));$v=$this->settings();return cbml_action('reset_controls',array('defs'=>$v['data']['defs'],'initial_sel_ndx'=>3));}
        if($id==='phone')return CbmlA2Phone::start($p->data);
        if($id==='phone_saved'){$v=$this->settings();return cbml_action('reset_controls',array('defs'=>$v['data']['defs'],'initial_sel_ndx'=>4));}
        if($id==='kp_phone_tick'){
            $pid=cbml_get($in,'phone_id','');$a=CbmlA2Phone::tick($p->data,$pid);$ps=CbmlStore::read(CbmlA2Phone::path($p->data,$pid));
            if(cbml_get($ps,'status')==='saved'&&cbml_get($a,'handler_string_id')==='close_and_run')$a['data']['post_action']=cbml_input('phone_saved');return $a;
        }
        if($id==='enable'){DuplexPatcher::enable($p);return $this->restartPrompt('Дуплекс подготовлен. Перезапустите интерфейс, чтобы включить оформление. Воспроизведение будет остановлено.');}
        if($id==='disable'){DuplexPatcher::disable($p);return $this->restartPrompt('Подмена shell_ext удалена. Перезапустите интерфейс для штатного вида. Ключ и кэш Дуплекса сохранены.');}
        if($id==='reset_confirm')return cbml_action('show_dialog',array('title'=>'Вернуть штатный вид','defs'=>array_merge(cbml_labels('Будут удалены подмена shell_ext, личные API-ключи и кэш Дуплекса. Библиотека и данные других плагинов останутся.'),array(cbml_button('reset','Очистить Дуплекс',cbml_input('reset')),cbml_button('cancel','Отмена',cbml_action('close_dialog_and_run',array('post_action'=>null))))),'initial_sel_ndx'=>count(cbml_labels('Будут удалены подмена shell_ext, личные API-ключи и кэш Дуплекса. Библиотека и данные других плагинов останутся.'))+1,'close_by_return'=>true,'preferred_width'=>1200));
        if($id==='reset'){DuplexPatcher::reset($p);return $this->restartPrompt('Дуплекс очищен, штатные файлы используются из текущей прошивки. Перезапустите интерфейс; затем можно удалить плагин обычным способом.');}
        if($id==='restart'){
            $s=DuplexStore::read($p->data.'/state.json',array());
            if(!empty($s['enabled'])){if(!DuplexPatcher::current($p))throw new Exception('Сначала примените Дуплекс к текущей прошивке.');DuplexRegistration::park($p);}
            return cbml_action('restart',array('reboot'=>false));
        }
        if($id==='uninstall'){DuplexPatcher::reset($p);return null;}
        if(in_array($id,array('install','update','boot'),true)){
            $s=DuplexStore::read($p->data.'/state.json',array());
            if(!empty($s['enabled'])&&($id==='update'||$id==='install'||!DuplexPatcher::current($p))){
                try{DuplexPatcher::enable($p);return $this->restartPrompt('Обновлённое оформление подготовлено. Перезапустите интерфейс, чтобы загрузить новую версию Дуплекса.');}catch(Exception $e){$s['enabled']=false;$s['error']=$e->getMessage();DuplexStore::write($p->data.'/state.json',$s);}
            }
            $a=DuplexStore::read($p->data.'/active.json',array());$s=DuplexStore::read($p->data.'/state.json',array());
            if(!empty($s['enabled'])&&cbml_get($a,'integration')===cbml_get($s,'integration')){$s['pending_restart']=false;DuplexStore::write($p->data.'/state.json',$s);}
            return null;
        }return null;
    }
    public function call_plugin($json){
        $ctx=json_decode($json,true);$out=array('is_error'=>false,'has_data'=>false,'op_id'=>cbml_get($ctx,'op_id'));$in=cbml_get($ctx,'input_data',array());$op=cbml_get($ctx,'op_type_code');
        try{
            if($op==='handle_user_input'){$v=$this->input($in);$type='gui_action';}
            elseif($op==='get_folder_view'||$op==='get_next_folder_view'){
                $url=cbml_get($in,'media_url','settings');if($url==='duplex_info:about'){$v=DuplexInfo::view();$type='plugin_folder_view';}else $v=preg_match('/^kp_phone:([a-f0-9]{40})$/D',$url,$m)?CbmlA2Phone::view($this->paths()->data,$m[1]):$this->settings();$type='plugin_folder_view';
            }else{$v=null;$type=null;}
            if($v!==null){$out['has_data']=true;$out['data_type']=$type;$out['data']=$v;}
        }catch(Exception $e){$out['is_error']=true;$out['error_action']=cbml_message($e->getMessage());}
        return json_encode($out);
    }
}
DunePluginFw::$instance=new DuplexFw();
