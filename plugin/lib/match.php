<?php
class CbmlMatch {
    public static function normalize($s) {
        $s = strtr((string)$s, array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY), preg_split('//u','абвгдеежзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY)));
        $s = strtr(str_replace('ё','е',$s), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        if (function_exists('mb_strtolower')) $s = mb_strtolower($s,'UTF-8');
        return preg_replace('/[^\pL\pN]+/u', '', $s);
    }
    public static function names($m) {
        $names = array();
        foreach (array('title','title_original','original_title','name','original_name') as $k) {
            $v = cbml_get($m,$k,array()); foreach (is_array($v) ? $v : array($v) as $name)
                if (is_string($name) && trim($name) !== '') $names[] = $name;
        }
        return array_values(array_unique($names));
    }
    public static function compatible($m, $d) {
        $wanted = array_map('CbmlMatch::normalize', self::names($m));
        if (!array_intersect($wanted, array_map('CbmlMatch::normalize', self::names($d)))) return false;
        $year = (int)cbml_get($m,'year',0); $other = (int)cbml_get($d,'year',0);
        if ($year && $year !== $other && (int)cbml_get($m,'year2',0) !== $other) return false;
        $series = cbml_get($m,'series_type', cbml_get($m,'type') === 'series' ? 1 : 0);
        return (bool)$series === isset($d['seasons']);
    }
    public static function find($api, $movie) {
        $matches = array(); $seen = array(); $names = self::names($movie); $details = 0;
        foreach (array_slice($names,0,2) as $name) {
            $j = $api->search($name);
            $last = max(1,(int)cbml_get(cbml_get($j,'meta',array()),'last_page',1));
            if ($last > 10) throw new Exception('SEARCH_TOO_BROAD');
            for ($page = 1; $page <= $last; ++$page) {
                if ($page > 1) $j = $api->search($name,$page);
                foreach ($j['data'] as $short) {
                    if (!isset($short['id']) || !ctype_digit((string)$short['id']) || isset($seen[$short['id']])) continue;
                    $seen[$short['id']] = true;
                    $year = (int)cbml_get($movie,'year',0); $other = (int)cbml_get($short,'year',0);
                    if ($year && $other && $year !== $other && (int)cbml_get($movie,'year2',0) !== $other) continue;
                    if (!empty($short['original_name']) && !array_intersect(array_map('CbmlMatch::normalize',$names), array_map('CbmlMatch::normalize',self::names($short)))) continue;
                    if (++$details > 24) throw new Exception('SEARCH_TOO_BROAD');
                    $d = $api->movie($short['id']); if (self::compatible($movie,$d)) $matches[(string)$d['id']] = $d;
                }
            }
        }
        return array_values($matches);
    }
}
