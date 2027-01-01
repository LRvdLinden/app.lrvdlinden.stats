<?php
declare(strict_types=1);
/**
 * Beheer (achter inlog met BEHEER_USER / BEHEER_PASSWORD, de gedeelde beheer-inlog van LRbeheer). Token: HMAC-gesigneerd,
 * 30 dagen geldig, zelfde vorm als api.a-alerts.nl. Wijzigen van het wachtwoord logt iedereen uit.
 */
require_once __DIR__ . '/public.php';
require_once __DIR__ . '/apple.php';

function stClientKey(): string { return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'x')); } // alleen gehasht, voor de inlogrem
function stHmacKey(): string { return hash('sha256', 'lrvdlindenstats|' . setting('BEHEER_USER') . '|' . setting('BEHEER_PASSWORD'), true); }

function stLogin(array $b): array { return stWith('', fn() => stLoginInner($b)); }
function stLoginInner(array $b): array {
    if (!stBeheerConfigured()) throw new HttpError(503, 'Beheer is nog niet ingesteld (BEHEER_USER / BEHEER_PASSWORD)');
    $key = 'login_fail:' . substr(stClientKey(), 0, 32);
    $f = kvGet($key);
    $recent = $f !== null && stNow() - kvAt($key) < 15 * 60 ? (int)$f : 0;
    if ($recent >= 8) throw new HttpError(429, 'Te veel pogingen. Probeer het over een kwartier opnieuw.');
    $userOk = mb_strtolower(trim((string)($b['user'] ?? ''))) === mb_strtolower(setting('BEHEER_USER'));
    $passOk = hash_equals(hash('sha256', setting('BEHEER_PASSWORD')), hash('sha256', (string)($b['password'] ?? '')));
    if (!$userOk || !$passOk) { kvSet($key, (string)($recent + 1)); throw new HttpError(401, 'Gebruikersnaam of wachtwoord klopt niet'); }
    kvDel($key);
    $exp = stNow() + 30 * 86400;
    $payload = stB64url(json_encode(['u' => setting('BEHEER_USER'), 'exp' => $exp]));
    return ['token' => $payload . '.' . stB64url(hash_hmac('sha256', $payload, stHmacKey(), true)), 'user' => setting('BEHEER_USER'),
        'expires' => gmdate('Y-m-d\TH:i:s.000\Z', $exp)];
}

function stRequireAdmin(): void {
    if (!stBeheerConfigured()) throw new HttpError(503, 'Beheer is nog niet ingesteld');
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
    $p = explode('.', $token);
    if (count($p) !== 2 || $p[0] === '' || $p[1] === '') throw new HttpError(401, 'Niet ingelogd');
    $sig = base64_decode(strtr($p[1], '-_', '+/'), false);
    if (!is_string($sig) || !hash_equals(hash_hmac('sha256', $p[0], stHmacKey(), true), $sig)) throw new HttpError(401, 'Sessie ongeldig');
    $d = json_decode((string)base64_decode(strtr($p[0], '-_', '+/')), true);
    if (!is_array($d) || ($d['exp'] ?? 0) < stNow()) throw new HttpError(401, 'Sessie verlopen');
}

const ST_DEVICE_PLATFORM = ['iPhone' => 'ios', 'iPad' => 'ipados', 'Mac' => 'macos', 'Apple Watch' => 'watchos'];

/** GET /api/beheer/overview?days=30 — alles voor het dashboard. */
function stOverview(int $days): array {
    $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
    $from = stDaysAgo($days - 1);
    $today = stDay();

    // dagen-as
    $perDay = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = stDaysAgo($i);
        $perDay[$d] = ['day' => $d, 'ios' => 0, 'ipados' => 0, 'macos' => 0, 'watchos' => 0, 'other' => 0,
            'updates' => 0, 'androidClicks' => 0, 'androidActive' => 0, 'androidNew' => 0];
    }

    // Apple (App Store Connect)
    $apple = ['downloads' => 0, 'redownloads' => 0, 'updates' => 0];
    $applePerPlatform = [];
    foreach (stAll('SELECT day, device, kind, SUM(units) AS n FROM asc_sales WHERE day >= ? GROUP BY day, device, kind', [$from]) as $r) {
        $n = (int)$r['n'];
        $apple[$r['kind'] === 'download' ? 'downloads' : ($r['kind'] === 'redownload' ? 'redownloads' : 'updates')] += $n;
        $pf = ST_DEVICE_PLATFORM[$r['device']] ?? 'other';
        if ($r['kind'] === 'update') { if (isset($perDay[$r['day']])) $perDay[$r['day']]['updates'] += $n; continue; }
        if ($r['kind'] !== 'download') continue;
        $applePerPlatform[$pf] = ($applePerPlatform[$pf] ?? 0) + $n;
        if (isset($perDay[$r['day']])) $perDay[$r['day']][$pf] += $n;
    }
    $appleVersions = array_map(fn($r) => ['version' => (string)$r['version'], 'downloads' => (int)$r['d'], 'updates' => (int)$r['u']],
        stAll("SELECT version, SUM(CASE WHEN kind = 'download' THEN units ELSE 0 END) AS d, SUM(CASE WHEN kind = 'update' THEN units ELSE 0 END) AS u
               FROM asc_sales WHERE day >= ? GROUP BY version", [$from]));
    usort($appleVersions, fn($a, $b) => stVersionCmp((string)$b['version'], (string)$a['version']));
    $countries = array_map(fn($r) => ['country' => (string)$r['country'], 'downloads' => (int)$r['n']],
        stAll("SELECT country, SUM(units) AS n FROM asc_sales WHERE day >= ? AND kind = 'download' GROUP BY country ORDER BY n DESC LIMIT 12", [$from]));

    // Website-kliks
    $clicks = ['total' => 0, 'perPlatform' => [], 'perPage' => []];
    foreach (stAll('SELECT day, platform, SUM(n) AS n FROM track_daily WHERE day >= ? AND event = ? GROUP BY day, platform', [$from, 'download_click']) as $r) {
        $clicks['total'] += (int)$r['n'];
        $clicks['perPlatform'][$r['platform']] = ($clicks['perPlatform'][$r['platform']] ?? 0) + (int)$r['n'];
        if ($r['platform'] === 'android' && isset($perDay[$r['day']])) $perDay[$r['day']]['androidClicks'] += (int)$r['n'];
    }
    $clicks['perPage'] = array_map(fn($r) => ['page' => $r['page'], 'lang' => $r['lang'], 'platform' => $r['platform'], 'n' => (int)$r['n']],
        stAll('SELECT page, lang, platform, SUM(n) AS n FROM track_daily WHERE day >= ? GROUP BY page, lang, platform ORDER BY n DESC LIMIT 20', [$from]));

    // Android-installaties (ping)
    foreach (stAll("SELECT day, COUNT(*) AS n FROM install_days WHERE day >= ? AND platform = 'android' GROUP BY day", [$from]) as $r)
        if (isset($perDay[$r['day']])) $perDay[$r['day']]['androidActive'] = (int)$r['n'];
    foreach (stAll("SELECT first_seen FROM installs WHERE platform = 'android' AND first_seen >= ?", [stNow() - $days * 86400 - 86400]) as $r) {
        $d = stDay((int)$r['first_seen']);
        if (isset($perDay[$d])) $perDay[$d]['androidNew']++;
    }
    $t7 = stNow() - 7 * 86400; $t30 = stNow() - 30 * 86400;
    $androidVersions = array_map(fn($r) => ['versionName' => (string)($r['version_name'] ?? '?'), 'versionCode' => $r['version_code'] === null ? null : (int)$r['version_code'],
        'active7' => (int)$r['a7'], 'active30' => (int)$r['a30'], 'installs' => (int)$r['n']],
        stAll("SELECT version_name, version_code, COUNT(*) AS n, SUM(CASE WHEN last_seen >= ? THEN 1 ELSE 0 END) AS a7,
               SUM(CASE WHEN last_seen >= ? THEN 1 ELSE 0 END) AS a30 FROM installs WHERE platform = 'android'
               GROUP BY version_name, version_code ORDER BY version_code DESC", [$t7, $t30]));
    $versionDays = array_map(fn($r) => ['day' => $r['day'], 'versionName' => (string)($r['version_name'] ?? '?'), 'n' => (int)$r['n']],
        stAll("SELECT day, version_name, COUNT(*) AS n FROM install_days WHERE day >= ? AND platform = 'android' GROUP BY day, version_name ORDER BY day", [$from]));
    $android = [
        'installs' => (int)stOne("SELECT COUNT(*) FROM installs WHERE platform = 'android'"),
        'active7' => (int)stOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ?", [$t7]),
        'active30' => (int)stOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ?", [$t30]),
        'clicks' => $clicks['perPlatform']['android'] ?? 0,
    ];

    // Platform-overzicht (downloads uit App Store Connect, Android = downloadkliks op de website)
    $platforms = [];
    foreach (['ios', 'ipados', 'macos', 'watchos'] as $pf) $platforms[] = ['platform' => $pf, 'downloads' => $applePerPlatform[$pf] ?? 0, 'source' => 'appstoreconnect'];
    $platforms[] = ['platform' => 'android', 'downloads' => $android['clicks'], 'source' => 'website'];

    $appleDevices = array_map(fn($r) => ['platform' => $r['platform'], 'version' => $r['version'] === null ? null : (string)$r['version'], 'build' => $r['build'] === null ? null : (int)$r['build'], 'n' => (int)$r['n']],
        stAll('SELECT platform, version, build, COUNT(*) AS n FROM apple_devices WHERE enabled = 1 GROUP BY platform, version, build ORDER BY build DESC'));

    return [
        'generated' => gmdate('c'), 'days' => $days, 'today' => $today,
        'status' => stStatus(),
        'totals' => ['appleDownloads' => $apple['downloads'], 'appleRedownloads' => $apple['redownloads'], 'appleUpdates' => $apple['updates'],
            'androidClicks' => $android['clicks'], 'androidInstalls' => $android['installs'], 'androidActive7' => $android['active7'],
            'androidActive30' => $android['active30'], 'websiteClicks' => $clicks['total'],
            'appleDevices' => (int)stOne('SELECT COUNT(*) FROM apple_devices WHERE enabled = 1')],
        'platforms' => $platforms,
        'perDay' => array_values($perDay),
        'appleVersions' => $appleVersions,
        'countries' => $countries,
        'androidVersions' => $androidVersions,
        'androidVersionDays' => $versionDays,
        'clicks' => ['total' => $clicks['total'], 'perPlatform' => (object)$clicks['perPlatform'], 'perPage' => $clicks['perPage']],
        'appleDevices' => $appleDevices,
        'live' => stLiveInfo(),
        'android' => stAndroidLatest(),
        'adoption' => stAdoption(),
        'delivery' => stDelivery(),
        'website' => stWebsiteStats($days),
        'app' => stAppInfo(),
        'counts' => ['openFeedback' => (int)stOne('SELECT COUNT(*) FROM feedback WHERE handled = 0'),
            'unansweredReviews' => (int)stOne('SELECT COUNT(*) FROM reviews WHERE response_id IS NULL'),
            'ratings' => kvJson('ratings') ?? []],
    ];
}

function stStatus(): array {
    [$sales, $lastSync, $lastTick] = stWith('', fn() => [kvJson('asc_sync_result'), kvAt('asc_sync'), kvAt('tick')]);
    $app = stCurrent();
    return ['db' => 'sqlite', 'apns' => stApnsConfigured(), 'appStoreConnect' => stAscConfigured(), 'vendor' => stVendor() !== '',
        'lastTick' => $lastTick ?: null, 'lastSalesSync' => $lastSync ?: null,
        'salesLastDay' => $app !== '' ? (stOne('SELECT MAX(day) FROM asc_sales') ?: null) : null, 'salesErrors' => $sales['errors'] ?? [],
        'lastAppleCheck' => $app !== '' ? (kvAt('apple_check') ?: null) : null, 'autoPush' => $app !== '' ? stAutoPush() : false,
        'appFound' => $app !== '' ? stAppleId() !== '' : null,
        'cron' => setting('CRON_SECRET') !== '' ? 'secret' : 'auto'];
}

/** Gegevens van de gekozen app voor de apps en het dashboard. */
function stAppInfo(): array {
    $a = stApp();
    return ['id' => $a['id'], 'env' => $a['env'], 'name' => $a['name'], 'color' => $a['color'], 'site' => $a['site'],
        'appleId' => stAppleId() ?: null, 'storeUrl' => stStoreUrl() ?: null, 'android' => stAndroidCfg() !== null];
}

/** GET /api/beheer/apps — alle apps met de belangrijkste cijfers (startscherm, LRbeheer). */
function stApps(): array {
    $out = [];
    foreach (array_keys(ST_APPS) as $id) $out[] = stWith($id, function () {
        $live = [];
        foreach (array_keys(ST_PUSH_PLATFORMS) as $pf) { $l = kvJson("apple_live:$pf"); $live[$pf] = $l && !empty($l['version'])
            ? ['version' => $l['version'], 'build' => $l['build'] ?? null, 'since' => $l['since'] ?? null] : null; }
        return stAppInfo() + ['live' => $live,
            'counts' => ['openFeedback' => (int)stOne('SELECT COUNT(*) FROM feedback WHERE handled = 0'),
                'unansweredReviews' => (int)stOne('SELECT COUNT(*) FROM reviews WHERE response_id IS NULL')],
            'ratings' => kvJson('ratings') ?? [],
            'downloads7' => (int)stOne("SELECT COALESCE(SUM(units),0) FROM asc_sales WHERE kind = 'download' AND day >= ?", [stDaysAgo(6)]),
            'downloads30' => (int)stOne("SELECT COALESCE(SUM(units),0) FROM asc_sales WHERE kind = 'download' AND day >= ?", [stDaysAgo(29)])];
    });
    return ['apps' => $out, 'status' => stStatus()];
}

function stLiveInfo(): array {
    $out = [];
    foreach (array_keys(ST_PUSH_PLATFORMS) as $pf) {
        $out[$pf] = ['live' => kvJson("apple_live:$pf"), 'pushed' => kvGet("apple_pushed:$pf"), 'pending' => kvGet("apple_pending:$pf")];
    }
    return $out;
}

/** GET /api/beheer/android — huidige versie, bron, android.json van weekdot.com en de beheer-versie. */
function stAndroidAdmin(): array {
    if (!stAndroidCfg()) throw new HttpError(404, 'Deze app heeft geen Android-versie');
    return ['current' => stAndroidLatest(), 'override' => kvJson('android_latest'), 'remote' => stAndroidRemote(true),
        'remoteStatus' => kvJson('android_remote_status'), 'manifest' => (string)(stAndroidCfg()['json'] ?? ''), 'extra' => stAndroidExtra()];
}
/** POST /api/beheer/android {versionName, versionCode, url, size?, sha256?, published?, minSdk?, notes:{nl,en}} of {reset:true}. */
function stAndroidSet(array $b): array {
    if (!empty($b['reset'])) { kvDel('android_latest'); return stAndroidAdmin(); }
    // Alleen minimumversie / dringende tekst / notities? Dan blijft de versie zelf zoals hij is.
    if (array_key_exists('minVersionCode', $b) || array_key_exists('urgent', $b) || array_key_exists('notesFor', $b)) {
        stAndroidExtraSet($b);
        if (!array_key_exists('versionCode', $b)) return stAndroidAdmin();
    }
    $v = stAndroidValidate($b);
    if (!$v) throw new HttpError(400, 'Controleer versie, versionCode (≥ 1) en de URL (https://' . implode(' of ', stAndroidCfg()['hosts'] ?? []) . '/….apk)');
    kvSet('android_latest', stJson($v));
    return stAndroidAdmin();
}

/** GET /api/beheer/apple — live versies, meldingen, apparaten, runs en log. */
function stAppleAdmin(): array {
    $devices = array_map(fn($r) => ['tokenEnd' => substr($r['token'], -8), 'platform' => $r['platform'], 'env' => $r['env'], 'version' => $r['version'],
        'build' => $r['build'] === null ? null : (int)$r['build'], 'locale' => $r['locale'], 'lastSeen' => (int)$r['last_seen'], 'enabled' => (bool)$r['enabled']],
        stAll('SELECT token, platform, env, version, build, locale, last_seen, enabled FROM apple_devices ORDER BY last_seen DESC LIMIT 100'));
    $runs = array_map(fn($r) => ['id' => (int)$r['id'], 'at' => (int)$r['at'], 'platform' => $r['platform'], 'version' => (string)$r['version'],
        'build' => $r['build'] === null ? null : (int)$r['build'], 'kind' => $r['kind'], 'recipients' => (int)$r['recipients'], 'ok' => (int)$r['ok'], 'failed' => (int)$r['failed']],
        stAll('SELECT id, at, platform, version, build, kind, recipients, ok, failed FROM push_runs ORDER BY id DESC LIMIT 30'));
    $log = array_map(fn($r) => ['runId' => (int)$r['run_id'], 'at' => (int)$r['at'], 'platform' => $r['platform'], 'tokenEnd' => $r['token_end'], 'env' => $r['env'],
        'status' => $r['status'] === null ? null : (int)$r['status'], 'reason' => $r['reason'], 'ok' => (bool)$r['ok']],
        stAll('SELECT run_id, at, platform, token_end, env, status, reason, ok FROM push_log ORDER BY id DESC LIMIT 100'));
    $counts = array_map(fn($r) => ['platform' => $r['platform'], 'env' => $r['env'], 'n' => (int)$r['n']],
        stAll('SELECT platform, env, COUNT(*) AS n FROM apple_devices WHERE enabled = 1 GROUP BY platform, env'));
    return ['live' => stLiveInfo(), 'autoPush' => stAutoPush(), 'apns' => stApnsConfigured(), 'appStoreConnect' => stAscConfigured(),
        'queued' => (int)stOne('SELECT COUNT(*) FROM push_queue'), 'devices' => $devices,
        'counts' => $counts,
        'runs' => $runs, 'log' => $log, 'lastCheck' => kvJson('apple_check_result'), 'storeUrl' => stStoreUrl() ?: null];
}

/** POST /api/beheer/apple/send {platform}: de live versie (alsnog) melden aan het platform. */
function stAppleSendNow(array $b): array {
    $pf = (string)($b['platform'] ?? '');
    if (!isset(ST_PUSH_PLATFORMS[$pf])) throw new HttpError(400, 'Kies ios of macos');
    if (!stApnsConfigured()) throw new HttpError(503, 'APNs is niet ingesteld (APN_KEY_ID / APN_P8_CERT / TEAM_ID)');
    $live = kvJson("apple_live:$pf");
    if (!$live || empty($live['version'])) throw new HttpError(409, 'Geen live versie bekend. Controleer eerst App Store Connect.');
    $run = stQueueUpdate($pf, (string)$live['version'], isset($live['build']) ? (int)$live['build'] : null, 'handmatig');
    kvSet("apple_pushed:$pf", $live['version'] . ' (' . ($live['build'] ?? '?') . ')');
    kvDel("apple_pending:$pf");
    $drain = stDrainQueue(20);
    return ['run' => $run, 'drain' => $drain];
}

// ------------------------------------------------------------------ tikken (cron of vanzelf)

/**
 * Achtergrondwerk voor alle apps: apps opzoeken, verkoopcijfers (één keer voor alle apps), en per app live versies +
 * meldingen, android.json, feedback, reviews, TestFlight; daarna het weekoverzicht en opruimen. Hooguit één tegelijk.
 * $only: alleen deze app (handmatig vernieuwen in het beheer).
 */
function stTick(bool $force = false, string $only = ''): array {
    $locked = stWith('', function () use ($force) {
        $lock = kvGet('tick_lock');
        if (!$force && $lock !== null && stNow() - (int)$lock < 150) return true;
        kvSet('tick_lock', (string)stNow());
        return false;
    });
    if ($locked) return ['skipped' => 'bezig'];
    $start = microtime(true);
    $out = [];
    $run = function (string $k, callable $fn) use (&$out) {
        try { $r = $fn(); } catch (Throwable $e) { $r = ['error' => $e->getMessage()]; }
        $err = is_array($r) ? ($r['error'] ?? null) : null;
        if (is_string($err)) stNotifyError($k, $err);
        return $r;
    };
    $out['apps'] = $run('App Store Connect (apps)', fn() => stResolveApps($force));
    $out['sales'] = $run('verkoopcijfers', fn() => stSyncSales($force));
    foreach (($out['sales']['errors'] ?? []) as $e) if (is_string($e)) stNotifyError('verkoopcijfers', $e);
    // Om de beurt: apps die het langst niet bijgewerkt zijn eerst, binnen ongeveer 100 seconden.
    $ids = $only !== '' ? [$only] : array_keys(ST_APPS);
    if ($only === '') usort($ids, fn($a, $b) => stWith($a, fn() => kvAt('app_tick')) <=> stWith($b, fn() => kvAt('app_tick')));
    foreach ($ids as $id) {
        if ($only === '' && microtime(true) - $start > 100) { $out[$id] = ['skipped' => 'volgende keer']; continue; }
        $out[$id] = stWith($id, function () use ($force, $run) {
            $r = [];
            foreach (['apple' => fn() => stAppleCheck($force), 'queue' => fn() => stDrainQueue(10),
                         'android' => function () use ($force) { if (!stAndroidCfg()) return 'geen Android'; $x = stAndroidRemote($force) ? 'ok' : 'geen android.json'; stAndroidWatch(); return $x; },
                         'feedback' => fn() => stSyncFeedback($force), 'reviews' => fn() => stSyncReviews($force),
                         'testflight' => fn() => isset(stTestflight($force)['error']) ? 'fout' : 'ok'] as $k => $fn) $r[$k] = $run($k, $fn);
            foreach (['ios', 'macos'] as $pf) if (is_string($r['apple'][$pf]['error'] ?? null)) stNotifyError("App Store Connect ($pf)", $r['apple'][$pf]['error']);
            if (stNow() - kvAt('prune') > 86400) {
                db()->prepare('DELETE FROM install_days WHERE day < ?')->execute([stDaysAgo(400)]);
                db()->prepare('DELETE FROM track_daily WHERE day < ?')->execute([stDaysAgo(stApp()['tel']['dagen'] ?? 800)]);
                db()->prepare('DELETE FROM push_log WHERE at < ?')->execute([stNow() - 90 * 86400]);
                db()->prepare('DELETE FROM apple_devices WHERE last_seen < ?')->execute([stNow() - 180 * 86400]);
                stCleanDevices();
                db()->prepare('DELETE FROM page_daily WHERE day < ?')->execute([stDaysAgo(stApp()['tel']['dagen'] ?? 800)]);
                db()->prepare('DELETE FROM soort_daily WHERE day < ?')->execute([stDaysAgo(stApp()['tel']['dagen'] ?? 800)]);
                kvSet('prune', (string)stNow());
            }
            kvSet('app_tick', (string)stNow());
            return $r;
        });
    }
    $out['report'] = $run('weekoverzicht', fn() => stMaybeWeekReport());
    stWith('', function () {
        if (stNow() - kvAt('prune') > 86400) {
            db()->prepare('DELETE FROM admin_notices WHERE at < ?')->execute([stNow() - 180 * 86400]);
            db()->prepare('DELETE FROM admin_devices WHERE enabled = 0 AND last_seen < ?')->execute([stNow() - 30 * 86400]);
            kvSet('prune', (string)stNow());
        }
        kvSet('tick', (string)stNow());
        kvDel('tick_lock');
    });
    return $out;
}
/** Zonder cron: na een antwoord vanzelf een tik als de vorige meer dan 15 minuten geleden was. */
function stMaybeTick(): void {
    if (stNow() - stWith('', fn() => kvAt('tick')) < 15 * 60) return;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    ignore_user_abort(true);
    @set_time_limit(150);
    try { stTick(); } catch (Throwable $e) { error_log('[lrvdlinden-stats tick] ' . $e->getMessage()); }
}

// ------------------------------------------------------------------ overzetten vanuit een eigen beheer (Weekdot)

/** Tabellen en sleutels die een ander beheer mag overzetten (POST /api/beheer/import?app=…). */
const ST_IMPORT = [
    'installs' => [['install'], ['install', 'platform', 'version_name', 'version_code', 'os', 'locale', 'first_seen', 'last_seen']],
    'install_days' => [['day', 'install'], ['day', 'install', 'platform', 'version_name', 'version_code']],
    'track_daily' => [['day', 'event', 'platform', 'page', 'lang'], ['day', 'event', 'platform', 'page', 'lang', 'n']],
    'page_daily' => [['day', 'page', 'lang', 'ref'], ['day', 'page', 'lang', 'ref', 'n']],
    'apple_devices' => [['token'], ['token', 'platform', 'env', 'version', 'build', 'locale', 'first_seen', 'last_seen', 'enabled', 'fails']],
];

/**
 * POST /api/beheer/import?app=weekdot {table, rows:[{…}]}: eenmalig de bestaande gegevens van beheer.weekdot.com
 * overnemen. Tellers per dag worden vervangen (zelfde dag opnieuw = zelfde uitkomst); bij installaties en apparaten wint
 * de nieuwste (last_seen), zodat wat al via het doorsturen binnenkwam niet terug wordt gezet.
 */
function stImport(array $b): array {
    $table = (string)($b['table'] ?? '');
    if (!isset(ST_IMPORT[$table])) throw new HttpError(400, 'Onbekende tabel');
    [$keys, $cols] = ST_IMPORT[$table];
    $rows = $b['rows'] ?? null;
    if (!is_array($rows) || count($rows) > 1000) throw new HttpError(400, 'Stuur 1 tot 1000 rijen');
    $done = 0; $skipped = 0;
    db()->beginTransaction();
    try {
        foreach ($rows as $r) {
            if (!is_array($r)) { $skipped++; continue; }
            $row = [];
            foreach ($cols as $c) $row[$c] = isset($r[$c]) && (is_scalar($r[$c])) ? $r[$c] : null;
            foreach ($keys as $k) if ($row[$k] === null || $row[$k] === '') { $skipped++; continue 2; }
            if (in_array($table, ['installs', 'apple_devices'], true)) {
                $k = $keys[0];
                $have = stOne("SELECT last_seen FROM $table WHERE $k = ?", [$row[$k]]);
                if ($have !== false && (int)$have > (int)$row['last_seen']) { $skipped++; continue; }
                if ($table === 'apple_devices') { $row['enabled'] = (int)($row['enabled'] ?? 1); $row['fails'] = (int)($row['fails'] ?? 0); }
            }
            if (in_array($table, ['track_daily', 'page_daily'], true)) $row['n'] = max(0, (int)$row['n']);
            stUpsert($table, $row, $keys);
            $done++;
        }
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return ['ok' => true, 'table' => $table, 'imported' => $done, 'skipped' => $skipped];
}
