<?php
// Admin-Ergänzungen: Fortschritt beim „Alle neu angleichen“ (js/admin-plus.js) und Prüfung, ob der Server selbst Audio rechnen könnte.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

/** Kann der Server Audio selbst umrechnen? (ffmpeg + Shell-Aufrufe erlaubt) */
function wm_server_caps(): array {
    $dis = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    $shell = function_exists('shell_exec') && !in_array('shell_exec', $dis, true);
    $ff = '';
    if ($shell) $ff = trim((string)@shell_exec('command -v ffmpeg 2>/dev/null || which ffmpeg 2>/dev/null'));
    return ['shell' => $shell, 'ffmpeg' => $ff, 'exec' => function_exists('exec') && !in_array('exec', $dis, true),
            'time' => (int)ini_get('max_execution_time'), 'mem' => (string)ini_get('memory_limit'), 'php' => PHP_VERSION];
}

function wm_plus_section(): void {
    $c = wm_server_caps();
    if (is_file(WM_ROOT . '/js/admin-plus.js')) echo '<script src="js/admin-plus.js?v=' . filemtime(WM_ROOT . '/js/admin-plus.js') . '"></script>' . "\n"; ?>
<section id="server">
  <h2>Server-Rechenhilfe</h2>
  <p class="hint" style="margin:0">
    <?= $c['ffmpeg'] !== '' ? 'ffmpeg vorhanden (' . h($c['ffmpeg']) . '): Der Server könnte Tracks selbst angleichen.' : 'ffmpeg nicht gefunden' . ($c['shell'] ? '' : ' (Shell-Aufrufe sind gesperrt)') . ': Angleichen läuft weiter im Browser.' ?>
    · PHP <?= h($c['php']) ?> · Laufzeit <?= $c['time'] ?: 'unbegrenzt' ?><?= $c['time'] ? ' s' : '' ?> · Speicher <?= h($c['mem']) ?>
  </p>
</section>
<?php }
