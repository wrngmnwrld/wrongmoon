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

/** Schalter je Track: an = im Zufall auf der Seite, aus = nur gespeichert (per Link weiter hörbar) */
function wm_plus_endpoint(bool $csrf_ok): void {
    if (($_POST['action'] ?? '') !== 'trk_off') return;
    header('Content-Type: application/json; charset=utf-8');
    if (!$csrf_ok) { echo json_encode(['ok' => false, 'error' => 'Sitzung abgelaufen, Seite neu laden.']); exit; }
    $id = (string)($_POST['id'] ?? '');
    $off = wm_locked(function () use ($id) {
        $tr = wm_tracks(); if (!isset($tr[$id])) return null;
        if (empty($tr[$id]['off'])) $tr[$id]['off'] = true; else unset($tr[$id]['off']);
        wm_save_json(WM_TRACKS, $tr);
        return !empty($tr[$id]['off']);
    });
    echo json_encode($off === null ? ['ok' => false, 'error' => 'Track gibt es nicht.'] : ['ok' => true, 'off' => $off]); exit;
}

function wm_plus_section(): void {
    $c = wm_server_caps();
    $off = []; foreach (wm_tracks() as $id => $t) $off[(string)$id] = !empty($t['off']);
    echo '<script>window.WM_TRK = ' . json_encode(['off' => $off, 'csrf' => $_SESSION['csrf'] ?? ''], JSON_HEX_TAG) . ';</script>' . "\n";
    if (is_file(WM_ROOT . '/js/admin-plus.js')) echo '<script src="js/admin-plus.js?v=' . filemtime(WM_ROOT . '/js/admin-plus.js') . '"></script>' . "\n"; ?>
<section id="server">
  <h2>Server-Rechenhilfe</h2>
  <p class="hint" style="margin:0">
    <?= $c['ffmpeg'] !== '' ? 'ffmpeg vorhanden (' . h($c['ffmpeg']) . '): Der Server könnte Tracks selbst angleichen.' : 'ffmpeg nicht gefunden' . ($c['shell'] ? '' : ' (Shell-Aufrufe sind gesperrt)') . ': Angleichen läuft weiter im Browser.' ?>
    · PHP <?= h($c['php']) ?> · Laufzeit <?= $c['time'] ?: 'unbegrenzt' ?><?= $c['time'] ? ' s' : '' ?> · Speicher <?= h($c['mem']) ?>
  </p>
</section>
<?php }
