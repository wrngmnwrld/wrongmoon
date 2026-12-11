<?php
// Schreibgeschützte Trackliste (nur lesen, nichts ändern), über einen geheimen Link, im Admin an- und abschaltbar
require __DIR__ . '/wm/lib.php';
wm_init();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$key = (string)(wm_config()['list_key'] ?? '');
if ($key === '' || !hash_equals($key, (string)($_GET['k'] ?? ''))) { http_response_code(404); exit('Nicht gefunden.'); }
$orig = WM_DATA . '/originals';
$eds = wm_editions();
$rows = [];
foreach (wm_tracks() as $id => $t) {
    $of = !empty($t['orig_file']) ? $orig . '/' . basename($t['orig_file']) : '';
    $af = WM_AUDIO . '/' . basename((string)($t['file'] ?? ''));
    $e = (string)($t['edition'] ?? '');
    $rows[] = [
        'id' => (string)$id, 'titel' => (string)($t['title'] ?? ''), 'datei' => (string)($t['orig'] ?? ''),
        'hochgeladen' => (string)($t['added'] ?? ''),
        'lufs_gemessen' => $t['lufs'] ?? null, 'gain_db' => $t['gain'] ?? null, 'ziel_lufs' => $t['norm'] ?? null,
        'neu_angeglichen' => $t['renorm'] ?? null,
        'mp3_bytes' => is_file($af) ? filesize($af) : 0,
        'original' => $of !== '' && is_file($of), 'original_bytes' => ($of !== '' && is_file($of)) ? filesize($of) : 0,
        'original_format' => $of !== '' ? strtolower(pathinfo($of, PATHINFO_EXTENSION)) : '',
        'edition' => $e !== '' ? ($eds[$e]['name'] ?? '?') : '', 'versiegelt' => $e !== '' && (($eds[$e]['status'] ?? '') === 'published'),
    ];
}
if (($_GET['f'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['seite' => WM_SITE, 'stand' => date('Y-m-d H:i'), 'anzahl' => count($rows), 'tracks' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$n = fn($v, $d = 1) => $v === null ? '–' : number_format((float)$v, $d, ',', '');
echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Trackliste · wrongmoon.' . $h(WM_SITE) . '</title>';
echo '<style>body{font:14px/1.4 -apple-system,sans-serif;background:#111;color:#eee;padding:20px}table{border-collapse:collapse}td,th{border-bottom:1px solid #333;padding:4px 8px;text-align:left;vertical-align:top}th{color:#999}.no{color:#e77}</style>';
echo '<h1>wrongmoon.' . $h(WM_SITE) . ' · ' . count($rows) . ' Tracks · ' . date('d.m.Y H:i') . '</h1><table><tr><th>Titel</th><th>Datei</th><th>Hochgeladen</th><th>LUFS</th><th>dB</th><th>Ziel</th><th>Original</th><th>Edition</th></tr>';
foreach ($rows as $r) {
    echo '<tr><td>' . $h($r['titel']) . '</td><td>' . $h($r['datei']) . '</td><td>' . $h($r['hochgeladen']) . '</td><td>' . $n($r['lufs_gemessen']) . '</td><td>' . $n($r['gain_db']) . '</td><td>' . $n($r['ziel_lufs']) . '</td><td' . ($r['original'] ? '>' . $h($r['original_format']) . ' · ' . round($r['original_bytes'] / 1048576, 1) . ' MB' : ' class="no">fehlt') . '</td><td>' . $h($r['edition']) . ($r['versiegelt'] ? ' (versiegelt)' : '') . '</td></tr>';
}
echo '</table>';
