<?php
/* Verbatim Melange fragments by a1d4r, MIT. See LICENSE and README.
 * Sources: plugin/melange/card_meta.php, card_more.php and view_card_rows.php.
 */
define('MEL_CM_COLL_RE', '/^tmdb\.collection\.[1-9][0-9]{0,9}$/D');
function mel_cm_time($s)
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?:T([0-9]{2}):([0-9]{2})(?::([0-9]{2}))?)?/', $s, $x) ||
        !checkdate(intval($x[2]), intval($x[3]), intval($x[1])))
        return array(0, '');
    $t = gmmktime(isset($x[4]) ? intval($x[4]) : 0, isset($x[5]) ? intval($x[5]) : 0, isset($x[6]) ? intval($x[6]) : 0,
        intval($x[2]), intval($x[3]), intval($x[1]));
    return array(intval($t), "$x[1]-$x[2]-$x[3]");
}
function mel_cm_parts_tiles($items, $type)
{
    $by = array();
    foreach (array_slice($items, 0, MEL_CAT_PAGE_TILES) as $i => $m)
    {
        $t = mel_cat_tile($m, $type);
        list(, $date) = mel_cm_time(mel_str($m, 'released'));
        if ($t)
            $by[($date !== '' ? $date : '9999') . sprintf('.%04d', $i)] = $t;
    }
    ksort($by, SORT_STRING);
    return array_values($by);
}
function mel_cm_parts_key($coll)
{
    return preg_match(MEL_CM_COLL_RE, $coll) ? $coll : '';
}

if(!defined('MEL_OC_PARTS_IN'))define('MEL_OC_PARTS_IN',3);
function mel_oc_poster_rows($c)
{
    $m = $c['posters'];
    $ui = $c['ui'];
    $np = count($m['parts']);
    $short = $np > 0 && $np <= MEL_OC_PARTS_IN;
    $rows = array();
    // The similar ones are asked last: none known while some are asked.
    if ($short && $m['sim'])
        return array('s' => array('tiles' => array_merge($m['parts'], $m['sim']), 'nc' => $np, 'cur' => $m['cur'],
            'title' => mel_tr($ui, 'card_parts_sim'), 'rest' => ''));
    if ($np > 0 && (!$short || !$m['wait']))
    {
        $movies = true;
        foreach ($m['parts'] as $t)
            $movies = $movies && $t['type'] === 'movie';
        $n = $np . ' ' . mel_gc_plural($ui, $np, $movies ? 'card_movies' : 'card_part');
        $rows['f'] = array('tiles' => $m['parts'], 'nc' => 0, 'cur' => $m['cur'], 'title' => mel_tr($ui, 'card_parts'),
            'rest' => $m['coll'] !== '' ? "{$m['coll']} · $n" : $n);
    }
    if ($m['sim'])
        $rows['s'] = array('tiles' => $m['sim'], 'nc' => 0, 'cur' => -1, 'title' => mel_tr($ui, 'card_sim'), 'rest' => '');
    if ($m['wait'])
    {
        $parts = !isset($rows['f']) && ($np > 0 || $m['wait'][0] === 'parts');
        $rows['w'] = array('tiles' => array(), 'nc' => 0, 'cur' => -1, 'title' => mel_tr($ui, $parts ? 'card_parts' : 'card_sim'),
            'rest' => '');
    }
    return $rows;
}
