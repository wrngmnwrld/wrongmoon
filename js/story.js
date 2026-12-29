// Story-Studio (übernimmt die Knöpfe aus admin.php): HD-Bilder, Aufnahme mit Absicherung, „Sichern“ in die Fotos
// Schluss-Logo jedes Mal zufällig (wie das Karussell auf der Seite). Im Video nach dem Karussell: Bit-Staub und
// Glitch-Ausbrüche im Tempo des Tracks (wie wrongmoon.world). Kippen, Schütteln und Finger aufs Bild fließen bei der Aufnahme mit ein.
(() => {
  const S = window.WM_STORY, $ = id => document.getElementById(id), c = $('st-c');
  if (!S || !c) return;
  // alte Knöpfe und Felder durch Kopien ersetzen, damit nur noch dieser Code reagiert
  ['st-img', 'st-vid', 'st-hear', 'st-t1', 'st-t2', 'st-s', 'st-len'].forEach(id => { const o = $(id); if (o) { const n = o.cloneNode(true); if ('value' in o) n.value = o.value; o.replaceWith(n); } });
  const g = c.getContext('2d'), say = t => $('st-status').textContent = t;
  const box = document.createElement('p'); box.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 0'; $('st-status').after(box);
  const cache = {};
  const getF = n => cache[n] || (cache[n] = new Promise(r => { const i = new Image(); i.onload = () => r(i); i.onerror = () => r(null); i.src = S.dir[0] + String(n).padStart(3, '0') + S.dir[1]; }));
  let cur = Math.floor(Math.random() * S.frames);   // Logo der nächsten Aufnahme
  const nextLogo = () => { let n; do { n = Math.floor(Math.random() * S.frames); } while (S.frames > 1 && n === cur); cur = n; };

  // ---- Glitch und Bit-Staub (gleiches Prinzip wie js/fx.js auf der Seite), gezeichnet in eine kleine Ebene ----
  function makeFX(info) {
    const W = 54, H = 96, cv = document.createElement('canvas'); cv.width = W; cv.height = H; const x = cv.getContext('2d');
    const PAL = ['#101010', '#2b2b2f', '#65656c', '#b6b6bb', '#b3262c'], DIM = 0.9, BG = PAL[0], RED = 0.02;   // [4] = Rot, in 2 % der Treffer statt des hellsten Tons
    let seed = Math.floor(Math.random() * 1e6) + 1; const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
    const BARS = [{ a: [0, 3], b: [0, 2, 4], len: 6 }, { a: [0, 3], b: [0, 2, 4], len: 6 }, { a: [0, 4, 8], b: [0, 3, 6, 9], len: 12 }];
    const EVEN = [3, 4, 6, 8], PRIME = [5, 7, 11, 13], bayer = [[0, 8, 2, 10], [12, 4, 14, 6], [3, 11, 1, 9], [15, 7, 13, 5]];
    const bpm = info && info[0] > 0 ? info[0] : 0, bl = bpm ? 60 / bpm : 0, b0 = info ? info[1] : 0;
    let bar = 0, step = 0, cnt = 0, STEP = 4, prime = false, flash = 0, slices = [], blocks = [], inv = 0;
    let T = 0, first = -1, firstEnd = -1, until = -1, lastBeat = -1, bStart = 0, bBeats = 2, lastStep = -1, wasOn = false;
    const P = []; for (let i = 0; i < 300; i++) P.push({ x: rnd() * W, y: rnd() * H, z: 0.25 + rnd() * 0.75, ph: rnd() * 6.28, vx: (rnd() - 0.5) * 0.04, vy: (rnd() - 0.5) * 0.04 });
    const mk = document.createElement('canvas'); mk.width = W; mk.height = H; const mx = mk.getContext('2d');   // Maske: wo Rot fällt, scheint die Malerei durch
    const pk = document.createElement('canvas'); pk.width = W; pk.height = H; const pg = pk.getContext('2d');   // Malerei-Fenster: 1–2 % der Fläche
    function patches() { pg.clearRect(0, 0, W, H); pg.fillStyle = '#fff'; const n = 1 + Math.floor(rnd() * 3), area = W * H * (0.01 + rnd() * 0.01) / n; for (let k = 0; k < n; k++) { const ar = 0.3 + rnd() * 3, w = Math.max(1, Math.round(Math.sqrt(area * ar))), h = Math.max(1, Math.round(area / w)); pg.fillRect(Math.floor(rnd() * (W - w)), Math.floor(rnd() * (H - h)), w, h); } }
    function redOff() { if (o.maskOn) { const md = mx.getImageData(0, 0, W, H).data; x.fillStyle = BG; for (let j = 0; j < W * H; j++) if (md[j * 4 + 3]) x.fillRect(j % W, (j / W) | 0, 1, 1); } mx.clearRect(0, 0, W, H); o.maskOn = false; pg.clearRect(0, 0, W, H); }
    const o = { cv, mk, pk, forceRed: 1, hitsOn: 0, redHold: 0, maskOn: false, tex: [0, 1, 0, 0], tilt: 0, tx: 0, kick: false, px: -1, py: -1, pv: 0 };
    const clear = () => { x.fillStyle = BG; x.fillRect(0, 0, W, H); if (o.redHold > 0) return; mx.clearRect(0, 0, W, H); o.maskOn = false; if (typeof pg !== 'undefined') pg.clearRect(0, 0, W, H); };
    const pickTex = () => { o.tex = [Math.floor(rnd() * 2), 1 + rnd() * 0.6, rnd(), rnd()]; sampleTex(); };
    // Rot als Interpretation der Malerei: Textur nur gelesen und in grobe Pixel mit vier Rottönen übersetzt (wie js/fx.js)
    const RAMP = ['#1a0e10', '#3a1b1b', '#8c1c22', '#bf2f2c'], sm = document.createElement('canvas'), sg = sm.getContext('2d'); sm.width = W; sm.height = H;
    let tl = null;
    function sampleTex() {
      tl = new Float32Array(W * H); const L = window.WM_TEX || [], im = L.length ? L[o.tex[0] % L.length] : null;
      if (!im || !im.naturalWidth) { for (let i = 0; i < tl.length; i++) tl[i] = rnd(); return; }
      const [, sc, ox, oy] = o.tex, s = Math.max(W / im.naturalWidth, H / im.naturalHeight) * sc, dw = im.naturalWidth * s, dh = im.naturalHeight * s;
      sg.clearRect(0, 0, W, H); sg.drawImage(im, -(dw - W) * ox, -(dh - H) * oy, dw, dh);
      const d = sg.getImageData(0, 0, W, H).data; let lo = 1e9, hi = -1e9;
      for (let i = 0; i < tl.length; i++) { const v = d[i * 4] * 0.5 + d[i * 4 + 1] * 0.3 + d[i * 4 + 2] * 0.2; tl[i] = v; if (v < lo) lo = v; if (v > hi) hi = v; }
      const r = Math.max(1, hi - lo); for (let i = 0; i < tl.length; i++) tl[i] = (tl[i] - lo) / r;
    }
    function stampRed() {
      if (!o.maskOn || !tl) return; const md = mx.getImageData(0, 0, W, H).data;
      for (let y = 0; y < H; y++) for (let i = 0; i < W; i++) { const j = y * W + i; if (!md[j * 4 + 3]) continue; const lv = Math.max(0, Math.min(3, Math.floor(tl[j] * 3.99 + (bayer[y & 3][i & 3] / 16 - 0.5) * 1.2))); x.fillStyle = RAMP[lv]; x.fillRect(i, y, 1, 1); }
    }
    const pick = () => { prime = rnd() < 0.2; STEP = prime ? PRIME[Math.floor(rnd() * 4)] : EVEN[Math.floor(rnd() * 4)]; };
    const pickBeats = () => { prime = rnd() < 0.2; bBeats = prime ? [3, 5][Math.floor(rnd() * 2)] : [1, 2, 2, 4][Math.floor(rnd() * 4)]; };
    function hitA() { const red = rnd() < RED || (o.forceRed > 0 && ++o.hitsOn >= 3 && o.forceRed--); flash = Math.min(4, STEP); const k = 1 + Math.floor(rnd() * 3); if (red) o.redHold = 0; clear(); const so = Math.floor(rnd() * 97); if (red) { pickTex(); patches(); mx.clearRect(0, 0, W, H); mx.fillStyle = '#fff'; o.redHold = 5; } for (let y = 0; y < H; y++) for (let i = 0; i < W; i++) { if (red && ((i >> k) * 7 + (y >> k) * 13 + so) % 9 < 2) { x.fillStyle = PAL[4]; x.fillRect(i, y, 1, 1); mx.fillRect(i, y, 1, 1); o.maskOn = true; continue; } const v = ((i >> k) + (y >> k) + Math.floor(rnd() * 2)) % 4; if (bayer[y & 3][i & 3] < v * 4) { x.fillStyle = PAL[v]; x.fillRect(i, y, 1, 1); } } }
    function hitB() {
      const red = rnd() < RED; if (red) pickTex();
      slices = []; for (let i = 0, n = 3 + Math.floor(rnd() * 5); i < n; i++) slices.push({ y: Math.floor(rnd() * H), h: 1 + Math.floor(rnd() * 6), dx: Math.floor((rnd() - 0.5) * 24 + Math.sin(o.tx * Math.PI / 180) * 24) });
      blocks = []; for (let i = 0, n = 2 + Math.floor(rnd() * 4); i < n; i++) { const s = 4 * (1 + Math.floor(rnd() * 3)); blocks.push({ x: Math.floor(rnd() * W / 4) * 4, y: Math.floor(rnd() * H / 4) * 4, w: s, h: s * (1 + Math.floor(rnd() * 2)), c: (k => red && k === 3 ? 4 : k)(1 + Math.floor(rnd() * 3)), life: Math.min(STEP, 3 + Math.floor(rnd() * 4)) }); }
    }
    function crash() { inv = prime ? 4 : 3; for (let i = 0, n = prime ? 50 : 30; i < n; i++) { x.fillStyle = PAL[Math.floor(rnd() * 4)]; x.fillRect(Math.floor(rnd() * W / 2) * 2, Math.floor(rnd() * H), Math.floor(rnd() * 18), 1 + Math.floor(rnd() * 3)); } }
    function hit(B, s) { const a = B.a.includes(s), b = B.b.includes(s); if (a && b) { hitA(); hitB(); crash(); } else if (a) hitA(); else if (b) hitB(); }
    function decay() {
      if (flash > 0 && --flash === 0) clear();
      if (o.redHold > 0 && --o.redHold === 0) redOff();
      for (const s of slices) { const d = x.getImageData(0, s.y, W, s.h); x.putImageData(d, s.dx, s.y); if (o.maskOn) { const m = mx.getImageData(0, s.y, W, s.h); mx.clearRect(0, s.y, W, s.h); mx.putImageData(m, s.dx, s.y); } s.dx = Math.round(s.dx * 0.5); }
      slices = slices.filter(s => s.dx !== 0);
      for (const b of blocks) { const on = b.life % 2; x.fillStyle = PAL[on ? b.c : 0]; x.fillRect(b.x, b.y, b.w, b.h); if (b.c === 4) { if (on) { mx.fillStyle = '#fff'; mx.fillRect(b.x, b.y, b.w, b.h); o.maskOn = true; } else mx.clearRect(b.x, b.y, b.w, b.h); } b.life--; }
      blocks = blocks.filter(b => b.life > 0);
      if (inv > 0) { const d = x.getImageData(0, 0, W, H), p = d.data; for (let i = 0; i < p.length; i += 4) for (let k = 0; k < 3; k++) p[i + k] = 16 + (239 - p[i + k]) * DIM; x.putImageData(d, 0, 0); inv--; }
      stampRed();
    }
    function dust(dt) {
      x.fillStyle = 'rgba(16,16,16,' + (0.55 - T * 0.35) + ')'; x.fillRect(0, 0, W, H);
      const tx = Math.sin(o.tx * Math.PI / 180) * 0.7, jit = T * T * 1.6;
      for (const p of P) {
        p.ph += dt * (1 + T * 6);
        let ax = 0, ay = 0;
        if (o.px >= 0) { const dx = o.px - p.x, dy = o.py - p.y, d2 = dx * dx + dy * dy + 4; if (d2 < 600) { ax = dx / d2 * 1.2; ay = dy / d2 * 1.2; } }
        p.vx = (p.vx + ax * dt * 4) * 0.96; p.vy = (p.vy + ay * dt * 4) * 0.96;
        p.x += (p.vx + tx * p.z) * dt * 25 * p.z + (rnd() - 0.5) * jit; p.y += (p.vy + 0.015) * dt * 25 * p.z + (rnd() - 0.5) * jit;
        p.x = ((p.x % W) + W) % W; p.y = ((p.y % H) + H) % H;
        if (p.z >= 0.35 + T * 0.65) continue;
        const tw = 0.5 + 0.5 * Math.sin(p.ph * 3); let v = 22 + p.z * (40 + T * 80) * tw; if (rnd() < T * 0.02) v = 180;
        v = Math.round(16 + (v - 16) * DIM);
        x.fillStyle = 'rgb(' + v + ',' + v + ',' + (v + 4) + ')'; x.fillRect(p.x | 0, p.y | 0, 1, 1);
        if (T > 0.6 && rnd() < (T - 0.6) * 0.15) x.fillRect(p.x | 0, p.y | 0, 1 + Math.floor(rnd() * 3 * T), 1);
      }
    }
    // t = Spielzeit im Track, landed = Spielzeit, ab der das Logo steht
    o.tick = (t, landed) => {
      const dt = 0.04;
      if (first < 0) { first = landed + 2 + Math.floor(rnd() * 2); firstEnd = first + 2 + Math.floor(rnd() * 2); }
      const on = (t >= first && t < firstEnd) || t < until;
      if (on && !wasOn) { bar = 0; step = 0; cnt = 0; lastStep = -1; pick(); pickBeats(); if (bl) bStart = Math.floor((t - b0) / bl); clear(); }
      if (!on && wasOn) { o.redHold = 0; clear(); slices = []; blocks = []; inv = 0; flash = 0; }
      wasOn = on;
      if (on) {
        if (bl) {
          const pos = (t - b0) / bl;
          while (pos >= bStart + bBeats) { bStart += bBeats; bar = (bar + 1) % BARS.length; lastStep = -1; pickBeats(); }
          const B = BARS[bar]; STEP = Math.max(2, Math.round(bBeats * bl / B.len / 0.04));
          const s = Math.floor((pos - bStart) / bBeats * B.len); if (s !== lastStep && s >= 0 && s < B.len) { lastStep = s; hit(B, s); }
        } else {
          const B = BARS[bar]; if (cnt === 0) hit(B, step);
          if (++cnt >= STEP) { cnt = 0; if (++step >= B.len) { step = 0; bar = (bar + 1) % BARS.length; pick(); } }
        }
        decay(); return;
      }
      const bi = bl ? Math.floor((t - b0) / bl) : Math.floor(t / 0.5), onBeat = bi !== lastBeat; lastBeat = bi;
      T = Math.min(1, T + dt * (0.06 + o.tilt * 0.08) + o.pv * 0.004); o.pv *= 0.85;
      if (t > firstEnd && (o.kick || (onBeat && rnd() < Math.pow(T, 3) * 0.35))) {
        o.kick = false; let end = t + [2, 3, 5][Math.floor(rnd() * 3)];
        if (bl) end = b0 + Math.round((end - b0) / bl) * bl;
        until = Math.max(t + 1, end); T = 0.08; return;
      }
      o.kick = false; dust(dt);
    };
    o.still = () => { T = 0.45; clear(); for (let i = 0; i < 60; i++) dust(0.04); };   // Standbild: ruhiger Bit-Staub
    clear();
    return o;
  }

  let fxLayer = null;   // Glitch-Ebene hinter dem Logo (das FX-Objekt; nur gesetzt, wenn der Glitch läuft)
  const tmp = document.createElement('canvas'); tmp.width = 1080; tmp.height = 1920; const tg = tmp.getContext('2d');
  function draw(fi, a) {
    g.fillStyle = '#101010'; g.fillRect(0, 0, 1080, 1920);
    if (fxLayer) {
      g.imageSmoothingEnabled = false; g.drawImage(fxLayer.cv, 0, 0, 1080, 1920); g.imageSmoothingEnabled = true;
      const L = window.WM_TEX || [], im = L.length ? L[fxLayer.tex[0] % L.length] : null;
      if (fxLayer.maskOn && im && im.naturalWidth) {   // kleines Fenster in die Malerei (1–2 %), nur im roten Blitz
        const [, sc, ox, oy] = fxLayer.tex, s = Math.max(1080 / im.naturalWidth, 1920 / im.naturalHeight) * sc, dw = im.naturalWidth * s, dh = im.naturalHeight * s;
        tg.globalCompositeOperation = 'source-over'; tg.clearRect(0, 0, 1080, 1920); tg.drawImage(im, -(dw - 1080) * ox, -(dh - 1920) * oy, dw, dh);
        tg.globalCompositeOperation = 'destination-in'; tg.imageSmoothingEnabled = false; tg.drawImage(fxLayer.pk, 0, 0, 1080, 1920); tg.globalCompositeOperation = 'source-over';
        g.drawImage(tmp, 0, 0);
      }
    }
    if (fi) { if (fxLayer) g.globalCompositeOperation = 'lighten'; g.drawImage(fi, 0, 420, 1080, 1080); g.globalCompositeOperation = 'source-over'; }
    g.globalAlpha = a; g.fillStyle = '#fff'; g.textAlign = 'center';
    g.font = '500 54px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '14px';
    const words = $('st-t1').value.toUpperCase().split(' '), lines = []; let l = '';
    for (const w of words) { const t = l ? l + ' ' + w : w; if (g.measureText(t).width > 900 && l) { lines.push(l); l = w; } else l = t; }
    lines.push(l); lines.forEach((ln, i) => g.fillText(ln, 540, 300 - (lines.length - 1) * 70 + i * 70));
    g.font = '400 34px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '12px';
    g.fillStyle = '#bbb'; g.fillText($('st-t2').value.toUpperCase(), 540, 1680);
    g.globalAlpha = 1; if ('letterSpacing' in g) g.letterSpacing = '0px';
  }
  let stillFx = makeFX(S.bpm); stillFx.still();
  const still = async () => { fxLayer = stillFx; draw(await getF(cur), 1); };
  ['st-t1', 'st-t2'].forEach(id => $(id).addEventListener('input', still));
  $('st-s').addEventListener('input', () => $('st-sv').textContent = $('st-s').value);
  still();
  const fresh = () => { nextLogo(); stillFx = makeFX(S.bpm); stillFx.still(); still(); };   // nach jedem Sichern: neues Logo

  const fname = ext => 'wrongmoon_story_' + S.title.replace(/[^A-Za-z0-9äöüÄÖÜß]+/g, '_').slice(0, 40) + '.' + ext;
  // Ergebnis anbieten: „Sichern“ öffnet das Teilen-Menü (dort „Bild/Video sichern“ → Fotos); sonst normaler Download
  function offer(blob, name, label) {
    box.innerHTML = '';
    const file = new File([blob], name, { type: blob.type });
    const canShare = navigator.canShare && navigator.canShare({ files: [file] });
    const b = document.createElement('button'); b.type = 'button'; b.textContent = canShare ? label + ' sichern' : label + ' herunterladen';
    b.addEventListener('click', async () => {
      if (canShare) { try { await navigator.share({ files: [file] }); return; } catch (e) { if (e && e.name === 'AbortError') return; } }
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
    });
    box.appendChild(b);
    say(canShare ? 'Fertig. Auf „' + b.textContent + '“ tippen, dann im Menü „' + (label === 'Video' ? 'Video' : 'Bild') + ' sichern“ wählen: Es landet in deinen Fotos.' : 'Fertig.');
  }

  $('st-img').addEventListener('click', async () => { await still(); c.toBlob(b => { if (b) { offer(b, fname('png'), 'Bild'); fresh(); } else say('Bild ging nicht.'); }, 'image/png'); });

  let buf = null, ctx = null;
  async function audio() {
    const AC = window.AudioContext || window.webkitAudioContext; ctx = ctx || new AC(); if (ctx.state !== 'running') await ctx.resume();
    if (!buf) {
      say('Lade den Track …');
      const r = await fetch(S.src, { credentials: 'same-origin' }); if (!r.ok) throw new Error('Track lädt nicht (' + r.status + ')');
      const ab = await r.arrayBuffer();
      buf = await new Promise((ok, no) => { const p = ctx.decodeAudioData(ab, ok, no); if (p && p.then) p.then(ok, no); });
      $('st-s').max = Math.max(0, Math.floor(buf.duration) - 1); say('');
    }
    return buf;
  }
  const clipStart = len => Math.min(+$('st-s').value, Math.max(0, buf.duration - len));
  function source(dest, len) {
    const start = clipStart(len);
    const src = ctx.createBufferSource(), gn = ctx.createGain(); src.buffer = buf; src.connect(gn); gn.connect(dest);
    const t = ctx.currentTime + 0.05; gn.gain.setValueAtTime(0, t); gn.gain.linearRampToValueAtTime(1, t + 0.4); gn.gain.setValueAtTime(1, t + len - 0.8); gn.gain.linearRampToValueAtTime(0, t + len);
    src.start(t, start, len); return src;
  }
  let hearing = null;
  $('st-hear').addEventListener('click', async () => {
    try {
      if (hearing) { hearing.stop(); hearing = null; $('st-hear').textContent = 'Ausschnitt anhören'; return; }
      await audio(); hearing = source(ctx.destination, +$('st-len').value); $('st-hear').textContent = 'Stopp';
      hearing.onended = () => { hearing = null; $('st-hear').textContent = 'Ausschnitt anhören'; };
    } catch (e) { say('Fehler: ' + e.message); }
  });

  // Mitspielen während der Aufnahme: Kippen, Schütteln, Finger aufs Bild
  let live = null, asked = false, la = null;
  addEventListener('deviceorientation', e => { if (live && e.gamma != null) { live.tx = Math.max(-45, Math.min(45, e.gamma)); live.tilt = Math.min(1, (Math.abs(e.gamma) + Math.abs((e.beta || 45) - 45)) / 60); } });
  addEventListener('devicemotion', e => {
    const a = e.accelerationIncludingGravity; if (!a || a.x == null) return;
    if (live && la && Math.abs(a.x - la.x) + Math.abs(a.y - la.y) + Math.abs(a.z - la.z) > 24) live.kick = true;
    la = { x: a.x, y: a.y, z: a.z };
  });
  const ptr = e => { if (!live) return; const r = c.getBoundingClientRect(), nx = (e.clientX - r.left) / r.width * 54, ny = (e.clientY - r.top) / r.height * 96; if (live.px >= 0) live.pv += Math.min(20, Math.hypot(nx - live.px, ny - live.py)); live.px = nx; live.py = ny; };
  c.addEventListener('pointerdown', ptr); c.addEventListener('pointermove', e => { if (e.pointerType === 'mouse' || e.buttons) ptr(e); });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(ev => c.addEventListener(ev, () => { if (live) live.px = live.py = -1; }));

  $('st-vid').addEventListener('click', async () => {
    const btn = $('st-vid'); btn.disabled = true; box.innerHTML = '';
    if (!asked) {   // iPhone/iPad: einmal nach Bewegung fragen (muss direkt im Tippen passieren)
      asked = true;
      try { if (window.DeviceOrientationEvent && typeof DeviceOrientationEvent.requestPermission === 'function') DeviceOrientationEvent.requestPermission().catch(() => {}); } catch (e) {}
      try { if (window.DeviceMotionEvent && typeof DeviceMotionEvent.requestPermission === 'function') DeviceMotionEvent.requestPermission().catch(() => {}); } catch (e) {}
    }
    try {
      if (!window.MediaRecorder || !c.captureStream) throw new Error('Dieser Browser kann keine Videos aufnehmen.');
      await audio(); const len = +$('st-len').value;
      say('Lade Bilder …'); await Promise.all(Array.from({ length: S.frames }, (_, i) => getF(i)));
      const dest = ctx.createMediaStreamDestination();
      const stream = new MediaStream([...c.captureStream(30).getVideoTracks(), ...dest.stream.getAudioTracks()]);
      const types = ['video/mp4;codecs=avc1,mp4a', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm'];
      const mt = types.find(t => MediaRecorder.isTypeSupported(t)) || '';
      const rec = new MediaRecorder(stream, mt ? { mimeType: mt, videoBitsPerSecond: 6000000 } : {}); const chunks = [];
      rec.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
      const stopped = new Promise(r => { rec.onstop = r; });
      const fx = makeFX(S.bpm), start = clipStart(len); live = fx;
      rec.start(1000); const src = source(dest, len); const t0 = performance.now(), flick = Math.min(3, len / 3);
      const off = Math.floor(Math.random() * S.frames);   // Karussell beginnt bei jeder Aufnahme an einer zufälligen Stelle
      let tick = 0;
      await new Promise(resolve => {
        const frame = async () => {
          const s = (performance.now() - t0) / 1000;
          if (s >= len + 0.1) return resolve();
          if (s < flick) { fxLayer = null; draw(await getF((off + Math.floor(s * 25)) % S.frames), 0); }
          else {
            if (!tick) tick = flick;
            while (tick + 0.04 <= s) { fx.tick(start + tick, start + flick); tick += 0.04; }
            fxLayer = fx; draw(await getF(cur), Math.min(1, (s - flick) / 0.8));
          }
          say('Nehme auf … ' + Math.max(1, Math.ceil(len - s)) + ' s');
          requestAnimationFrame(frame);
        };
        frame();
      });
      live = null;
      say('Speichere …');
      try { rec.requestData(); } catch (e) {}
      try { rec.stop(); } catch (e) {}
      await Promise.race([stopped, new Promise(r => setTimeout(r, 4000))]);   // nicht ewig warten
      try { src.stop(); } catch (e) {}
      stream.getTracks().forEach(t => t.stop());
      if (!chunks.length) throw new Error('Die Aufnahme kam leer zurück. Bitte noch einmal versuchen, sonst Claude Bescheid geben.');
      const type = (rec.mimeType || mt || 'video/mp4').split(';')[0];
      offer(new Blob(chunks, { type }), fname(type.includes('mp4') ? 'mp4' : 'webm'), 'Video');
      fresh();
    } catch (e) { live = null; say('Fehler: ' + e.message); still(); }
    btn.disabled = false;
  });
})();
