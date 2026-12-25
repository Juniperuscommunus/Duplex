<?php
class CbmlStore {
    public static function read($path) {
        if (!is_file($path)) return null;
        $raw = @file_get_contents($path);
        return $raw === false ? null : json_decode($raw, true);
    }
    public static function write($path, $value, $private = true) {
        CbmlMenu::assertMutable($path);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true)) throw new Exception('STATE_WRITE_FAILED');
        $raw = json_encode($value);
        if ($raw === false) throw new Exception('STATE_ENCODE_FAILED');
        if (is_file($path) && @file_get_contents($path) === $raw) return false;
        $tmp = $path . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $raw, LOCK_EX) !== strlen($raw)) throw new Exception('STATE_WRITE_FAILED');
        if ($private) @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) { @unlink($tmp); throw new Exception('STATE_WRITE_FAILED'); }
        return true;
    }
}
