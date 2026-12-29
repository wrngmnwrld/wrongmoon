// WRONG MOON · Lo-Fi-8-Bit-Glitch
// Zwei Schichten im Wechsel 2:3, 2:3, 3:4; beide gleichzeitig = Crash. Helligkeit 90 % vom Original, damit das Logo vorne steht.
// Modus „carousel“ (wrongmoon.net): läuft mit dem Karussell im 40-ms-Raster, Schrittlängen 3, 4, 6, 8 Bilder, ab und zu eine Primzahl.
// Modus „click“ (wrongmoon.world): Karussell bleibt ruhig; erst wenn ein Track läuft, glitcht es hinter dem Standbild,
//   im Tempo des Tracks (BPM aus dem Admin, window.WM_BPM). Ohne Tempo: eigener Rhythmus wie oben. Pause = steht still.
//   Nicht durchgehend: erster Blitz 2 oder 3 s nach Musikstart (im Admin gemessen, Stille davor zählt nicht), 2 oder 3 s lang;
//   danach Blitze von 2, 3 oder 5 s mit Pausen von 5, 7, 11 oder 13 s, auf den Schlag gesetzt.
(() => {
  const cv = document.getElementById('fx');
  if (!cv) return;
  const MODE = cv.dataset.mode === 'click' || cv.dataset.mode === 'dust' ? 'click' : 'carousel';
  const DUST = cv.dataset.mode === 'dust';   // Testseite: Bit-Staub als Spannungsfeld statt festem Blitz-Zeitplan
  const x = cv.getContext('2d');
  const body = document.body, audio = document.getElementById('audio');
  const BPM = window.WM_BPM || {};
  const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const DIM = 0.9;   // Helligkeit des Glitch: 90 % vom Original
  const PAL = ['#101010', '#2b2b2f', '#65656c', '#b6b6bb', '#b3262c'];   // Original #101010 #2e2e32 #6e6e76 #c8c8ce, auf 90 % abgedunkelt; [4] = Rot
  const RED = 0.02;   // Karussell (net): in 2 % der Treffer ersetzt Rot den hellsten Ton (nie flächig, nie im Crash)
  const REDS = 3;     // Track läuft (world): genau 3 rote Momente pro Track, zufällig verteilt
  let redPlan = null;
  function redDue() {   // world: ist ein roter Moment fällig? Fällt er in eine ruhige Phase, kommt er im nächsten Ausbruch
    if (MODE !== 'click' || !audio) return false;
    const t = audio.currentTime;
    if (!redPlan) { const d = isFinite(audio.duration) && audio.duration > 20 ? audio.duration : 180; redPlan = Array.from({ length: REDS }, () => 3 + rnd() * (d * 0.9 - 3)).sort((a, b) => a - b); }
    if (!redPlan.length || t < redPlan[0]) return false;
    redPlan.shift(); if (redPlan.length && redPlan[0] < t + 5) redPlan[0] = t + 5 + rnd() * 4;   // mindestens 5 s Abstand
    return true;
  }
  const BG = PAL[0];
  const TEX = () => window.WM_TEX || [];
  const mk = document.createElement('canvas'), mx = mk.getContext('2d');
  // Malerei-Fenster (Material direkt, aber nur 1–2 % der Fläche und nur im kurzen roten Blitz)
  const pk = document.createElement('canvas'), px2 = pk.getContext('2d');
  const tc = document.getElementById('fxt'), tx = tc ? tc.getContext('2d') : null;
  const RED_MS = 5;   // roter Blitz: 5 × 40 ms = 0,2 s
  function redOff() {   // Blitz vorbei: rote Pixel sofort weg, Malerei-Fenster weg
    if (maskOn) { const md = mx.getImageData(0, 0, W, H).data; x.fillStyle = BG; for (let j = 0; j < W * H; j++) if (md[j * 4 + 3]) x.fillRect(j % W, (j / W) | 0, 1, 1); }
    mx.clearRect(0, 0, W, H); maskOn = false; px2.clearRect(0, 0, W, H); if (tx) tx.clearRect(0, 0, tc.width, tc.height);
  }
  function patches() {   // ein bis drei Rechtecke, zusammen 1–2 % der Fläche
    px2.clearRect(0, 0, W, H); px2.fillStyle = '#fff';
    const n = 1 + Math.floor(rnd() * 3), area = W * H * (0.01 + rnd() * 0.01) / n;
    for (let k = 0; k < n; k++) { const ar = 0.3 + rnd() * 3, w = Math.max(1, Math.round(Math.sqrt(area * ar))), h = Math.max(1, Math.round(area / w)); px2.fillRect(Math.floor(rnd() * (W - w)), Math.floor(rnd() * (H - h)), w, h); }
  }
  function drawPhoto() {
    if (!tx) return; tx.clearRect(0, 0, tc.width, tc.height); if (!maskOn) return;
    const L = TEX(), im = L.length ? L[texI % L.length] : null; if (!im || !im.naturalWidth) return;
    const s = Math.max(tc.width / im.naturalWidth, tc.height / im.naturalHeight) * texS, dw = im.naturalWidth * s, dh = im.naturalHeight * s;
    tx.globalCompositeOperation = 'source-over'; tx.drawImage(im, -(dw - tc.width) * texX, -(dh - tc.height) * texY, dw, dh);
    tx.globalCompositeOperation = 'destination-in'; tx.imageSmoothingEnabled = false; tx.drawImage(pk, 0, 0, tc.width, tc.height); tx.globalCompositeOperation = 'source-over';
  }
  let texI = 0, texS = 1, texX = 0, texY = 0, maskOn = false, redHold = 0;   // redHold: wie lange ein roter Moment stehen bleibt (in 40-ms-Schritten)
  let W = 80, H = 80;
  const clear = () => { x.fillStyle = BG; x.fillRect(0, 0, W, H); if (redHold > 0) return; mx.clearRect(0, 0, W, H); maskOn = false; px2.clearRect(0, 0, W, H); if (tx) tx.clearRect(0, 0, tc.width, tc.height); };
  const pickTex = () => { texI = Math.floor(rnd() * 2); texS = 1 + rnd() * 0.6; texX = rnd(); texY = rnd(); sampleTex(); };
  // Rot als Interpretation der Malerei: die gemalte Textur (js/pigment.js) wird nur gelesen (hell/dunkel, Struktur)
  // und in grobe Pixel mit vier Rottönen übersetzt, kein Bild, kein Fotorealismus
  const RAMP = ['#1a0e10', '#3a1b1b', '#8c1c22', '#bf2f2c'];
  const sm = document.createElement('canvas'), sg = sm.getContext('2d');
  let tl = null;
  function sampleTex() {
    sm.width = W; sm.height = H; tl = new Float32Array(W * H);
    const L = TEX(), im = L.length ? L[texI % L.length] : null;
    if (!im || !im.naturalWidth) { for (let i = 0; i < tl.length; i++) tl[i] = rnd(); return; }
    const s = Math.max(W / im.naturalWidth, H / im.naturalHeight) * texS, dw = im.naturalWidth * s, dh = im.naturalHeight * s;
    sg.drawImage(im, -(dw - W) * texX, -(dh - H) * texY, dw, dh);
    const d = sg.getImageData(0, 0, W, H).data; let lo = 1e9, hi = -1e9;
    for (let i = 0; i < tl.length; i++) { const v = d[i * 4] * 0.5 + d[i * 4 + 1] * 0.3 + d[i * 4 + 2] * 0.2; tl[i] = v; if (v < lo) lo = v; if (v > hi) hi = v; }
    const r = Math.max(1, hi - lo); for (let i = 0; i < tl.length; i++) tl[i] = (tl[i] - lo) / r;
  }
  function drawTex() {   // wo die Maske gesetzt ist: Textur-Helligkeit per Raster-Dithering in vier Rottöne
    if (!maskOn || !tl || tl.length !== W * H) return;
    const md = mx.getImageData(0, 0, W, H).data;
    for (let y = 0; y < H; y++) for (let i = 0; i < W; i++) {
      const j = y * W + i; if (!md[j * 4 + 3]) continue;
      const lv = Math.max(0, Math.min(3, Math.floor(tl[j] * 3.99 + (bayer[y & 3][i & 3] / 16 - 0.5) * 1.2)));
      x.fillStyle = RAMP[lv]; x.fillRect(i, y, 1, 1);
    }
  }

  function size() {
    if (tc) { const f = Math.min(1, 1100 / Math.max(innerWidth, innerHeight)); tc.width = Math.round(innerWidth * f); tc.height = Math.round(innerHeight * f); }
    const a = innerWidth / Math.max(1, innerHeight);
    if (a >= 1) { W = 96; H = Math.max(24, Math.round(96 / a)); } else { H = 96; W = Math.max(24, Math.round(96 * a)); }
    cv.width = W; cv.height = H; mk.width = W; mk.height = H; pk.width = W; pk.height = H;
    clear();
  }
  size(); addEventListener('resize', size);

  let seed = Math.floor(Math.random() * 1e6) + 1;
  const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
  const BARS = [
    { a: [0, 3], b: [0, 2, 4], len: 6 },          // 2 : 3
    { a: [0, 3], b: [0, 2, 4], len: 6 },          // 2 : 3
    { a: [0, 4, 8], b: [0, 3, 6, 9], len: 12 }    // 3 : 4
  ];
  const EVEN = [3, 4, 6, 8], PRIME = [5, 7, 11, 13];
  let bar = 0, step = 0, cnt = 0, STEP = 4, prime = false;
  const pick = () => { prime = rnd() < 0.2; STEP = prime ? PRIME[Math.floor(rnd() * 4)] : EVEN[Math.floor(rnd() * 4)]; };
  pick();

  const bayer = [[0, 8, 2, 10], [12, 4, 14, 6], [3, 11, 1, 9], [15, 7, 13, 5]];
  let flash = 0, slices = [], blocks = [], inv = 0;
  function hitA() {
    const red = MODE === 'click' ? redDue() : rnd() < RED;
    flash = Math.min(4, STEP);
    const k = 1 + Math.floor(rnd() * 3);
    if (red) redHold = 0;
    clear(); const so = Math.floor(rnd() * 97); if (red) { pickTex(); patches(); mx.clearRect(0, 0, W, H); mx.fillStyle = '#fff'; redHold = RED_MS; }
    for (let y = 0; y < H; y++) for (let i = 0; i < W; i++) {
      if (red && ((i >> k) * 7 + (y >> k) * 13 + so) % 9 < 2) { x.fillStyle = PAL[4]; x.fillRect(i, y, 1, 1); mx.fillRect(i, y, 1, 1); maskOn = true; continue; }   // ganze Felder: dort die Malerei
      const v = ((i >> k) + (y >> k) + Math.floor(rnd() * 2)) % 4;
      if (bayer[y & 3][i & 3] < v * 4) { x.fillStyle = PAL[v]; x.fillRect(i, y, 1, 1); }
    }
  }
  function hitB() {
    const red = MODE !== 'click' && rnd() < RED; if (red) pickTex();
    slices = [];
    for (let i = 0, n = 3 + Math.floor(rnd() * 5); i < n; i++) slices.push({ y: Math.floor(rnd() * H), h: 1 + Math.floor(rnd() * 6), dx: Math.floor((rnd() - 0.5) * 30 + Math.sin(tiltX * Math.PI / 180) * 30) });   // Zeilen rutschen in Kipprichtung
    blocks = [];
    for (let i = 0, n = 2 + Math.floor(rnd() * 4); i < n; i++) {
      const s = 4 * (1 + Math.floor(rnd() * 4));
      blocks.push({ x: Math.floor(rnd() * W / 4) * 4, y: Math.floor(rnd() * H / 4) * 4, w: s, h: s * (1 + Math.floor(rnd() * 2)), c: (k => red && k === 3 ? 4 : k)(1 + Math.floor(rnd() * 3)), life: Math.min(STEP, 3 + Math.floor(rnd() * 4)) });
    }
  }
  function crash() {
    inv = prime ? 4 : 3;
    for (let i = 0, n = prime ? 70 : 40; i < n; i++) {
      x.fillStyle = PAL[Math.floor(rnd() * 4)];
      x.fillRect(Math.floor(rnd() * W / 2) * 2, Math.floor(rnd() * H), Math.floor(rnd() * 24), 1 + Math.floor(rnd() * 3));
    }
  }
  function hit(B, s) {
    const a = B.a.includes(s), b = B.b.includes(s);
    if (a && b) { hitA(); hitB(); crash(); } else if (a) hitA(); else if (b) hitB();
  }
  function decay() {
    if (flash > 0 && --flash === 0) clear();
    if (redHold > 0 && --redHold === 0) redOff();
    for (const s of slices) { const d = x.getImageData(0, s.y, W, s.h); x.putImageData(d, s.dx, s.y); if (maskOn) { const m = mx.getImageData(0, s.y, W, s.h); mx.clearRect(0, s.y, W, s.h); mx.putImageData(m, s.dx, s.y); } s.dx = Math.round(s.dx * 0.5); }
    slices = slices.filter(s => s.dx !== 0);
    for (const b of blocks) { const on = b.life % 2; x.fillStyle = PAL[on ? b.c : 0]; x.fillRect(b.x, b.y, b.w, b.h); if (b.c === 4) { if (on) { mx.fillStyle = '#fff'; mx.fillRect(b.x, b.y, b.w, b.h); maskOn = true; } else mx.clearRect(b.x, b.y, b.w, b.h); } b.life--; }
    blocks = blocks.filter(b => b.life > 0);
    if (inv > 0) {
      const d = x.getImageData(0, 0, W, H), p = d.data;
      for (let i = 0; i < p.length; i += 4) for (let c = 0; c < 3; c++) p[i + c] = 16 + (239 - p[i + c]) * DIM;   // invertieren, ebenfalls auf 90 %
      x.putImageData(d, 0, 0); inv--;
    }
    drawTex(); drawPhoto();
  }

  // eigener Rhythmus: Schritte in Karussell-Bildern (40 ms)
  function tickFrames() {
    const B = BARS[bar];
    if (cnt === 0) hit(B, step);
    if (++cnt >= STEP) { cnt = 0; if (++step >= B.len) { step = 0; bar = (bar + 1) % BARS.length; pick(); } }
    decay();
  }

  // im Tempo des Tracks: ein Takt dauert 1, 2 oder 4 Schläge, ab und zu 3 oder 5 (der Stolperer); folgt der Abspielzeit
  let bStart = 0, bBeats = 2, lastStep = -1, curId = '';
  const pickBeats = () => { prime = rnd() < 0.2; bBeats = prime ? [3, 5][Math.floor(rnd() * 2)] : [1, 2, 2, 4][Math.floor(rnd() * 4)]; };
  function resetMusic() { if (DUST) dustReset(); redPlan = null; redHold = 0; sched = []; wasOn = false; bar = 0; step = 0; cnt = 0; bStart = 0; lastStep = -1; pick(); pickBeats(); clear(); slices = []; blocks = []; inv = 0; flash = 0; }
  function hitMusic(info) {   // läuft bei jedem Bildaufbau, damit die Treffer genau auf dem Schlag sitzen
    const bl = 60 / info[0], pos = (audio.currentTime - info[1]) / bl;
    if (pos >= 0) {
      if (pos < bStart - 0.5) { bStart = Math.floor(pos); lastStep = -1; }   // zurückgespult
      while (pos >= bStart + bBeats) { bStart += bBeats; bar = (bar + 1) % BARS.length; lastStep = -1; pickBeats(); }
      const B = BARS[bar];
      STEP = Math.max(2, Math.round(bBeats * bl / B.len / 0.04));
      const s = Math.floor((pos - bStart) / bBeats * B.len);
      if (s !== lastStep && s < B.len) { lastStep = s; hit(B, s); }
    }
  }

  // Blitze: Zeitplan pro Track, hängt nur an der Spielzeit (Zurückspulen passt)
  let sched = [], wasOn = false;
  function burstAt(t, info) {
    const bpm = info && info[0] > 0 ? info[0] : 0, bl = bpm ? 60 / bpm : 0, b0 = info ? info[1] : 0;
    const snap = v => bl ? b0 + Math.max(0, Math.round((v - b0) / bl)) * bl : v;
    while (!sched.length || sched[sched.length - 1][1] < t + 1) {
      const prev = sched[sched.length - 1];
      if (!prev) { const s0 = (info && info[2] > 0 ? info[2] : 0) + [2, 3][Math.floor(rnd() * 2)]; sched.push([s0, s0 + [2, 3][Math.floor(rnd() * 2)]]); continue; }
      const start = snap(prev[1] + [5, 7, 11, 13][Math.floor(rnd() * 4)]);
      sched.push([start, Math.max(start + 1, snap(start + [2, 3, 5][Math.floor(rnd() * 3)]))]);
    }
    for (const b of sched) { if (t < b[0]) return false; if (t < b[1]) return true; }
    return false;
  }


  // Bit-Staub (Modus „dust“, Testseite wrongmoon.net): ferner Staub als Spannungsfeld, das im Takt in Glitches ausbricht.
  // Spannung steigt mit der Zeit, mit Kippen, schnellem Ziehen, nachts und bei Wiederkehr; Schütteln bricht sofort aus.
  const DP = [];
  let T = 0, firstAt = -1, firstEnd = -1, burstUntil = -1, lastT = 0, lastBeat = -1, kick = false;
  let tiltX = 0, tiltY = 0, ptrX = -1, ptrY = -1, ptrV = 0, boost = 1;
  if (DUST) {
    try { const h = new Date().getHours(); if (h >= 22 || h < 6) boost *= 1.5; const dv = JSON.parse(localStorage.getItem('wm_dev') || '{}'); boost *= 1 + Math.min(20, dv.full || 0) * 0.03; } catch (e) {}
    for (let i = 0; i < 520; i++) DP.push({ x: rnd() * 96, y: rnd() * 96, z: 0.25 + rnd() * 0.75, ph: rnd() * 6.28, vx: (rnd() - 0.5) * 0.04, vy: (rnd() - 0.5) * 0.04 });
    // Kippen und Schütteln (iPhone/iPad fragen beim ersten Tippen einmal nach Erlaubnis)
    let asked = false;
    const askMotion = window.WM_askMotion = () => {   // vor dem Vollbild aufrufen: Safari erlaubt die Frage nur direkt beim Tippen
      if (asked) return; asked = true;
      try { if (window.DeviceOrientationEvent && typeof DeviceOrientationEvent.requestPermission === 'function') DeviceOrientationEvent.requestPermission().catch(() => {}); } catch (e) {}
      try { if (window.DeviceMotionEvent && typeof DeviceMotionEvent.requestPermission === 'function') DeviceMotionEvent.requestPermission().catch(() => {}); } catch (e) {}
    };
    addEventListener('click', askMotion);
    // Kippen relativ zum Bildschirm: im Querformat (iPad) sind die Achsen des Geräts vertauscht
    const scrAngle = () => { let a = 0; try { a = screen.orientation && screen.orientation.angle != null ? screen.orientation.angle : (window.orientation || 0); } catch (e) {} return ((a % 360) + 360) % 360; };
    addEventListener('deviceorientation', e => {
      if (e.gamma == null || e.beta == null) return;
      const b = e.beta, g = e.gamma, ang = scrAngle(); let sx, sy;
      if (ang === 90) { sx = b; sy = -g - 45; } else if (ang === 270) { sx = -b; sy = g - 45; } else if (ang === 180) { sx = -g; sy = -b - 45; } else { sx = g; sy = b - 45; }
      tiltX = Math.max(-45, Math.min(45, sx)); tiltY = Math.max(-45, Math.min(45, sy));
    });
    let la = null;
    addEventListener('devicemotion', e => {
      const a = e.accelerationIncludingGravity; if (!a || a.x == null) return;
      if (la && Math.abs(a.x - la.x) + Math.abs(a.y - la.y) + Math.abs(a.z - la.z) > 24) kick = true;
      la = { x: a.x, y: a.y, z: a.z };
    });
    // Finger ziehen oder Maus: Staub sammelt sich, schnelle Bewegung erhöht die Spannung
    const ptr = e => {
      if (!body.classList.contains('stopped')) return;
      const nx = e.clientX / innerWidth * W, ny = e.clientY / innerHeight * H;
      if (ptrX >= 0) ptrV += Math.min(20, Math.hypot(nx - ptrX, ny - ptrY));
      ptrX = nx; ptrY = ny;
    };
    addEventListener('pointerdown', ptr); addEventListener('pointermove', e => { if (e.pointerType === 'mouse' || e.buttons) ptr(e); });
    ['pointerup', 'pointercancel', 'pointerleave', 'blur'].forEach(ev => addEventListener(ev, () => { ptrX = ptrY = -1; }));
  }
  function dustReset() { T = 0; firstAt = -1; firstEnd = -1; burstUntil = -1; lastT = 0; lastBeat = -1; kick = false; }
  function dustOn(t, info) {
    if (t < lastT - 1) burstUntil = -1;   // zurückgespult
    lastT = t;
    if (firstAt < 0) { firstAt = (info && info[2] > 0 ? info[2] : 0) + [2, 3][Math.floor(rnd() * 2)]; firstEnd = firstAt + [2, 3][Math.floor(rnd() * 2)]; }
    if (t >= firstAt && t < firstEnd) return true;   // erster Ausbruch 2–3 s nach Musikstart
    return t < burstUntil;
  }
  function erupt(t, info) {
    const bl = info && info[0] > 0 ? 60 / info[0] : 0;
    let end = t + [2, 3, 5][Math.floor(rnd() * 3)];
    if (bl) end = info[1] + Math.round((end - info[1]) / bl) * bl;
    burstUntil = Math.max(t + 1, end); T = 0.08;
  }
  function dustTick(info) {
    const t = audio.currentTime, dt = 0.04, bpm = info && info[0] > 0 ? info[0] : 0;
    const bi = bpm ? Math.floor((t - info[1]) * bpm / 60) : Math.floor(t / 0.5), onBeat = bi !== lastBeat; lastBeat = bi;
    const tiltAmt = Math.min(1, (Math.abs(tiltX) + Math.abs(tiltY)) / 60);
    T = Math.min(1, T + dt * (0.018 + tiltAmt * 0.06) * boost + ptrV * 0.004); ptrV *= 0.85;
    if (t > firstEnd && (kick || (onBeat && rnd() < Math.pow(T, 3) * 0.35))) { kick = false; erupt(t, info); return; }
    kick = false;
    x.fillStyle = 'rgba(16,16,16,' + (0.55 - T * 0.35) + ')'; x.fillRect(0, 0, W, H);
    const tx = Math.sin(tiltX * Math.PI / 180) * 0.7, ty = Math.sin(tiltY * Math.PI / 180) * 0.15, jit = T * T * 1.6;   // Kippen links/rechts: der Staub gleitet in diese Richtung
    for (const p of DP) {
      p.ph += dt * (1 + T * 6);
      let ax = 0, ay = 0;
      if (ptrX >= 0) { const dx = ptrX - p.x, dy = ptrY - p.y, d2 = dx * dx + dy * dy + 4; if (d2 < 900) { ax = dx / d2 * 1.2; ay = dy / d2 * 1.2; } }
      p.vx = (p.vx + ax * dt * 4) * 0.96; p.vy = (p.vy + ay * dt * 4) * 0.96;
      p.x += (p.vx + tx * p.z) * dt * 25 * p.z + (rnd() - 0.5) * jit;
      p.y += (p.vy + ty * p.z + 0.015) * dt * 25 * p.z + (rnd() - 0.5) * jit;
      p.x = ((p.x % W) + W) % W; p.y = ((p.y % H) + H) % H;
      if (p.z >= 0.35 + T * 0.65) continue;   // ferner Staub taucht erst mit wachsender Spannung auf
      const tw = 0.5 + 0.5 * Math.sin(p.ph * 3); let g = 22 + p.z * (40 + T * 80) * tw; if (rnd() < T * 0.02) g = 180;
      g = Math.round(16 + (g - 16) * DIM);
      x.fillStyle = 'rgb(' + g + ',' + g + ',' + (g + 4) + ')'; x.fillRect(p.x | 0, p.y | 0, 1, 1);
      if (T > 0.6 && rnd() < (T - 0.6) * 0.15) x.fillRect(p.x | 0, p.y | 0, 1 + Math.floor(rnd() * 4 * T), 1);
    }
  }

  function tick() {
    if (MODE === 'carousel') { tickFrames(); return; }
    const id = (audio && audio.dataset.id) || '';
    if (id !== curId) { curId = id; resetMusic(); }
    const info = BPM[id];
    if (info && info[0] > 0) decay(); else tickFrames();
  }

  let acc = 0, last = performance.now();
  const playing = () => audio && audio.dataset.id && !audio.paused && !audio.ended && audio.currentTime > 0;
  const active = () => !RM && !document.hidden && (MODE === 'carousel' ? !body.classList.contains('stopped') : body.classList.contains('stopped') && playing());
  function loop(now) {
    acc += now - last; last = now;
    if (active()) {
      let on = true;
      if (MODE === 'click') {
        const id = audio.dataset.id; if (id !== curId) { curId = id; resetMusic(); }
        const info = BPM[id];
        on = DUST ? dustOn(audio.currentTime, info) : burstAt(audio.currentTime, info);
        if (on && !wasOn && info && info[0] > 0) { bStart = Math.floor((audio.currentTime - info[1]) * info[0] / 60); lastStep = -1; bar = 0; pickBeats(); }
        if (!on && wasOn) { redHold = 0; clear(); slices = []; blocks = []; inv = 0; flash = 0; cnt = 0; step = 0; }   // Blitz vorbei: harter Schnitt, Logo steht wieder klar
        wasOn = on;
        if (on && info && info[0] > 0) hitMusic(info);
      }
      if (on || DUST) { let g = 0; while (acc >= 40 && g < 4) { if (on) tick(); else dustTick(BPM[curId]); acc -= 40; g++; } if (acc > 200) acc = 0; } else acc = 0;
    } else acc = 0;
    requestAnimationFrame(loop);
  }
  if (RM) for (let i = 0; i < 13; i++) tickFrames();   // weniger Bewegung gewünscht: ein Standbild
  requestAnimationFrame(loop);
})();
