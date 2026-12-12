<?php
// Signatur in den MP3s der Seite (ID3v2.3): Titel, Interpret WRONG MOON, Label WRONG MOON, Website, Copyright.
// Läuft beim Öffnen des Admins über alle Tracks: neue, umbenannte oder neu angeglichene Dateien werden signiert.
// Vorhandene fremde Tags (z. B. aus dem Mastering-Programm) werden dabei entfernt. Versiegelte Editionen bleiben unberührt.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

const WM_ID3_ARTIST = 'WRONG MOON';
const WM_ID3_LABEL  = 'WRONG MOON';
const WM_ID3_URL    = 'https://wrongmoon.world';

function wm_id3_frame(string $id, string $text): string {
    if ($id[0] === 'W') { $data = $text; }                                   // URL-Rahmen: reines ASCII
    else { $data = "\x01\xFF\xFE" . (function_exists('mb_convert_encoding') ? mb_convert_encoding($text, 'UTF-16LE', 'UTF-8') : iconv('UTF-8', 'UTF-16LE', $text)); }   // Text: UTF-16 mit BOM
    return $id . pack('N', strlen($data)) . "\x00\x00" . $data;
}

function wm_id3_build(string $title, string $year): string {
    $f = wm_id3_frame('TIT2', $title) . wm_id3_frame('TPE1', WM_ID3_ARTIST) . wm_id3_frame('TPE2', WM_ID3_ARTIST)
       . wm_id3_frame('TPUB', WM_ID3_LABEL) . wm_id3_frame('TCOP', '℗ ' . $year . ' WRONG MOON') . wm_id3_frame('TYER', $year)
       . wm_id3_frame('WOAR', WM_ID3_URL) . wm_id3_frame('WPUB', WM_ID3_URL);
    $n = strlen($f);
    $size = chr(($n >> 21) & 0x7F) . chr(($n >> 14) & 0x7F) . chr(($n >> 7) & 0x7F) . chr($n & 0x7F);   // syncsafe
    return "ID3\x03\x00\x00" . $size . $f;
}

/** Datei ohne alte Tags (ID3v2 vorn, ID3v1 hinten) */
function wm_id3_strip(string $b): string {
    while (strlen($b) > 10 && substr($b, 0, 3) === 'ID3') {
        $s = ((ord($b[6]) & 0x7F) << 21) | ((ord($b[7]) & 0x7F) << 14) | ((ord($b[8]) & 0x7F) << 7) | (ord($b[9]) & 0x7F);
        $len = 10 + $s + ((ord($b[5]) & 0x10) ? 10 : 0);
        if ($len > strlen($b)) break;
        $b = substr($b, $len);
    }
    if (strlen($b) > 128 && substr($b, -128, 3) === 'TAG') $b = substr($b, 0, -128);
    return $b;
}

function wm_id3_tag_file(string $path, string $title, string $year): bool {
    $b = @file_get_contents($path); if ($b === false || $b === '') return false;
    $tmp = $path . '.id3tmp';
    if (file_put_contents($tmp, wm_id3_build($title, $year) . wm_id3_strip($b)) === false) { @unlink($tmp); return false; }
    @chmod($tmp, 0644);
    return rename($tmp, $path);
}

/** alle Tracks prüfen und bei Bedarf signieren (merkt sich je Track Titel + Dateistand in wm-data/id3.json) */
function wm_id3_sweep(int $budget = 20): void {
    $t0 = time();
    $file = WM_DATA . '/id3.json';
    $done = wm_load_json($file); $changed = false;
    $eds = function_exists('wm_editions') ? wm_editions() : [];
    $tracks = wm_tracks();
    foreach ($tracks as $id => $t) {
        if (time() - $t0 > $budget) break;                                   // Rest beim nächsten Mal
        $e = (string)($t['edition'] ?? '');
        if ($e !== '' && (($eds[$e]['status'] ?? '') === 'published')) continue;   // versiegelt
        $path = WM_AUDIO . '/' . basename((string)($t['file'] ?? ''));
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'mp3' || !is_file($path)) continue;
        $title = wm_full_title($t);
        clearstatcache(true, $path);
        $sig = md5($title . '|' . filesize($path) . '|' . filemtime($path));
        if (($done[$id] ?? '') === $sig) continue;
        $year = preg_match('/^(\d{4})/', (string)($t['added'] ?? ''), $m) ? $m[1] : date('Y');
        if (wm_id3_tag_file($path, $title, $year)) {
            clearstatcache(true, $path);
            $done[$id] = md5($title . '|' . filesize($path) . '|' . filemtime($path)); $changed = true;
        }
    }
    foreach (array_keys($done) as $id) if (!isset($tracks[$id])) { unset($done[$id]); $changed = true; }
    if ($changed) wm_save_json($file, $done);
}
