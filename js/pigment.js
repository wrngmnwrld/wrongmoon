// WRONG MOON · digitale Pigmente: malt im Browser zwei Texturen nach dem Material von Benedikts Bildern
// (1) Papier · Nacht: Papierfaser, trockener Pinsel, roter Kern, Wirbel aus Nachtblau, Papier blitzt durch
// (2) Leinwand · Glut: gewebtes Raster, kreisende Lasuren in Rost, Ocker, Bernstein, heller Kern versetzt
// Ergebnis: window.WM_TEX (Liste von Canvas). js/fx.js und js/story.js zeigen sie dort, wo der Glitch rot wird.
(() => {
  window.WM_TEX = window.WM_TEX || [];
  const W = 270, H = 480, N = W * H;
  let seed = Math.floor(Math.random() * 1e6) + 1;
  const rnd = () => { seed = (seed * 16807) % 2147483647; return seed / 2147483647; };
  const hx = s => [parseInt(s.slice(1, 3), 16), parseInt(s.slice(3, 5), 16), parseInt(s.slice(5, 7), 16)];
  const NIGHT = ['#0d0c19', '#0d0c19', '#1c1b2a', '#1c1b2a', '#14123a', '#2a2350'].map(hx), CORE = ['#bf2f2c', '#d9372f', '#3a1b1b', '#5a1e18'].map(hx);
  const GLUT = ['#692f08', '#954e14', '#bf7526', '#d4955c', '#a85a1a'].map(hx), HI = ['#eabc9a', '#f2d27a', '#e8a94e'].map(hx), FOG = ['#7d7f94', '#8e8aa0', '#6d6a80'].map(hx);

  function vnoise(sc, oct) {   // weiches Rauschen für Papierfaser und Unebenheit
    const out = new Float32Array(N); let amp = 1, tot = 0;
    for (let o = 0; o < oct; o++) {
      const gs = Math.max(2, Math.floor(sc / Math.pow(2, o))), gw = Math.ceil(W / gs) + 2, gh = Math.ceil(H / gs) + 2, grid = new Float32Array(gw * gh);
      for (let i = 0; i < grid.length; i++) grid[i] = rnd();
      for (let y = 0; y < H; y++) {
        const fy = y / gs, iy = fy | 0, ty = fy - iy, sy = ty * ty * (3 - 2 * ty);
        for (let x = 0; x < W; x++) {
          const fx = x / gs, ix = fx | 0, tx = fx - ix, sx = tx * tx * (3 - 2 * tx);
          const a = grid[iy * gw + ix], b = grid[iy * gw + ix + 1], c = grid[(iy + 1) * gw + ix], d = grid[(iy + 1) * gw + ix + 1];
          const top = a + (b - a) * sx; out[y * W + x] += amp * (top + ((c + (d - c) * sx) - top) * sy);
        }
      }
      tot += amp; amp *= 0.5;
    }
    for (let i = 0; i < N; i++) out[i] /= tot;
    return out;
  }

  function make(mode) {
    const R = new Float32Array(N), G = new Float32Array(N), B = new Float32Array(N), HT = new Float32Array(N), strokes = [];
    if (mode === 1) { const f = vnoise(40, 5), fib = vnoise(3, 2); for (let i = 0; i < N; i++) { HT[i] = f[i] * 0.55 + fib[i] * 0.45; const v = 208 + HT[i] * 30; R[i] = v; G[i] = v - 4; B[i] = v + 10; } }
    else {
      const n = vnoise(30, 4), fine = vnoise(2, 1);
      for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
        const i = y * W + x, over = ((x / 5 | 0) + (y / 5 | 0)) % 2, thr = over ? Math.sin((x % 5) / 5 * Math.PI) : Math.sin((y % 5) / 5 * Math.PI);
        HT[i] = thr * 0.7 + fine[i] * 0.15 + n[i] * 0.15; const v = 150 + HT[i] * 40; R[i] = v * 0.9; G[i] = v * 0.88; B[i] = v;
      }
    }
    const mk = (cx, cy, r0, r1, n, pal, w0, w1, len, op, dry) => {
      for (let k = 0; k < n; k++) {
        const a = rnd() * 6.283, r = r0 + (r1 - r0) * Math.sqrt(rnd()), sw = rnd() < 0.5 ? 1 : -1;
        strokes.push({ cx, cy, a, r, da: sw * (len * (0.5 + rnd())) / Math.max(20, r), dr: -(rnd() * 0.25) * r / 6, w: w0 + rnd() * (w1 - w0), col: pal[Math.floor(rnd() * pal.length)], op, dry, bs: rnd() * 99 });
      }
    };
    const cx = W * 0.5, cy = H * 0.46;
    if (mode === 1) { mk(cx, cy, 0, 62, 70, CORE, 8, 18, 60, 0.95, 0.15); mk(cx, cy, 40, 95, 60, [CORE[2], CORE[3], NIGHT[0]], 10, 22, 80, 0.9, 0.3); mk(cx, cy, 85, 240, 260, NIGHT, 10, 26, 120, 0.95, 0.55); mk(cx, cy, 150, 260, 90, NIGHT, 6, 16, 90, 0.9, 0.75); }
    else { mk(cx, cy, 60, 300, 140, FOG, 14, 30, 140, 0.22, 0.6); mk(cx, cy, 0, 150, 170, GLUT, 10, 26, 110, 0.28, 0); mk(cx + W * 0.12, cy - H * 0.08, 0, 60, 90, HI, 8, 20, 70, 0.24, 0); mk(cx, cy, 80, 170, 60, GLUT, 8, 18, 90, 0.3, 0.35); }
    function paint(s) {   // ein Pinselstrich: Borsten, Farbe geht aus, trockener Pinsel trifft nur die Höhen von Papier oder Gewebe
      const steps = Math.max(8, Math.abs(s.da) * s.r / 2 | 0);
      for (let t = 0; t < steps; t++) {
        const u = t / steps, a = s.a + s.da * u, r = s.r + s.dr * u * 6, px = s.cx + Math.cos(a) * r, py = s.cy + Math.sin(a) * r * 1.05, nx = -Math.sin(a), ny = Math.cos(a), hw = s.w * 0.5 * (1 - u * 0.35), load = 1 - u * (0.4 + s.dry * 0.6);
        for (let o = -hw; o <= hw; o += 0.7) {
          if (Math.sin((o + s.bs) * 1.7) + Math.sin((o + s.bs) * 0.63) * 1.1 < -0.9) continue;
          const x = (px + nx * o + (rnd() - 0.5) * 0.8) | 0, y = (py + ny * o + (rnd() - 0.5) * 0.8) | 0;
          if (x < 0 || y < 0 || x >= W || y >= H) continue;
          const i = y * W + x, h = HT[i];
          if (s.dry > 0 && h <= 1 - load * (1.05 - s.dry * 0.45) - (Math.abs(o) / hw) * 0.25) continue;
          let al = s.op * (s.dry > 0 ? 1 : (1.25 - h) * (0.6 + load * 0.4)); if (al > 1) al = 1;
          R[i] += (s.col[0] - R[i]) * al; G[i] += (s.col[1] - G[i]) * al; B[i] += (s.col[2] - B[i]) * al;
        }
      }
    }
    return { strokes, paint, finish() {
      const c = document.createElement('canvas'); c.width = W; c.height = H; const g = c.getContext('2d'), im = g.createImageData(W, H), d = im.data;
      const k = mode === 2 ? 18 : 10;
      for (let i = 0; i < N; i++) { const sh = (HT[i] - 0.5) * k; d[i * 4] = R[i] + sh; d[i * 4 + 1] = G[i] + sh; d[i * 4 + 2] = B[i] + sh; d[i * 4 + 3] = 255; }
      g.putImageData(im, 0, 0); c.naturalWidth = W; c.naturalHeight = H; return c;
    } };
  }

  // in kleinen Häppchen malen, damit die Seite flüssig bleibt
  const jobs = [1, 2]; let cur = null, si = 0;
  function step() {
    const t0 = performance.now();
    while (performance.now() - t0 < 8) {
      if (!cur) { if (!jobs.length) return; cur = make(jobs.shift()); si = 0; }
      if (si < cur.strokes.length) cur.paint(cur.strokes[si++]);
      else { window.WM_TEX.push(cur.finish()); cur = null; }
    }
    setTimeout(step, 30);
  }
  setTimeout(step, 1200);
})();
