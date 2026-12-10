<?php
// Fernsteuerung: angemeldet bleiben, Kopplung world <-> net, gemeinsame Aktionen für App und Admin

require_once __DIR__ . '/brand.php';
define('WM_REMEMBER', WM_DATA . '/remember.json');
const WM_REMEMBER_DAYS = 90;

/** Angemeldet bleiben: zufälliger Schlüssel im Cookie, auf dem Server nur sein Hash */
function wm_remember_issue(): void {
    $tok = bin2hex(random_bytes(24));
    $all = wm_load_json(WM_REMEMBER);
    foreach ($all as $k => $v) if (($v['until'] ?? 0) < time()) unset($all[$k]);
    $all[hash('sha256', $tok)] = ['until' => time() + WM_REMEMBER_DAYS * 86400, 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120)];
    wm_save_json(WM_REMEMBER, $all);
    setcookie('wm_rem', $tok, ['expires' => time() + WM_REMEMBER_DAYS * 86400, 'path' => '/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
}
function wm_remember_ok(): bool {
    $tok = (string)($_COOKIE['wm_rem'] ?? '');
    if (!preg_match('/^[a-f0-9]{48}$/', $tok)) return false;
    $v = wm_load_json(WM_REMEMBER)[hash('sha256', $tok)] ?? null;
    return $v && ($v['until'] ?? 0) > time();
}
function wm_remember_forget(): void {
    $tok = (string)($_COOKIE['wm_rem'] ?? '');
    if ($tok !== '') { $all = wm_load_json(WM_REMEMBER); unset($all[hash('sha256', $tok)]); wm_save_json(WM_REMEMBER, $all); }
    setcookie('wm_rem', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
}

/** Die jeweils andere Seite */
function wm_partner_site(): string { return WM_SITE === 'net' ? 'world' : 'net'; }
function wm_partner_url(): string { return (string)(wm_config()['pair_url'] ?? '') ?: 'https://wrongmoon.' . wm_partner_site(); }   // pair_url nur für Tests
function wm_pair_key(): string { return (string)(wm_config()['pair_key'] ?? ''); }

/** Anfrage an die Partnerseite, signiert mit dem gemeinsamen Schlüssel */
function wm_remote_call(string $action, array $args = []): array {
    $key = wm_pair_key();
    if ($key === '') return ['ok' => false, 'error' => 'Noch nicht gekoppelt.'];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'Kein cURL.'];
    $body = json_encode(['action' => $action, 'args' => $args, 'ts' => time(), 'from' => WM_SITE]);
    $sig = hash_hmac('sha256', $body, $key);
    $c = curl_init(wm_partner_url() . '/remote.php');
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-WM-Sig: ' . $sig], CURLOPT_PROTOCOLS => empty(wm_config()['pair_url']) ? CURLPROTO_HTTPS : (CURLPROTO_HTTPS | CURLPROTO_HTTP)]);
    $out = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); $err = curl_error($c); curl_close($c);
    if ($out === false) return ['ok' => false, 'error' => 'Keine Verbindung zu wrongmoon.' . wm_partner_site() . ' (' . $err . ').'];
    $r = json_decode((string)$out, true);
    if (is_array($r) && isset($r['fp'])) $r['error'] .= ' (Kennung hier ' . substr(hash('sha256', $key), 0, 6) . ', dort ' . $r['fp'] . ($r['skew'] !== null && abs((int)$r['skew']) > 60 ? ', Uhrzeit-Abstand ' . (int)$r['skew'] . ' s' : '') . ')';
    if (!is_array($r)) return ['ok' => false, 'error' => 'wrongmoon.' . wm_partner_site() . ' antwortet nicht wie erwartet (' . $code . '). Hat sie schon das neueste Update?'];
    return $r;
}

/** Auf der empfangenden Seite: Signatur und Alter prüfen */
function wm_remote_verify(string $body, string $sig): ?array {
    $key = wm_pair_key();
    if ($key === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $body, $key), $sig)) return null;
    $r = json_decode($body, true);
    if (!is_array($r) || abs(time() - (int)($r['ts'] ?? 0)) > 300) return null;
    return $r;
}

/* ---------- Aktionen, die lokal und aus der Ferne gleich laufen ---------- */

function wm_act(string $action, array $args = []): array {
    switch ($action) {
        case 'status':  return ['ok' => true] + wm_status();
        case 'gh_check': $r = wm_gh_check(); return ['ok' => $r['ok'], 'msg' => $r['msg']] + wm_status();
        case 'gh_pull': $r = wm_gh_pull(); return ['ok' => $r['ok'], 'msg' => $r['ok'] ? $r['msg'] : 'GitHub: ' . $r['error']] + wm_status();
        case 'tracks':  return ['ok' => true, 'tracks' => wm_track_list()];
        case 'link':    return wm_link_for((string)($args['id'] ?? ''));
        case 'brand_set': return wm_brand_save($args);
    }
    return ['ok' => false, 'error' => 'Unbekannte Aktion.'];
}

function wm_status(): array {
    $cfg = wm_config();
    $day = date('Y-m-d');
    $s = defined('WM_STATS2') ? wm_load_json(WM_STATS2) : [];
    $d = $s['days'][$day] ?? [];
    $plays = 0; foreach (($d['plays'] ?? []) as $p) $plays += (int)($p['start'] ?? 0);
    return ['site' => WM_SITE, 'version' => (string)($cfg['version'] ?? ''), 'gh' => $cfg['gh_seen']['version'] ?? '', 'gh_at' => $cfg['gh_seen']['at'] ?? '',
            'tracks' => count(wm_tracks()), 'visitors' => (int)($d['uniques'] ?? 0), 'plays' => $plays, 'free' => (int)(@disk_free_space(WM_DATA) ?: 0)];
}

function wm_track_list(): array {
    $out = [];
    foreach (array_reverse(wm_tracks(), true) as $id => $t) $out[] = ['id' => (string)$id, 'title' => wm_full_title($t), 'added' => (string)($t['added'] ?? '')];
    return $out;
}

/** Link zum Verschicken (vorhandenen wiederverwenden, sonst neu) */
function wm_link_for(string $id): array {
    $tracks = wm_tracks();
    if (!isset($tracks[$id])) return ['ok' => false, 'error' => 'Track nicht gefunden.'];
    $code = wm_locked(function () use ($id) {
        $links = wm_load_json(WM_LINKS);
        foreach ($links as $c => $l) if (($l['id'] ?? '') === $id && empty($l['revoked'])) return (string)$c;
        do { $c = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xyz'), 0, 10); } while (isset($links[$c]));
        $links[$c] = ['id' => $id, 'created' => date('Y-m-d H:i'), 'revoked' => false, 'opens' => 0, 'frame' => random_int(0, WM_FRAMES - 1)];
        wm_save_json(WM_LINKS, $links);
        return $c;
    });
    return ['ok' => true, 'url' => 'https://wrongmoon.' . WM_SITE . '/?s=' . $code, 'title' => wm_full_title($tracks[$id])];
}
