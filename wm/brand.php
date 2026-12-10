<?php
// Hauptlogo: App-Icon, Browser-Symbol, Vorschaubild beim Teilen der Seite
// Die Größen entstehen im Browser beim Hochladen; der Server prüft und legt sie in brand/ ab.

define('WM_BRAND', WM_ROOT . '/brand');
const WM_BRAND_FILES = ['icon180' => ['icon-180.png', 'png', 400000], 'icon32' => ['icon-32.png', 'png', 60000], 'og' => ['og.jpg', 'jpg', 1500000]];

/** Pfad für <link>/<meta>, mit Stand-Marke gegen alte Zwischenspeicher; ohne Logo das bisherige Karussell-Bild */
function wm_brand_url(string $key): string {
    $f = WM_BRAND . '/' . WM_BRAND_FILES[$key][0];
    return is_file($f) ? 'brand/' . WM_BRAND_FILES[$key][0] . '?v=' . filemtime($f) : '';
}

/** Speichert die drei Größen (Inhalte als Base64). Gibt ['ok'=>..] zurück. */
function wm_brand_save(array $in): array {
    $data = [];
    foreach (WM_BRAND_FILES as $k => [$name, $type, $max]) {
        $raw = base64_decode((string)($in[$k] ?? ''), true);
        if ($raw === false || $raw === '' || strlen($raw) > $max) return ['ok' => false, 'error' => 'Logo: Datei ' . $name . ' fehlt oder ist zu groß.'];
        $okType = $type === 'png' ? str_starts_with($raw, hex2bin('89504e470d0a1a0a')) : str_starts_with($raw, hex2bin('ffd8ff'));
        if (!$okType) return ['ok' => false, 'error' => 'Logo: ' . $name . ' ist kein gültiges Bild.'];
        $data[$name] = $raw;
    }
    if (!is_dir(WM_BRAND)) { mkdir(WM_BRAND, 0755, true); @chmod(WM_BRAND, 0755); }
    foreach ($data as $name => $raw) {
        $tmp = WM_BRAND . '/' . $name . '.wmtmp';
        if (file_put_contents($tmp, $raw) === false || !rename($tmp, WM_BRAND . '/' . $name)) return ['ok' => false, 'error' => 'Logo konnte nicht gespeichert werden.'];
        @chmod(WM_BRAND . '/' . $name, 0644);
    }
    return ['ok' => true, 'msg' => 'Logo übernommen.'];
}
