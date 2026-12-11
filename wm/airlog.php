<?php
// Abruf-Protokoll für air.php: zeigt, ob und wie AirPlay-/Cast-Geräte die Musik holen (nur zur Fehlersuche)
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

function wm_air_log_file(): string { return WM_DATA . '/air-log.json'; }

/** Am Anfang von air.php aufrufen: schreibt beim Ende der Anfrage einen Eintrag (max. 60). */
function wm_air_log_start(): void {
    $t0 = microtime(true);
    register_shutdown_function(function () use ($t0) {
        $ua = substr(preg_replace('/[\x00-\x1F\x7F]/', '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 160);
        $e = [
            'at'    => date('d.m. H:i:s'),
            'ip'    => substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 6),
            'm'     => (string)($_SERVER['REQUEST_METHOD'] ?? ''),
            'range' => substr((string)($_SERVER['HTTP_RANGE'] ?? ''), 0, 40),
            'code'  => (int)http_response_code(),
            'ms'    => (int)round((microtime(true) - $t0) * 1000),
            'ua'    => $ua,
            'ck'    => !empty($_COOKIE),
            'abort' => connection_aborted() ? 1 : 0,
        ];
        $f = wm_air_log_file();
        $fp = @fopen($f, 'c+'); if (!$fp) return;
        flock($fp, LOCK_EX);
        $a = json_decode((string)stream_get_contents($fp), true); if (!is_array($a)) $a = [];
        $a[] = $e; $a = array_slice($a, -60);
        ftruncate($fp, 0); rewind($fp); fwrite($fp, (string)json_encode($a, JSON_UNESCAPED_UNICODE));
        flock($fp, LOCK_UN); fclose($fp);
    });
}

function wm_air_section(): void {
    $a = array_reverse(wm_load_json(wm_air_log_file())); ?>
<section id="airlog">
  <h2>Abruf-Protokoll (AirPlay-Fehlersuche)</h2>
  <p class="hint" style="margin:0 0 8px">Die letzten Abrufe der Musik über die Seite. „Gerät“ zeigt, wer die Datei holt: Safari = dein iPhone/Mac, AppleCoreMedia o. ä. = ein AirPlay-Gerät.</p>
  <?php if (!$a): ?><p class="hint">Noch keine Abrufe seit dem Update.</p><?php else: ?>
  <table style="font-size:12px">
    <tr><th>Zeit</th><th>Anschluss</th><th>Art</th><th>Bereich</th><th>Antwort</th><th>ms</th><th>Gerät</th></tr>
    <?php foreach (array_slice($a, 0, 30) as $e): ?>
    <tr><td><?= h($e['at']) ?></td><td><?= h($e['ip']) ?></td><td><?= h($e['m']) ?></td><td><?= h($e['range'] ?: '–') ?></td>
      <td<?= ($e['code'] ?? 0) >= 400 ? ' class="err"' : '' ?>><?= (int)$e['code'] ?><?= !empty($e['abort']) ? ' (abgebrochen)' : '' ?></td><td><?= (int)$e['ms'] ?></td><td style="word-break:break-all"><?= h($e['ua']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php }
