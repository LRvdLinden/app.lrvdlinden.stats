<?php
declare(strict_types=1);
/**
 * Openbare endpoints (CORS open, geen persoonsgegevens), per app (`app` in de body of de query; zie CONTRACT.md):
 *   POST /api/track            klik op de website (download_click …)
 *   POST /api/ping             Android-app, max 1x per dag: actieve installaties per versie
 *   GET  /api/android/latest   huidige Android-versie (zelfde JSON als android.json van de app)
 *   POST /api/apple/register   APNs-token van de iOS/iPadOS/macOS-app voor update-meldingen
 *   GET  /api/health           status zonder geheimen
 */
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/apple.php';
require_once __DIR__ . '/extra.php';
require_once __DIR__ . '/setup.php';

const ST_TRACK_EVENTS = ['download_click', 'store_click', 'testflight_click', 'pageview'];

function stIsBot(): bool {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|monitor|curl|wget|python-requests|node-fetch/i', $ua) === 1;
}

/** POST /api/track {"event","platform","page","lang"} → 204. Bots en onbekende waarden tellen niet mee. */
function stTrack(array $b): void {
    $event = (string)($b['event'] ?? '');
    $platform = (string)($b['platform'] ?? '');
    if (!in_array($event, ST_TRACK_EVENTS, true)) throw new HttpError(400, 'Onbekend event');
    if (isset(stApp()['tel']) && !stTelMag($b, stApp()['tel'])) return;
    if ($event === 'pageview') { stPageview($b); return; }
    if (!in_array($platform, ST_PLATFORMS, true)) throw new HttpError(400, 'Onbekend platform');
    if (stIsBot()) return;
    $page = (string)($b['page'] ?? '/');
    $page = preg_match('#^/[A-Za-z0-9/_.\-]{0,118}$#', $page) ? $page : '/';
    $lang = stTaal($b);
    stUpsert('track_daily', ['day' => stDay(), 'event' => $event, 'platform' => $platform, 'page' => $page, 'lang' => $lang, 'n' => 1],
        ['day', 'event', 'platform', 'page', 'lang'], ['n']);
}

/** Mag deze telling meedoen? Alleen voor apps met 'tel' in apps.php. Er wordt nooit een internetadres bekeken of bewaard. */
function stTelMag(array $b, array $tel): bool {
    if (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' || stIsBot()) return false;
    if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $tel['origin'] || !preg_match($tel['paginas'], (string)($b['page'] ?? ''))) return false;
    if (!in_array($b['event'] ?? '', ['pageview', 'download_click'], true)) return false;
    $dag = stDay();
    return (int)stOne('SELECT COALESCE(SUM(n),0) FROM page_daily WHERE day = ?', [$dag]) + (int)stOne('SELECT COALESCE(SUM(n),0) FROM track_daily WHERE day = ?', [$dag]) < $tel['max'];
}
/** Taal van een pagina; een app met 'tel' mag ook Duits en Frans. */
function stTaal(array $b): string {
    $l = strtolower(substr((string)($b['lang'] ?? ''), 0, 2));
    return in_array($l, isset(stApp()['tel']) ? ['nl', 'de', 'fr', 'en'] : ['nl', 'en'], true) ? $l : 'other';
}

/** POST /api/ping {"install","platform","versionName","versionCode","os","locale"} → {"ok":true,"latestVersionCode":n}. */
function stPing(array $b): array {
    if (!stAndroidCfg()) throw new HttpError(404, 'Deze app heeft geen Android-versie');
    $id = strtolower((string)($b['install'] ?? ''));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id)) throw new HttpError(400, 'Ongeldige install-id');
    $platform = in_array($b['platform'] ?? null, ST_PLATFORMS, true) ? $b['platform'] : 'android';
    $vn = stStr($b['versionName'] ?? null, 32);
    if ($vn !== null && !preg_match('/^[0-9A-Za-z.\-+_ ()]+$/', $vn)) $vn = null;
    $vc = is_numeric($b['versionCode'] ?? null) ? max(0, min(2_000_000_000, (int)$b['versionCode'])) : null;
    $now = stNow();
    $first = stOne('SELECT first_seen FROM installs WHERE install = ?', [$id]);
    stUpsert('installs', ['install' => $id, 'platform' => $platform, 'version_name' => $vn, 'version_code' => $vc,
        'os' => stStr($b['os'] ?? null, 40), 'locale' => stStr($b['locale'] ?? null, 16),
        'first_seen' => $first ? (int)$first : $now, 'last_seen' => $now], ['install']);
    stUpsert('install_days', ['day' => stDay(), 'install' => $id, 'platform' => $platform, 'version_name' => $vn, 'version_code' => $vc], ['day', 'install']);
    $latest = stAndroidLatest();
    return ['ok' => true, 'latestVersionCode' => (int)($latest['versionCode'] ?? 0)];
}

// ------------------------------------------------------------------ Android-versie

/** Controleert en normaliseert een android.json-achtig object; null als het niet klopt. */
function stAndroidValidate(mixed $j): ?array {
    if (!is_array($j)) return null;
    $vn = trim((string)($j['versionName'] ?? ''));
    $vc = (int)($j['versionCode'] ?? 0);
    $url = trim((string)($j['url'] ?? ''));
    if (!preg_match('/^\d+(\.\d+){0,3}([-.][0-9A-Za-z]+)?$/', $vn) || $vc < 1) return null;
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $hosts = stAndroidCfg()['hosts'] ?? [];
    if (!str_starts_with($url, 'https://') || !in_array(preg_replace('/^www\./', '', $host), $hosts, true) || !preg_match('#\.apk($|\?)#', $url)) return null;
    // notes (nl/en); WeerZo schrijft alleen een Nederlandse tekst in `nieuw` en de grootte in `bytes`
    $notes = is_array($j['notes'] ?? null) ? $j['notes'] : (is_string($j['nieuw'] ?? null) ? ['nl' => $j['nieuw']] : []);
    $out = ['versionName' => $vn, 'versionCode' => $vc, 'url' => $url];
    $size = $j['size'] ?? $j['bytes'] ?? null;
    if (is_numeric($size) && (int)$size > 0) $out['size'] = (int)$size;
    if (is_string($j['sha256'] ?? null) && preg_match('/^[0-9a-fA-F]{64}$/', $j['sha256'])) $out['sha256'] = strtolower($j['sha256']);
    $pub = is_string($j['published'] ?? null) ? $j['published'] : '';
    $out['published'] = $pub !== '' && strtotime($pub) ? gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($pub)) : gmdate('Y-m-d\TH:i:s\Z');
    $out['minSdk'] = is_numeric($j['minSdk'] ?? null) ? (int)$j['minSdk'] : 26;
    $out['notes'] = ['nl' => (string)(stStr($notes['nl'] ?? '', 2000) ?? ''), 'en' => (string)(stStr($notes['en'] ?? '', 2000) ?? '')];
    return $out;
}

/** android.json van de site van de app (apps.php), hooguit elke 10 minuten opgehaald (cache in kv). */
function stAndroidRemote(bool $force = false): ?array {
    $src = (string)(stAndroidCfg()['json'] ?? '');
    if ($src === '') return null;
    $cached = kvJson('android_remote');
    if (!$force && $cached !== null && stNow() - kvAt('android_remote') < 600) return $cached ?: null;
    $r = stHttp('GET', $src . '?t=' . stNow(), ['Accept: application/json'], null, 10);
    $j = $r['status'] === 200 ? stAndroidValidate(json_decode($r['body'], true)) : null;
    kvSet('android_remote', stJson($j ?? ($cached ?: [])));
    kvSet('android_remote_status', stJson(['status' => $r['status'], 'ok' => $j !== null, 'at' => stNow()]));
    return $j ?? ($cached ?: null);
}

/**
 * De huidige Android-versie: de versie die in het beheer is gezet, of anders android.json van de site. Als
 * android.json een hogere versionCode heeft dan de beheer-versie, wint android.json (Léon uploadt die naast de APK).
 */
function stAndroidLatest(): array {
    $own = kvJson('android_latest');
    $remote = stAndroidRemote();
    if ($own && (!$remote || (int)$own['versionCode'] >= (int)$remote['versionCode'])) return stAndroidDecorate($own + ['source' => 'beheer']);
    if ($remote) return stAndroidDecorate($remote + ['source' => (string)parse_url((string)stAndroidCfg()['json'], PHP_URL_HOST)]);
    return ['versionName' => '', 'versionCode' => 0, 'url' => '', 'notes' => ['nl' => '', 'en' => ''], 'source' => 'geen'];
}

// ------------------------------------------------------------------ Apple-registratie

/** POST /api/apple/register {"token","platform","env","version","build","locale"[, "enabled":false]}. */
function stAppleRegister(array $b): array {
    $token = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string)($b['token'] ?? '')) ?? '');
    if (strlen($token) < 64 || strlen($token) > 200) throw new HttpError(400, 'Ongeldig token');
    $platform = (string)($b['platform'] ?? '');
    if (!in_array($platform, ['ios', 'ipados', 'macos', 'watchos'], true)) throw new HttpError(400, 'Onbekend platform');
    $env = ($b['env'] ?? '') === 'sandbox' ? 'sandbox' : 'production';
    $enabled = !array_key_exists('enabled', $b) || $b['enabled'] !== false;
    $build = is_numeric($b['build'] ?? null) ? (int)$b['build'] : null;
    $now = stNow();
    $first = stOne('SELECT first_seen FROM apple_devices WHERE token = ?', [$token]);
    stUpsert('apple_devices', ['token' => $token, 'platform' => $platform, 'env' => $env, 'version' => stStr($b['version'] ?? null, 32),
        'build' => $build, 'locale' => stStr($b['locale'] ?? null, 16), 'first_seen' => $first ? (int)$first : $now, 'last_seen' => $now,
        'enabled' => $enabled ? 1 : 0, 'fails' => 0], ['token']);
    return ['ok' => true, 'enabled' => $enabled];
}

function stHealth(): array {
    $ok = true;
    try { stWith('', fn() => db()->query('SELECT 1')); } catch (Throwable) { $ok = false; }
    return ['ok' => $ok, 'db' => $ok ? db_driver() : 'fout', 'apns' => stApnsConfigured(), 'appStoreConnect' => stAscConfigured(),
        'beheer' => stBeheerConfigured(), 'apps' => count(ST_APPS), 'time' => gmdate('c')];
}

function stBeheerConfigured(): bool { return setting('BEHEER_USER') !== '' && mb_strlen(setting('BEHEER_PASSWORD')) >= 6; }
