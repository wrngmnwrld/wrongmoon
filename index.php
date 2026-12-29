<?php
require __DIR__ . '/wm/lib.php';
wm_init();
require_once __DIR__ . '/wm/brand.php';
require_once __DIR__ . '/wm/hd.php';
header('Cache-Control: no-store, max-age=0');   // immer die aktuelle Fassung laden
// Link-Vorschau (WhatsApp, Instagram, iMessage …): geteilte Links zeigen das Logo des Moments
$host = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'wrongmoon.world'));
$base = 'https://' . $host . '/';
$ogf  = filter_input(INPUT_GET, 'f', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => WM_FRAMES - 1]]);
$ogf  = ($ogf === null || $ogf === false) ? 0 : $ogf;
$ogTitle = 'WRONG MOON';
$sc = preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['s'] ?? ''));
if ($sc !== '') {   // verschickter Track-Link: eigenes Vorschaubild und Titel
    $lk = wm_load_json(WM_LINKS)[$sc] ?? null;
    $tt = $lk ? (wm_tracks()[$lk['id']] ?? null) : null;
    if ($lk && empty($lk['revoked']) && $tt) { $ogf = (int)($lk['frame'] ?? 0); $ogTitle = 'WRONG MOON · ' . wm_full_title($tt); }
}
$ogImg = $base . wm_frame_url((int)$ogf); $ogW = $ogH = wm_hd() ? 1000 : 500;
if ($ogTitle === 'WRONG MOON' && !isset($_GET['f']) && ($bo = wm_brand_url('og')) !== '') { $ogImg = $base . $bo; $ogW = 1200; $ogH = 630; }   // Seite selbst geteilt: Hauptlogo
$icon = wm_brand_url('icon180') ?: wm_frame_url(0); $fav = wm_brand_url('icon32') ?: wm_frame_url(0); $HD = wm_hd();
// Suchmaschinen: nur wrongmoon.world wird gelistet (wrongmoon.net ist die Testseite), alles anonym unter WRONG MOON
$DESC = 'heard once. nowhere else.';
$MAIN = preg_match('/^(www\.)?wrongmoon\.world$/i', $host) === 1;
// 8-Bit-Glitch (js/fx.js): auf wrongmoon.net mit dem Karussell, auf wrongmoon.world erst hinter dem Standbild, wenn ein Track läuft
$FXMODE = preg_match('/^(www\.)?wrongmoon\.net$/i', $host) === 1 ? 'carousel' : ($MAIN ? 'dust' : '');   // world: Bit-Staub als Spannungsfeld, Kippen, Schütteln (Modus 'click' = fester Blitz-Zeitplan)
$FX = $FXMODE !== '';
$ld = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'WRONG MOON', 'url' => 'https://wrongmoon.world/', 'description' => $DESC,
       'publisher' => ['@type' => 'Organization', 'name' => 'WRONG MOON', 'url' => 'https://wrongmoon.world/', 'logo' => $base . $icon,
                       'sameAs' => ['https://www.instagram.com/wrongmoon.world']]];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#101010">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="WRONG MOON">
<title>WRONG MOON</title>
<meta name="description" content="<?= h($DESC) ?>">
<link rel="canonical" href="https://wrongmoon.world/">
<meta name="google-site-verification" content="Fi2n4VAvW0zsP4z-8S_F-W_7Qg-wdiSp6aZWtQMlVb0">
<?php if (!$MAIN): ?><meta name="robots" content="noindex"><?php endif; ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<meta property="og:type" content="website">
<meta property="og:site_name" content="WRONG MOON">
<meta property="og:title" content="<?= h($ogTitle) ?>">
<meta property="og:description" content="<?= h($DESC) ?>">
<meta property="og:url" content="<?= h($base) ?>">
<meta property="og:image" content="<?= h($ogImg) ?>">
<meta property="og:image:width" content="<?= $ogW ?>">
<meta property="og:image:height" content="<?= $ogH ?>">
<meta name="twitter:card" content="<?= $ogW > $ogH ? 'summary_large_image' : 'summary' ?>">
<meta name="twitter:image" content="<?= h($ogImg) ?>">
<link rel="icon" href="<?= h($fav) ?>">
<link rel="apple-touch-icon" href="<?= h($icon) ?>">
<style>
  html,body{margin:0;padding:0;height:100%;background:#111;overflow:hidden}
  body{cursor:pointer;-webkit-user-select:none;user-select:none;font-family:-apple-system,system-ui,"Helvetica Neue",sans-serif;color:#fff}
  .stage{position:fixed;inset:0;background:#111 no-repeat center center;background-size:cover}
  #gif{background-image:url('wrongmoon_500x500px.gif')}
  #still{display:none}
  #fx,#fxt{position:fixed;inset:0;width:100%;height:100%;image-rendering:crisp-edges;image-rendering:pixelated;pointer-events:none}
  #fxt{image-rendering:auto}
  body.fx:not(.fxclick) #gif,body.fx:not(.fxclick) #vid{mix-blend-mode:lighten}
  body.stopped #fx,body.stopped #fxt{display:none}
  body.fxclick #fx,body.fxclick #fxt{display:none}
  body.fxclick.stopped #fx,body.fxclick.stopped #fxt{display:block}
  body.fxclick #still{mix-blend-mode:lighten}
  body.fxdust{touch-action:none}
  video.stage{width:100%;height:100%;object-fit:cover;pointer-events:none;opacity:0;transition:opacity .3s}
  body.vidok #vid{opacity:1}
  body.novid #vid{display:none}
  body.stopped #gif,body.stopped #vid{display:none}
  body.stopped #still{display:block}
  @media (max-width:768px){.stage{background-size:contain}video.stage{object-fit:contain}}

  #panel{position:fixed;left:0;right:0;bottom:calc(56px + env(safe-area-inset-bottom, 0px));display:flex;flex-direction:column;align-items:center;gap:14px;
         opacity:0;transition:opacity .4s;pointer-events:none;text-align:center;padding:0 20px}
  body.stopped #panel{opacity:1}
  body.stopped.calm #panel{opacity:0;pointer-events:none;transition:opacity 1.2s}
  body.calm #mark{opacity:0;pointer-events:none}
  #panel.has-track{pointer-events:auto}
  #share{background:none;border:0;color:#bbb;font-size:18px;cursor:pointer;padding:4px 6px;text-shadow:0 0 8px #000}
  #share:hover{color:#fff}
  #shared{font-size:11px;color:#bbb;letter-spacing:.15em;text-transform:uppercase;min-height:14px}
  #title{font-size:15px;letter-spacing:.18em;text-transform:uppercase;text-shadow:0 0 12px #000}
  #note{font-size:12px;letter-spacing:.25em;text-transform:uppercase;color:#bbb;text-shadow:0 0 12px #000}
  #player{display:none;align-items:center;gap:14px;cursor:default}
  #panel.has-track #player{display:flex}
  #play{width:44px;height:44px;border-radius:50%;border:1.5px solid #fff;background:rgba(0,0,0,.5);color:#fff;
        font-size:15px;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0}
  #bar{width:min(45vw,320px);height:3px;background:rgba(255,255,255,.25);cursor:pointer;position:relative}
  #bar::before{content:"";position:absolute;inset:-10px 0}
  #fill{height:100%;width:0;background:#fff}
  #time{font-size:11px;color:#bbb;min-width:84px;font-variant-numeric:tabular-nums;text-shadow:0 0 8px #000}


  /* Erscheinung */
  #appear{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);text-align:center;pointer-events:none;
          opacity:0;transition:opacity 1.2s;padding:28px 34px;background:rgba(0,0,0,.72);backdrop-filter:blur(3px);max-width:86vw}
  body.apparition #appear{opacity:1;pointer-events:auto;cursor:default}
  #appear .a1{font-size:11px;letter-spacing:.5em;color:#bbb;text-transform:uppercase}
  #appear .a2{font-size:20px;letter-spacing:.12em;margin:14px 0 6px}
  #appear .a3{font-size:13px;letter-spacing:.2em;text-transform:uppercase}
  #appear .a4{font-size:12px;color:#aaa;margin-top:16px;line-height:1.6}
  body.apparition #still{animation:glow 3s ease-in-out infinite}
  @keyframes glow{0%,100%{filter:brightness(1)}50%{filter:brightness(1.8) drop-shadow(0 0 30px #fff)}}

  /* Regal */
  #mark{position:fixed;right:16px;bottom:14px;font-size:12px;letter-spacing:.2em;color:#777;display:none;cursor:pointer;padding:6px}
  #mark:hover{color:#fff}
  body.owner #mark{display:block}
  #mark.new{animation:pulse 1.4s ease-in-out 6;color:#fff}
  @keyframes pulse{0%,100%{opacity:.35;transform:scale(1)}50%{opacity:1;transform:scale(1.35)}}
  #regal{position:fixed;inset:0;background:rgba(10,10,10,.94);display:none;overflow:auto;cursor:default;padding:60px 24px 40px}
  body.regal #regal{display:block}
  #regal .in{max-width:560px;margin:0 auto}
  #regal h2{font-size:12px;letter-spacing:.4em;color:#888;font-weight:400;text-transform:uppercase;margin:0 0 30px}
  #regal .ex{border-top:1px solid #2a2a2a;padding:18px 0}
  #regal .ex-h{display:flex;justify-content:space-between;align-items:baseline;gap:10px;flex-wrap:wrap}
  #regal .ex-n{font-size:15px;letter-spacing:.15em;text-transform:uppercase}
  #regal .ex-nr{font-size:12px;color:#aaa;letter-spacing:.15em}
  #regal ul{list-style:none;padding:0;margin:12px 0 0}
  #regal li{padding:7px 0;color:#ccc;cursor:pointer;font-size:14px;letter-spacing:.05em}
  #regal li:hover{color:#fff}
  #regal li::before{content:"▶  ";font-size:10px;color:#666}
  #regal .give{font-size:11px;color:#777;letter-spacing:.15em;text-transform:uppercase;cursor:pointer;background:none;border:0;padding:0}
  #regal .give:hover{color:#fff}
  #regal .givebox{display:none;margin-top:12px;font-size:12px;color:#aaa;line-height:1.6}
  #regal .givebox input{width:100%;box-sizing:border-box;background:#1a1a1a;border:1px solid #333;color:#ddd;padding:8px;font:12px monospace;margin:6px 0}
  #regal .close{position:fixed;top:18px;right:22px;font-size:22px;color:#888;cursor:pointer}
  #regal .msg{font-size:13px;color:#cfc;margin-bottom:24px;letter-spacing:.05em}
  .lnk{background:none;border:1px solid #555;color:#ddd;padding:6px 12px;font:11px inherit;letter-spacing:.15em;text-transform:uppercase;cursor:pointer;margin-top:12px}
  .lnk:hover{border-color:#fff;color:#fff}
  .sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
</style>
</head>
<body<?= $FX ? ' class="fx' . ($FXMODE !== 'carousel' ? ' fxclick' : '') . ($FXMODE === 'dust' ? ' fxdust' : '') . '"' : '' ?>>
<h1 class="sr">WRONG MOON</h1>
<?php if ($FX): ?><canvas id="fx" data-mode="<?= $FXMODE ?>" aria-hidden="true"></canvas><canvas id="fxt" aria-hidden="true"></canvas><?php endif; ?>
<div id="gif" class="stage"></div>
<?php if ($HD): ?><video id="vid" class="stage" src="hd/hd.mp4" autoplay muted loop playsinline disablepictureinpicture disableremoteplayback x-webkit-airplay="deny"></video><?php endif; ?>
<div id="still" class="stage"></div>

<div id="panel">
  <div id="title"></div>
  <div id="note"></div>
  <div id="shared"></div>
  <div id="player">
    <button id="play" aria-label="Abspielen">▶</button>
    <div id="bar"><div id="fill"></div></div>
    <div id="time">0:00</div>
    <button id="share" type="button">↗</button>
  </div>
</div>

<div id="appear">
  <div class="a1" id="ap-h"></div>
  <div class="a2" id="ap-title"></div>
  <div class="a3" id="ap-nr"></div>
  <div class="a4" id="ap-yours"></div>
  <button class="lnk" id="ap-ok"></button>
</div>

<div id="mark"></div>

<div id="regal">
  <div class="close" id="rg-close">×</div>
  <div class="in">
    <h2 id="rg-h"></h2>
    <div class="msg" id="rg-msg"></div>
    <div id="rg-list"></div>
  </div>
</div>

<audio id="audio" preload="none" controlslist="nodownload noplaybackrate" x-webkit-airplay="allow"></audio>

<script>
(() => {
  const FRAMES = <?= WM_FRAMES ?>;
  const EDITIONS = <?= wm_editions_on() ? 'true' : 'false' ?>;
  const body = document.body, still = document.getElementById('still');
  const panel = document.getElementById('panel'), titleEl = document.getElementById('title'), note = document.getElementById('note');
  const audio = document.getElementById('audio'), play = document.getElementById('play');
  const bar = document.getElementById('bar'), fill = document.getElementById('fill'), time = document.getElementById('time');
  const $ = id => document.getElementById(id);
  let req = 0, next = null, current = null, curFrame = 0;

  const fmt = s => isFinite(s) ? Math.floor(s/60) + ':' + String(Math.floor(s%60)).padStart(2,'0') : '–:––';
  const FDIR = <?= json_encode(wm_frame_dir()) ?>;
  const frame = n => FDIR[0] + String(n).padStart(3,'0') + FDIR[1];

  // HD-Karussell: Das GIF läuft sofort; das Video legt sich erst darüber, wenn es wirklich abspielt (sonst bleibt das GIF).
  const vid = document.getElementById('vid');
  if (vid) {
    let was = null, mo = null;
    const fallback = () => { if (mo) mo.disconnect(); vid.pause(); vid.removeAttribute('src'); body.classList.add('novid'); };
    vid.addEventListener('error', fallback);
    vid.addEventListener('playing', () => body.classList.add('vidok'));
    // AirPlay: das Karussell-Video nie ans Apple TV schicken (dort Fehler) – dann lieber das GIF zeigen
    vid.addEventListener('webkitcurrentplaybacktargetiswirelesschanged', () => { if (vid.webkitCurrentPlaybackTargetIsWireless) fallback(); });
    const go = () => {
      const st = body.classList.contains('stopped'); if (st === was) return; was = st;
      if (st) vid.pause(); else { const p = vid.play(); if (p) p.catch(fallback); }
    };
    mo = new MutationObserver(go); mo.observe(body, { attributes: true, attributeFilter: ['class'] });
    go();
  }
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

  // ---- Sprache: Deutsch für deutsche Browser, sonst Englisch ----
  const DE = /^de\b/i.test((navigator.languages && navigator.languages[0]) || navigator.language || '');
  const T = DE ? {
    appear: 'Erscheinung', test: 'Erscheinung · Test', yours: 'gehört jetzt dir.', accept: 'Annehmen', copy: 'Exemplar',
    shelf: 'Regal', empty: 'Noch leer. Der falsche Mond erscheint, wenn man ihn nicht erwartet.', give: 'Weitergeben',
    giveText: n => `Wer diesen Link öffnet, bekommt Exemplar ${n}. Bei dir verschwindet es dann.`,
    copyLink: 'Link kopieren', copied: 'Kopiert', offline: 'Keine Verbindung.', gone: 'Dieses Exemplar wurde schon weitergegeben.',
    share: 'Teilen', linkCopied: 'Link kopiert'
  } : {
    appear: 'Apparition', test: 'Apparition · Test', yours: 'is yours now.', accept: 'Accept', copy: 'Copy',
    shelf: 'Shelf', empty: 'Still empty. The wrong moon appears when you least expect it.', give: 'Pass on',
    giveText: n => `Whoever opens this link gets copy ${n}. It will disappear from yours.`,
    copyLink: 'Copy link', copied: 'Copied', offline: 'No connection.', gone: 'This copy has already been passed on.',
    share: 'Share', linkCopied: 'Link copied'
  };
  document.documentElement.lang = DE ? 'de' : 'en';
  $('ap-h').textContent = T.appear; $('ap-yours').textContent = T.yours; $('ap-ok').textContent = T.accept;
  $('rg-h').textContent = T.shelf; $('mark').title = T.shelf;

  // iPhone: das Audio-Element beim ersten Antippen freischalten, damit spätere Wechsel (Erscheinung) spielen dürfen
  let elUnlocked = false;
  function unlockEl() {
    if (elUnlocked) return; elUnlocked = true;
    try { audio.src = 'js/silence.mp3'; const p = audio.play(); if (p && p.catch) p.catch(() => {}); audio.pause(); } catch (e) {}
  }

  // ---- kleiner Speicher im Browser (Schlüssel + Hingabe) ----
  const store = {
    get(k, d) { try { const v = localStorage.getItem('wm_' + k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem('wm_' + k, JSON.stringify(v)); } catch (e) {} }
  };
  const keys = () => store.get('keys', []);
  const heardList = () => store.get('heard', []);   // Reihenfolge der gehörten Stücke, damit nichts doppelt kommt
  const addKey = k => { const a = keys(); if (!a.includes(k)) a.push(k); store.set('keys', a); mark(); };
  const dropKeys = bad => { store.set('keys', keys().filter(k => !bad.includes(k))); mark(); };

  // Hingabe: ganz gehörte Stücke und Tage, an denen man wiederkam
  const devotion = store.get('dev', { full: 0, days: [] });
  const today = new Date().toISOString().slice(0, 10);
  if (!devotion.days.includes(today)) { devotion.days.push(today); devotion.days = devotion.days.slice(-60); store.set('dev', devotion); }
  const glow = () => Math.min(3, 1 + Math.min(1, devotion.full * 0.1) + Math.min(1, (devotion.days.length - 1) * 0.15));
  let heard = 0, heardCounted = false, lastT = 0;

  // ---- nahtlose Schleife über Web Audio (für Stücke bis GAPLESS_MAX Sekunden) ----
  const GAPLESS_MAX = 300;
  const AC = window.AudioContext || window.webkitAudioContext;
  let ctx = null, lameOffset = 1105 / 44100;          // Verzögerung des MP3-Encoders, wird unten gemessen
  // iPhone: Ton auch bei Stummschalter wie Musik behandeln (Safari 16.4+)
  try { if (navigator.audioSession) navigator.audioSession.type = 'playback'; } catch (e) {}
  // Abspiel-Kontext erst beim ersten Klick anlegen (iPhone mag keinen Ton-Kontext ohne Berührung)
  function ensureCtx() {
    if (!ctx && AC) { try { ctx = new AC(); } catch (e) { ctx = null; } }
    if (ctx && ctx.state !== 'running') { try { ctx.resume(); } catch (e) {} }
    return ctx;
  }
  // Dekodieren läuft in einem stillen Offline-Kontext, das berührt den Ton des Geräts nicht
  const OAC = window.OfflineAudioContext || window.webkitOfflineAudioContext;
  const decode = buf => new Promise((ok, no) => {
    let c; try { c = new OAC(2, 1, 44100); } catch (e) { return no(e); }
    const p = c.decodeAudioData(buf, ok, no); if (p && p.then) p.then(ok, no);
  });
  if (OAC) fetch('js/calib.mp3').then(r => r.arrayBuffer()).then(decode).then(b => {
    const d = b.getChannelData(0); let i = 0; while (i < d.length && Math.abs(d[i]) < 0.2) i++;
    if (i < d.length) lameOffset = i / b.sampleRate;
  }).catch(() => {});
  const canGapless = d => false;   // keine Schleife: jedes Stück läuft einmal, dann flackert es weiter

  async function loadBuffer(d) {
    if (d.bufferPromise) return d.bufferPromise;
    d.bufferPromise = fetch(d.src).then(r => r.arrayBuffer()).then(decode);
    return d.bufferPromise;
  }

  // ---- Abspieler: entweder <audio loop> oder Web Audio ----
  const P = {
    mode: null, d: null, buf: null, node: null, startedAt: 0, pos: 0, playing: false,
    get dur() { return this.mode === 'wa' ? this.d.samples / 44100 : audio.duration; },
    get time() {
      if (this.mode !== 'wa') return audio.currentTime;
      if (!this.playing) return this.pos;
      return ((ctx.currentTime - this.startedAt) % this.dur + this.dur) % this.dur;
    },
    startNode(at) {
      const n = ctx.createBufferSource();
      n.buffer = this.buf; n.loop = true;
      n.loopStart = lameOffset; n.loopEnd = Math.min(this.buf.duration, lameOffset + this.dur);
      n.connect(ctx.destination); n.start(0, lameOffset + at);
      this.node = n; this.startedAt = ctx.currentTime - at; this.playing = true; ui();
    },
    play() {
      if (this.mode === 'wa') { if (!this.playing && this.buf) { ensureCtx(); this.startNode(this.pos); } }
      else { const p = audio.play(); if (p && p.catch) p.catch(() => {}); }
    },
    pause() {
      if (this.mode === 'wa') { if (this.playing) { this.pos = this.time; this.node.stop(); this.node = null; this.playing = false; ui(); } }
      else audio.pause();
    },
    get paused() { return this.mode === 'wa' ? !this.playing : audio.paused; },
    seek(f) {
      if (this.mode === 'wa') { const t = f * this.dur; if (this.playing) { this.node.stop(); this.startNode(t); } else this.pos = t; }
      else if (audio.duration) audio.currentTime = f * audio.duration;
    },
    stop() {
      if (this.node) { try { this.node.stop(); } catch (e) {} this.node = null; }
      this.playing = false; this.pos = 0; this.buf = null; this.d = null; this.mode = null;
      audio.pause(); audio.removeAttribute('src'); audio.load();
    }
  };

  function ui() {
    const t = P.time, d = P.dur;
    play.textContent = P.paused ? '▶' : '❚❚';
    if (d) fill.style.width = (t / d * 100) + '%';
    time.textContent = P.mode ? fmt(t) + ' / ' + fmt(d) : '0:00';
  }
  setInterval(() => { if (P.mode === 'wa') ui(); }, 250);


  function ui() {
    const t = P.time, d = P.dur;
    play.textContent = P.paused ? '▶' : '❚❚';
    if (d) fill.style.width = (t / d * 100) + '%';
    time.textContent = P.mode ? fmt(t) + ' / ' + fmt(d) : '0:00';
    // Hingabe zählen: Stück (fast) ganz gehört
    if (!P.paused && d) {
      const dt = t - lastT; if (dt > 0 && dt < 2) heard += dt; lastT = t;
      if (!heardCounted && heard >= Math.min(d * 0.9, 240)) { heardCounted = true; devotion.full++; store.set('dev', devotion); }
    }
  }
  setInterval(() => { if (P.mode) ui(); }, 250);

  function reset() {
    P.stop();
    heard = 0; heardCounted = false; lastT = 0;
    panel.classList.remove('has-track'); titleEl.textContent = ''; note.textContent = '';
    fill.style.width = '0'; time.textContent = '0:00'; play.textContent = '▶';
    body.classList.remove('apparition');
  }

  // nächstes Stück schon vorher holen, damit der Klick sofort spielen kann (zählt noch nicht als Sichtung)
  let pfSeq = 0;
  async function prefetch() {
    const mySeq = ++pfSeq;
    try {
      const r = await fetch('api.php?a=peek&ex=' + encodeURIComponent(heardList().join(',')), {cache: 'no-store'});
      const d = await r.json();
      if (mySeq !== pfSeq) return;                 // ein neuerer Vorschlag ist schon unterwegs: diesen verwerfen
      if (d.status === 'da' && d.id === current) { next = null; return; }   // nie das gerade gespielte
      next = d.status === 'da' ? d : null;
      if (next) {
        next.t = Date.now();
        next.frame = Math.floor(Math.random() * FRAMES); new Image().src = frame(next.frame);
        if (canGapless(next)) loadBuffer(next).catch(() => {});
      }
    } catch (e) { next = null; }
  }

  async function show(d, my) {
    current = d.id;
    if (d.id) { const h = heardList().filter(x => x !== d.id); h.push(d.id); store.set('heard', h.slice(-250)); }
    if (d.frame != null) curFrame = d.frame;
    if (d.frame != null) still.style.backgroundImage = "url('" + frame(d.frame) + "')";
    body.classList.add('stopped');
    titleEl.textContent = d.title;
    panel.classList.add('has-track');
    if (canGapless(d)) {
      ensureCtx();                               // noch innerhalb des Klicks: Ton freigeben
      P.mode = 'wa'; P.d = d; ui();
      try {
        const b = await loadBuffer(d);
        if (my !== req) return;
        P.buf = b; P.startNode(0);
        return;
      } catch (e) { if (my !== req) return; P.mode = null; }   // Fallback unten
    }
    P.mode = 'el'; P.d = d;
    audio.src = String(d.src).replace(/^stream\.php\?/, 'air.php?');   // air.php: auch AirPlay/Apple TV und Cast
    audio.dataset.id = d.id || '';               // für den Glitch (js/fx.js): welcher Track läuft
    nowPlaying(d);
    prepShare(d.id);
    const p = audio.play();
    if (p && p.catch) p.catch(() => {});        // falls der Browser Autoplay blockt: Play-Knopf bleibt
  }

  // echte Sichtung melden; manchmal wird daraus eine Erscheinung
  async function sight(my) {
    if (!EDITIONS) return;
    try {
      const r = await fetch('api.php?a=sight&glow=' + glow().toFixed(2) + '&ex=' + encodeURIComponent(heardList().join(',')), {cache: 'no-store'});
      const d = await r.json();
      if (d.status !== 'erscheinung' || my !== req) {
        if (d.status === 'erscheinung' && d.appearance.key) addKey(d.appearance.key);   // trotzdem behalten
        return;
      }
      if (d.appearance.key) addKey(d.appearance.key);
      $('ap-h').textContent = d.appearance.test ? T.test : T.appear;
      P.stop(); heard = 0; heardCounted = false; lastT = 0;
      d.frame = Math.floor(Math.random() * FRAMES);
      show(d, my);
      $('ap-title').textContent = d.title;
      $('ap-nr').textContent = d.appearance.edition + ' · ' + T.copy + ' ' + d.appearance.nr + ' / ' + d.appearance.size;
      body.classList.add('apparition');
    } catch (e) {}
  }

  // verschickter Link (?s=…): beim ersten Tippen genau dieses Stück
  let shareCode = ''; try { shareCode = (new URLSearchParams(location.search).get('s') || '').replace(/[^A-Za-z0-9]/g, '').slice(0, 20); } catch (e) {}

  // Vollbild: iPad, Rechner, Android beim ersten Tippen (iPhone-Safari kann das nicht; dort als Symbol auf dem Home-Bildschirm)
  function goFull() {
    try { if (window.WM_askMotion) window.WM_askMotion(); } catch (e) {}
    const el = document.documentElement, f = el.requestFullscreen || el.webkitRequestFullscreen;
    if (!f || document.fullscreenElement || document.webkitFullscreenElement || /iPhone|iPod/.test(navigator.userAgent)) return;
    try { const p = f.call(el); if (p && p.catch) p.catch(() => {}); } catch (e) {}
  }

  function stop() {
    const my = ++req;
    goFull();
    unlockEl();
    reset();
    if (shareCode) {
      const code = shareCode; shareCode = '';
      curFrame = Math.floor(Math.random() * FRAMES);
      still.style.backgroundImage = "url('" + frame(curFrame) + "')";
      body.classList.add('stopped');
      fetch('api.php?a=shared&s=' + encodeURIComponent(code), {cache: 'no-store'}).then(r => r.json()).then(d => {
        if (my !== req) return;
        if (d.status === 'da') { d.frame = curFrame; show(d, my); prefetch(); }
        else if (next) { const n = next; next = null; show(n, my); prefetch(); }
      }).catch(() => {});
      return;
    }
    if (next && Date.now() - next.t > 20 * 60 * 1000) next = null;   // Vorgeladenes ist zu alt (Abspiel-Schlüssel läuft ab)
    if (next && heardList().slice(-3).includes(next.id)) next = null;  // gerade erst gehört: frisch holen
    if (next) { const d = next; next = null; show(d, my); prefetch(); sight(my); return; }
    curFrame = Math.floor(Math.random() * FRAMES);
    still.style.backgroundImage = "url('" + frame(curFrame) + "')";
    body.classList.add('stopped');
    prefetch().then(() => {
      if (my !== req || !next) return;        // noch gar nichts da: Bild bleibt still
      const d = next; next = null; show(d, my); prefetch(); sight(my);
    });
  }

  function resume() { req++; reset(); body.classList.remove('stopped'); body.classList.remove('calm'); }

  // Ruhe beim Zuhören: nach ~7 s ohne Berührung verschwinden Titel, Playbar und Knöpfe; nur Logo und Glitch bleiben.
  // Erstes Tippen holt die Anzeige zurück, das nächste schaltet wie gewohnt weiter.
  let lastAct = Date.now();
  const touchAct = () => { lastAct = Date.now(); };
  addEventListener('pointerdown', touchAct, true); addEventListener('keydown', touchAct, true);
  setInterval(() => {
    const quiet = body.classList.contains('stopped') && !audio.paused && !body.classList.contains('regal') && !body.classList.contains('apparition');
    if (quiet && Date.now() - lastAct > 7000) body.classList.add('calm');
    else if (!quiet && audio.paused) body.classList.remove('calm');
  }, 500);

  body.addEventListener('click', e => {
    if (body.classList.contains('stopped')) goFull();   // Vollbild kommt bei jedem Tippen zurück, solange ein Track läuft
    if (body.classList.contains('calm')) { body.classList.remove('calm'); lastAct = Date.now(); return; }
    if (e.target.closest('#player, #appear, #mark, #regal')) return;
    body.classList.contains('stopped') ? resume() : stop();
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { if (body.classList.contains('regal')) closeRegal(); else resume(); }
    if (e.key === ' ' && panel.classList.contains('has-track')) { e.preventDefault(); play.click(); }
  });
  document.addEventListener('contextmenu', e => e.preventDefault());
  $('ap-ok').addEventListener('click', () => { body.classList.remove('apparition'); const m = $('mark'); m.classList.remove('new'); void m.offsetWidth; if (body.classList.contains('owner')) m.classList.add('new'); });

  play.addEventListener('click', () => P.paused ? P.play() : P.pause());
  ['play', 'pause', 'timeupdate', 'loadedmetadata'].forEach(ev => audio.addEventListener(ev, () => { if (P.mode === 'el') ui(); }));
  bar.addEventListener('click', e => {
    if (!P.dur) return;
    const r = bar.getBoundingClientRect();
    P.seek(Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)));
  });

  // ---- Regal ----
  function mark() {
    const n = keys().length;
    body.classList.toggle('owner', n > 0);
    $('mark').textContent = '◐ ' + n;
  }
  async function post(data) {
    const r = await fetch('api.php', { method: 'POST', body: JSON.stringify(data), headers: { 'Content-Type': 'application/json' }, cache: 'no-store' });
    return r.json();
  }
  async function openRegal(message) {
    $('rg-msg').textContent = message || '';
    $('rg-list').innerHTML = '<div style="color:#666">…</div>';
    body.classList.add('regal');
    let d;
    try { d = await post({ action: 'regal', keys: keys() }); } catch (e) { $('rg-list').textContent = T.offline; return; }
    if (d.invalid && d.invalid.length) dropKeys(d.invalid);
    if (!d.owned.length) { $('rg-list').innerHTML = '<div style="color:#777">' + T.empty + '</div>'; return; }
    $('rg-list').innerHTML = d.owned.map((o, i) => `
      <div class="ex">
        <div class="ex-h"><span class="ex-n">${esc(o.edition)}</span><span class="ex-nr">${T.copy} ${o.nr} / ${o.size}</span></div>
        <ul>${o.tracks.map((t, j) => `<li data-o="${i}" data-t="${j}">${esc(t.title)}</li>`).join('')}</ul>
        <button class="give" data-o="${i}">${T.give}</button>
        <div class="givebox" id="gb${i}">
          ${T.giveText(o.nr)}
          <input readonly value="${location.origin + location.pathname}#k=${o.key}">
          <button class="lnk" data-copy="${i}">${T.copyLink}</button>
        </div>
      </div>`).join('');
    $('rg-list').onclick = e => {
      const li = e.target.closest('li'), gv = e.target.closest('.give'), cp = e.target.closest('[data-copy]');
      if (li) { const t = d.owned[+li.dataset.o].tracks[+li.dataset.t]; playOwned(t); }
      if (gv) { const b = $('gb' + gv.dataset.o); b.style.display = b.style.display === 'block' ? 'none' : 'block'; }
      if (cp) { const inp = $('gb' + cp.dataset.copy).querySelector('input'); inp.select();
                (navigator.clipboard ? navigator.clipboard.writeText(inp.value) : Promise.reject()).then(() => cp.textContent = T.copied, () => { document.execCommand('copy'); cp.textContent = T.copied; }); }
    };
  }
  function closeRegal() { body.classList.remove('regal'); }
  function playOwned(t) {
    closeRegal();
    const my = ++req;
    reset();
    show(Object.assign({}, t, { frame: Math.floor(Math.random() * FRAMES) }), my);
  }
  $('mark').addEventListener('click', e => { e.stopPropagation(); openRegal(); });
  $('rg-close').addEventListener('click', closeRegal);

  // Weitergegebenes Exemplar annehmen (Link mit #k=…)
  (async () => {
    const m = location.hash.match(/^#k=([a-f0-9]{32})$/);
    if (!m) return;
    history.replaceState(null, '', location.pathname);
    if (keys().includes(m[1])) { openRegal(); return; }
    try {
      const d = await post({ action: 'take', key: m[1] });
      if (d.ok) { addKey(d.key); openRegal(d.edition + ' · ' + T.copy + ' ' + d.nr + ' / ' + d.size + ' ' + T.yours); }
      else openRegal(T.gone);
    } catch (e) {}
  })();


  // ---- Besucher-Auswertung: keine Kennung, nur Zeitzone, Sprache, Herkunft ----
  const beacon = data => { try { fetch('api.php', { method: 'POST', body: JSON.stringify(data), headers: { 'Content-Type': 'application/json' }, keepalive: true }); } catch (e) {} };
  (() => {
    let ret = false;
    try { const today = new Date().toISOString().slice(0, 10), last = localStorage.getItem('wm_last'); ret = !!last && last !== today; localStorage.setItem('wm_last', today); } catch (e) {}
    let tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    let k = ''; try { const q = new URLSearchParams(location.search); k = (q.get('k') || '').toLowerCase(); if (q.has('k') || q.has('f') || q.has('s')) history.replaceState(null, '', location.pathname + location.hash); } catch (e) {}
    beacon({ action: 'visit', tz, lang: (navigator.languages && navigator.languages[0]) || navigator.language || '', ref: document.referrer || '', ret, k });
  })();
  let playId = null;
  audio.addEventListener('playing', () => { if (P.d && P.d.id && playId !== P.d.id + '|' + req) { playId = P.d.id + '|' + req; beacon({ action: 'play', id: P.d.id, ev: 'start' }); } });
  audio.addEventListener('ended', () => { if (P.d && P.d.id) beacon({ action: 'play', id: P.d.id, ev: 'end' }); });

  // Stück zu Ende: Logo-Karussell läuft weiter, nächstes Stück erst beim nächsten Klick
  audio.addEventListener('ended', () => { if (body.classList.contains('stopped') && !body.classList.contains('regal')) resume(); });

  // ---- Laufende Wiedergabe beim Gerät anmelden (Kontrollzentrum, Sperrbildschirm, AirPlay) ----
  const MS = 'mediaSession' in navigator;
  function nowPlaying(d) {
    if (!MS) return;
    try {
      const art = new URL(frame(d.frame != null ? d.frame : curFrame), location.href).href;
      navigator.mediaSession.metadata = new MediaMetadata({ title: d.title || 'WRONG MOON', artist: 'WRONG MOON', album: location.hostname,
        artwork: [{ src: art, sizes: FDIR[1] === '.jpg' ? '1000x1000' : '500x500', type: FDIR[1] === '.jpg' ? 'image/jpeg' : 'image/png' }] });
    } catch (e) {}
  }
  if (MS) {
    const set = (a, f) => { try { navigator.mediaSession.setActionHandler(a, f); } catch (e) {} };
    set('play', () => P.play()); set('pause', () => P.pause());
    set('seekto', e => { if (P.dur && e.seekTime != null) P.seek(e.seekTime / P.dur); });
    audio.addEventListener('play', () => { try { navigator.mediaSession.playbackState = 'playing'; } catch (e) {} });
    audio.addEventListener('pause', () => { try { navigator.mediaSession.playbackState = 'paused'; } catch (e) {} });
  }

  // ---- Teilen: Link zu genau diesem Track (wie die Story-Links), nur der Link ohne Text ----
  let shareFor = null, shareUrl = '';
  async function getShare(id) {
    try {
      const j = await (await fetch('share.php?id=' + encodeURIComponent(id), { cache: 'no-store' })).json();
      return j.ok ? location.origin + '/?s=' + j.code + '&k=teilen' : '';
    } catch (e) { return ''; }
  }
  function prepShare(id) { if (!id || id === shareFor) return; shareFor = id; shareUrl = ''; getShare(id).then(u => { if (shareFor === id) shareUrl = u; }); }
  $('share').setAttribute('aria-label', T.share); $('share').title = T.share;
  $('share').addEventListener('click', async e => {
    e.stopPropagation();
    let url = current && current === shareFor ? shareUrl : '';
    if (!url && current) url = await getShare(current);
    if (!url) url = location.origin + '/';
    try {
      if (navigator.share) { await navigator.share({ url }); return; }
      await navigator.clipboard.writeText(url);
      $('shared').textContent = T.linkCopied; setTimeout(() => $('shared').textContent = '', 2500);
    } catch (err) {}
  });

  mark();
  prefetch();
})();
</script>
<?php if ($FXMODE === 'click' || $FXMODE === 'dust'): $bpm = []; foreach (wm_tracks() as $tid => $tt) if (isset($tt['bpm_src'])) $bpm[(string)$tid] = [(float)($tt['bpm'] ?? 0), (float)($tt['beat0'] ?? 0), (float)($tt['start'] ?? 0)]; ?><script>window.WM_BPM = <?= json_encode((object)$bpm, JSON_HEX_TAG) ?>;</script><?php endif; ?>
<?php if ($FX && is_file(__DIR__ . '/js/pigment.js')): ?><script src="js/pigment.js?v=<?= @filemtime(__DIR__ . '/js/pigment.js') ?>"></script><?php endif; ?>
<?php if ($FX): ?><script src="js/fx.js?v=<?= @filemtime(__DIR__ . '/js/fx.js') ?>" defer></script><?php endif; ?>
</body>
</html>
