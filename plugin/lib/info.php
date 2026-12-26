<?php
/* A scrollable settings page: no control-label elision, including long URLs. */
class DuplexInfo {
    static function text(){return
        "Дуплекс 1.0.2\n\nОформление разделов «Фильмы» и «Сериалы»: карточки, актёры, сезоны, серии и графические названия. Раздел ТВ не изменяется.\n\n".
        "TMDb — основной дополнительный источник сведений и изображений. Общий ключ приложения уже встроен: регистрация для начала работы не нужна.\n\nПри желании можно использовать свой ключ:\n1. Создайте учётную запись на www.themoviedb.org.\n2. На компьютере откройте www.themoviedb.org/settings/api и получите API Key или API Read Access Token.\n3. В настройках Дуплекса нажмите «Ключ TMDb», отсканируйте QR-код и вставьте ключ с телефона. Телефон и Дуня должны быть в одной сети.\n\n".
        "Личный ключ сохраняется только на Дуне и заменяет общий. При недоступности источника используются сведения Дуни и сохранённый кэш.\n\n".
        "Отзывы загружаются отдельно. Показываются доступные русскоязычные отзывы; если их нет, лента скрыта.\n\n".
        "Кинопоиск Unofficial — необязательный источник отзывов, фактов и дополнительных сведений. По умолчанию выключен. Для подключения получите ключ на kinopoiskapiunofficial.tech. Нажмите «Ключ Кинопоиска», затем «Ввести ключ с телефона» и включите источник в том же меню. Его сбои не задерживают открытие карточки.\n\n".
        "Для включения оформления нажмите «Включить Дуплекс», затем перезапустите интерфейс. «Выключить Дуплекс» возвращает штатное оформление после перезапуска, сохраняя ключи и кэш.\n\n".
        "Перед удалением выберите «Выключить и подготовить к удалению», затем перезапустите интерфейс. Библиотека, история просмотра, настройки темы и данные других плагинов сохраняются.\n\n".
        "Лицензия MIT: разрешены коммерческое и некоммерческое использование и модификации кода. Условия поставщиков данных действуют отдельно.\n\n".
        "This product uses the TMDB API but is not endorsed or certified by TMDB.";
    }
    static function view($offset=0){
        $lines=CbmlA2Window::lines(self::text(),1380,30);$height=count($lines)*42;$offset=max(0,min(max(0,$height-630),(int)$offset));$kids=array();
        foreach($lines as$i=>$line)$kids[]=a2_node('ttf_label',0,$i*42,1380,42,array('text'=>$line,'font_size'=>30,'text_color'=>'#FFE9ECF1','max_num_lines'=>1));
        $nodes=array(CbmlA2Skin::dialogFrame(160,60,1600,960,CbmlA2Skin::dialog()),a2_node('scroll_pane',240,200,1440,650,array('panel'=>array('children'=>array(a2_node('panel',0,0,1440,$height,array('children'=>$kids),'duplex_settings_content'))),'view_width'=>1440,'view_height'=>$height,'view_position'=>array('x'=>0,'y'=>$offset)),'duplex_settings_text'),a2_node('image',1530,85,110,80,array('url'=>'plugin_file://%duplex%/a2/tmdb.png','keep_aspect_ratio'=>true,'upscale_enabled'=>true)),a2_node('ttf_label',240,935,1440,44,array('text'=>'Вверх/Вниз · Прокрутка    P+/P- · Страница    RETURN · Назад','font_size'=>24,'text_color'=>'#FFB8C6D5')));
        $actions=array();foreach(array('up'=>-84,'down'=>84,'page_up'=>-588,'page_down'=>588,'p_plus'=>-588,'p_minus'=>588)as$k=>$step)$actions['key_'.$k]=cbml_input('info_scroll',array('offset'=>max(0,min(max(0,$height-630),$offset+$step)),'previous'=>$offset));
        $actions['key_return']=a2_action('close_and_run',array('post_action'=>null));
        return array('view_kind'=>'view_gcomps','multiple_views_supported'=>false,'data'=>array('window_def'=>array('background_color'=>'#FF08111C','comp_defs'=>$nodes),'actions'=>$actions,'sel_state'=>(string)$offset));
    }
    static function scroll($offset,$previous=0){$v=self::view($offset);$height=count(CbmlA2Window::lines(self::text(),1380,30))*42;return CbmlA2Load::chain(array(a2_scroll('duplex_settings_text','duplex_settings_content',0,(int)$v['data']['sel_state']-(int)$previous,1440,$height,$v['data']['sel_state']),a2_action('change_behaviour',array('actions'=>$v['data']['actions']))));}
}
