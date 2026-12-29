<?php
// Story-Studio fürs iPhone: Bilder aus der HD-Version, Ergebnis per „Sichern“ direkt in die Fotos.
// Das Schluss-Logo wählt js/story.js jedes Mal zufällig ('frame' ist nur der Startwert).
// Lädt js/story.js, das die Knöpfe des Story-Studios in admin.php übernimmt. Fehlt diese Datei, bleibt das alte Studio.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

function wm_story_assets(): void {
    $id = (string)($_GET['story'] ?? '');
    if ($id === '' || empty($_SESSION['csrf']) || !is_file(WM_ROOT . '/js/story.js')) return;
    $t = wm_tracks()[$id] ?? null; if (!$t) return;
    $frame = 0;
    foreach (wm_load_json(WM_LINKS) as $l) if (($l['id'] ?? '') === $id && empty($l['revoked'])) { $frame = (int)($l['frame'] ?? 0); break; }
    $d = [
        'title'  => wm_full_title($t),
        'frame'  => $frame,
        'frames' => WM_FRAMES,
        'dir'    => function_exists('wm_frame_dir') ? wm_frame_dir() : ['frames/', '.png'],
        'src'    => 'admin.php?listen=' . rawurlencode($id) . '&k=' . hash_hmac('sha256', 'listen', $_SESSION['csrf']),
        'bpm'    => isset($t['bpm_src']) ? [(float)($t['bpm'] ?? 0), (float)($t['beat0'] ?? 0), (float)($t['start'] ?? 0)] : null,   // für den Glitch im Video
    ];
    echo '<script>window.WM_STORY = ' . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script>' . "\n";
    if (is_file(WM_ROOT . '/js/pigment.js')) echo '<script src="js/pigment.js?v=' . filemtime(WM_ROOT . '/js/pigment.js') . '"></script>' . "\n";   // digital gemalte Texturen für das Rot
    echo '<script src="js/story.js?v=' . filemtime(WM_ROOT . '/js/story.js') . '"></script>' . "\n";
}
