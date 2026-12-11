<?php
// Updates direkt über die Verwaltung einspielen (statt cPanel)
// Ein Update-Paket ist eine ZIP mit wm-update.json: { "site": "net|world", "version": "...", "files": { "pfad": "sha256", ... } }
if (is_file(__DIR__ . '/hd.php')) require_once __DIR__ . '/hd.php';   // HD-Karussell (Umschalter)

function wm_update_endpoint(bool $csrf_ok): void {
    if (function_exists('wm_hd_endpoint')) wm_hd_endpoint($csrf_ok);
    if ($csrf_ok && ($_POST['action'] ?? '') === 'rollback') wm_rollback((string)($_POST['b'] ?? ''));
    if ($csrf_ok && ($_POST['action'] ?? '') === 'gh_save') wm_gh_save();
    if ($csrf_ok && ($_POST['action'] ?? '') === 'gh_check') { $_SESSION['gh_msg'] = wm_gh_check()['msg']; header('Location: admin.php#gh'); exit; }
    if ($csrf_ok && ($_POST['action'] ?? '') === 'gh_pull') { $r = wm_gh_pull(); $_SESSION['gh_msg'] = $r['ok'] ? $r['msg'] : 'GitHub: ' . $r['error']; header('Location: admin.php#gh'); exit; }
    if (($_POST['action'] ?? '') !== 'update_chunk') return;
    header('Content-Type: application/json; charset=utf-8');
    $out = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!$csrf_ok) $out(['ok' => false, 'error' => 'Sitzung abgelaufen. Seite neu laden und erneut anmelden.']);

    $id    = (string)($_POST['upload_id'] ?? '');
    $index = (int)($_POST['index'] ?? -1);
    $total = (int)($_POST['total'] ?? 0);
    $c     = $_FILES['blob'] ?? null;
    if (!preg_match('/^[a-f0-9]{16,64}$/', $id) || $index < 0 || $total < 1 || $index >= $total) $out(['ok' => false, 'error' => 'Ungültige Anfrage.']);
    if (!$c || $c['error'] !== UPLOAD_ERR_OK) $out(['ok' => false, 'error' => 'Teil ' . ($index + 1) . ' kam nicht an.']);
    $tmpDir = WM_DATA . '/tmp';
    if (!is_dir($tmpDir)) mkdir($tmpDir, 0750, true);
    $part = $tmpDir . '/upd_' . $id . '.zip';
    if (file_put_contents($part, file_get_contents($c['tmp_name']), ($index === 0 ? 0 : FILE_APPEND) | LOCK_EX) === false) {
        $out(['ok' => false, 'error' => 'Speichern fehlgeschlagen.']);
    }
    if ($index < $total - 1) $out(['ok' => true]);

    $res = wm_apply_update($part);
    @unlink($part);
    if ($res['ok']) $_SESSION['flash'] = $res['msg'];
    $out($res);
}

function wm_apply_update(string $zipPath): array {
    if (!class_exists('ZipArchive')) return ['ok' => false, 'error' => 'Der Server kann keine ZIP-Dateien öffnen (ZipArchive fehlt). Bitte Claude Bescheid geben.'];
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) return ['ok' => false, 'error' => 'Das ist keine gültige ZIP-Datei.'];
    $man = json_decode((string)$z->getFromName('wm-update.json'), true);
    $res = wm_apply_manifest($man, fn(string $p) => $z->getFromName($p));
    $z->close();
    return $res;
}

/** Prüft alle Dateien eines Pakets gegen wm-update.json, sichert die alten und schreibt die neuen. $get(pfad) liefert den Inhalt oder false. */
function wm_apply_manifest($man, callable $get): array {
    if (!is_array($man) || empty($man['files'])) return ['ok' => false, 'error' => 'Das ist kein Update-Paket von Claude (wm-update.json fehlt).'];
    if (($man['site'] ?? '') !== WM_SITE && ($man['site'] ?? '') !== 'all') {
        return ['ok' => false, 'error' => 'Dieses Paket ist für wrongmoon.' . ($man['site'] ?? '?') . ', nicht für diese Seite. Nichts wurde verändert.'];
    }

    // 1. alles prüfen, bevor irgendetwas geschrieben wird
    $files = [];
    foreach ($man['files'] as $path => $hash) {
        $path = (string)$path;
        if ($path === '' || $path[0] === '/' || str_contains($path, '..') || str_contains($path, '\\')
            || str_starts_with($path, 'wm-data') || !preg_match('#^[A-Za-z0-9._/-]+$#', $path)) {
            return ['ok' => false, 'error' => 'Unzulässiger Pfad im Paket: ' . $path];
        }
        $data = $get($path);
        if ($data === false || $data === null || !hash_equals((string)$hash, hash('sha256', $data))) {
            return ['ok' => false, 'error' => 'Paket beschädigt oder unvollständig (' . $path . '). Nichts wurde verändert.'];
        }
        $files[$path] = $data;
    }
    // nur Dateien schreiben, die sich wirklich geändert haben
    $files = array_filter($files, fn($d, $p) => !is_file(WM_ROOT . '/' . $p) || hash_file('sha256', WM_ROOT . '/' . $p) !== hash('sha256', $d), ARRAY_FILTER_USE_BOTH);

    // 2. Sicherung der Dateien, die überschrieben werden
    $bak = WM_DATA . '/backup/' . date('Y-m-d_H-i-s');
    foreach ($files as $path => $data) {
        $dest = WM_ROOT . '/' . $path;
        if (is_file($dest)) {
            if (!is_dir(dirname($bak . '/' . $path))) mkdir(dirname($bak . '/' . $path), 0750, true);
            copy($dest, $bak . '/' . $path);
        }
    }

    // 3. schreiben (über Zwischendatei, damit nie eine halbe Datei online ist)
    foreach ($files as $path => $data) {
        $dest = WM_ROOT . '/' . $path;
        $dir = dirname($dest);
        if (!is_dir($dir)) { mkdir($dir, 0755, true); @chmod($dir, 0755); }
        $tmp = $dest . '.wmtmp';
        if (file_put_contents($tmp, $data) === false || !rename($tmp, $dest)) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'Konnte ' . $path . ' nicht schreiben. Sicherung liegt in wm-data/backup.'];
        }
        @chmod($dest, 0644);
    }

    $cfg = wm_config();
    $cfg['version'] = (string)($man['version'] ?? '');
    wm_save_json(WM_CONFIG, $cfg);
    return ['ok' => true, 'done' => true, 'msg' => 'Update ' . $cfg['version'] . ' eingespielt (' . count($files) . ' Dateien geändert).'];
}

// ---------- Updates direkt von GitHub ----------
// config.json: gh_repo "name/repo", gh_token (nur bei privatem Repo), gh_branch (Standard main)

function wm_gh_save(): void {
    $cfg = wm_config();
    $repo = trim((string)($_POST['gh_repo'] ?? ''));
    $repo = preg_replace('#^https?://github\.com/#i', '', $repo);
    $repo = trim(preg_replace('#\.git$#', '', $repo), '/');
    if ($repo !== '' && !preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) { $_SESSION['flash'] = 'Repo bitte als name/repo angeben, z. B. wrongmoon/wrongmoon.'; header('Location: admin.php#gh'); exit; }
    $cfg['gh_repo'] = $repo;
    $tok = trim((string)($_POST['gh_token'] ?? ''));
    if ($tok !== '') $cfg['gh_token'] = $tok;
    if (!empty($_POST['gh_token_del'])) unset($cfg['gh_token']);
    wm_save_json(WM_CONFIG, $cfg);
    $_SESSION['flash'] = 'GitHub-Einstellung gespeichert.';
    header('Location: admin.php#gh'); exit;
}

function wm_gh_req(string $url, bool $raw = false): array {
    if (!function_exists('curl_init')) return [0, 'Der Server hat kein cURL.'];
    $cfg = wm_config();
    $h = ['User-Agent: wrongmoon-update', 'X-GitHub-Api-Version: 2022-11-28', 'Accept: ' . ($raw ? 'application/vnd.github.raw' : 'application/vnd.github+json')];
    if (!empty($cfg['gh_token'])) $h[] = 'Authorization: Bearer ' . $cfg['gh_token'];
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_HTTPHEADER => $h, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
    $body = curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $err = curl_error($c);
    curl_close($c);
    if ($body === false) return [0, 'Keine Verbindung zu GitHub (' . $err . ').'];
    return [$code, (string)$body];
}

function wm_gh_fail(int $code, string $body): string {
    if ($code === 0) return $body;
    if ($code === 401) return 'Der Zugangsschlüssel (Token) stimmt nicht oder ist abgelaufen.';
    if ($code === 404) return 'Repo nicht gefunden. Name prüfen; bei privatem Repo braucht es einen Token mit Leserecht.';
    if ($code === 403) return 'GitHub verweigert gerade (Limit oder fehlendes Recht). Später nochmal.';
    return 'GitHub antwortet mit Fehler ' . $code . '.';
}

/** Welche Version liegt auf GitHub? */
function wm_gh_check(): array {
    $cfg = wm_config(); $repo = (string)($cfg['gh_repo'] ?? '');
    if ($repo === '') return ['ok' => false, 'msg' => 'Noch kein GitHub-Repo eingetragen.'];
    $br = rawurlencode((string)($cfg['gh_branch'] ?? 'main'));
    [$code, $body] = wm_gh_req('https://api.github.com/repos/' . $repo . '/contents/wm-update.json?ref=' . $br, true);
    if ($code !== 200) return ['ok' => false, 'msg' => 'GitHub: ' . wm_gh_fail($code, $body)];
    $man = json_decode($body, true);
    $v = (string)($man['version'] ?? '?');
    $cur = (string)($cfg['version'] ?? '');
    $cfg['gh_seen'] = ['version' => $v, 'at' => date('Y-m-d H:i')]; wm_save_json(WM_CONFIG, $cfg);
    return ['ok' => true, 'version' => $v, 'msg' => $v === $cur ? 'Auf dem neuesten Stand (' . $v . ').' : 'Auf GitHub liegt ' . $v . ' bereit. Installiert ist ' . ($cur ?: '–') . '.'];
}

/** Neueste Fassung von GitHub holen, prüfen und einspielen (vorher Sicherung wie bei jedem Update) */
function wm_gh_pull(): array {
    if (!class_exists('ZipArchive')) return ['ok' => false, 'error' => 'Der Server kann keine ZIP-Dateien öffnen.'];
    $cfg = wm_config(); $repo = (string)($cfg['gh_repo'] ?? '');
    if ($repo === '') return ['ok' => false, 'error' => 'Noch kein GitHub-Repo eingetragen.'];
    $br = rawurlencode((string)($cfg['gh_branch'] ?? 'main'));
    [$code, $body] = wm_gh_req('https://api.github.com/repos/' . $repo . '/zipball/' . $br);
    if ($code !== 200) return ['ok' => false, 'error' => wm_gh_fail($code, $body)];
    $tmpDir = WM_DATA . '/tmp'; if (!is_dir($tmpDir)) mkdir($tmpDir, 0750, true);
    $zf = $tmpDir . '/gh_' . bin2hex(random_bytes(6)) . '.zip';
    file_put_contents($zf, $body); unset($body);
    return wm_gh_apply_zip($zf);
}

function wm_gh_apply_zip(string $zf): array {
    $z = new ZipArchive();
    if ($z->open($zf) !== true) { @unlink($zf); return ['ok' => false, 'error' => 'GitHub hat keine gültige ZIP geliefert.']; }
    // GitHub packt alles in einen Ordner „name-repo-abc123/“: den Vorsatz abziehen
    $first = (string)$z->getNameIndex(0);
    $pre = str_contains($first, '/') ? substr($first, 0, strpos($first, '/') + 1) : '';
    $man = json_decode((string)$z->getFromName($pre . 'wm-update.json'), true);
    $res = wm_apply_manifest($man, fn(string $p) => $z->getFromName($pre . $p));
    $z->close(); @unlink($zf);
    return $res;
}

/** Frühere Fassung zurückholen: jedes Update legt die ersetzten Dateien in wm-data/backup/<Zeitpunkt> ab */
function wm_backups(): array {
    $out = [];
    foreach (glob(WM_DATA . '/backup/*', GLOB_ONLYDIR) ?: [] as $d) {
        $n = basename($d);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}/', $n)) continue;
        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $files[] = substr($f->getPathname(), strlen($d) + 1);
        $out[$n] = $files;
    }
    krsort($out);
    return $out;
}

function wm_rollback(string $name): void {
    $all = wm_backups();
    if (!isset($all[$name])) { $_SESSION['flash'] = 'Diese Sicherung gibt es nicht.'; header('Location: admin.php'); exit; }
    $src = WM_DATA . '/backup/' . $name;
    $bak = WM_DATA . '/backup/' . date('Y-m-d_H-i-s') . '_vor-zurueck';
    foreach ($all[$name] as $rel) {
        if (str_contains($rel, '..') || str_starts_with($rel, 'wm-data')) continue;
        $dest = WM_ROOT . '/' . $rel;
        if (is_file($dest)) { if (!is_dir(dirname($bak . '/' . $rel))) mkdir(dirname($bak . '/' . $rel), 0750, true); copy($dest, $bak . '/' . $rel); }
    }
    foreach ($all[$name] as $rel) {
        if (str_contains($rel, '..') || str_starts_with($rel, 'wm-data')) continue;
        $dest = WM_ROOT . '/' . $rel;
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
        $tmp = $dest . '.wmtmp';
        if (copy($src . '/' . $rel, $tmp)) { rename($tmp, $dest); @chmod($dest, 0644); }
    }
    $cfg = wm_config(); $cfg['version'] = 'zurückgeholt: Stand vor ' . $name; wm_save_json(WM_CONFIG, $cfg);
    $_SESSION['flash'] = 'Früherer Stand wiederhergestellt (' . count($all[$name]) . ' Dateien). Der Stand davor liegt ebenfalls gesichert.';
    header('Location: admin.php'); exit;
}

function wm_update_section(): void { $bks = array_slice(wm_backups(), 0, 6, true); $cfg = wm_config(); $seen = $cfg['gh_seen'] ?? null; $ghm = $_SESSION['gh_msg'] ?? ''; unset($_SESSION['gh_msg']); if (function_exists('wm_hd_section')) wm_hd_section(); ?>
<section id="gh">
  <h2>Updates von GitHub</h2>
  <?php if ($ghm !== ''): ?><p style="margin:0 0 10px;padding:8px 10px;border:1px solid #8c8;border-radius:4px"><?= h($ghm) ?></p><?php endif; ?>
  <?php if (!empty($cfg['gh_repo'])): ?>
  <p class="hint" style="margin:0 0 8px">Installiert: <b><?= h((string)($cfg['version'] ?? '–')) ?></b><?= $seen ? ' · zuletzt geprüft ' . h($seen['at']) . ': auf GitHub ' . h($seen['version']) : '' ?></p>
  <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="gh_check"><button>Nach Update schauen</button></form>
  <form method="post" class="inline" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Hole …'"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="gh_pull"><button>Update holen</button></form>
  <p class="hint" style="margin:8px 0 0">Vor jedem Update werden die alten Dateien gesichert (unten „Zurück zu einem früheren Stand“).</p>
  <?php endif; ?>
  <details style="margin-top:12px"<?= empty($cfg['gh_repo']) ? ' open' : '' ?>><summary class="hint">GitHub-Verbindung einrichten</summary>
  <form method="post" style="margin-top:8px">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="gh_save">
    <label>Repo (name/repo)<input name="gh_repo" value="<?= h((string)($cfg['gh_repo'] ?? '')) ?>" placeholder="benutzername/wrongmoon" style="max-width:320px"></label>
    <label>Token (nur bei privatem Repo, wird nicht wieder angezeigt)<?= !empty($cfg['gh_token']) ? ' <span class="hint">✓ gespeichert</span>' : '' ?><input name="gh_token" type="password" autocomplete="off" style="max-width:320px"></label>
    <?php if (!empty($cfg['gh_token'])): ?><label style="font-weight:normal"><input type="checkbox" name="gh_token_del" value="1" style="width:auto"> Token löschen</label><?php endif; ?>
    <button>Speichern</button>
  </form></details>
</section>
<section>
  <h2>Update von Hand einspielen</h2>
  <p class="hint" style="margin:0 0 8px">Installierte Version: <?= h((string)(wm_config()['version'] ?? '–')) ?>. Update-Pakete von Claude hier auswählen, kein cPanel nötig.</p>
  <form id="upd">
    <input type="file" id="upd-file" accept=".zip,application/zip" required style="max-width:420px">
    <button id="upd-btn">Update einspielen</button>
    <div id="upd-status" class="hint" style="margin-top:8px"></div>
  </form>
  <?php if ($bks): ?>
  <h3 style="font-size:13px;color:#aaa;font-weight:500;margin:22px 0 6px">Zurück zu einem früheren Stand</h3>
  <p class="hint" style="margin:0 0 8px">Vor jedem Update wurden die ersetzten Dateien gesichert. Hier holst du den Stand von <b>vor</b> diesem Update zurück. Musik und Listen bleiben unberührt.</p>
  <table>
    <?php foreach ($bks as $n => $files): $label = preg_replace('/^(\d{4})-(\d{2})-(\d{2})_(\d{2})-(\d{2}).*$/', '$3.$2.$1, $4:$5 Uhr', $n) . (str_contains($n, 'vor-zurueck') ? ' (vor einem Zurückholen)' : ''); ?>
    <tr><td>Update vom <?= h($label) ?></td><td class="hint"><?= count($files) ?> Dateien</td><td>
      <form method="post" class="inline" onsubmit="return confirm('Den Stand von vor diesem Update zurückholen?')">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="rollback"><input type="hidden" name="b" value="<?= h($n) ?>">
        <button>Zurückholen</button>
      </form></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<script>
(() => {
  const CSRF = <?= json_encode($_SESSION['csrf']) ?>, CHUNK = 1024 * 1024;
  const f = document.getElementById('upd'), st = document.getElementById('upd-status'), btn = document.getElementById('upd-btn');
  f.addEventListener('submit', async e => {
    e.preventDefault();
    const file = document.getElementById('upd-file').files[0]; if (!file) return;
    btn.disabled = true; st.className = 'hint';
    const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
    const total = Math.max(1, Math.ceil(file.size / CHUNK));
    try {
      for (let i = 0; i < total; i++) {
        const fd = new FormData();
        fd.append('csrf', CSRF); fd.append('action', 'update_chunk'); fd.append('upload_id', id);
        fd.append('index', i); fd.append('total', total);
        fd.append('blob', file.slice(i * CHUNK, (i + 1) * CHUNK), 'teil.bin');
        const txt = await (await fetch('admin.php', { method: 'POST', body: fd, credentials: 'same-origin' })).text();
        let r; try { r = JSON.parse(txt); } catch (e) { throw new Error('Anmeldung abgelaufen. Bitte Seite neu laden und neu anmelden.'); }
        if (!r.ok) throw new Error(r.error || 'Fehler');
        st.textContent = i < total - 1 ? 'Lade … ' + Math.round((i + 1) / total * 100) + ' %' : 'Spiele ein …';
      }
      location.href = 'admin.php';
    } catch (err) { st.textContent = 'Fehler: ' + err.message; st.className = 'err'; btn.disabled = false; }
  });
})();
</script>
<?php }
