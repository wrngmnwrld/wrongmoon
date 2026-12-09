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
if ($req === null) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Kopplung stimmt nicht. Auf beiden Seiten denselben Schlüssel eintragen.']); exit; }
echo json_encode(wm_act((string)($req['action'] ?? ''), (array)($req['args'] ?? [])), JSON_UNESCAPED_UNICODE);
