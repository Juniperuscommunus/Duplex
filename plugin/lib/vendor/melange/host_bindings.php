<?php
/* Melange source helpers and Dune host bindings; MIT, a1d4r. */
function mel_tr($lang, $key, $ep = '')
{
    static $t = array();
    $file = $lang === 'ru' ? 'russian' : 'english';
    if (!isset($t[$file]))
    {
        $t[$file] = array();
        $path = dirname(__FILE__) . "/translations/dune_language_$file.txt";
        foreach (is_file($path) ? file($path) : array() as $line)
        {
            // Digits too: the genres of TMDB by id, pick_g_878 (view_pick.php).
            if (preg_match('/^([a-z0-9_]+) = (.*)$/', rtrim($line, "\r\n"), $m))
                $t[$file][$m[1]] = $m[2];
        }
    }
    $s = isset($t[$file][$key]) ? $t[$file][$key] : $key;
    return $ep !== '' ? str_replace('{ep}', $ep, $s) : trim(str_replace(array(' {ep}', '{ep}'), '', $s));
}
function mel_tv_is_key($key)
{
    $epfs = mel_tv_epfs();
    $n = strlen(MEL_PLUGIN) + 1;
    return substr($key, 0, $n) === MEL_PLUGIN . ':' && isset($epfs[strval(substr($key, $n))]);
}
function mel_tsl_hash_of($id)
{
    list(, $bare) = mel_catv_id_mode($id);
    return preg_match('/^' . MEL_TSL_RID . ':([^:]+)$/D', $bare, $m) && mel_tsl_is_hash($m[1]) ? $m[1] : '';
}
function mel_cp_mid_of($id)
{
    list(, $id) = mel_catv_id_mode($id);
    $p = MEL_CP_RID . ':';
    $mid = strncmp($id, $p, strlen($p)) === 0 ? strval(substr($id, strlen($p))) : '';
    return preg_match('/^' . MEL_DUNE_ID . '$/D', $mid) ? $mid : '';
}
function mel_disk_mid_of($id)
{
    list(, $id) = mel_catv_id_mode($id);
    $p = MEL_DISK_RID . ':';
    $mid = strncmp($id, $p, strlen($p)) === 0 ? strval(substr($id, strlen($p))) : '';
    return preg_match('/^' . MEL_DUNE_ID . '$/D', $mid) ? $mid : '';
}
function mel_pg_info_text($b, $lang)
{
    $ep = "S{$b['s']} E{$b['e']}";
    if ($b['all'] || ($b['watched'] && $b['e'] < 0))
        return mel_tr($lang, 'cp_watched');
    if (isset($b['soon']))
        return str_replace('{d}', mel_oc_day($b['soon'], $lang, false, substr($b['soon'], 0, 4) !== gmdate('Y')),
            mel_tr($lang, 'cp_soon', $ep));
    if ($b['next'])
        return sprintf(mel_tr($lang, 'cp_next'), $ep);
    if ($b['watched'])
        return sprintf(mel_tr($lang, 'cp_ep_watched'), $ep);
    // Minutes up: 45 s left is "0:01".
    $min = intval(ceil(max(0.0, $b['len'] - min($b['pos'], $b['len'])) / 60));
    $s = sprintf(mel_tr($lang, 'cp_left'), sprintf('%d:%02d', intval($min / 60), $min % 60));
    // A no-break space after the comma, as the native line.
    return $b['e'] >= 0 ? "$s,\xC2\xA0$ep" : $s;
}
function mel_ml_in($t, $dune = '')
{
    foreach (mel_ml_list() as $e)
    {
        if (mel_ml_same($e, $t))
            return $e['key'];
    }
    $e = mel_ml_find_dune($dune);
    return $e ? $e['key'] : '';
}
function mel_pg_tile_badge($t)
{
    $idx = mel_pg_index();
    if (!$idx)
        return null;
    $mid = mel_pg_tile_card($t, $idx);
    return $mid !== '' && isset($idx[$mid]) ? mel_pg_badge($idx[$mid], $t['type'] === 'series', $mid) : null;
}
define('MEL_CP_RID', 'continue');
define('MEL_DISK_RID', 'disk');
define('MEL_DUNE_ID', '(?:[0-9a-f]{24}|m-[A-Za-z0-9_-]{1,64})');
define('MEL_TSL_RID', 'tors');

// These foreign Melange stores are not used by native Dune cards. Duplex owns
// playback, favorites and the technical row; no Melange settings are imported.
function mel_tv_epfs(){return array();}
function mel_pg_index(){return array();}
function mel_ml_list(){return array();}
function mel_ml_find_dune($mid){return null;}
function mel_lib_tile_file($t,$mid,$badge){return null;}

define('MEL_ML_RID', 'mylist');

function mel_cm_same($m, $id)
{
    $type=mel_str($m,'type');if(DuplexMelange::$requestType!==''&&in_array($type,array('movie','series'),true)&&$type!==DuplexMelange::$requestType)return false;
    if (mel_str($m, 'id') === $id)
        return true;
    return strpos($id, 'tmdb:') === 0 ? mel_str($m, '_tmdbId') === substr($id, 5) : mel_str($m, 'imdb_id') === $id;
}

function mel_cm_max_bytes($series)
{
    return $series ? MEL_CM_SERIES_BYTES : MEL_CAT_MAX_BYTES;
}

define('MEL_CM_SERIES_BYTES', 4194304);

function mel_cat_pseudo()
{
    return array('@continue' => array('on' => true, 'tr' => 'cp_row_continue'), '@mylist' => array('on' => true, 'tr' => 'ml_title'),
        '@disk' => array('on' => true, 'tr' => 'disk_row'), '@torrserver' => array('on' => false, 'tr' => 'tsl_title'));
}

// Original Melange view_search.php rows-info cache refresh (a1d4r, MIT).
function mel_srch_rows_clear($a)
{
    $id = is_array($a) && isset($a[GuiAction::handler_string_id]) ? $a[GuiAction::handler_string_id] : '';
    if ($id === PLUGIN_INVALIDATE_FOLDERS_ACTION_ID)
        $key = PluginInvalidateFoldersActionData::post_action;
    elseif ($id === PLUGIN_REPLACE_PATH_ACTION_ID)
        $key = PluginReplacePathActionData::post_action;
    elseif ($id === CHANGE_BEHAVIOUR_ACTION_ID)
        $key = ChangeBehaviourActionData::post_action;
    elseif ($id === RUN_DEFAULT_ACTION_ID)
        $key = RunDefaultActionData::post_action;
    else
        return $a;
    $a[GuiAction::data][$key] = isset($a[GuiAction::data][$key]) ? mel_srch_rows_clear($a[GuiAction::data][$key]) :
        array(
            GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,
            GuiAction::data => array(
                PluginUpdateRowsInfoActionData::clear_cache => true,
                PluginUpdateRowsInfoActionData::post_action => null));
    return $a;
}

