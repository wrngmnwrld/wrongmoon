<?php
// Teilen-Pfeil auf der Seite: liefert den festen Link-Code des laufenden Tracks (beim ersten Mal wird er angelegt).
// Derselbe Code wie im Story-Studio; die Herkunft unterscheidet ?k=teilen bzw. ?k=story in der Auswertung.
require __DIR__ . '/wm/lib.php';
wm_init();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id = (string)($_GET['id'] ?? '');
if (!preg_match('/^[a-z0-9]{1,32}$/', $id) || !isset(wm_playable()[$id])) { echo json_encode(['ok' => false]); exit; }
$code = wm_locked(function () use ($id) {
    $links = wm_load_json(WM_LINKS);
    foreach ($links as $c => $l) if (($l['id'] ?? '') === $id && empty($l['revoked'])) return (string)$c;
    do { $c = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xyz'), 0, 10); } while (isset($links[$c]));
    $links[$c] = ['id' => $id, 'created' => date('Y-m-d H:i'), 'revoked' => false, 'opens' => 0, 'frame' => random_int(0, WM_FRAMES - 1)];
    wm_save_json(WM_LINKS, $links);
    return $c;
});
echo json_encode(['ok' => true, 'code' => $code]);
