<?php
// Wrong Moon · App fürs iPhone: beide Seiten von einem Ort aus steuern
require __DIR__ . '/wm/lib.php';
wm_init();
require __DIR__ . '/wm/update.php';
require_once __DIR__ . '/wm/stats.php';
require __DIR__ . '/wm/remote.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$cfg = wm_config();
$err = '';

if (empty($_SESSION['wm_admin']) && wm_remember_ok()) { session_regenerate_id(true); $_SESSION['wm_admin'] = true; }

if (($_GET['logout'] ?? '') === '1') { wm_remember_forget(); $_SESSION = []; session_destroy(); header('Location: app.php'); exit; }

if (empty($_SESSION['wm_admin']) && $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    usleep(400000);
    $lf = WM_DATA . '/login.json';
    $lk = substr(hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''), $cfg['secret']), 0, 16);
    $lg = wm_load_json($lf);
    $tries = $lg[$lk] ?? ['n' => 0, 't' => time(), 'until' => 0];
    if (($tries['until'] ?? 0) > time()) $err = 'Zu viele Fehlversuche. Bitte später nochmal.';
    elseif (!empty($cfg['password_hash']) && password_verify((string)($_POST['pw'] ?? ''), $cfg['password_hash'])) {
        unset($lg[$lk]); wm_save_json($lf, $lg);
        session_regenerate_id(true); $_SESSION['wm_admin'] = true;
        wm_mark_artist(); wm_remember_issue();
        header('Location: app.php'); exit;
    } else {
        $tries['n'] = (($tries['t'] ?? 0) > time() - 900 ? (int)$tries['n'] : 0) + 1; $tries['t'] = time();
        if ($tries['n'] >= 5) { $tries['until'] = time() + 900; $tries['n'] = 0; }
        $lg[$lk] = $tries; wm_save_json($lf, $lg);
        $err = 'Falsches Passwort.';
    }
}

// ---------- Schnittstelle für die App (nur angemeldet) ----------
if (isset($_GET['do'])) {
    header('Content-Type: application/json; charset=utf-8');
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    if (empty($_SESSION['wm_admin'])) { echo json_encode(['ok' => false, 'login' => true, 'error' => 'Bitte neu anmelden.']); exit; }
    if (!hash_equals($_SESSION['csrf'], (string)($in['csrf'] ?? ''))) { echo json_encode(['ok' => false, 'error' => 'Bitte App neu laden.']); exit; }
    @set_time_limit(300);
    $do = (string)$_GET['do'];
    if ($do === 'pair_new') {
        $c = wm_config(); $c['pair_key'] = bin2hex(random_bytes(20)); wm_save_json(WM_CONFIG, $c);
        echo json_encode(['ok' => true, 'key' => $c['pair_key']]); exit;
    }
    if ($do === 'pair_set') {
        $k = trim((string)($in['key'] ?? ''));
        if (!preg_match('/^[a-f0-9]{40}$/', $k)) { echo json_encode(['ok' => false, 'error' => 'Das ist kein gültiger Schlüssel (40 Zeichen).']); exit; }
        $c = wm_config(); $c['pair_key'] = $k; wm_save_json(WM_CONFIG, $c);
        $r = wm_remote_call('status');
        echo json_encode(['ok' => true, 'test' => $r], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($do === 'brand') {   // Hauptlogo: hier speichern und an die Partnerseite geben
        $files = ['icon180' => (string)($in['icon180'] ?? ''), 'icon32' => (string)($in['icon32'] ?? ''), 'og' => (string)($in['og'] ?? '')];
        $r = wm_brand_save($files);
        $msg = '.' . WM_SITE . ': ' . ($r['ok'] ? 'übernommen' : $r['error']);
        if ($r['ok'] && wm_pair_key() !== '') { $p = wm_remote_call('brand_set', $files); $msg .= "\n." . wm_partner_site() . ': ' . ($p['ok'] ? 'übernommen' : ($p['error'] ?? '?')); }
        echo json_encode(['ok' => $r['ok'], 'msg' => $msg, 'icon' => wm_brand_url('icon180')], JSON_UNESCAPED_UNICODE); exit;
    }
    $site = (string)($in['site'] ?? WM_SITE);
    $action = (string)($in['action'] ?? '');
    if (!in_array($action, ['status', 'gh_check', 'gh_pull', 'tracks', 'link'], true)) { echo json_encode(['ok' => false, 'error' => 'Unbekannt.']); exit; }
    $r = $site === WM_SITE ? wm_act($action, (array)($in['args'] ?? [])) : wm_remote_call($action, (array)($in['args'] ?? []));
    echo json_encode($r + ['site' => $site], JSON_UNESCAPED_UNICODE); exit;
}

$logged = !empty($_SESSION['wm_admin']);
$paired = wm_pair_key() !== '';
?><!DOCTYPE html>
<html lang="de"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Wrong Moon">
<meta name="theme-color" content="#000000">
<link rel="manifest" href="app.webmanifest">
<?php $ic = wm_brand_url('icon180') ?: 'frames/000.png'; ?>
<link rel="apple-touch-icon" href="<?= h($ic) ?>">
<link rel="icon" href="<?= h($ic) ?>">
<title>Wrong Moon</title>
<style>
  :root{color-scheme:dark}
  *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
  body{margin:0;background:#000;color:#eee;font:16px/1.45 -apple-system,system-ui,sans-serif;padding:calc(env(safe-area-inset-top) + 14px) 16px calc(env(safe-area-inset-bottom) + 30px)}
  h1{font-size:15px;letter-spacing:.18em;text-transform:uppercase;font-weight:500;margin:4px 0 16px;display:flex;justify-content:space-between;align-items:baseline}
  h1 a{font-size:12px;letter-spacing:0;text-transform:none;color:#777;text-decoration:none}
  h2{font-size:12px;color:#888;font-weight:500;letter-spacing:.12em;text-transform:uppercase;margin:26px 0 10px}
  .cards{display:grid;grid-template-columns:1fr 1fr;gap:10px}
  .card{background:#111;border:1px solid #222;border-radius:12px;padding:12px}
  .card b{display:block;font-size:13px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:6px}
  .card .row{display:flex;justify-content:space-between;font-size:13px;color:#aaa;margin:2px 0}
  .card .row span:last-child{color:#eee}
  .card .new{color:#9d9 !important}
  .card a{font-size:12px;color:#777;display:inline-block;margin-top:6px}
  button,.btn{display:block;width:100%;padding:13px;border:0;border-radius:10px;background:#eee;color:#000;font:inherit;font-weight:600;margin-top:10px;text-align:center;text-decoration:none}
  .ghost{background:#1b1b1b !important;color:#eee;border:1px solid #333;font-weight:500}
  button:disabled{opacity:.45}
  .msg{background:#0f1a0f;border:1px solid #2c4a2c;border-radius:10px;padding:10px 12px;font-size:14px;margin-top:12px;display:none;white-space:pre-line}
  .msg.err{background:#1d0f0f;border-color:#4a2c2c}
  .seg{display:flex;background:#151515;border-radius:10px;padding:3px;gap:3px}
  .seg button{margin:0;padding:8px;background:transparent;color:#aaa;font-weight:500}
  .seg button.on{background:#333;color:#fff}
  ul{list-style:none;padding:0;margin:10px 0 0}
  li{border-bottom:1px solid #1c1c1c;padding:10px 0;display:flex;gap:8px;align-items:center}
  li .t{flex:1;min-width:0}
  li .t small{display:block;color:#666;font-size:12px}
  li button,li a.btn{width:auto;margin:0;padding:8px 12px;font-size:14px;border-radius:8px}
  input{width:100%;padding:12px;border-radius:10px;border:1px solid #333;background:#111;color:#eee;font:inherit;margin-top:8px}
  .key{font:13px ui-monospace,monospace;word-break:break-all;background:#111;border:1px solid #333;border-radius:8px;padding:10px;margin-top:8px;user-select:all;-webkit-user-select:all}
  p.hint{color:#777;font-size:13px;margin:6px 0}
</style></head><body>
<?php if (!$logged): ?>
  <h1>Wrong Moon</h1>
  <?php if ($err) echo '<div class="msg err" style="display:block">' . h($err) . '</div>'; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <input type="password" name="pw" placeholder="Passwort" autocomplete="current-password" required autofocus>
    <button>Anmelden</button>
    <p class="hint">Bleibt 90 Tage angemeldet.</p>
  </form>
<?php else: ?>
  <h1>Wrong Moon <a href="?logout=1">Abmelden</a></h1>

  <div class="cards">
    <div class="card" id="c-world"><b>.world</b><div class="rows">…</div><a href="https://wrongmoon.world/admin.php">Admin öffnen</a></div>
    <div class="card" id="c-net"><b>.net</b><div class="rows">…</div><a href="https://wrongmoon.net/admin.php">Admin öffnen</a></div>
  </div>
  <button id="b-check" class="ghost">Nach Update schauen</button>
  <button id="b-pull">Beide aktualisieren</button>
  <div class="msg" id="m-upd"></div>

  <h2>Tracks</h2>
  <div class="seg"><button data-s="world">.world</button><button data-s="net">.net</button></div>
  <div class="msg" id="m-tr"></div>
  <ul id="tracks"></ul>

  <h2>Hauptlogo</h2>
  <p class="hint">App-Icon, Browser-Symbol und Vorschaubild beim Teilen der Seite. Gilt für beide Seiten.</p>
  <div style="display:flex;gap:12px;align-items:center">
    <img id="lg-prev" src="<?= h($ic) ?>" alt="" style="width:64px;height:64px;border-radius:14px;background:#111;border:1px solid #333">
    <input type="file" id="lg-file" accept="image/*" style="margin:0">
  </div>
  <button class="ghost" id="b-logo">Logo übernehmen</button>
  <div class="msg" id="m-logo"></div>
  <canvas id="lg-c" style="display:none"></canvas>

  <h2>Kopplung</h2>
  <div id="pair">
    <p class="hint" id="pair-state"><?= $paired ? 'Gekoppelt mit wrongmoon.' . h(wm_partner_site()) . '.' : 'Noch nicht gekoppelt: Die App sieht nur wrongmoon.' . h(WM_SITE) . '.' ?></p>
    <button class="ghost" id="b-pnew">Neuen Schlüssel hier erzeugen</button>
    <div class="key" id="pkey" style="display:none"></div>
    <input id="pin" placeholder="Schlüssel der anderen Seite einfügen" autocomplete="off" autocapitalize="off" spellcheck="false">
    <button class="ghost" id="b-pset">Schlüssel übernehmen und testen</button>
    <div class="msg" id="m-pair"></div>
  </div>

<script>
(() => {
  const CSRF = <?= json_encode($_SESSION['csrf']) ?>, HERE = <?= json_encode(WM_SITE) ?>, OTHER = HERE === 'net' ? 'world' : 'net';
  const $ = id => document.getElementById(id);
  const call = async (q, data) => {
    const r = await fetch('app.php?do=' + q, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({ csrf: CSRF }, data || {})) });
    const j = await r.json(); if (j.login) location.reload(); return j;
  };
  const act = (site, action, args) => call('act', { site, action, args });
  const say = (el, t, bad) => { el.textContent = t; el.className = 'msg' + (bad ? ' err' : ''); el.style.display = t ? 'block' : 'none'; };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  function card(site, r) {
    const el = $('c-' + site).querySelector('.rows');
    if (r.version === undefined) { el.innerHTML = '<div class="row"><span>' + esc(r.error || r.msg || 'nicht erreichbar') + '</span></div>'; return; }
    const neu = r.gh && r.gh !== r.version;
    el.innerHTML =
      '<div class="row"><span>Version</span><span>' + esc(r.version || '–') + '</span></div>' +
      '<div class="row"><span>GitHub</span><span class="' + (neu ? 'new' : '') + '">' + esc(r.gh || '?') + (neu ? ' neu' : '') + '</span></div>' +
      '<div class="row"><span>Besucher heute</span><span>' + r.visitors + '</span></div>' +
      '<div class="row"><span>Gespielt heute</span><span>' + r.plays + '</span></div>' +
      '<div class="row"><span>Tracks</span><span>' + r.tracks + '</span></div>' +
      (r.free ? '<div class="row"><span>Speicher frei</span><span>' + (r.free / 1073741824).toFixed(1).replace('.', ',') + ' GB</span></div>' : '');
  }
  const both = action => Promise.all([HERE, OTHER].map(s => act(s, action).catch(e => ({ ok: false, error: 'Verbindung weg' })).then(r => { card(s, r); return [s, r]; })));

  async function run(btn, action, label) {
    const old = btn.textContent; btn.disabled = true; btn.textContent = label;
    const res = await both(action);
    say($('m-upd'), res.map(([s, r]) => '.' + s + ': ' + (r.msg || r.error || 'ok')).join('\n'), res.some(([, r]) => !r.ok));
    btn.disabled = false; btn.textContent = old;
  }
  $('b-check').onclick = () => run($('b-check'), 'gh_check', 'Schaue nach …');
  $('b-pull').onclick = () => { if (confirm('Auf beiden Seiten das neueste Update von GitHub einspielen?')) run($('b-pull'), 'gh_pull', 'Spiele ein …'); };

  let cur = HERE;
  async function tracks(site) {
    cur = site;
    document.querySelectorAll('.seg button').forEach(b => b.classList.toggle('on', b.dataset.s === site));
    const ul = $('tracks'); ul.innerHTML = '<li class="t">…</li>'; say($('m-tr'), '');
    const r = await act(site, 'tracks').catch(() => ({ ok: false, error: 'Verbindung weg' }));
    if (site !== cur) return;
    if (!r.ok) { ul.innerHTML = ''; say($('m-tr'), r.error, true); return; }
    ul.innerHTML = r.tracks.map(t => '<li><div class="t">' + esc(t.title) + '<small>' + esc(t.added) + '</small></div>' +
      '<button class="ghost" data-id="' + esc(t.id) + '">Link</button>' +
      '<a class="btn ghost" href="https://wrongmoon.' + site + '/admin.php?story=' + encodeURIComponent(t.id) + '#story">Story</a></li>').join('') || '<li class="t">Noch keine Tracks.</li>';
  }
  document.querySelectorAll('.seg button').forEach(b => b.onclick = () => tracks(b.dataset.s));
  $('tracks').addEventListener('click', async e => {
    const b = e.target.closest('button[data-id]'); if (!b) return;
    b.disabled = true;
    const site = cur, r = await act(site, 'link', { id: b.dataset.id });
    b.disabled = false;
    if (!r.ok) { say($('m-tr'), r.error, true); return; }
    try { if (navigator.share) { await navigator.share({ url: r.url }); return; } } catch (err) { if (err && err.name === 'AbortError') return; }
    try { await navigator.clipboard.writeText(r.url); say($('m-tr'), 'Link kopiert: ' + r.url); } catch (err) { say($('m-tr'), r.url); }
  });

  $('b-pnew').onclick = async () => {
    if (<?= $paired ? 'true' : 'false' ?> && !confirm('Neuen Schlüssel erzeugen? Die bisherige Kopplung endet, bis du ihn auf der anderen Seite einträgst.')) return;
    const r = await call('pair_new');
    if (!r.ok) return say($('m-pair'), r.error, true);
    $('pkey').textContent = r.key; $('pkey').style.display = 'block';
    try { await navigator.clipboard.writeText(r.key); } catch (e) {}
    say($('m-pair'), 'Schlüssel kopiert. Jetzt die App auf wrongmoon.' + OTHER + ' öffnen und dort unten einfügen.');
  };
  $('b-pset').onclick = async () => {
    const r = await call('pair_set', { key: $('pin').value.trim() });
    if (!r.ok) return say($('m-pair'), r.error, true);
    const t = r.test || {};
    say($('m-pair'), t.ok ? 'Gekoppelt. wrongmoon.' + OTHER + ' antwortet.' : 'Schlüssel gespeichert, aber wrongmoon.' + OTHER + ' antwortet noch nicht: ' + (t.error || '?'), !t.ok);
    if (t.ok) { $('pair-state').textContent = 'Gekoppelt mit wrongmoon.' + OTHER + '.'; both('status'); }
  };

  const lc = $('lg-c'), lg = lc.getContext('2d');
  const render = (img, w, h, type, q) => {   // Logo mittig auf Schwarz eingepasst
    lc.width = w; lc.height = h; lg.fillStyle = '#000'; lg.fillRect(0, 0, w, h);
    const s = Math.min(w / img.width, h / img.height), dw = img.width * s, dh = img.height * s;
    lg.imageSmoothingQuality = 'high'; lg.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh);
    return lc.toDataURL(type, q).split(',')[1];
  };
  $('b-logo').onclick = async () => {
    const f = $('lg-file').files[0]; if (!f) return say($('m-logo'), 'Erst ein Bild auswählen.', true);
    const b = $('b-logo'); b.disabled = true;
    try {
      const img = await new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => no(new Error('Bild nicht lesbar.')); i.src = URL.createObjectURL(f); });
      const r = await call('brand', { icon180: render(img, 180, 180, 'image/png'), icon32: render(img, 32, 32, 'image/png'), og: render(img, 1200, 630, 'image/jpeg', 0.88) });
      say($('m-logo'), r.msg || r.error, !r.ok);
      if (r.ok && r.icon) $('lg-prev').src = r.icon;
    } catch (e) { say($('m-logo'), 'Fehler: ' + e.message, true); }
    b.disabled = false;
  };

  both('status');
  tracks(HERE);
})();
</script>
<?php endif; ?>
</body></html>
