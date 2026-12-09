// Lautheit nach ITU-R BS.1770-4 (integrierte LUFS) – wie bei Streaming-Diensten gemessen.
// wmLufs(channels: Float32Array[], rate) -> { lufs, peak }  (peak linear, 0..1+)
(function (g) {
  function biquad(x, b, a) {
    const y = new Float32Array(x.length);
    let x1 = 0, x2 = 0, y1 = 0, y2 = 0;
    for (let i = 0; i < x.length; i++) {
      const v = b[0] * x[i] + b[1] * x1 + b[2] * x2 - a[1] * y1 - a[2] * y2;
      x2 = x1; x1 = x[i]; y2 = y1; y1 = v; y[i] = v;
    }
    return y;
  }
  // K-Filter-Koeffizienten für beliebige Abtastrate (wie pyloudnorm)
  function coeffs(rate) {
    let G = 3.99984385397, Q = 0.7071752369554193, fc = 1681.9744509555319;
    let A = Math.pow(10, G / 40), w0 = 2 * Math.PI * fc / rate, al = Math.sin(w0) / (2 * Q), c = Math.cos(w0);
    let b0 = A * ((A + 1) + (A - 1) * c + 2 * Math.sqrt(A) * al), b1 = -2 * A * ((A - 1) + (A + 1) * c),
        b2 = A * ((A + 1) + (A - 1) * c - 2 * Math.sqrt(A) * al), a0 = (A + 1) - (A - 1) * c + 2 * Math.sqrt(A) * al,
        a1 = 2 * ((A - 1) - (A + 1) * c), a2 = (A + 1) - (A - 1) * c - 2 * Math.sqrt(A) * al;
    const shelf = { b: [b0 / a0, b1 / a0, b2 / a0], a: [1, a1 / a0, a2 / a0] };
    Q = 0.5003270373253953; fc = 38.13547087613982;
    w0 = 2 * Math.PI * fc / rate; al = Math.sin(w0) / (2 * Q); c = Math.cos(w0);
    b0 = (1 + c) / 2; b1 = -(1 + c); b2 = (1 + c) / 2; a0 = 1 + al; a1 = -2 * c; a2 = 1 - al;
    const hp = { b: [b0 / a0, b1 / a0, b2 / a0], a: [1, a1 / a0, a2 / a0] };
    return [shelf, hp];
  }
  g.wmLufs = function (chs, rate) {
    const [s, h] = coeffs(rate);
    let peak = 0;
    for (const c of chs) for (let i = 0; i < c.length; i++) { const v = Math.abs(c[i]); if (v > peak) peak = v; }
    const len = chs[0].length, blk = Math.round(0.4 * rate), hop = Math.round(0.1 * rate);
    const pw = chs.slice(0, 2).map(c => { const y = biquad(biquad(c, s.b, s.a), h.b, h.a); const p = new Float64Array(len + 1); for (let i = 0; i < len; i++) p[i + 1] = p[i] + y[i] * y[i]; return p; });
    const z = [];
    for (let st = 0; st + blk <= len; st += hop) { let sum = 0; for (const p of pw) sum += (p[st + blk] - p[st]) / blk; z.push(sum); }
    if (!z.length) return { lufs: -70, peak };
    const L = v => -0.691 + 10 * Math.log10(v);
    let gated = z.filter(v => L(v) > -70);
    if (!gated.length) return { lufs: -70, peak };
    const rel = L(gated.reduce((a, b) => a + b, 0) / gated.length) - 10;
    gated = gated.filter(v => L(v) > rel);
    return { lufs: L(gated.reduce((a, b) => a + b, 0) / gated.length), peak };
  };
  // Verstärkung in dB: auf Ziel bringen, aber Spitzen bleiben unter Decke (kein Limiter, nichts wird gequetscht)
  g.wmNormGain = function (m, target, ceilDb) {
    if (m.lufs <= -69) return 0;
    let gdb = target - m.lufs;
    const headroom = ceilDb - 20 * Math.log10(Math.max(m.peak, 1e-6));
    if (gdb > 0 && gdb > headroom) gdb = Math.max(0, headroom);
    return gdb;
  };
})(typeof window !== 'undefined' ? window : globalThis);
