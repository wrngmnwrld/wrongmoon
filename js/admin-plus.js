// „Alle neu angleichen“: Gesamtbalken, Restzeit, Gerät wach halten, eingetragene Ziel-Lautheit vorher speichern
(() => {
  const all = document.getElementById('rn-all'), st = document.getElementById('rn-status');
  if (!all || !st) return;
  const inp = document.querySelector('input[name="norm_target"]'), form = inp && inp.form;
  const num = v => parseFloat(String(v).replace(',', '.'));

  // 1) Ziel-Lautheit eingetragen, aber nicht gespeichert: erst speichern, nach dem Neuladen automatisch starten
  document.addEventListener('click', e => {
    if (!e.target.closest || !e.target.closest('#rn-all')) return;
    if (!inp || !form || num(inp.value) === num(inp.defaultValue) || isNaN(num(inp.value))) return;
    e.stopImmediatePropagation(); e.preventDefault();
    try { sessionStorage.setItem('wm_rn_auto', String(num(inp.value))); } catch (err) {}
    st.textContent = 'Speichere Ziel-Lautheit ' + inp.value + ' LUFS …';
    form.submit();
  }, true);
  try {
    const want = sessionStorage.getItem('wm_rn_auto');
    if (want !== null) {
      sessionStorage.removeItem('wm_rn_auto');
      if (inp && num(inp.defaultValue) === num(want)) { all.scrollIntoView({ block: 'center' }); setTimeout(() => all.click(), 600); }
    }
  } catch (err) {}

  // 2) Gesamtbalken + Restzeit aus der vorhandenen Statuszeile („3/12 „Titel“: … 40 %“)
  const box = document.createElement('div');
  box.style.cssText = 'display:none;width:100%;margin-top:6px';
  box.innerHTML = '<div style="height:6px;background:#333;border-radius:3px;overflow:hidden"><div id="rn-fill" style="height:100%;width:0;background:#8c8;transition:width .3s"></div></div><div id="rn-eta" class="hint" style="margin-top:4px"></div>';
  st.parentNode.appendChild(box);
  const fill = box.querySelector('#rn-fill'), eta = box.querySelector('#rn-eta');
  let t0 = 0, lock = null;
  const wake = async on => {
    try {
      if (on && !lock && navigator.wakeLock) { lock = await navigator.wakeLock.request('screen'); lock.addEventListener('release', () => { lock = null; }); }
      if (!on && lock) { await lock.release(); lock = null; }
    } catch (err) {}
  };
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && t0) wake(true); });
  const fmt = s => s < 60 ? Math.max(1, Math.round(s)) + ' s' : Math.round(s / 60) + ' min';
  new MutationObserver(() => {
    const txt = st.textContent || '';
    const m = txt.match(/^(\d+)\/(\d+) /);
    if (m) {
      const i = +m[1] - 1, n = +m[2], p = (txt.match(/(\d+)\s*%\s*$/) || [0, 0])[1] / 100;
      if (!t0) { t0 = Date.now(); wake(true); }
      const done = Math.min(1, (i + p) / n);
      box.style.display = 'block'; fill.style.width = (done * 100).toFixed(1) + '%';
      const el = (Date.now() - t0) / 1000;
      eta.textContent = 'Gesamt ' + Math.round(done * 100) + ' %' + (done > 0.02 && el > 5 ? ' · noch etwa ' + fmt(el / done - el) : '') + (lock ? ' · Bildschirm bleibt an' : ' · Seite offen und Gerät wach lassen');
    } else if (/^Fertig/.test(txt) && t0) {
      fill.style.width = '100%'; eta.textContent = 'Fertig nach ' + fmt((Date.now() - t0) / 1000) + '.'; t0 = 0; wake(false);
    }
  }).observe(st, { childList: true, characterData: true, subtree: true });

  // 3) Schalter je Track: an = im Zufall auf der Seite, aus = nur gespeichert (per Link weiter hörbar)
  const TRK = window.WM_TRK;
  if (TRK) document.querySelectorAll('button.pl[data-src]').forEach(pl => {
    const m = pl.dataset.src.match(/[?&]listen=([^&]+)/); if (!m) return;
    const id = decodeURIComponent(m[1]), row = pl.closest('tr');
    const b = document.createElement('button'); b.type = 'button'; b.style.cssText = 'margin:0 6px 4px 0;min-width:44px';
    const show = off => { b.textContent = off ? 'aus' : 'an'; b.title = off ? 'Nur gespeichert: kommt nicht im Zufall, per Link weiter hörbar. Tippen zum Einschalten' : 'Veröffentlicht: kann auf der Seite gezogen werden. Tippen zum Ausschalten'; b.style.opacity = off ? '.6' : '1'; if (row) row.style.opacity = off ? '.45' : ''; };
    show(!!TRK.off[id]);
    b.addEventListener('click', async () => {
      b.disabled = true;
      try {
        const fd = new FormData(); fd.append('csrf', TRK.csrf); fd.append('action', 'trk_off'); fd.append('id', id);
        const r = await (await fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json();
        if (r.ok) { TRK.off[id] = r.off; show(r.off); } else alert(r.error || 'Ging nicht.');
      } catch (e) { alert('Ging nicht: ' + e.message); }
      b.disabled = false;
    });
    const cell = row && row.lastElementChild; if (cell && cell !== pl.parentNode) cell.prepend(b); else pl.after(b);
  });
  // 4) Tempo je Track für den Glitch hinter dem Standbild (wrongmoon.world): misst automatisch, von Hand überschreibbar, 0 = freier Rhythmus
  // Tempo + erster Schlag aus Mono-Samples (sr ~22050). Gibt {bpm, beat0, conf} zurück; bpm 0 = kein klarer Beat.
  function wmDetectTempo(x, sr, forced) {
    const hop = Math.round(sr / 172), fr = sr / hop, N = Math.floor(x.length / hop);
    const a = Math.exp(-2 * Math.PI * 150 / sr); let lp = 0;
    const eF = new Float32Array(N), eL = new Float32Array(N);
    for (let n = 0; n < N; n++) {
      let sf = 0, sl = 0;
      for (let i = n * hop, e = i + hop; i < e; i++) { const v = x[i]; lp = a * lp + (1 - a) * v; sf += v * v; sl += lp * lp; }
      eF[n] = Math.log(1 + 1000 * sf / hop); eL[n] = Math.log(1 + 1000 * sl / hop);
    }
    const o = new Float32Array(N); let m = 0;
    for (let n = 1; n < N; n++) { o[n] = Math.max(0, eF[n] - eF[n - 1]) + 1.5 * Math.max(0, eL[n] - eL[n - 1]); m += o[n]; }
    m /= N; let sd = 0; for (let n = 0; n < N; n++) { o[n] -= m; sd += o[n] * o[n]; } sd = Math.sqrt(sd / N) || 1;
    for (let n = 0; n < N; n++) o[n] /= sd;
    const at = p => { const i = Math.floor(p), f = p - i; return i + 1 < N ? o[i] * (1 - f) + o[i + 1] * f : 0; };
    const score = bpm => { const P = fr * 60 / bpm; let s = 0; for (let n = 0; n + 2 * P < N; n++) s += o[n] * (at(n + P) + 0.5 * at(n + 2 * P)); return s / N; };
    let best = forced || 0, conf = 1;
    if (!forced) {
      const sc = []; let bs = -1e9, sum = 0, cnt = 0;
      for (let b = 70; b <= 180; b += 0.1) {
        const s = score(b) * Math.exp(-0.5 * Math.pow(Math.log2(b / 120) / 0.9, 2));
        sc.push(s); sum += s; cnt++; if (s > bs) { bs = s; best = b; }
      }
      const mean = sum / cnt; let v = 0; for (const s of sc) v += (s - mean) * (s - mean); const sdv = Math.sqrt(v / cnt) || 1e-9;
      conf = (bs - mean) / sdv;
      if (bs <= 0 || conf < 4.5) return { bpm: 0, beat0: 0, conf };
      // genau einstellen: langer Kamm über viele Schläge, damit das Tempo über den ganzen Track nicht wegdriftet
      const fine = bpm => { const P = fr * 60 / bpm; let s = 0; for (let n = 0; n < N; n += 2) { let c = 0; for (let k = 1; k <= 32; k++) { const p = n + k * P; if (p + 1 >= N) break; c += at(p); } s += o[n] * c; } return s; };
      let fb = -1e9, fbest = best;
      for (let b = best - 1.5; b <= best + 1.5; b += 0.02) { const s = fine(b); if (s > fb) { fb = s; fbest = b; } }
      best = fbest;
    }
    const P = fr * 60 / best; let bp = 0, bph = 0;
    for (let ph = 0; ph < P; ph += 0.25) { let s = 0; for (let k = ph; k < N; k += P) s += at(k); if (s > bp) { bp = s; bph = ph; } }
    return { bpm: Math.round(best * 100) / 100, beat0: Math.round(bph / fr * 1000) / 1000, conf: Math.round(conf * 10) / 10 };
  }
  if (TRK && TRK.bpm) {
    const OAC = window.OfflineAudioContext || window.webkitOfflineAudioContext;
    const save = async (id, bpm, beat0, src, start) => {
      const fd = new FormData(); fd.append('csrf', TRK.csrf); fd.append('action', 'trk_bpm'); fd.append('id', id);
      fd.append('bpm', String(bpm)); fd.append('beat0', String(beat0)); fd.append('src', src); fd.append('start', String(start || 0));
      const r = await (await fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json();
      if (!r.ok) throw new Error(r.error || 'Speichern ging nicht');
      if (src === '') delete TRK.bpm[id]; else TRK.bpm[id] = [bpm, beat0, src, start || 0];
    };
    const analyze = async (url, forced) => {
      const buf = await (await fetch(url, { credentials: 'same-origin' })).arrayBuffer();
      const c = new OAC(1, 1, 22050);
      const ab = await new Promise((ok, no) => { const p = c.decodeAudioData(buf, ok, no); if (p && p.then) p.then(ok, no); });
      const n = Math.min(ab.length, ab.sampleRate * 150), x = new Float32Array(n);   // die ersten 2,5 Minuten reichen
      for (let ch = 0; ch < ab.numberOfChannels; ch++) { const d = ab.getChannelData(ch); for (let i = 0; i < n; i++) x[i] += d[i] / ab.numberOfChannels; }
      let s0 = 0; while (s0 < n && Math.abs(x[s0]) < 0.01) s0++;   // Musikstart: erste Stelle lauter als etwa −40 dB
      return Object.assign(wmDetectTempo(x, ab.sampleRate, forced), { start: s0 < n ? Math.round(s0 / ab.sampleRate * 100) / 100 : 0 });
    };
    const queue = []; let busy = false;
    const pump = async () => {
      if (busy || !queue.length) return; busy = true;
      const job = queue.shift();
      try { await job(); } catch (e) {}
      busy = false; setTimeout(pump, 300);
    };
    document.querySelectorAll('button.pl[data-src]').forEach(pl => {
      const m = pl.dataset.src.match(/[?&]listen=([^&]+)/); if (!m) return;
      const id = decodeURIComponent(m[1]), row = pl.closest('tr'), url = pl.dataset.src;
      const box = document.createElement('label'); box.style.cssText = 'display:inline-flex;align-items:center;gap:4px;margin:0 6px 4px 0;font-size:12px';
      box.title = 'Tempo für den Glitch hinter dem Standbild. Leer = automatisch messen, 0 = freier Rhythmus, Zahl = von Hand';
      const inp = document.createElement('input'); inp.type = 'text'; inp.inputMode = 'decimal'; inp.style.cssText = 'width:4.2em;padding:2px 4px';
      box.append('BPM', inp);
      const show = (txt) => { const v = TRK.bpm[id]; inp.value = v ? (v[0] ? String(v[0]) : '0') : ''; inp.placeholder = txt || 'auto'; inp.style.color = v && v[2] === 'hand' ? '' : '#9a9'; };
      show();
      const measure = (forced, src) => queue.push(async () => {   // forced > 0: Tempo von Hand, nur Schlag + Musikstart suchen
        show('misst …');
        try {
          const r = await analyze(url, forced > 0 ? forced : 0);
          const bpm = src === 'hand' && !(forced > 0) ? 0 : r.bpm;
          await save(id, bpm, bpm ? r.beat0 : 0, src, r.start); show();
        } catch (e) { show('Fehler'); }
      });
      const cur = TRK.bpm[id];
      if (OAC && !cur) measure(0, 'auto');
      else if (OAC && (cur.length < 4 || cur[3] === null)) measure(cur[2] === 'hand' ? cur[0] : 0, cur[2]);   // ältere Messung: Musikstart nachholen
      inp.addEventListener('change', async () => {
        const raw = inp.value.trim().replace(',', '.');
        try {
          if (raw === '') { await save(id, 0, 0, ''); measure(0, 'auto'); pump(); return; }
          const b = parseFloat(raw);
          if (isNaN(b) || b < 0 || b > 300) { show(); return; }
          if (b === 0) { await save(id, 0, 0, 'hand', (TRK.bpm[id] || [])[3]); show(); return; }
          await save(id, b, 0, 'hand', (TRK.bpm[id] || [])[3]); show(); measure(b, 'hand'); pump();   // erster Schlag wird zur eingetragenen Zahl neu gesucht
        } catch (e) { alert(e.message); show(); }
      });
      const cell = row && row.lastElementChild; if (cell && cell !== pl.parentNode) cell.prepend(box); else pl.after(box);
    });
    setTimeout(pump, 1500);
  }
  // Titelfeld auf schmalen Bildschirmen nicht zusammenquetschen
  const css = document.createElement('style'); css.textContent = 'td input[name="title"]{min-width:9em}'; document.head.appendChild(css);
})();
