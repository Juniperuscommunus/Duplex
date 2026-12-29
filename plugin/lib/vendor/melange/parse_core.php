<?php
// Verbatim named functions from Melange parse.php; see UPSTREAM.json and LICENSE.
function mel_cut($s, $max)
{
    $n = mb_strlen($s, 'UTF-8');
    if ($n <= $max)
        return $s;
    // Already cut with "..." (a tile read back from a cache, a space before the dots in an older one): the same, no space.
    if ($n <= $max + 3 && substr($s, -3) === '...')
        return rtrim(mb_substr($s, 0, $n - 3, 'UTF-8')) . '...';
    return rtrim(mb_substr($s, 0, $max, 'UTF-8')) . '...';
}

function mel_utf8($s)
{
    return mb_convert_encoding(strval($s), 'UTF-8', 'UTF-8');
}

function mel_str($a, $k)
{
    return is_array($a) && isset($a[$k]) && is_scalar($a[$k]) && !is_bool($a[$k]) ? trim(mel_utf8($a[$k])) : '';
}

function mel_img($url)
{
    if (!preg_match('~^https?://[^\\s]+$~', $url))
        return '';
    if (strpos($url, 'dune_image_cache=1') !== false)
        return $url;
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'dune_image_cache=1';
}

function mel_clean($s)
{
    return trim(str_replace('|', '/', preg_replace('/[\\r\\n\\t]+/', ' ', strval($s))));
}

function mel_one_line($s)
{
    return trim(strval(preg_replace('/[\x00-\x1F\x7F\x{0085}\x{2028}\x{2029}]+/u', ' ', mel_utf8($s))));
}

function mel_num($v)
{
    $f = is_numeric($v) ? (float) $v : 0.0;
    return $f > 0 && $f < 1e18 ? $f : 0.0;
}

function mel_arr($a, $k)
{
    return is_array($a) && isset($a[$k]) && is_array($a[$k]) ? $a[$k] : array();
}

function mel_int($obj, $k, $def)
{
    return is_object($obj) && isset($obj->$k) && is_numeric($obj->$k) ? intval($obj->$k) : $def;
}
