// Story-Studio (übernimmt die Knöpfe aus admin.php): HD-Bilder, Aufnahme mit Absicherung, „Sichern“ in die Fotos
(() => {
  const S = window.WM_STORY, $ = id => document.getElementById(id), c = $('st-c');
  if (!S || !c) return;
  // alte Knöpfe und Felder durch Kopien ersetzen, damit nur noch dieser Code reagiert
  ['st-img', 'st-vid', 'st-hear', 'st-t1', 'st-t2', 'st-s', 'st-len'].forEach(id => { const o = $(id); if (o) { const n = o.cloneNode(true); if ('value' in o) n.value = o.value; o.replaceWith(n); } });
  const g = c.getContext('2d'), say = t => $('st-status').textContent = t;
  const box = document.createElement('p'); box.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 0'; $('st-status').after(box);
  const cache = {};
  const getF = n => cache[n] || (cache[n] = new Promise(r => { const i = new Image(); i.onload = () => r(i); i.onerror = () => r(null); i.src = S.dir[0] + String(n).padStart(3, '0') + S.dir[1]; }));
  function draw(fi, a) {
    g.fillStyle = '#000'; g.fillRect(0, 0, 1080, 1920);
    if (fi) g.drawImage(fi, 0, 420, 1080, 1080);
    g.globalAlpha = a; g.fillStyle = '#fff'; g.textAlign = 'center';
    g.font = '500 54px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '14px';
    const words = $('st-t1').value.toUpperCase().split(' '), lines = []; let l = '';
    for (const w of words) { const t = l ? l + ' ' + w : w; if (g.measureText(t).width > 900 && l) { lines.push(l); l = w; } else l = t; }
    lines.push(l); lines.forEach((ln, i) => g.fillText(ln, 540, 300 - (lines.length - 1) * 70 + i * 70));
    g.font = '400 34px -apple-system, Helvetica, Arial, sans-serif'; if ('letterSpacing' in g) g.letterSpacing = '12px';
    g.fillStyle = '#bbb'; g.fillText($('st-t2').value.toUpperCase(), 540, 1680);
    g.globalAlpha = 1; if ('letterSpacing' in g) g.letterSpacing = '0px';
  }
  const still = async () => draw(await getF(S.frame), 1);
  ['st-t1', 'st-t2'].forEach(id => $(id).addEventListener('input', still));
  $('st-s').addEventListener('input', () => $('st-sv').textContent = $('st-s').value);
  still();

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

  $('st-img').addEventListener('click', async () => { await still(); c.toBlob(b => b ? offer(b, fname('png'), 'Bild') : say('Bild ging nicht.'), 'image/png'); });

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
  function source(dest, len) {
    const start = Math.min(+$('st-s').value, Math.max(0, buf.duration - len));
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

  $('st-vid').addEventListener('click', async () => {
    const btn = $('st-vid'); btn.disabled = true; box.innerHTML = '';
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
      rec.start(1000); const src = source(dest, len); const t0 = performance.now(), flick = Math.min(3, len / 3);
      const off = Math.floor(Math.random() * S.frames);   // Karussell beginnt bei jeder Aufnahme an einer zufälligen Stelle
      await new Promise(resolve => {
        const tick = async () => {
          const s = (performance.now() - t0) / 1000;
          if (s >= len + 0.1) return resolve();
          if (s < flick) draw(await getF((off + Math.floor(s * 25)) % S.frames), 0); else draw(await getF(S.frame), Math.min(1, (s - flick) / 0.8));
          say('Nehme auf … ' + Math.max(1, Math.ceil(len - s)) + ' s');
          requestAnimationFrame(tick);
        };
        tick();
      });
      say('Speichere …');
      try { rec.requestData(); } catch (e) {}
      try { rec.stop(); } catch (e) {}
      await Promise.race([stopped, new Promise(r => setTimeout(r, 4000))]);   // nicht ewig warten
      try { src.stop(); } catch (e) {}
      stream.getTracks().forEach(t => t.stop());
      if (!chunks.length) throw new Error('Die Aufnahme kam leer zurück. Bitte noch einmal versuchen, sonst Claude Bescheid geben.');
      const type = (rec.mimeType || mt || 'video/mp4').split(';')[0];
      offer(new Blob(chunks, { type }), fname(type.includes('mp4') ? 'mp4' : 'webm'), 'Video');
      still();
    } catch (e) { say('Fehler: ' + e.message); }
    btn.disabled = false;
  });
})();
