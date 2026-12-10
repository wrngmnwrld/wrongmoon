<?php
// Empfänger für signierte Anfragen der Partnerseite (wrongmoon.world <-> wrongmoon.net)
require __DIR__ . '/wm/lib.php';
wm_init();
require __DIR__ . '/wm/update.php';
require_once __DIR__ . '/wm/stats.php';
require __DIR__ . '/wm/remote.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
@set_time_limit(180);
$body = (string)file_get_contents('php://input');
$req = $_SERVER['REQUEST_METHOD'] === 'POST' ? wm_remote_verify($body, (string)($_SERVER['HTTP_X_WM_SIG'] ?? '')) : null;
if ($req === null) {   // Grund mitgeben, ohne den Schlüssel zu verraten: Kennung (6 Zeichen) und Uhrzeit-Abstand
    $j = json_decode($body, true); $k = wm_pair_key();
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Kopplung stimmt nicht. Auf beiden Seiten denselben Schlüssel eintragen.', 'fp' => $k === '' ? 'leer' : substr(hash('sha256', $k), 0, 6), 'skew' => is_array($j) ? time() - (int)($j['ts'] ?? 0) : null]);
    exit;
}
echo json_encode(wm_act((string)($req['action'] ?? ''), (array)($req['args'] ?? [])), JSON_UNESCAPED_UNICODE);
