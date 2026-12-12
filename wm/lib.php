<?php
// Gemeinsame Funktionen für Wrong Moon – derselbe Code läuft auf wrongmoon.world und wrongmoon.net
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');

const WM_FRAMES    = 256;          // Bilder im GIF
const WM_TOKEN_TTL = 3 * 3600;     // Gültigkeit eines Abspiel-Schlüssels in Sekunden

define('WM_ROOT', dirname(__DIR__));
define('WM_DATA', WM_ROOT . '/wm-data');
define('WM_AUDIO', WM_DATA . '/audio');
define('WM_TRACKS', WM_DATA . '/tracks.json');
define('WM_CONFIG', WM_DATA . '/config.json');
define('WM_EDITIONS', WM_DATA . '/editions.json');   // { eid: {name, size, pace, status, created, published} }
define('WM_LINKS', WM_DATA . '/links.json');         // { code: {id, created, revoked, opens} } verschickte Track-Links
define('WM_COPIES', WM_DATA . '/copies.json');       // { eid: { "1": {h, at, via}, ... } }
define('WM_STATS', WM_DATA . '/stats.json');         // Zähler + Tageslimits
define('WM_SITE', wm_detect_site());                 // 'world' oder 'net'

const WM_BASE_CHANCE = 1 / 40;   // Grundchance, dass eine Sichtung zur Erscheinung wird
const WM_GLOW_MAX    = 3.0;      // Hingabe kann die Chance höchstens verdreifachen

/** Welche Seite bin ich? Einmal aus der Adresse erkannt, dann in wm-data/site.json festgehalten. */
function wm_detect_site(): string {
    $f = WM_DATA . '/site.json';
    if (is_file($f)) {
        $s = json_decode((string)file_get_contents($f), true);
        if (in_array($s['site'] ?? '', ['world', 'net'], true)) return $s['site'];
    }
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $site = str_contains($host, 'wrongmoon.net') ? 'net' : (str_contains($host, 'wrongmoon.world') ? 'world' : '');
    if ($site === '') return 'world';               // unbekannte Adresse: nichts festschreiben
    if (is_dir(WM_DATA)) @file_put_contents($f, json_encode(['site' => $site]));
    return $site;
}

/** Editionen, Erscheinungen, Regal: auf .net an, auf .world aus (umschaltbar über config.json "editions") */
function wm_editions_on(): bool {
    $c = wm_config();
    return array_key_exists('editions', $c) ? (bool)$c['editions'] : WM_SITE === 'net';
}

function wm_init(): void {
    foreach ([WM_DATA, WM_AUDIO] as $d) {
        if (!is_dir($d)) mkdir($d, 0750, true);
    }
    $ht = WM_DATA . '/.htaccess';
    if (!file_exists($ht)) {
        file_put_contents($ht, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!file_exists(WM_CONFIG)) {
        wm_save_json(WM_CONFIG, ['secret' => bin2hex(random_bytes(32)), 'password_hash' => null]);
    }
    foreach ([WM_TRACKS, WM_EDITIONS, WM_COPIES, WM_STATS] as $f) {
        if (!file_exists($f)) wm_save_json($f, []);
    }
}

function wm_load_json(string $file): array {
    if (!file_exists($file)) return [];
    $fp = fopen($file, 'r');
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function wm_save_json(string $file, array $data): void {
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    rename($tmp, $file);
}

function wm_config(): array { return wm_load_json(WM_CONFIG); }

/** tracks.json: { "<id>": {"title":..., "file":..., "added":...}, ... } */
function wm_tracks(): array { return wm_load_json(WM_TRACKS); }

/** nur Stücke, deren Datei wirklich da und nicht leer ist */
function wm_playable(): array {
    return array_filter(wm_tracks(), fn($t) => @filesize(WM_AUDIO . '/' . basename($t['file'])) > 0);
}

function wm_new_id(): string { return bin2hex(random_bytes(6)); }

function wm_sign(string $payload): string {
    return hash_hmac('sha256', $payload, wm_config()['secret']);
}

/** Anonyme Browser-Kennung nur fürs Abspielen: Abspiel-Adressen funktionieren nur im Browser, der sie bekommen hat */
function wm_visitor(bool $create = true): string {
    $v = (string)($_COOKIE['wm_v'] ?? '');
    if (preg_match('/^[a-f0-9]{32}$/', $v)) return $v;
    if (!$create) return '';
    $v = bin2hex(random_bytes(16));
    setcookie('wm_v', $v, ['path' => '/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
    $_COOKIE['wm_v'] = $v;
    return $v;
}

function wm_make_token(string $id): string {
    $exp = time() + WM_TOKEN_TTL;
    $vh  = substr(hash_hmac('sha256', wm_visitor(), wm_config()['secret']), 0, 12);
    $payload = $id . '.' . $exp . '.' . $vh;
    return $payload . '.' . wm_sign($payload);
}

function wm_check_token(string $token): ?string {
    $parts = explode('.', $token);
    if (count($parts) !== 4) return null;
    [$id, $exp, $vh, $sig] = $parts;
    if (!preg_match('/^[a-z0-9]{1,32}$/', $id) || !ctype_digit($exp)) return null;
    if ((int)$exp < time()) return null;
    if (!hash_equals(wm_sign($id . '.' . $exp . '.' . $vh), $sig)) return null;
    $v = wm_visitor(false);
    if ($v === '' || !hash_equals(substr(hash_hmac('sha256', $v, wm_config()['secret']), 0, 12), $vh)) return null;
    return $id;
}

/* ---------- Editionen ---------- */

function wm_editions(): array { return wm_load_json(WM_EDITIONS); }
function wm_copies(): array { return wm_load_json(WM_COPIES); }

/** Fassungsdatum wie „XI.2026“ */
function wm_version_label(?int $ts = null): string {
    $r = ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'];
    $ts = $ts ?? time();
    return $r[(int)date('n', $ts) - 1] . '.' . date('Y', $ts);
}

function wm_full_title(array $t): string {
    return $t['title'] . (!empty($t['version']) ? ' · ' . $t['version'] : '');
}

/** Stücke, die auf der Startseite erscheinen dürfen (keine Entwürfe) */
function wm_public_tracks(): array {
    $ed = wm_editions();
    return array_filter(wm_playable(), function ($t) use ($ed) {
        if (!empty($t['off'])) return false;   // im Admin ausgeschaltet: nicht im Zufall, per Link aber weiter hörbar
        $e = $t['edition'] ?? '';
        return $e === '' || (($ed[$e]['status'] ?? '') === 'published');
    });
}

function wm_edition_tracks(string $eid): array {
    return array_filter(wm_tracks(), fn($t) => ($t['edition'] ?? '') === $eid);
}

function wm_key_hash(string $key): string { return hash('sha256', 'wm-key|' . $key); }

/** Exemplar zu einem Schlüssel finden: [eid, nr] oder null */
function wm_find_copy(string $key, ?array $copies = null): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) return null;
    $h = wm_key_hash($key);
    foreach (($copies ?? wm_copies()) as $eid => $list) {
        foreach ($list as $nr => $c) if (hash_equals($c['h'], $h)) return [(string)$eid, (int)$nr];
    }
    return null;
}

/** alles, was mehrere Dateien gleichzeitig ändert, läuft unter dieser Sperre */
function wm_locked(callable $fn) {
    $fp = fopen(WM_DATA . '/.lock', 'c');
    flock($fp, LOCK_EX);
    try { return $fn(); } finally { flock($fp, LOCK_UN); fclose($fp); }
}

/* ---------- Künstler-Modus: eigene Besuche zählen nicht ---------- */

function wm_artist_token(): string { return hash_hmac('sha256', 'artist', wm_config()['secret']); }

function wm_is_artist(): bool {
    return isset($_COOKIE['wm_artist']) && hash_equals(wm_artist_token(), (string)$_COOKIE['wm_artist']);
}

function wm_mark_artist(): void {
    setcookie('wm_artist', wm_artist_token(), [
        'expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax',
    ]);
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
