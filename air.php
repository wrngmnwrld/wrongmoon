<?php
// Abspielen für die Seite, auch über AirPlay/Apple TV, HomePod, Chromecast:
// Der Abspiel-Schlüssel wird nur nach Signatur und Ablaufzeit geprüft, nicht nach Browser-Cookie
// (das Empfangsgerät holt die Datei selbst und hat das Cookie nicht).
require __DIR__ . '/wm/lib.php';
wm_init();
if (is_file(__DIR__ . '/wm/airlog.php')) { require_once __DIR__ . '/wm/airlog.php'; wm_air_log_start(); }   // Fehlersuche AirPlay

$parts = explode('.', (string)($_GET['t'] ?? ''));
$id = null;
if (count($parts) === 4) {
    [$tid, $exp, $vh, $sig] = $parts;
    if (preg_match('/^[a-z0-9]{1,32}$/', $tid) && ctype_digit($exp) && (int)$exp >= time()
        && hash_equals(wm_sign($tid . '.' . $exp . '.' . $vh), $sig)) $id = $tid;
}
$tracks = wm_tracks();
if ($id === null || !isset($tracks[$id])) { http_response_code(403); exit; }
$path = WM_AUDIO . '/' . basename($tracks[$id]['file']);
if (!is_file($path)) { http_response_code(404); exit; }
session_write_close();

$size = filesize($path); $start = 0; $end = $size - 1;
header('Content-Type: audio/mpeg');
header('Accept-Ranges: bytes');
header('Cache-Control: no-store, private');
header('Content-Disposition: inline');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
    else { $start = (int)$m[1]; if ($m[2] !== '') $end = min((int)$m[2], $size - 1); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$length = $end - $start + 1;
header('Content-Length: ' . $length);
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
@set_time_limit(0);
$fp = fopen($path, 'rb'); fseek($fp, $start);
while ($length > 0 && !feof($fp) && !connection_aborted()) {
    $chunk = fread($fp, min(65536, $length)); echo $chunk; flush(); $length -= strlen($chunk);
}
fclose($fp);
