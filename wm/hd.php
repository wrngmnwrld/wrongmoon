<?php
// HD-Karussell: Ordner hd/ mit hd.mp4 und 000–255.jpg.
// Fehlt der Ordner oder steht in config.json "hd": false, läuft das Original (wrongmoon_500x500px.gif + frames/).
// Die Originaldateien werden nie angefasst.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
if (is_file(__DIR__ . '/story.php')) require_once __DIR__ . '/story.php';   // Story-Studio fürs iPhone (wird im Admin mit geladen)
if (is_file(__DIR__ . '/id3.php')) require_once __DIR__ . '/id3.php';       // Signatur in den MP3s (läuft beim Öffnen des Admins)
if (is_file(__DIR__ . '/plus.php')) require_once __DIR__ . '/plus.php';     // Fortschritt beim Neu-Angleichen, Server-Prüfung

function wm_hd_ready(): bool { return is_file(WM_ROOT . '/hd/hd.mp4') && is_file(WM_ROOT . sprintf('/hd/%03d.jpg', WM_FRAMES - 1)); }
function wm_hd(): bool {
    static $on = null;
    if ($on === null) $on = (wm_config()['hd'] ?? true) !== false && wm_hd_ready();
    return $on;
}
function wm_frame_dir(): array { return wm_hd() ? ['hd/', '.jpg'] : ['frames/', '.png']; }
function wm_frame_url(int $n): string { [$d, $e] = wm_frame_dir(); return $d . sprintf('%03d', $n) . $e; }

/** Umschalter in der Verwaltung (wird aus update.php aufgerufen) */
function wm_hd_endpoint(bool $csrf_ok): void {
    if (function_exists('wm_plus_endpoint')) wm_plus_endpoint($csrf_ok);
    if (!$csrf_ok || ($_POST['action'] ?? '') !== 'hd_toggle') return;
    $cfg = wm_config();
    $cfg['hd'] = ($cfg['hd'] ?? true) === false;
    wm_save_json(WM_CONFIG, $cfg);
    $_SESSION['flash'] = $cfg['hd'] ? 'Karussell: HD-Version.' : 'Karussell: Originalversion.';
    header('Location: admin.php#karussell'); exit;
}

function wm_hd_section(): void { $on = (wm_config()['hd'] ?? true) !== false; ?>
<section id="karussell">
  <h2>Karussell</h2>
  <?php if (!wm_hd_ready()): ?>
  <p class="hint" style="margin:0">Läuft in der Originalversion (500 px). Eine HD-Version ist nicht hochgeladen (Ordner hd/).</p>
  <?php else: ?>
  <form method="post" class="inline">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="hd_toggle">
    <span class="hint">Gerade: <?= $on ? 'HD-Version (1000 px)' : 'Originalversion (500 px)' ?>. Die Originaldateien bleiben immer unverändert liegen.</span>
    <button><?= $on ? 'Zurück zur Originalversion' : 'HD-Version einschalten' ?></button>
  </form>
  <?php endif; ?>
</section>
<?php if (function_exists('wm_story_assets')) wm_story_assets(); if (function_exists('wm_plus_section')) wm_plus_section(); if (function_exists('wm_id3_sweep')) { try { wm_id3_sweep(); } catch (Throwable $e) {} } }
