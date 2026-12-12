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
})();
