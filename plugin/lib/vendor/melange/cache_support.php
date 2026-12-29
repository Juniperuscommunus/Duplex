<?php

/* Melange cache dependencies copied from a1d4r, MIT. See UPSTREAM.json. */

class MelCm { public static $cache=array(); }

function mel_file_sig($name)
{
    $f = mel_data_dir() . '/' . $name;
    clearstatcache();
    $s = mel_data_dir() !== '' && is_file($f) ? stat($f) : false;
    return $s === false ? '' : $s['ino'] . ':' . $s['mtime'] . ':' . $s['size'];
}

function mel_cm_mem_ids($type, $imdb, $tmdb)
{
    if ($type !== 'movie' && $type !== 'series')
        return null;
    foreach (array($imdb, $tmdb !== '' ? "tmdb:$tmdb" : '') as $id)
    {
        $key = "$type:$id";
        if ($id !== '' && isset(MelCm::$cache[$key]) && MelCm::$cache[$key]['m']['tile'])
        {
            $m = MelCm::$cache[$key]['m']['tile'];
            $m['type'] = $type;
            return $m;
        }
    }
    return null;
}

function mel_cm_mem_tile($t)
{
    return mel_cm_mem_ids($t['type'], $t['imdb_id'], $t['_tmdbId']);
}

function mel_cp_tile_map()
{
    $out = array();
    foreach (MelCat::$lists as $list)
    {
        foreach ($list['tiles'] as $t)
        {
            foreach (array('imdb' => $t['imdb_id'], 'tmdb' => $t['_tmdbId']) as $k => $v)
            {
                if ($v !== '' && !isset($out["{$t['type']}|$k:$v"]))
                    $out["{$t['type']}|$k:$v"] = $t;
            }
        }
    }
    return $out;
}

function mel_cp_tile_find($type, $imdb, $tmdb)
{
    $by_tmdb = null;
    foreach (MelCat::$lists as $list)
    {
        foreach ($list['tiles'] as $t)
        {
            if ($t['type'] !== $type)
                continue;
            if ($imdb !== '' && $t['imdb_id'] === $imdb)
                return $t;
            if (!$by_tmdb && $tmdb !== '' && $t['_tmdbId'] === $tmdb)
                $by_tmdb = $t;
        }
    }
    return $by_tmdb;
}

function mel_cp_map_tile($map, $type, $imdb, $tmdb)
{
    if ($imdb !== '' && isset($map["$type|imdb:$imdb"]))
        return $map["$type|imdb:$imdb"];
    return $tmdb !== '' && isset($map["$type|tmdb:$tmdb"]) ? $map["$type|tmdb:$tmdb"] : null;
}

function mel_cp_best_tile($type, $imdb, $tmdb, $map = null)
{
    $t = mel_cpm_tile($type, $imdb, $tmdb);
    if ($t)
        return $t;
    return $map === null ? mel_cp_tile_find($type, $imdb, $tmdb) : mel_cp_map_tile($map, $type, $imdb, $tmdb);
}

// Duplex owns its native history/library; these foreign stores stay empty.

function mel_cp_items($types,$limit){return array();}

function mel_disk_row_ids($type){return array();}

function mel_now()
    {
        return microtime(true);
    }
