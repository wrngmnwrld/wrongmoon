<?php
require __DIR__ . '/wm/lib.php';
wm_init();
require_once __DIR__ . '/wm/update.php';
require_once __DIR__ . '/wm/stats.php';
require_once __DIR__ . '/wm/remote.php';
define('WM_ORIG', WM_DATA . '/originals');   // unveränderte Originale, nur für den Künstler

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$config = wm_config();
$msg = '';
$err = '';

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf_ok = ($_SERVER['REQUEST_METHOD'] === 'POST') && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));

// 1. Erstes Passwort festlegen
if ($config['password_hash'] === null) {
    if ($csrf_ok && ($_POST['action'] ?? '') === 'setup') {
        $pw = (string)($_POST['pw'] ?? '');
        if (strlen($pw) < 10) {
            $err = 'Mindestens 10 Zeichen.';
        } elseif ($pw !== (string)($_POST['pw2'] ?? '')) {
            $err = 'Die beiden Eingaben stimmen nicht überein.';
        } else {
            $config['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            wm_save_json(WM_CONFIG, $config);
            session_regenerate_id(true);
            $_SESSION['wm_admin'] = true;
            wm_mark_artist();
            header('Location: admin.php');
            exit;
        }
    }
    page_head('Passwort festlegen'); ?>
    <h1>Passwort festlegen</h1>
    <p>Einmalig. Danach ist dieser Bereich nur noch mit diesem Passwort erreichbar.</p>
    <?php if ($err) echo '<p class="err">' . h($err) . '</p>'; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="setup">
      <label>Passwort<input type="password" name="pw" autocomplete="new-password" required></label>
      <label>Wiederholen<input type="password" name="pw2" autocomplete="new-password" required></label>
      <button>Speichern</button>
    </form>
    <?php page_foot(); exit;
}

// 2. Anmelden (nach 5 Fehlversuchen 15 Minuten Sperre pro Anschluss)
if ($csrf_ok && ($_POST['action'] ?? '') === 'login') {
    usleep(400000);
    $lf = WM_DATA . '/login.json';
    $lk = substr(hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''), $config['secret']), 0, 16);
    $lg = wm_load_json($lf);
    foreach ($lg as $k => $v) if (($v['t'] ?? 0) < time() - 3600) unset($lg[$k]);
    $tries = $lg[$lk] ?? ['n' => 0, 't' => time(), 'until' => 0];
    if (($tries['until'] ?? 0) > time()) {
        $err = 'Zu viele Fehlversuche. Bitte in ' . ceil(($tries['until'] - time()) / 60) . ' Minuten nochmal.';
    } elseif (password_verify((string)($_POST['pw'] ?? ''), $config['password_hash'])) {
        unset($lg[$lk]); wm_save_json($lf, $lg);
        session_regenerate_id(true);
        $_SESSION['wm_admin'] = true;
        wm_mark_artist();
        wm_remember_issue();   // 90 Tage angemeldet bleiben
        header('Location: admin.php');
        exit;
    }
    if (!$err) {
        $tries['n'] = (($tries['t'] ?? 0) > time() - 900 ? (int)$tries['n'] : 0) + 1;
        $tries['t'] = time();
        if ($tries['n'] >= 5) { $tries['until'] = time() + 900; $tries['n'] = 0; }
        $lg[$lk] = $tries; wm_save_json($lf, $lg);
        $err = 'Falsches Passwort.';
    }
}
if (($_GET['logout'] ?? '') === '1') {
    wm_remember_forget();
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}
if (empty($_SESSION['wm_admin']) && wm_remember_ok()) { session_regenerate_id(true); $_SESSION['wm_admin'] = true; }
if (empty($_SESSION['wm_admin'])) {
    page_head('Anmelden'); ?>
    <h1>Wrong Moon · Verwaltung</h1>
    <?php if ($err) echo '<p class="err">' . h($err) . '</p>'; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="login">
      <label>Passwort<input type="password" name="pw" autocomplete="current-password" required autofocus></label>
      <button>Anmelden</button>
    </form>
    <?php page_foot(); exit;
}

// 3. Aktionen (angemeldet)
// Sicherung: Musik + Listen als ZIP herunterladen
if (($_GET['sicherung'] ?? '') === hash_hmac('sha256', 'backup', $_SESSION['csrf'])) {
    @set_time_limit(600);
    if (!class_exists('ZipArchive')) { $err = 'Der Server kann keine ZIP-Dateien erstellen.'; }
    else {
        $tmp = WM_DATA . '/tmp'; if (!is_dir($tmp)) mkdir($tmp, 0750, true);
        $zf = $tmp . '/sicherung_' . bin2hex(random_bytes(6)) . '.zip';
        $z = new ZipArchive(); $z->open($zf, ZipArchive::CREATE);
        foreach (glob(WM_DATA . '/*.json') ?: [] as $f) $z->addFile($f, 'wm-data/' . basename($f));
        $dirs = ['audio' => WM_AUDIO]; if (!empty($_GET['orig'])) $dirs['originals'] = WM_ORIG;
        foreach ($dirs as $dn => $dir) foreach (glob($dir . '/*') ?: [] as $f) { if (!is_file($f)) continue; $z->addFile($f, 'wm-data/' . $dn . '/' . basename($f)); if (method_exists($z, 'setCompressionName')) $z->setCompressionName('wm-data/' . $dn . '/' . basename($f), ZipArchive::CM_STORE); }
        $z->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="wrongmoon-' . WM_SITE . '-sicherung-' . (!empty($_GET['orig']) ? 'mit-originalen-' : '') . date('Y-m-d') . '.zip"');
        header('Content-Length: ' . filesize($zf));
        readfile($zf); @unlink($zf); exit;
    }
}

wm_update_endpoint($csrf_ok);

// Original herunterladen
if (($_GET['orig'] ?? '') !== '' && ($_GET['k'] ?? '') === hash_hmac('sha256', 'orig', $_SESSION['csrf'])) {
    $t = wm_tracks()[(string)$_GET['orig']] ?? null;
    $f = $t && !empty($t['orig_file']) ? WM_ORIG . '/' . basename($t['orig_file']) : '';
    if ($f === '' || !is_file($f)) { http_response_code(404); exit('Kein Original vorhanden.'); }
    $name = preg_replace('/[^\pL\pN ._()-]+/u', '_', (string)($t['orig'] ?? basename($f)));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Content-Length: ' . filesize($f));
    @set_time_limit(600); readfile($f); exit;
}

// Abhören im Admin: direkt über die Anmeldung, ohne Abspiel-Schlüssel
if (($_GET['listen'] ?? '') !== '' && ($_GET['k'] ?? '') === hash_hmac('sha256', 'listen', $_SESSION['csrf'])) {
    $t = wm_tracks()[(string)$_GET['listen']] ?? null;
    $f = $t ? WM_AUDIO . '/' . basename($t['file']) : '';
    if ($f === '' || !is_file($f)) { http_response_code(404); exit; }
    session_write_close();
    header('Content-Type: audio/mpeg'); header('Content-Length: ' . filesize($f)); header('Cache-Control: no-store, private');
    @set_time_limit(600); readfile($f); exit;
}

// Original in Stücken nachreichen (unverändert, nur Archiv)
if (($_POST['action'] ?? '') === 'orig_chunk') {
    header('Content-Type: application/json; charset=utf-8');
    $out = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!$csrf_ok) $out(['ok' => false, 'error' => 'Sitzung abgelaufen.']);
    $tid = (string)($_POST['track'] ?? ''); $index = (int)($_POST['index'] ?? -1); $total = (int)($_POST['total'] ?? 0); $c = $_FILES['blob'] ?? null;
    if (!isset(wm_tracks()[$tid]) || $index < 0 || $total < 1 || $index >= $total) $out(['ok' => false, 'error' => 'Ungültige Anfrage.']);
    if (!$c || $c['error'] !== UPLOAD_ERR_OK) $out(['ok' => false, 'error' => 'Teil ' . ($index + 1) . ' des Originals kam nicht an.']);
    if (!is_dir(WM_ORIG)) mkdir(WM_ORIG, 0750, true);
    $part = WM_ORIG . '/' . $tid . '.part';
    if (file_put_contents($part, file_get_contents($c['tmp_name']), ($index === 0 ? 0 : FILE_APPEND) | LOCK_EX) === false) {
        $out(['ok' => false, 'error' => 'Original: Speichern fehlgeschlagen. Frei auf dem Server: ' . fmt_bytes((int)@disk_free_space(WM_DATA)) . '.']);
    }
    if ($index < $total - 1) $out(['ok' => true]);
    $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)($_POST['ext'] ?? ''))) ?: 'bin';
    $file = $tid . '_' . bin2hex(random_bytes(6)) . '.' . substr($ext, 0, 5);
    rename($part, WM_ORIG . '/' . $file); @chmod(WM_ORIG . '/' . $file, 0640);
    wm_locked(function () use ($tid, $file) {
        $tr = wm_tracks(); if (!isset($tr[$tid])) { @unlink(WM_ORIG . '/' . $file); return; }
        if (!empty($tr[$tid]['orig_file'])) @unlink(WM_ORIG . '/' . basename($tr[$tid]['orig_file']));
        $tr[$tid]['orig_file'] = $file; $tr[$tid]['orig_size'] = (int)filesize(WM_ORIG . '/' . $file);
        wm_save_json(WM_TRACKS, $tr);
    });
    $out(['ok' => true, 'done' => true]);
}

// Hochladen in Stücken (umgeht die Größenlimits des Servers)
if (($_POST['action'] ?? '') === 'chunk') {
    header('Content-Type: application/json; charset=utf-8');
    $out = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!$csrf_ok) $out(['ok' => false, 'error' => 'Sitzung abgelaufen. Seite neu laden und erneut anmelden.']);
    $id    = (string)($_POST['upload_id'] ?? '');
    $index = (int)($_POST['index'] ?? -1);
    $total = (int)($_POST['total'] ?? 0);
    $c     = $_FILES['blob'] ?? null;
    if (!preg_match('/^[a-f0-9]{16,64}$/', $id) || $index < 0 || $total < 1 || $index >= $total) $out(['ok' => false, 'error' => 'Ungültige Anfrage.']);
    if (!$c || $c['error'] !== UPLOAD_ERR_OK) $out(['ok' => false, 'error' => 'Teil ' . ($index + 1) . ' kam nicht an (Code ' . ($c['error'] ?? -1) . ').']);
    $tmpDir = WM_DATA . '/tmp';
    if (!is_dir($tmpDir)) mkdir($tmpDir, 0750, true);
    $part = $tmpDir . '/' . $id . '.part';
    if ($index === 0) {  // liegengebliebene Reste abgebrochener Uploads entfernen
        foreach (glob($tmpDir . '/*.part') ?: [] as $old) {
            if (filemtime($old) < time() - 86400) @unlink($old);
        }
    }
    $data = file_get_contents($c['tmp_name']);
    if ($data === false || $data === '') $out(['ok' => false, 'error' => 'Teil ' . ($index + 1) . ' war leer.']);
    if (file_put_contents($part, $data, ($index === 0 ? 0 : FILE_APPEND) | LOCK_EX) === false) {
        $out(['ok' => false, 'error' => 'Speichern fehlgeschlagen. Frei auf dem Server: ' . fmt_bytes((int)@disk_free_space(WM_DATA)) . '.']);
    }
    if ($index < $total - 1) $out(['ok' => true]);

    // letzter Teil: prüfen und einsortieren
    clearstatcache();
    $size  = (int)filesize($part);
    $title = trim((string)($_POST['title'] ?? ''));
    $head  = (string)file_get_contents($part, false, null, 0, 4);
    $isMp3 = substr($head, 0, 3) === 'ID3' || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
    if ($title === '') { @unlink($part); $out(['ok' => false, 'error' => 'Titel fehlt.']); }
    if ($size < 1024 || !$isMp3) { @unlink($part); $out(['ok' => false, 'error' => 'Keine gültige MP3 angekommen (' . fmt_bytes($size) . ').']); }
    $rep = (string)($_POST['replace'] ?? '');
    if ($rep !== '') {   // Neu angleichen: nur die Hör-Fassung austauschen, Titel, Logo, Edition und Original bleiben
        $tr0 = wm_tracks();
        if (!isset($tr0[$rep])) { @unlink($part); $out(['ok' => false, 'error' => 'Track gibt es nicht mehr.']); }
        $e0 = (string)($tr0[$rep]['edition'] ?? '');
        if ($e0 !== '' && ((wm_editions()[$e0]['status'] ?? '') === 'published')) { @unlink($part); $out(['ok' => false, 'error' => 'Versiegelt (veröffentlichte Edition), bleibt unverändert.']); }
        $nf = $rep . '_' . bin2hex(random_bytes(8)) . '.mp3';
        if (!rename($part, WM_AUDIO . '/' . $nf)) { @unlink($part); $out(['ok' => false, 'error' => 'Datei konnte nicht abgelegt werden.']); }
        @chmod(WM_AUDIO . '/' . $nf, 0640);
        $old = '';
        wm_locked(function () use ($rep, $nf, &$old) {
            $tr = wm_tracks(); if (!isset($tr[$rep])) { $old = $nf; return; }
            $old = (string)($tr[$rep]['file'] ?? '');
            $tr[$rep]['file'] = $nf;
            $smp = (int)($_POST['samples'] ?? 0); if ($smp > 0) $tr[$rep]['samples'] = $smp;
            if (isset($_POST['lufs']) && is_numeric($_POST['lufs'])) { $tr[$rep]['lufs'] = round((float)$_POST['lufs'], 1); $tr[$rep]['gain'] = round((float)($_POST['gain'] ?? 0), 1); }
            if (isset($_POST['target']) && is_numeric($_POST['target'])) $tr[$rep]['norm'] = round((float)$_POST['target'], 1);
            $tr[$rep]['renorm'] = date('Y-m-d H:i');
            wm_save_json(WM_TRACKS, $tr);
        });
        if ($old !== '' && $old !== $nf) @unlink(WM_AUDIO . '/' . basename($old));
        $out(['ok' => true, 'done' => true, 'id' => $rep]);
    }
    $edition = (string)($_POST['edition'] ?? '');
    if ($edition !== '' && ((wm_editions()[$edition]['status'] ?? '') !== 'draft')) {
        @unlink($part); $out(['ok' => false, 'error' => 'Diese Edition ist schon veröffentlicht und versiegelt.']);
    }
    $id   = wm_new_id();
    $file = $id . '_' . bin2hex(random_bytes(8)) . '.mp3';
    if (!rename($part, WM_AUDIO . '/' . $file)) { @unlink($part); $out(['ok' => false, 'error' => 'Datei konnte nicht abgelegt werden.']); }
    @chmod(WM_AUDIO . '/' . $file, 0640);
    $tracks = wm_tracks();
    $tracks[$id] = ['title' => $title, 'version' => wm_editions_on() ? wm_version_label() : '', 'edition' => $edition, 'file' => $file, 'added' => date('Y-m-d H:i')];
    $orig = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', (string)($_POST['orig'] ?? '')));
    if ($orig !== '') $tracks[$id]['orig'] = function_exists('mb_substr') ? mb_substr($orig, 0, 255) : substr($orig, 0, 255);   // ursprünglicher Dateiname
    $samples = (int)($_POST['samples'] ?? 0);
    if ($samples > 0) $tracks[$id]['samples'] = $samples;   // exakte Länge für nahtlose Schleife
    if (isset($_POST['lufs']) && is_numeric($_POST['lufs'])) {   // gemessene Lautheit vor dem Angleichen und angewandte Verstärkung
        $tracks[$id]['lufs'] = round((float)$_POST['lufs'], 1);
        $tracks[$id]['gain'] = round((float)($_POST['gain'] ?? 0), 1);
    }
    wm_save_json(WM_TRACKS, $tracks);
    $_SESSION['flash'] = '„' . wm_full_title($tracks[$id]) . '“ ist da (' . fmt_bytes($size) . ')' . ($edition !== '' ? ' – in der Edition „' . wm_editions()[$edition]['name'] . '“.' : '.');
    $out(['ok' => true, 'done' => true, 'id' => $id]);
}
if (!empty($_SESSION['flash'])) { $msg = $_SESSION['flash']; unset($_SESSION['flash']); }
$sealed = function (array $t): bool {
    $e = $t['edition'] ?? '';
    return $e !== '' && ((wm_editions()[$e]['status'] ?? '') === 'published');
};
$act = $csrf_ok ? (string)($_POST['action'] ?? '') : '';
wm_visitor();   // Abspiel-Kennung vor jeder Ausgabe setzen (für Story-Studio)
if (!wm_is_artist()) wm_mark_artist();   // dieses Gerät als „Künstler“ merken

if ($act === 'listkey_make' || $act === 'listkey_off') {   // schreibgeschützter Listen-Link für Claude
    $cfg = wm_config();
    if ($act === 'listkey_make') { $cfg['list_key'] = bin2hex(random_bytes(16)); $msg = 'Neuer Lese-Link erzeugt. Ein alter Link gilt nicht mehr.'; }
    else { unset($cfg['list_key']); $msg = 'Lese-Link abgeschaltet.'; }
    wm_save_json(WM_CONFIG, $cfg);
}
if ($act === 'norm_set') {   // Ziel-Lautheit fürs Angleichen (gilt für neue Uploads und „Neu angleichen“)
    $v = (float)str_replace(',', '.', (string)($_POST['norm_target'] ?? '-14'));
    $cfg = wm_config(); $cfg['norm_target'] = max(-24, min(-6, round($v, 1))); wm_save_json(WM_CONFIG, $cfg);
    $msg = 'Ziel-Lautheit: ' . number_format($cfg['norm_target'], 1, ',', '') . ' LUFS. Gilt für neue Uploads und „Neu angleichen“.';
}
if ($act === 'test_toggle') {
    $cfg = wm_config();
    $cfg['test_mode'] = empty($cfg['test_mode']);
    wm_save_json(WM_CONFIG, $cfg);
    $msg = $cfg['test_mode'] ? 'Testschalter an: Bei dir wird jeder Klick zur Erscheinung (nur zum Anschauen).' : 'Testschalter aus.';
}

if ($act === 'ed_create') {
    $name = trim((string)($_POST['name'] ?? ''));
    $size = (int)($_POST['size'] ?? 0);
    $pace = max(0, (int)($_POST['pace'] ?? 1));
    if ($name === '' || $size < 1 || $size > 100000) {
        $err = 'Name und Anzahl der Exemplare angeben.';
    } else {
        $ed = wm_editions();
        $ed[wm_new_id()] = ['name' => $name, 'size' => $size, 'pace' => $pace, 'status' => 'draft', 'created' => date('Y-m-d H:i')];
        wm_save_json(WM_EDITIONS, $ed);
        $msg = 'Edition „' . $name . '“ angelegt. Jetzt Stücke hineinladen, dann veröffentlichen.';
    }
}
if ($act === 'ed_publish') {
    $eid = (string)($_POST['eid'] ?? '');
    $ed = wm_editions();
    if (($ed[$eid]['status'] ?? '') === 'draft') {
        if (!wm_edition_tracks($eid)) {
            $err = 'Die Edition hat noch keine Stücke.';
        } else {
            $ed[$eid]['status'] = 'published';
            $ed[$eid]['published'] = date('Y-m-d H:i');
            wm_save_json(WM_EDITIONS, $ed);
            $msg = '„' . $ed[$eid]['name'] . '“ ist veröffentlicht und versiegelt.';
        }
    }
}
if ($act === 'ed_pace') {
    $eid = (string)($_POST['eid'] ?? '');
    $ed = wm_editions();
    if (isset($ed[$eid])) {
        $ed[$eid]['pace'] = max(0, (int)($_POST['pace'] ?? 1));
        wm_save_json(WM_EDITIONS, $ed);
        $msg = 'Tempo geändert.';
    }
}
if ($act === 'ed_delete') {
    $eid = (string)($_POST['eid'] ?? '');
    $ed = wm_editions();
    if (($ed[$eid]['status'] ?? '') === 'draft') {
        $tracks = wm_tracks();
        foreach ($tracks as $tid => $t) if (($t['edition'] ?? '') === $eid) $tracks[$tid]['edition'] = '';
        wm_save_json(WM_TRACKS, $tracks);
        $n = $ed[$eid]['name'];
        unset($ed[$eid]);
        wm_save_json(WM_EDITIONS, $ed);
        $msg = 'Entwurf „' . $n . '“ gelöscht. Seine Stücke sind jetzt frei.';
    }
}
if ($csrf_ok && ($_POST['action'] ?? '') === 'rename') {
    $logo = (string)($_POST['id'] ?? '');
    $title = trim((string)($_POST['title'] ?? ''));
    $tracks = wm_tracks();
    if (isset($tracks[$logo]) && $title !== '' && !$sealed($tracks[$logo])) {
        $tracks[$logo]['title'] = $title;
        wm_save_json(WM_TRACKS, $tracks);
        $msg = 'Titel geändert.';
    }
}
if ($csrf_ok && ($_POST['action'] ?? '') === 'delete') {
    $logo = (string)($_POST['id'] ?? '');
    $tracks = wm_tracks();
    if (isset($tracks[$logo]) && !$sealed($tracks[$logo])) {
        @unlink(WM_AUDIO . '/' . basename($tracks[$logo]['file']));
        if (!empty($tracks[$logo]['orig_file'])) @unlink(WM_ORIG . '/' . basename($tracks[$logo]['orig_file']));
        $t = $tracks[$logo]['title'];
        unset($tracks[$logo]);
        wm_save_json(WM_TRACKS, $tracks);
        $msg = '„' . $t . '“ gelöscht.';
    }
}

// Track-Link zum Verschicken
if ($act === 'link_make') {
    $id = (string)($_POST['id'] ?? '');
    if (isset(wm_tracks()[$id])) {
        $links = wm_load_json(WM_LINKS);
        $code = '';
        foreach ($links as $c => $l) if (($l['id'] ?? '') === $id && empty($l['revoked'])) { $code = (string)$c; break; }
        if ($code === '') {
            do { $code = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xyz'), 0, 10); } while (isset($links[$code]));
            $links[$code] = ['id' => $id, 'created' => date('Y-m-d H:i'), 'revoked' => false, 'opens' => 0, 'frame' => random_int(0, WM_FRAMES - 1)];
            wm_save_json(WM_LINKS, $links);
        }
        $_SESSION['newlink'] = $code;
        $msg = 'Link für „' . wm_full_title(wm_tracks()[$id]) . '“ ist fertig, siehe unten bei „Verschickte Links“.';
    }
}
if ($act === 'link_revoke') {
    $code = (string)($_POST['code'] ?? '');
    $links = wm_load_json(WM_LINKS);
    if (isset($links[$code])) { $links[$code]['revoked'] = true; wm_save_json(WM_LINKS, $links); $msg = 'Link zurückgezogen. Wer ihn öffnet, landet im normalen Karussell.'; }
}

$tracks = array_reverse(wm_tracks(), true);
$editions = wm_editions();
$copies = wm_copies();
$stats = wm_load_json(WM_STATS);
$drafts = array_filter($editions, fn($e) => $e['status'] === 'draft');
page_head('Verwaltung'); ?>
<header><h1>Wrong Moon · Verwaltung</h1><span><a href="app.php" style="margin-right:14px">App</a><a href="?logout=1">Abmelden</a></span></header>
<?php if ($msg) echo '<p class="ok">' . h($msg) . '</p>'; ?>
<?php
// ---------- Story-Studio: Bild und Video für Instagram ----------
$storyId = (string)($_GET['story'] ?? '');
$allTr = wm_tracks();
if ($storyId !== '' && isset($allTr[$storyId])):
    $links = wm_load_json(WM_LINKS); $scode = '';
    foreach ($links as $c => $l) if (($l['id'] ?? '') === $storyId && empty($l['revoked'])) { $scode = (string)$c; break; }
    if ($scode === '') {
        do { $scode = substr(strtr(base64_encode(random_bytes(9)), '+/=', 'xyz'), 0, 10); } while (isset($links[$scode]));
        $links[$scode] = ['id' => $storyId, 'created' => date('Y-m-d H:i'), 'revoked' => false, 'opens' => 0, 'frame' => random_int(0, WM_FRAMES - 1)];
        wm_save_json(WM_LINKS, $links);
    }
    $sl = $links[$scode];
    $host = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    $story = ['title' => wm_full_title($allTr[$storyId]), 'src' => 'stream.php?t=' . rawurlencode(wm_make_token($storyId)), 'frame' => (int)($sl['frame'] ?? 0),
              'link' => 'https://' . $host . '/?s=' . $scode . '&k=story', 'host' => $host];
?>
<section id="story">
  <h2>Story · <?= h($story['title']) ?></h2>
  <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:flex-start">
    <canvas id="st-c" width="1080" height="1920" style="width:216px;height:384px;background:#000;border:1px solid #333"></canvas>
    <div style="flex:1;min-width:260px">
      <label>Text oben<input id="st-t1" value="<?= h($story['title']) ?>" maxlength="80"></label>
      <label>Text unten<input id="st-t2" value="<?= h($story['host']) ?>" maxlength="60"></label>
      <label>Ausschnitt ab Sekunde <span id="st-sv">30</span><input id="st-s" type="range" min="0" max="600" value="30" style="max-width:420px"></label>
      <label>Länge<select id="st-len" style="display:block;margin-top:4px;padding:6px;background:#222;color:#eee;border:1px solid #444"><option value="10">10 Sekunden</option><option value="15" selected>15 Sekunden</option><option value="30">30 Sekunden</option></select></label>
      <p style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" id="st-img">Bild herunterladen</button>
        <button type="button" id="st-vid">Video aufnehmen</button>
        <button type="button" id="st-hear" style="background:#444;color:#eee">Ausschnitt anhören</button>
      </p>
      <div id="st-status" class="hint"></div>
      <p class="hint" style="margin-top:14px">Link für den Link-Sticker in der Story (zählt in der Auswertung als Kampagne „story“):</p>
      <input id="st-link" readonly value="<?= h($story['link']) ?>" style="color:#8c8">
      <button type="button" id="st-copy" style="margin-top:6px">Link kopieren</button>
      <p class="hint">Video und Bild entstehen in deinem Browser. Am besten in Safari: Dort wird das Video eine MP4, die Instagram direkt annimmt.</p>
    </div>
  </div>
</section>
<script>
(() => {
  const S = <?= json_encode($story, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>, FR = <?= WM_FRAMES ?>;
  const $ = id => document.getElementById(id), c = $('st-c'), g = c.getContext('2d');
  const img = n => new Promise(r => { const i = new Image(); i.onload = () => r(i); i.onerror = () => r(null); i.src = 'frames/' + String(n).padStart(3, '0') + '.png'; });
  const cache = {}; const getF = async n => cache[n] || (cache[n] = await img(n));
  const say = t => $('st-status').textContent = t;
  function draw(frameImg, textAlpha) {
    g.fillStyle = '#000'; g.fillRect(0, 0, 1080, 1920);
    if (frameImg) g.drawImage(frameImg, 0, 420, 1080, 1080);
    g.globalAlpha = textAlpha; g.fillStyle = '#fff'; g.textAlign = 'center';
    const t1 = $('st-t1').value.toUpperCase(), t2 = $('st-t2').value.toUpperCase();
    g.font = '500 54px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '14px';
    wrap(t1, 540, 300, 900, 70);
    g.font = '400 34px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '12px';
    g.fillStyle = '#bbb'; g.fillText(t2, 540, 1680);
    g.globalAlpha = 1; if ('letterSpacing' in g) g.letterSpacing = '0px';
  }
  function wrap(t, x, y, w, lh) {
    const words = t.split(' '), lines = []; let l = '';
    for (const wd of words) { const tst = l ? l + ' ' + wd : wd; if (g.measureText(tst).width > w && l) { lines.push(l); l = wd; } else l = tst; }
    lines.push(l); const y0 = y - (lines.length - 1) * lh; lines.forEach((ln, i) => g.fillText(ln, x, y0 + i * lh));
  }
  const still = async () => draw(await getF(S.frame), 1);
  ['st-t1', 'st-t2'].forEach(id => $(id).addEventListener('input', still)); still();
  $('st-s').addEventListener('input', () => $('st-sv').textContent = $('st-s').value);
  $('st-copy').addEventListener('click', () => { $('st-link').select(); (navigator.clipboard ? navigator.clipboard.writeText($('st-link').value) : Promise.reject()).then(() => $('st-copy').textContent = 'Kopiert', () => { document.execCommand('copy'); $('st-copy').textContent = 'Kopiert'; }); });
  const fname = ext => 'wrongmoon_story_' + S.title.replace(/[^A-Za-z0-9äöüÄÖÜß]+/g, '_').slice(0, 40) + '.' + ext;
  const save = (blob, name) => { const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 4000); };
  $('st-img').addEventListener('click', async () => { await still(); c.toBlob(b => save(b, fname('png')), 'image/png'); });

  let buf = null, ctx = null;
  async function audio() {
    const AC = window.AudioContext || window.webkitAudioContext; ctx = ctx || new AC(); if (ctx.state !== 'running') await ctx.resume();
    if (!buf) { say('Lade den Track …'); const ab = await (await fetch(S.src, { credentials: 'same-origin' })).arrayBuffer(); buf = await new Promise((ok, no) => { const p = ctx.decodeAudioData(ab, ok, no); if (p && p.then) p.then(ok, no); }); $('st-s').max = Math.max(0, Math.floor(buf.duration) - 1); say(''); }
    return buf;
  }
  function source(dest, len) {
    const start = Math.min(+$('st-s').value, Math.max(0, buf.duration - len));
    const src = ctx.createBufferSource(), gn = ctx.createGain(); src.buffer = buf; src.connect(gn); gn.connect(dest);
    const t = ctx.currentTime + 0.05; gn.gain.setValueAtTime(0, t); gn.gain.linearRampToValueAtTime(1, t + 0.4); gn.gain.setValueAtTime(1, t + len - 0.8); gn.gain.linearRampToValueAtTime(0, t + len);
    src.start(t, start, len); return src;
  }
  let hearing = null;
  $('st-hear').addEventListener('click', async () => { try { if (hearing) { hearing.stop(); hearing = null; $('st-hear').textContent = 'Ausschnitt anhören'; return; } await audio(); hearing = source(ctx.destination, +$('st-len').value); $('st-hear').textContent = 'Stopp'; hearing.onended = () => { hearing = null; $('st-hear').textContent = 'Ausschnitt anhören'; }; } catch (e) { say('Fehler: ' + e.message); } });

  $('st-vid').addEventListener('click', async () => {
    const btn = $('st-vid'); btn.disabled = true;
    try {
      await audio(); const len = +$('st-len').value;
      for (let i = 0; i < FR; i += 1) getF(i);   // Bilder vorladen
      say('Bereite vor …'); await new Promise(r => setTimeout(r, 1500));
      const dest = ctx.createMediaStreamDestination();
      const vs = c.captureStream(30); const stream = new MediaStream([...vs.getVideoTracks(), ...dest.stream.getAudioTracks()]);
      const types = ['video/mp4;codecs=avc1,mp4a', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm'];
      const mt = types.find(t => window.MediaRecorder && MediaRecorder.isTypeSupported(t)) || '';
      const rec = new MediaRecorder(stream, mt ? { mimeType: mt, videoBitsPerSecond: 6000000 } : {}); const chunks = [];
      rec.ondataavailable = e => e.data.size && chunks.push(e.data);
      const done = new Promise(r => rec.onstop = r);
      rec.start(250); const src = source(dest, len); const t0 = performance.now(); const flick = Math.min(3, len / 3);
      await new Promise(resolve => {
        const tick = async () => {
          const s = (performance.now() - t0) / 1000;
          if (s >= len + 0.1) return resolve();
          if (s < flick) draw(await getF(Math.floor(s * 25) % FR), 0);           // flackern wie auf der Seite
          else draw(await getF(S.frame), Math.min(1, (s - flick) / 0.8));     // stehen bleiben, Text blendet ein
          say('Nehme auf … ' + Math.ceil(len - s) + ' s');
          requestAnimationFrame(tick);
        };
        tick();
      });
      rec.stop(); await done; src.stop && src.stop();
      const type = (mt || 'video/webm').split(';')[0];
      save(new Blob(chunks, { type }), fname(type.includes('mp4') ? 'mp4' : 'webm'));
      const isSafari = /^((?!chrome|android|crios|fxios).)*safari/i.test(navigator.userAgent);
      say(type.includes('mp4') && (isSafari || mt.includes('avc1')) ? 'Fertig: MP4 heruntergeladen.' : 'Fertig. Dieser Browser erzeugt ein Format, das Instagram eventuell nicht annimmt. Für Instagram am sichersten in Safari aufnehmen.');
      still();
    } catch (e) { say('Fehler: ' + e.message); }
    btn.disabled = false;
  });
})();
</script>
<?php endif; ?>
<?php if ($err) echo '<p class="err">' . h($err) . '</p>'; ?>

<?php $tm = !empty(wm_config()['test_mode']); $EDS = wm_editions_on(); $NT = (float)(wm_config()['norm_target'] ?? -14); ?>
<?php $use = 0; foreach ([WM_AUDIO, WM_ORIG] as $dd) foreach (glob($dd . '/*') ?: [] as $ff) $use += (int)@filesize($ff); $free = @disk_free_space(WM_DATA); ?>
<p class="hint" style="margin:0 0 6px">Seite: wrongmoon.<?= h(WM_SITE) ?> · Editionen <?= $EDS ? 'an' : 'aus' ?> · Musik belegt <?= fmt_bytes($use) ?><?= $free !== false ? ' · frei laut Server ' . fmt_bytes((int)$free) : '' ?></p>
<?php if ($EDS): ?>
<form method="post" class="inline artist">
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="test_toggle">
  <span class="hint">Künstler-Modus auf diesem Gerät: deine Klicks zählen nicht und bekommen keine Exemplare.</span>
  <button class="<?= $tm ? 'on' : '' ?>">Testschalter: <?= $tm ? 'AN' : 'aus' ?></button>
</form>
<p class="hint" style="margin:0">Sichtungen gesamt: <?= (int)($stats['total'] ?? 0) ?> · heute: <?= (int)($stats['days'][date('Y-m-d')]['sightings'] ?? 0) ?></p>

<section>
  <h2>Editionen</h2>
  <?php foreach (array_reverse($editions, true) as $eid => $e):
        $et = wm_edition_tracks((string)$eid); $cl = $copies[$eid] ?? []; ksort($cl, SORT_NUMERIC); ?>
  <div class="ed">
    <div class="ed-head">
      <strong><?= h($e['name']) ?></strong>
      <span class="tag <?= $e['status'] ?>"><?= $e['status'] === 'draft' ? 'Entwurf' : (count($cl) >= $e['size'] ? 'vergriffen' : 'veröffentlicht') ?></span>
      <span class="hint"><?= count($cl) ?> / <?= (int)$e['size'] ?> Exemplare vergeben · <?= count($et) ?> Stück<?= count($et) === 1 ? '' : 'e' ?></span>
    </div>
    <ol class="ed-tracks"><?php foreach ($et as $t): ?><li><?= h(wm_full_title($t)) ?></li><?php endforeach; ?></ol>
    <div class="ed-actions">
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="ed_pace"><input type="hidden" name="eid" value="<?= h((string)$eid) ?>">
        <span class="hint">Erscheinungen pro Tag höchstens</span><input name="pace" type="number" min="0" value="<?= (int)$e['pace'] ?>" style="width:70px"><button>Setzen</button>
      </form>
      <?php if ($e['status'] === 'draft'): ?>
      <form method="post" class="inline" onsubmit="return confirm('Veröffentlichen? Danach ist die Edition versiegelt: keine Stücke mehr hinzufügen, ändern oder löschen.')">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="ed_publish"><input type="hidden" name="eid" value="<?= h((string)$eid) ?>">
        <button>Veröffentlichen</button>
      </form>
      <form method="post" class="inline" onsubmit="return confirm('Entwurf löschen? Die Stücke bleiben erhalten und werden frei.')">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="ed_delete"><input type="hidden" name="eid" value="<?= h((string)$eid) ?>">
        <button class="del">Entwurf löschen</button>
      </form>
      <?php endif; ?>
    </div>
    <?php if ($cl): ?>
    <table class="claims"><tr><th>Nr.</th><th>Erschienen</th><th>Weitergegeben</th></tr>
      <?php foreach ($cl as $nr => $c): ?><tr><td><?= (int)$nr ?> / <?= (int)$e['size'] ?></td><td><?= h($c['at']) ?></td><td><?= (int)($c['moved'] ?? 0) ?>×</td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <form method="post" class="newed">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="ed_create">
    <label>Neue Edition: Name<input name="name" placeholder="z. B. Edition 01" required maxlength="120"></label>
    <label>Anzahl Exemplare<input name="size" type="number" min="1" value="16" required></label>
    <label>Erscheinungen pro Tag höchstens (0 = unbegrenzt)<input name="pace" type="number" min="0" value="1"></label>
    <button>Edition anlegen</button>
  </form>
</section>
<?php else: ?>
<p class="hint" style="margin:0">Künstler-Modus auf diesem Gerät: deine Klicks zählen in der Besucher-Auswertung nicht mit.</p>
<?php endif; ?>

<section>
  <h2>Neues Stück</h2>
  <form id="up">
    <label>Titel<?= $EDS ? ' (das Datum der Fassung, z. B. ' . h(wm_version_label()) . ', kommt automatisch dazu)' : '' ?><input name="title" id="u-title" required maxlength="200"></label>
    <label style="<?= $EDS ? '' : 'display:none' ?>">Edition
      <select id="u-edition">
        <option value="">Keine Edition (nur Sichtungen)</option>
        <?php foreach ($drafts as $eid => $e): ?><option value="<?= h((string)$eid) ?>"><?= h($e['name']) ?> (Entwurf)</option><?php endforeach; ?>
      </select>
    </label>
    <label>Audiodatei (MP3, WAV, AIF, FLAC, M4A …)<input type="file" id="u-file" accept="audio/*,.mp3,.wav,.aif,.aiff,.aifc,.flac,.m4a,.aac,.alac,.caf,.ogg,.oga,.opus,.webm" required></label>
    <label style="display:flex;gap:8px;align-items:center;font-weight:normal"><input type="checkbox" id="u-norm" checked style="width:auto"> Lautheit angleichen (<?= h(number_format($NT, 1, ',', '')) ?> LUFS, Spitzen bleiben unter −1 dB, das unveränderte Original wird zusätzlich archiviert)</label>
    <button id="u-btn">Hochladen</button>
    <div id="u-status" class="hint" style="margin:10px 0 0"></div>
    <div id="u-bar"><div id="u-fill"></div></div>
  </form>
</section>

<section>
  <h2><?= count($tracks) ?> Stück<?= count($tracks) === 1 ? '' : 'e' ?></h2>
  <div class="rn-box">
    <form method="post" class="inline">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="norm_set">
      Ziel-Lautheit <input name="norm_target" value="<?= h(number_format($NT, 1, ',', '')) ?>" style="width:70px;display:inline-block;margin:0 4px"> LUFS <button>Speichern</button>
    </form>
    <button type="button" id="rn-all">Alle aus den Originalen neu angleichen</button>
    <span id="rn-status" class="hint"></span>
  </div>
  <table>
    <tr><th></th><th>Titel</th><th>Originaldatei</th><?php if ($EDS): ?><th>Fassung</th><th>Edition</th><?php endif; ?><th>Größe</th><th>Hochgeladen</th><th></th></tr>
    <?php foreach ($tracks as $logo => $t): ?>
    <tr>
      <?php $isSealed = $sealed($t); ?>
      <?php $hasO = !empty($t['orig_file']) && is_file(WM_ORIG . '/' . basename($t['orig_file'])); $oUrl = $hasO ? '?orig=' . rawurlencode((string)$logo) . '&k=' . hash_hmac('sha256', 'orig', $_SESSION['csrf']) : ''; ?>
      <td><button type="button" class="pl"<?php if ($hasO): ?> data-orig="<?= h($oUrl) ?>" data-oext="<?= h(strtolower(pathinfo((string)$t['orig_file'], PATHINFO_EXTENSION))) ?>"<?php endif; ?> data-src="?listen=<?= h(rawurlencode((string)$logo)) ?>&k=<?= h(hash_hmac('sha256', 'listen', $_SESSION['csrf'])) ?>" title="Anhören">▶</button></td>
      <td>
        <?php if ($isSealed): ?><?= h($t['title']) ?><?php else: ?>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="rename">
          <input type="hidden" name="id" value="<?= h((string)$logo) ?>">
          <input name="title" value="<?= h($t['title']) ?>" maxlength="200">
          <button>Ändern</button>
        </form>
        <?php endif; ?>
      </td>
      <td class="orig"><?= isset($t['orig']) ? h($t['orig']) : '<span class="hint">–</span>' ?><?php if (isset($t['lufs'])): ?><br><span class="hint" title="gemessene Lautheit beim Hochladen und Angleichung"><?= h(number_format((float)$t['lufs'], 1, ',', '')) ?> LUFS, <?= ((float)$t['gain'] >= 0 ? '+' : '') . h(number_format((float)$t['gain'], 1, ',', '')) ?> dB<?= isset($t['norm']) ? ' → ' . h(number_format((float)$t['norm'], 1, ',', '')) . ' LUFS' : '' ?><?= !$hasO ? ' · kein Original' : '' ?></span><?php endif; ?><?php if (!empty($t['orig_file'])): ?><br><a href="?orig=<?= h(rawurlencode((string)$logo)) ?>&k=<?= h(hash_hmac('sha256', 'orig', $_SESSION['csrf'])) ?>">Original herunterladen</a> <span class="hint"><?= fmt_bytes((int)($t['orig_size'] ?? 0)) ?></span><?php endif; ?></td>
      <?php if ($EDS): ?><td><?= h($t['version'] ?? '') ?></td>
      <td><?= h(isset($t['edition']) && $t['edition'] !== '' ? ($editions[$t['edition']]['name'] ?? '?') : '–') ?></td><?php endif; ?>
      <?php $sz = @filesize(WM_AUDIO . '/' . basename($t['file'])); ?>
      <td class="<?= $sz ? '' : 'err' ?>"><?= $sz ? fmt_bytes((int)$sz) : 'leer!' ?></td>
      <td><?= h($t['added']) ?></td>
      <td>
        <form method="post" class="inline" style="margin-bottom:4px">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="link_make">
          <input type="hidden" name="id" value="<?= h((string)$logo) ?>">
          <button>Link</button>
        </form>
        <?php if ($hasO && !$isSealed): ?><button type="button" class="rn" style="margin-bottom:4px" data-id="<?= h((string)$logo) ?>" data-orig="<?= h($oUrl) ?>" data-oext="<?= h(strtolower(pathinfo((string)$t['orig_file'], PATHINFO_EXTENSION))) ?>" data-title="<?= h($t['title']) ?>" title="Aus dem Original mit der eingestellten Ziel-Lautheit neu angleichen">Neu angleichen</button><?php endif; ?>
        <a class="lnkbtn" style="padding:4px 10px;margin-bottom:4px" href="?story=<?= h(rawurlencode((string)$logo)) ?>#story">Story</a>
        <?php if ($isSealed): ?><span class="hint">versiegelt</span><?php else: ?>
        <form method="post" class="inline" onsubmit="return confirm('„<?= h(addslashes($t['title'])) ?>“ endgültig löschen?')">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= h((string)$logo) ?>">
          <button class="del">Löschen</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <audio id="pl-a" preload="none"></audio>
  <div id="pl-bar" hidden>
    <div class="pl-top"><button type="button" id="pl-pp">❚❚</button><span id="pl-ti"></span><span id="pl-tm">0:00 / 0:00</span><button type="button" id="pl-ab" hidden title="An derselben Stelle zwischen Hör-Fassung (MP3, angeglichen) und Original umschalten">A · MP3</button><button type="button" id="pl-x" title="Schließen">✕</button></div>
    <canvas id="pl-w"></canvas>
  </div>
  <script>
  (() => {   // Abhören: Datei erst laden (Safari spielt sonst teils stumm), dann aus dem Speicher abspielen; Leiste mit Wellenform zum Spulen
    const a = document.getElementById('pl-a'); let cur = null, url = null, seq = 0;
    const bar = document.getElementById('pl-bar'), cv = document.getElementById('pl-w'), g = cv.getContext('2d');
    const pp = document.getElementById('pl-pp'), ti = document.getElementById('pl-ti'), tm = document.getElementById('pl-tm');
    let peaks = null, drag = false, raf = 0;
    const ab = document.getElementById('pl-ab'); let mode = 'A', urlB = null;
    const MIME = { wav: 'audio/wav', aif: 'audio/aiff', aiff: 'audio/aiff', aifc: 'audio/aiff', flac: 'audio/flac', m4a: 'audio/mp4', alac: 'audio/mp4', mp3: 'audio/mpeg', ogg: 'audio/ogg', opus: 'audio/ogg', caf: 'audio/x-caf' };
    const abLabel = () => { ab.textContent = mode === 'A' ? 'A · MP3' : 'B · Original'; ab.classList.toggle('on', mode === 'B'); };
    function swap(to, t, playing) {   // Quelle wechseln, an derselben Stelle weiter (Safari: erst laden, dann springen)
      mode = to; abLabel();
      a.preload = 'auto'; a.src = to === 'A' ? url : urlB; a.load();
      const go = () => { try { a.currentTime = Math.min(t, dur() || t); } catch (e) {} draw(); };
      if (a.readyState >= 1) go(); else a.addEventListener('loadedmetadata', go, { once: true });
      if (playing) a.play().catch(err => { if (err && err.name === 'NotAllowedError') { pp.textContent = '▶'; if (cur) cur.textContent = '▶'; ab.textContent = (to === 'A' ? 'A · MP3' : 'B · Original') + ' – ▶ drücken'; } });
    }
    a.addEventListener('error', () => {   // Original-Format kann der Browser nicht: zurück zur MP3
      if (mode !== 'B' || !url) return;
      const t = a.currentTime; alert('Dieses Original spielt der Browser nicht ab' + (/aif/.test(cur && cur.dataset.oext || '') ? ' (AIF geht nur in Safari)' : '') + '.');
      swap('A', t, true);
    });
    ab.addEventListener('click', async () => {   // A/B: gleiche Stelle, andere Datei
      if (!cur || !url || ab.disabled) return;
      if (mode === 'B') { swap('A', a.currentTime, !a.paused); return; }
      if (urlB) { swap('B', a.currentTime, !a.paused); return; }   // schon geladen: sofort, noch im Klick
      const my = seq, b = cur; ab.disabled = true; ab.textContent = 'lädt Original …';   // A läuft währenddessen weiter
      try {
        const r = await fetch(b.dataset.orig, { credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) throw new Error('Original nicht abrufbar (' + r.status + ')');
        const bl = await r.blob(); if (my !== seq) return;
        urlB = URL.createObjectURL(new Blob([bl], { type: MIME[b.dataset.oext] || '' }));
        swap('B', a.currentTime, !a.paused);
      } catch (e) { if (my === seq) { abLabel(); alert('Umschalten ging nicht: ' + e.message); } }
      finally { if (my === seq) ab.disabled = false; }
    });
    try { if (navigator.audioSession) navigator.audioSession.type = 'playback'; } catch (e) {}
    const fmt = s => { s = Math.max(0, Math.floor(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
    const dur = () => (isFinite(a.duration) && a.duration > 0) ? a.duration : 0;
    function draw() {
      const dpr = window.devicePixelRatio || 1, w = cv.clientWidth, h = cv.clientHeight;
      if (cv.width !== Math.round(w * dpr) || cv.height !== Math.round(h * dpr)) { cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr); }
      g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, w, h);
      const d = dur(), x = d ? a.currentTime / d * w : 0;
      if (peaks) {
        const n = peaks.length, bw = w / n, mid = h / 2;
        for (let i = 0; i < n; i++) { const px = i * bw, ph = Math.max(1, peaks[i] * (h - 4)); g.fillStyle = px < x ? '#eee' : '#555'; g.fillRect(px, mid - ph / 2, Math.max(1, bw - 1), ph); }
      } else { g.fillStyle = '#333'; g.fillRect(0, h / 2 - 2, w, 4); g.fillStyle = '#eee'; g.fillRect(0, h / 2 - 2, x, 4); }
      g.fillStyle = '#fff'; g.fillRect(Math.min(w - 2, x), 0, 2, h);
      tm.textContent = fmt(a.currentTime) + ' / ' + fmt(d);
    }
    const loop = () => { draw(); raf = a.paused ? 0 : requestAnimationFrame(loop); };
    const kick = () => { if (!raf) raf = requestAnimationFrame(loop); };
    async function wave(blob, my) {   // Wellenform berechnen, ohne die Wiedergabe zu stören
      try {
        const ab = await blob.arrayBuffer();
        const OC = window.OfflineAudioContext || window.webkitOfflineAudioContext;
        const c = new OC(1, 44100, 44100);
        const buf = await new Promise((ok, no) => { const p = c.decodeAudioData(ab, ok, no); if (p && p.then) p.then(ok, no); });
        if (my !== seq) return;
        const n = Math.max(200, Math.min(1200, Math.floor(cv.clientWidth / 3))), chs = [];
        for (let k = 0; k < buf.numberOfChannels; k++) chs.push(buf.getChannelData(k));
        const len = chs[0].length, step = Math.max(1, Math.floor(len / n)), out = new Float32Array(n); let mx = 0;
        for (let i = 0; i < n; i++) { let m = 0; const e = Math.min(len, (i + 1) * step); for (const ch of chs) for (let j = i * step; j < e; j += 4) { const v = Math.abs(ch[j]); if (v > m) m = v; } out[i] = m; if (m > mx) mx = m; }
        for (let i = 0; i < n; i++) out[i] = out[i] > 0 ? Math.max(0, 1 + 20 * Math.log10(out[i]) / 48) : 0;   // Höhe in dB (0 dB oben, −48 dB unten), nicht gestreckt: Pegel bleiben vergleichbar
        peaks = out; draw();
      } catch (e) {}
    }
    function seek(ev) { const d = dur(); if (!d) return; const r = cv.getBoundingClientRect(); a.currentTime = Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)) * d; draw(); }
    cv.addEventListener('pointerdown', e => { drag = true; try { cv.setPointerCapture(e.pointerId); } catch (_) {} seek(e); });
    cv.addEventListener('pointermove', e => { if (drag) seek(e); });
    ['pointerup', 'pointercancel'].forEach(t => cv.addEventListener(t, () => { drag = false; }));
    const done = () => { if (cur) cur.textContent = '▶'; cur = null; pp.textContent = '▶'; };
    pp.addEventListener('click', () => { if (!url) return; if (a.paused) { a.play(); } else { a.pause(); } });
    document.getElementById('pl-x').addEventListener('click', () => { a.pause(); done(); bar.hidden = true; });
    a.addEventListener('play', () => { if (a.src.startsWith('blob:')) { pp.textContent = '❚❚'; if (cur) cur.textContent = '❚❚'; if (!ab.disabled) abLabel(); } kick(); });
    a.addEventListener('pause', () => { if (a.src.startsWith('blob:')) { pp.textContent = '▶'; if (cur) cur.textContent = '▶'; } draw(); });
    a.addEventListener('loadedmetadata', draw);
    a.addEventListener('seeked', draw);
    window.addEventListener('resize', () => { if (!bar.hidden) draw(); });
    document.querySelectorAll('button.pl').forEach(b => b.addEventListener('click', async () => {
      if (cur === b && url) { if (a.paused) a.play(); else a.pause(); return; }
      a.pause(); if (cur) cur.textContent = '▶';
      cur = b; const my = ++seq; b.textContent = '…';
      const row = b.closest('tr'), inp = row && row.querySelector('input[name=title]');
      ti.textContent = inp ? inp.value : (row && row.children[1] ? row.children[1].textContent.trim() : '');
      peaks = null; bar.hidden = false; tm.textContent = 'lädt …'; draw();
      mode = 'A'; if (urlB) { URL.revokeObjectURL(urlB); urlB = null; } ab.hidden = !b.dataset.orig; ab.disabled = false; abLabel();
      a.src = 'js/silence.mp3'; a.play().catch(() => {});   // Ton noch innerhalb des Klicks freigeben
      try {
        const r = await fetch(b.dataset.src, { credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) throw new Error('Server antwortet ' + r.status + (r.status === 403 ? ' (Seite neu laden)' : ''));
        const blob = await r.blob(); if (my !== seq) return;
        if (url) URL.revokeObjectURL(url); url = URL.createObjectURL(new Blob([blob], { type: 'audio/mpeg' }));
        a.src = url; await a.play();
        wave(blob, my);
      } catch (e) { if (my !== seq) return; b.textContent = '▶'; cur = null; url = null; bar.hidden = true; alert('Abspielen ging nicht: ' + e.message); }
    }));
    a.addEventListener('ended', () => { if (a.src.startsWith('blob:')) { done(); draw(); } });
  })();
  </script>
</section>
<script src="js/lame.min.js"></script>
<script src="js/lufs.js"></script>
<script>
(() => {
  const CSRF = <?= json_encode($_SESSION['csrf']) ?>;
  const CHUNK = 1024 * 1024;            // 1 MB pro Teil
  const KBPS = 320;
  const form = document.getElementById('up'), btn = document.getElementById('u-btn');
  const status = document.getElementById('u-status'), bar = document.getElementById('u-bar'), fill = document.getElementById('u-fill');
  let sayEl = null;   // zusätzliche Anzeige, z. B. beim Neu-Angleichen
  const say = (t, p) => { if (sayEl) sayEl.textContent = t + (p != null && !/%/.test(t) ? ' ' + Math.round(p * 100) + ' %' : ''); status.textContent = t; bar.style.display = p == null ? 'none' : 'block'; if (p != null) fill.style.width = (p * 100).toFixed(1) + '%'; };
  const tick = () => new Promise(r => setTimeout(r, 0));

  const NORM_TARGET = <?= json_encode($NT) ?>, NORM_CEIL = -1;
  async function toMp3(file, norm, isMp3) {
    say('Lese Datei …', 0);
    const buf = await file.arrayBuffer();
    const Ctx = window.AudioContext || window.webkitAudioContext;
    const ctx = new Ctx();
    let audio;
    try { audio = await ctx.decodeAudioData(buf); }
    catch (e) { throw new Error('Dieses Format kann der Browser nicht lesen. In Safari versuchen oder vorher als WAV/MP3 exportieren.'); }
    finally { ctx.close && ctx.close(); }
    const rate = 44100, ch = Math.min(2, audio.numberOfChannels);
    if (audio.sampleRate !== rate || audio.numberOfChannels > 2) {
      say('Passe Abtastrate an …', 0);
      const off = new OfflineAudioContext(ch, Math.ceil(audio.duration * rate), rate);
      const src = off.createBufferSource(); src.buffer = audio; src.connect(off.destination); src.start();
      audio = await off.startRendering();
    }
    const L = audio.getChannelData(0), R = ch > 1 ? audio.getChannelData(1) : null;
    let gain = 1, info = null;
    if (norm) {
      say('Messe Lautheit …', 0); await tick();
      const m = wmLufs(R ? [L, R] : [L], rate), gdb = wmNormGain(m, NORM_TARGET, NORM_CEIL);
      info = { lufs: m.lufs, gain: gdb };
      if (isMp3 && Math.abs(gdb) < 0.5) return { blob: file, samples: 0, info };   // passt schon: Original-MP3 behalten
      gain = Math.pow(10, gdb / 20);
    } else if (isMp3) return { blob: file, samples: 0, info };
    const enc = new lamejs.Mp3Encoder(ch, rate, KBPS);
    const toI16 = (f, a, b) => { const o = new Int16Array(b - a); for (let i = a; i < b; i++) { const s = Math.max(-1, Math.min(1, f[i] * gain)); o[i - a] = s < 0 ? s * 0x8000 : s * 0x7FFF; } return o; };
    const parts = [], step = 1152, n = L.length;
    for (let i = 0, k = 0; i < n; i += step, k++) {
      const e = Math.min(n, i + step);
      const out = R ? enc.encodeBuffer(toI16(L, i, e), toI16(R, i, e)) : enc.encodeBuffer(toI16(L, i, e));
      if (out.length) parts.push(new Uint8Array(out));
      if (k % 400 === 0) { say('Wandle in MP3 um …', i / n); await tick(); }
    }
    const end = enc.flush(); if (end.length) parts.push(new Uint8Array(end));
    return { blob: new Blob(parts, { type: 'audio/mpeg' }), samples: n, info };
  }

  async function send(blob, title, samples, orig, info, replace) {
    const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
    const total = Math.max(1, Math.ceil(blob.size / CHUNK));
    for (let i = 0; i < total; i++) {
      const fd = new FormData();
      fd.append('csrf', CSRF); fd.append('action', 'chunk'); fd.append('upload_id', id);
      fd.append('index', i); fd.append('total', total);
      if (i === total - 1) { if (replace) { fd.append('replace', replace); fd.append('target', NORM_TARGET); } fd.append('title', title); fd.append('orig', orig || ''); fd.append('edition', document.getElementById('u-edition').value); if (samples) fd.append('samples', samples); if (info) { fd.append('lufs', info.lufs.toFixed(2)); fd.append('gain', info.gain.toFixed(2)); } }
      fd.append('blob', blob.slice(i * CHUNK, (i + 1) * CHUNK), 'teil.bin');
      let res;
      for (let attempt = 0; attempt < 3; attempt++) {
        try {
          const r = await fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' });
          res = await r.text();
          break;
        } catch (e) { if (attempt === 2) throw new Error('Verbindung abgebrochen bei Teil ' + (i + 1) + ' von ' + total + '.'); await new Promise(r => setTimeout(r, 1500)); }
      }
      try { res = JSON.parse(res); } catch (e) { throw new Error('Anmeldung abgelaufen. Bitte Seite neu laden und neu anmelden.'); }
      if (!res.ok) throw new Error(res.error || 'Unbekannter Fehler.');
      say('Lade hoch … ' + Math.round((i + 1) / total * 100) + ' %', (i + 1) / total);
      if (res.done) return res.id;
    }
  }

  async function sendOrig(file, tid) {
    const total = Math.max(1, Math.ceil(file.size / CHUNK)), ext = (file.name.split('.').pop() || 'bin').toLowerCase();
    for (let i = 0; i < total; i++) {
      const fd = new FormData();
      fd.append('csrf', CSRF); fd.append('action', 'orig_chunk'); fd.append('track', tid); fd.append('ext', ext);
      fd.append('index', i); fd.append('total', total);
      fd.append('blob', file.slice(i * CHUNK, (i + 1) * CHUNK), 'teil.bin');
      let res;
      for (let attempt = 0; attempt < 3; attempt++) {
        try { res = await (await fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' })).text(); break; }
        catch (e) { if (attempt === 2) throw new Error('Original: Verbindung abgebrochen bei Teil ' + (i + 1) + ' von ' + total + '. Der Track selbst ist da.'); await new Promise(r => setTimeout(r, 1500)); }
      }
      try { res = JSON.parse(res); } catch (e) { throw new Error('Anmeldung abgelaufen beim Original. Der Track selbst ist da.'); }
      if (!res.ok) throw new Error(res.error || 'Fehler beim Original.');
      say('Archiviere Original … ' + Math.round((i + 1) / total * 100) + ' %', (i + 1) / total);
    }
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const file = document.getElementById('u-file').files[0];
    const title = document.getElementById('u-title').value.trim();
    if (!file || !title) return;
    btn.disabled = true;
    try {
      const isMp3 = /\.mp3$/i.test(file.name) || file.type === 'audio/mpeg';
      const norm = document.getElementById('u-norm').checked;
      const r = (isMp3 && !norm) ? { blob: file, samples: 0, info: null } : await toMp3(file, norm, isMp3);
      const tid = await send(r.blob, title, r.samples, file.name, r.info);
      if (tid && r.blob !== file) await sendOrig(file, tid);   // Original unverändert ins Archiv (nur wenn es nicht schon die hochgeladene Datei ist)
      say('Fertig.', 1);
      location.href = 'admin.php';
    } catch (err) {
      say('Fehler: ' + err.message, null);
      status.className = 'err';
      btn.disabled = false;
    }
  });

  async function renorm(b) {   // Original vom Server holen, neu messen, neu umwandeln, Hör-Fassung ersetzen
    const r0 = await fetch(b.dataset.orig, { credentials: 'same-origin', cache: 'no-store' });
    if (!r0.ok) throw new Error('Original nicht abrufbar (' + r0.status + ')');
    const blob = await r0.blob(), isMp3 = b.dataset.oext === 'mp3';
    const r = await toMp3(blob, true, isMp3);
    await send(r.blob, b.dataset.title || 'x', r.samples, '', r.info, b.dataset.id);
    return r.info;
  }
  const rnStatus = document.getElementById('rn-status');
  document.querySelectorAll('button.rn').forEach(b => b.addEventListener('click', async () => {
    if (!confirm('„' + b.dataset.title + '“ aus dem Original auf ' + String(NORM_TARGET).replace('.', ',') + ' LUFS neu angleichen?')) return;
    b.disabled = true; sayEl = b;
    try { await renorm(b); sayEl = null; location.href = 'admin.php'; }
    catch (e) { sayEl = null; b.disabled = false; b.textContent = 'Neu angleichen'; alert('Neu angleichen ging nicht: ' + e.message); }
  }));
  const all = document.getElementById('rn-all');
  if (all) all.addEventListener('click', async () => {
    const list = [...document.querySelectorAll('button.rn')];
    if (!list.length) { rnStatus.textContent = 'Kein Track mit Original auf dem Server.'; return; }
    if (!confirm(list.length + ' Tracks aus den Originalen auf ' + String(NORM_TARGET).replace('.', ',') + ' LUFS neu angleichen? Das dauert, Seite offen lassen.')) return;
    all.disabled = true; const fails = [];
    for (let i = 0; i < list.length; i++) {
      const b = list[i], pre = (i + 1) + '/' + list.length + ' „' + b.dataset.title + '“: ';
      sayEl = { set textContent(t) { rnStatus.textContent = pre + t; } };
      try { await renorm(b); } catch (e) { fails.push(b.dataset.title + ': ' + e.message); }
    }
    sayEl = null;
    rnStatus.textContent = 'Fertig. ' + (list.length - fails.length) + ' neu angeglichen' + (fails.length ? ', ' + fails.length + ' nicht: ' + fails.join(' · ') : '.');
    all.disabled = false;
    if (!fails.length) setTimeout(() => location.href = 'admin.php', 1500);
  });
})();
</script>
<?php $links = wm_load_json(WM_LINKS); $allT = wm_tracks(); $newl = $_SESSION['newlink'] ?? ''; unset($_SESSION['newlink']); ?>
<?php $lk = (string)(wm_config()['list_key'] ?? ''); $lu = 'https://' . preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/liste.php?k=' . $lk; ?>
<section id="liste">
  <h2>Lese-Link für Claude</h2>
  <p class="hint" style="margin:0 0 8px">Zeigt nur die Trackliste (Titel, Datei, LUFS, Original vorhanden), ändern kann man darüber nichts. Link an Claude geben, danach abschalten oder neu erzeugen.</p>
  <?php if ($lk !== ''): ?><input class="lk" readonly value="<?= h($lu) ?>" style="max-width:520px;color:#8c8" onclick="this.select()"><?php endif; ?>
  <form method="post" class="inline">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <button name="action" value="listkey_make"><?= $lk !== '' ? 'Neu erzeugen' : 'Lese-Link erzeugen' ?></button>
    <?php if ($lk !== ''): ?><button name="action" value="listkey_off" class="del">Abschalten</button><?php endif; ?>
  </form>
</section>
<section id="links">
  <h2>Verschickte Links</h2>
  <p class="hint" style="margin:0 0 8px">Wer einen solchen Link öffnet, hört beim ersten Tippen genau diesen Track. Danach läuft alles normal weiter. Neue Links machst du oben in der Liste mit dem Knopf „Link“.</p>
  <?php if (!$links): ?><p class="hint">Noch keine.</p><?php else: ?>
  <table>
    <tr><th>Track</th><th>Link</th><th>geöffnet</th><th>erstellt</th><th></th></tr>
    <?php foreach (array_reverse($links, true) as $c => $l): $u = 'https://' . preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/?s=' . $c; ?>
    <tr style="<?= !empty($l['revoked']) ? 'opacity:.45' : '' ?><?= $c === $newl ? ';outline:1px solid #8c8' : '' ?>">
      <td><?= h(isset($allT[$l['id']]) ? wm_full_title($allT[$l['id']]) : '(gelöscht)') ?></td>
      <td><?php if (empty($l['revoked'])): ?><input class="lk" readonly value="<?= h($u) ?>" style="max-width:260px;margin:0;color:#8c8"><?php else: ?><span class="hint">zurückgezogen</span><?php endif; ?></td>
      <td><?= (int)($l['opens'] ?? 0) ?>×</td>
      <td class="hint"><?= h($l['created'] ?? '') ?></td>
      <td><?php if (empty($l['revoked'])): ?>
        <button type="button" class="cp">Kopieren</button>
        <form method="post" class="inline" style="display:inline-flex" onsubmit="return confirm('Link zurückziehen? Er führt dann nur noch ins normale Karussell.')">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="link_revoke"><input type="hidden" name="code" value="<?= h((string)$c) ?>">
          <button class="del">Zurückziehen</button>
        </form><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <script>
  document.querySelectorAll('#links .cp').forEach(b => b.addEventListener('click', () => {
    const i = b.closest('tr').querySelector('.lk'); i.select();
    (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).then(() => b.textContent = 'Kopiert', () => { document.execCommand('copy'); b.textContent = 'Kopiert'; });
  }));
  <?php if ($newl): ?>document.getElementById('links').scrollIntoView();<?php endif; ?>
  </script>
  <?php endif; ?>
</section>

<section>
  <h2>Kampagnen-Link</h2>
  <p class="hint" style="margin:0 0 8px">Für jeden Post, jede Story, jeden Flyer einen eigenen Link. In der Auswertung siehst du dann, was Besucher gebracht hat.</p>
  <input id="k-name" placeholder="z. B. insta-story-dez" maxlength="40" style="max-width:300px">
  <input id="k-link" readonly style="max-width:420px;margin-top:6px;color:#8c8">
  <button id="k-copy" type="button" style="margin-top:6px">Link kopieren</button>
  <script>
  (() => {
    const n = document.getElementById('k-name'), l = document.getElementById('k-link'), c = document.getElementById('k-copy');
    const base = location.origin + '/';
    const upd = () => { const k = n.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40); l.value = k ? base + '?k=' + k : base; c.textContent = 'Link kopieren'; };
    n.addEventListener('input', upd); upd();
    c.addEventListener('click', () => { l.select(); (navigator.clipboard ? navigator.clipboard.writeText(l.value) : Promise.reject()).then(() => c.textContent = 'Kopiert', () => { document.execCommand('copy'); c.textContent = 'Kopiert'; }); });
  })();
  </script>
</section>

<section>
  <h2>Sicherung</h2>
  <p class="hint" style="margin:0 0 8px">Lädt deine Musik und alle Listen (Titel, Editionen, Exemplare, Auswertung) als ZIP herunter. Ab und zu machen und in die Dropbox legen.</p>
  <a class="lnkbtn" href="?sicherung=<?= h(hash_hmac('sha256', 'backup', $_SESSION['csrf'])) ?>">Nur Abspiel-Dateien</a>
  <a class="lnkbtn" style="margin-left:8px" href="?sicherung=<?= h(hash_hmac('sha256', 'backup', $_SESSION['csrf'])) ?>&orig=1">Mit Originalen (groß)</a>
</section>

<?php require_once __DIR__ . '/wm/stats.php'; wm_stats_section(); ?>
<?php wm_update_section(); ?>
<?php page_foot();

function page_head(string $title): void { ?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= h($title) ?> · Wrong Moon</title>
<style>
  body{margin:0;padding:24px;background:#111;color:#eee;font:15px/1.5 -apple-system,system-ui,sans-serif;max-width:900px}
  header{display:flex;justify-content:space-between;align-items:baseline}
  a{color:#aaa}
  h1{font-size:20px;letter-spacing:.08em;text-transform:uppercase}
  h2{font-size:15px;color:#aaa;font-weight:500;margin-top:32px}
  label{display:block;margin:10px 0;color:#aaa;font-size:13px}
  input{display:block;margin-top:4px;padding:8px;background:#222;border:1px solid #444;color:#eee;font:inherit;width:100%;max-width:420px;box-sizing:border-box}
  input[type=file]{padding:6px}
  button{padding:8px 16px;background:#eee;color:#111;border:0;font:inherit;cursor:pointer}
  button:disabled{opacity:.5}
  button.del{background:#522;color:#eee}
  table{border-collapse:collapse;width:100%}
  td,th{padding:6px 8px;border-bottom:1px solid #2a2a2a;text-align:left;vertical-align:middle}
  th{color:#777;font-weight:500;font-size:12px}
  td img{display:block;background:#000}
  form.inline{display:flex;gap:6px;margin:0}
  form.inline input{margin:0;padding:5px}
  form.inline button{padding:5px 10px}
  #u-bar{display:none;height:4px;background:#333;max-width:420px;margin-top:8px}#u-fill{height:100%;width:0;background:#eee}
  .ed{border:1px solid #2a2a2a;padding:12px 14px;margin:10px 0}
  .ed-head{display:flex;gap:12px;align-items:baseline;flex-wrap:wrap}
  .tag{font-size:11px;padding:1px 7px;border:1px solid #555;text-transform:uppercase;letter-spacing:.08em}
  .tag.published{border-color:#8c8;color:#8c8}
  .ed-tracks{margin:8px 0;padding-left:22px;color:#bbb}
  .ed-actions{display:flex;gap:14px;flex-wrap:wrap;align-items:center}
  .claims{margin-top:10px;font-size:13px}
  .newed{border:1px dashed #333;padding:10px 14px;margin-top:14px}
  select{display:block;margin-top:4px;padding:8px;background:#222;border:1px solid #444;color:#eee;font:inherit;max-width:420px;width:100%}
  .artist{margin:0 0 10px;align-items:center;flex-wrap:wrap}
  button.on{background:#8c8}
  td.orig{font-size:12px;color:#aaa;word-break:break-all;max-width:200px}
  button.pl{padding:4px 10px;min-width:38px}
  .rn-box{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 12px}
  button.rn{padding:4px 10px}
  #pl-bar{position:fixed;left:0;right:0;bottom:0;background:#181818;border-top:1px solid #333;padding:10px 24px calc(12px + env(safe-area-inset-bottom));z-index:50}
  #pl-bar[hidden]{display:none}
  .pl-top{display:flex;gap:12px;align-items:center;max-width:900px;margin-bottom:6px}
  #pl-ti{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  #pl-tm{font-variant-numeric:tabular-nums;color:#aaa;font-size:13px}
  #pl-pp,#pl-x,#pl-ab{padding:4px 10px;min-width:38px}
  #pl-ab.on{background:#8c8}
  #pl-w{display:block;width:100%;max-width:900px;height:64px;cursor:pointer;touch-action:none}
  body{padding-bottom:140px}
  .lnkbtn{display:inline-block;padding:8px 16px;background:#eee;color:#111;text-decoration:none}
  .ok{color:#8c8}.err{color:#e77}.hint{color:#666;font-size:12px;margin-left:10px}
</style></head><body>
<?php }
function page_foot(): void { echo '</body></html>'; }
function fmt_bytes(int $b): string {
    if ($b < 0) return 'nicht vorhanden';
    if ($b < 1024) return $b . ' Byte';
    if ($b < 1048576) return round($b / 1024) . ' KB';
    if ($b < 1073741824) return number_format($b / 1048576, 1, ',', '.') . ' MB';
    return number_format($b / 1073741824, 1, ',', '.') . ' GB';
}
