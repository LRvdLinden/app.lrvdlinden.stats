<?php
declare(strict_types=1);
// Tests van de API van stats.lrvdlinden.app:  php tests/run.php   (geen netwerk: Apple en weekdot.com worden nagebootst)
$tmp = sys_get_temp_dir() . '/stats-test-' . getmypid();
@mkdir($tmp, 0700, true);
putenv("STATS_PRIVATE=$tmp");
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
openssl_pkey_export($key, $pem);
$GLOBALS['ST_TEST_CONFIG'] = ['BEHEER_USER' => 'tester', 'BEHEER_PASSWORD' => 'geheim123', 'APN_KEY_ID' => 'APNKEY1234', 'APN_P8_CERT' => str_replace("\n", '\n', $pem),
    'TEAM_ID' => 'EU3UY476T6', 'KEY_ID_APPSTORE_CONNECT' => 'ASCKEY1234', 'ISSUER_ID_APPSTORE_CONNECT' => '00000000-0000-0000-0000-000000000000',
    'APPSTORE_CONNECT_P8' => $pem, 'VENDOR_APPSTORE_CONNECT' => '80000000'];
require __DIR__ . '/../web/api/_lib/beheer.php';
stUse('weekdot');

$fail = 0; $n = 0;
function ok(bool $c, string $m): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FOUT: $m\n"; } }
function throwsStatus(callable $f, int $st, string $m): void { try { $f(); ok(false, "$m (geen fout)"); } catch (HttpError $e) { ok($e->status === $st, "$m (kreeg {$e->status})"); } }

// --- nagebootst internet
$live = ['IOS' => ['1.0.7', '101'], 'MAC_OS' => ['1.0.7', '101']];
$apns = []; $android = ['versionName' => '1.0.0', 'versionCode' => 1, 'url' => 'https://weekdot.com/download/weekdot.apk', 'notes' => ['nl' => 'Eerste', 'en' => 'First']];
$GLOBALS['ST_HTTP_MOCK'] = function ($method, $url, $headers, $body) use (&$live, &$apns, &$android) {
    if (str_starts_with($url, 'https://weekdot.com/download/android.json')) return ['status' => 200, 'body' => json_encode($android), 'error' => null];
    if (str_contains($url, '/v1/apps?limit=200')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => '700', 'attributes' => ['name' => 'Tunr - Radio', 'bundleId' => 'nl.lrvdlinden.tunr']],
        ['id' => '701', 'attributes' => ['name' => 'Pairr', 'bundleId' => 'app.lrvdlinden.pairr']],
        ['id' => '702', 'attributes' => ['name' => 'Iets', 'bundleId' => 'app.lrvdlinden.standr']]]])];
    if (str_contains($url, '/appStoreVersions')) {
        preg_match('/platform\]=([A-Z_]+)/', $url, $m); [$v, $b] = $live[$m[1]];
        return ['status' => 200, 'error' => null, 'body' => json_encode([
            'data' => [['id' => 'v2', 'attributes' => ['versionString' => '9.9.9', 'appStoreState' => 'WAITING_FOR_REVIEW'], 'relationships' => ['build' => ['data' => ['id' => 'b9']]]],
                       ['id' => 'v1', 'attributes' => ['versionString' => $v, 'appStoreState' => 'READY_FOR_SALE', 'appVersionState' => 'READY_FOR_DISTRIBUTION'], 'relationships' => ['build' => ['data' => ['id' => 'b1']]]]],
            'included' => [['type' => 'builds', 'id' => 'b1', 'attributes' => ['version' => $b]], ['type' => 'builds', 'id' => 'b9', 'attributes' => ['version' => '999']]]])];
    }
    if (str_contains($url, '/salesReports')) {
        preg_match('/reportDate%5D=([0-9-]+)/', $url, $m);
        if ($m[1] !== stDaysAgo(1) && $m[1] !== stDaysAgo(2)) return ['status' => 404, 'body' => '', 'error' => null];
        $tsv = "Provider\tSKU\tTitle\tVersion\tProduct Type Identifier\tUnits\tCountry Code\tApple Identifier\tParent Identifier\tDevice\n"
             . "APPLE\tnl.lrvdlinden.weekdot\tWeekdot\t1.0.7\t1F\t5\tNL\t6826670273\t\tiPhone\n"
             . "APPLE\tnl.lrvdlinden.weekdot\tWeekdot\t1.0.7\t1F\t2\tBE\t6826670273\t\tiPad\n"
             . "APPLE\tnl.lrvdlinden.weekdot\tWeekdot\t1.0.7\tF1\t3\tNL\t6826670273\t\tDesktop\n"
             . "APPLE\tnl.lrvdlinden.weekdot\tWeekdot\t1.0.7\t7F\t9\tNL\t6826670273\t\tiPhone\n"
             . "APPLE\tother\tAndere app\t2.0\t1F\t50\tNL\t111\t\tiPhone\n"
             . "APPLE\tbingr\tBingr\t3.1\t1F\t4\tNL\t6821401598\t\tiPhone\n";
        return ['status' => 200, 'body' => gzencode($tsv), 'error' => null];
    }
    if (str_contains($url, 'push.apple.com/3/device/')) {
        $apns[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
        return str_contains($url, 'dead') || str_ends_with($url, str_repeat('d', 64)) ? ['status' => 410, 'body' => '{"reason":"Unregistered"}', 'error' => null]
            : ['status' => 200, 'body' => '', 'error' => null];
    }
    if (str_contains($url, 'betaFeedbackScreenshotSubmissions')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'fb1', 'attributes' => ['createdDate' => '2026-12-08T08:22:00Z', 'comment' => 'Alerts per calendar please', 'email' => 't@x.uk', 'deviceModel' => 'iPhone16,2',
            'osVersion' => '26.1', 'appPlatform' => 'IOS', 'screenshots' => [['url' => 'https://example.com/s.png', 'width' => 1, 'height' => 2, 'expirationDate' => '2026-12-20T00:00:00Z']]],
         'relationships' => ['build' => ['data' => ['id' => 'b1']]]]], 'included' => [['type' => 'builds', 'id' => 'b1', 'attributes' => ['version' => '103']]]])];
    if (str_contains($url, 'betaFeedbackCrashSubmissions/fbc1/crashLog')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => ['attributes' => ['logText' => 'Thread 0 crashed']]])];
    if (str_contains($url, 'betaFeedbackCrashSubmissions')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => $GLOBALS['crashes'] ?? []])];
    if (str_contains($url, '/customerReviewResponses')) { $GLOBALS['replied'][] = [$method, json_decode((string)$body, true)];
        return $method === 'DELETE' ? ['status' => 204, 'body' => '', 'error' => null] : ['status' => 201, 'error' => null, 'body' => json_encode(['data' => ['id' => 'resp9', 'attributes' => ['state' => 'PENDING_PUBLISH']]])]; }
    if (str_contains($url, '/customerReviews')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'rv1', 'attributes' => ['createdDate' => '2026-12-07T10:00:00Z', 'rating' => 5, 'title' => 'Top', 'body' => 'Mooie app', 'reviewerNickname' => 'a', 'territory' => 'NLD']],
        ['id' => 'rv2', 'attributes' => ['createdDate' => '2026-12-06T10:00:00Z', 'rating' => 2, 'title' => '=cmd', 'body' => 'Mist iets', 'reviewerNickname' => 'b', 'territory' => 'GBR'],
         'relationships' => ['response' => ['data' => ['id' => 'resp1']]]]],
        'included' => [['type' => 'customerReviewResponses', 'id' => 'resp1', 'attributes' => ['responseBody' => 'Dank!', 'state' => 'PUBLISHED', 'lastModifiedDate' => '2026-12-07T11:00:00Z']]]])];
    if (str_contains($url, 'itunes.apple.com/lookup')) return ['status' => 200, 'error' => null, 'body' => json_encode(['results' => [['averageUserRating' => 4.6, 'userRatingCount' => 12, 'version' => '1.0.7']]])];
    if (str_contains($url, '/v1/builds?')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'b103', 'attributes' => ['version' => '103', 'uploadedDate' => '2026-12-08T09:00:00Z', 'expirationDate' => gmdate('c', time() + 5 * 86400), 'expired' => false, 'processingState' => 'VALID'],
         'relationships' => ['preReleaseVersion' => ['data' => ['id' => 'p1']], 'buildBetaDetail' => ['data' => ['id' => 'd1']]]]],
        'included' => [['type' => 'preReleaseVersions', 'id' => 'p1', 'attributes' => ['version' => '1.0.9', 'platform' => 'IOS']],
                       ['type' => 'buildBetaDetails', 'id' => 'd1', 'attributes' => ['internalBuildState' => 'IN_BETA_TESTING', 'externalBuildState' => 'IN_BETA_TESTING']]]])];
    if (str_contains($url, '/v1/betaTesters')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [], 'meta' => ['paging' => ['total' => 42]]])];
    if (str_contains($url, '/betaGroups')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [['attributes' => ['name' => 'Publiek', 'isInternalGroup' => false,
        'publicLinkEnabled' => true, 'publicLink' => 'https://testflight.apple.com/join/kaFEvrXd']]]])];
    return ['status' => 599, 'body' => '', 'error' => "onverwacht: $url"];
};

// --- track
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone)';
stTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
stTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
stTrack(['event' => 'download_click', 'platform' => 'ios', 'page' => '/<script>', 'lang' => 'de']);
ok((int)stOne("SELECT n FROM track_daily WHERE platform = 'android'") === 2, 'track telt op');
ok(stOne("SELECT page || lang FROM track_daily WHERE platform = 'ios'") === '/other', 'track schoont pagina en taal op');
throwsStatus(fn() => stTrack(['event' => 'x', 'platform' => 'android']), 400, 'track: onbekend event');
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot';
stTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
ok((int)stOne("SELECT n FROM track_daily WHERE platform = 'android'") === 2, 'track: bots tellen niet');

// --- ping
$id = '3f2b8c1e-1111-4222-8333-123456789abc';
$r = stPing(['install' => $id, 'platform' => 'android', 'versionName' => '1.0.0', 'versionCode' => 1, 'os' => 'Android 15', 'locale' => 'nl-NL']);
ok($r['ok'] === true && $r['latestVersionCode'] === 1, 'ping geeft ok en de laatste versionCode');
$first = (int)stOne('SELECT first_seen FROM installs');
stPing(['install' => $id, 'platform' => 'android', 'versionName' => '1.0.1', 'versionCode' => 2]);
ok((int)stOne('SELECT COUNT(*) FROM install_days') === 1 && stOne('SELECT version_name FROM installs') === '1.0.1', 'ping: één per dag, versie bijgewerkt');
ok((int)stOne('SELECT first_seen FROM installs') === $first, 'ping: first_seen blijft');
throwsStatus(fn() => stPing(['install' => 'abc']), 400, 'ping: ongeldige id');

// --- Android-versie
ok(stAndroidLatest()['versionCode'] === 1 && stAndroidLatest()['source'] === 'weekdot.com', 'android/latest volgt android.json');
throwsStatus(fn() => stAndroidSet(['versionName' => '1.1.0', 'versionCode' => 3, 'url' => 'https://evil.example/x.apk']), 400, 'android: alleen weekdot.com-URL');
stAndroidSet(['versionName' => '1.1.0', 'versionCode' => 3, 'url' => 'https://weekdot.com/download/weekdot.apk', 'notes' => ['nl' => 'Nieuw', 'en' => 'New']]);
$l = stAndroidLatest();
ok($l['versionCode'] === 3 && $l['source'] === 'beheer' && $l['notes']['en'] === 'New', 'android: beheer-versie wint');
$android['versionCode'] = 4; $android['versionName'] = '1.2.0'; stAndroidRemote(true);
ok(stAndroidLatest()['versionCode'] === 4, 'android: hogere android.json wint van beheer');
foreach (['versionName', 'versionCode', 'url', 'published', 'minSdk', 'notes'] as $k) ok(array_key_exists($k, stAndroidLatest()), "android/latest heeft $k");
$v = stAndroidValidate(['versionName' => '1.0.0', 'versionCode' => 4, 'url' => 'https://weekdot.com/download/x.apk', 'bytes' => 1234, 'nieuw' => 'Radar live']);
ok($v !== null && $v['size'] === 1234 && $v['notes']['nl'] === 'Radar live', 'android.json: bytes en nieuw (WeerZo) worden size en notes.nl');

// --- Apple-registratie
$tok = fn($c) => str_repeat($c, 64);
stAppleRegister(['token' => $tok('a'), 'platform' => 'ios', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'nl-NL']);
stAppleRegister(['token' => $tok('b'), 'platform' => 'ipados', 'env' => 'sandbox', 'version' => '1.0.7', 'build' => '101', 'locale' => 'en-US']);
stAppleRegister(['token' => $tok('c'), 'platform' => 'macos', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'en-GB']);
stAppleRegister(['token' => $tok('d'), 'platform' => 'ios', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'nl-BE']);
throwsStatus(fn() => stAppleRegister(['token' => 'xyz', 'platform' => 'ios']), 400, 'register: ongeldig token');
ok((int)stOne('SELECT COUNT(*) FROM apple_devices') === 4, 'register: 4 apparaten');

// --- App Store-versie en meldingen
$r = stAppleCheck(true);
ok(!empty($r['ios']['baseline']) && !empty($r['macos']['baseline']) && !$apns, 'eerste controle = nulpunt, geen melding');
$live['IOS'] = ['1.0.8', '102'];
$r = stAppleCheck(true);
ok(($r['ios']['run']['recipients'] ?? -1) === 3 && ($r['macos']['new'] ?? null) === false, 'nieuwe iOS-versie: 3 iPhones/iPads met oudere build, Mac niet');
$d = stDrainQueue(5);
ok($d['sent'] === 3 && count($apns) === 3, 'wachtrij verstuurd');
ok(!array_filter($apns, fn($a) => str_contains($a['url'], $tok('c'))), 'Mac kreeg geen iOS-melding');
$nl = array_values(array_filter($apns, fn($a) => str_contains($a['url'], $tok('a'))))[0];
ok($nl['body']['aps']['alert']['title'] === 'Weekdot 1.0.8 staat klaar' && $nl['body']['url'] === 'https://apps.apple.com/app/id6826670273', 'melding in het Nederlands met App Store-link');
ok(in_array('apns-topic: nl.lrvdlinden.weekdot', $nl['headers'], true), 'APNs-topic is de bundle-id');
ok((int)stOne('SELECT enabled FROM apple_devices WHERE token = ?', [$tok('d')]) === 0, 'dood token (410) wordt uitgezet');
$apns = [];
stAppleCheck(true);
ok(!$apns && (int)stOne('SELECT COUNT(*) FROM push_queue') === 0, 'zelfde versie: geen tweede melding');
kvSet('apple_push_auto', '0');
$live['MAC_OS'] = ['1.0.8', '102'];
$r = stAppleCheck(true);
ok(!empty($r['macos']['pending']) && !stDrainQueue(2)['sent'], 'automatisch uit: macOS alleen klaargezet');
$s = stAppleSendNow(['platform' => 'macos']);
ok($s['run']['recipients'] === 1 && $s['drain']['sent'] === 1 && str_contains($apns[0]['body']['aps']['alert']['body'], 'Mac'), 'handmatig versturen naar de Mac');
$t = stTestPush(substr($tok('b'), -8));
ok($t['ok'] && str_contains(end($apns)['url'], 'sandbox'), 'testmelding naar sandbox-apparaat');

// --- downloads uit App Store Connect
ok(count(stParseSales("Title\tUnits\n", '1')) === 0, 'sales: zonder kolommen leeg');
$r = stSyncSales(true);
ok($r['fetched'] === 2, 'sales: 2 dagen opgehaald');
ok((int)stOne("SELECT SUM(units) FROM asc_sales WHERE kind = 'download'") === 20, 'sales: alleen Weekdot (2 dagen x 10)');
ok((int)stOne("SELECT SUM(units) FROM asc_sales WHERE device = 'Mac'") === 6, 'sales: Mac herkend');
ok(stWith('bingr', fn() => (int)stOne("SELECT SUM(units) FROM asc_sales")) === 8, 'sales: zelfde rapport ook verdeeld naar Bingr');
ok(stWith('bekendr', fn() => (int)stOne("SELECT COUNT(*) FROM asc_sales")) === 0, 'sales: andere apps leeg');
ok(stCurrent() === 'weekdot', 'sales: app-context hersteld');

// --- apps opzoeken en lijst
$r = stResolveApps(true);
ok(($r['found']['tunr'] ?? '') === '700' && ($r['found']['pairr'] ?? '') === '701' && ($r['found']['standr'] ?? '') === '702', 'apps zonder id gevonden op naam/bundleId');
ok(stWith('pairr', fn() => stStoreUrl()) === 'https://apps.apple.com/app/id701', 'gevonden id gebruikt');
$apps = stApps()['apps'];
ok(count($apps) === count(ST_APPS) && $apps[array_search('weekdot', array_column($apps, 'id'))]['downloads30'] === 20, 'apps-lijst met downloads');
ok($apps[array_search('pasrzakelijk', array_column($apps, 'id'))]['env'] === 'pasr', 'Pasr Zakelijk valt onder pasr');
throwsStatus(fn() => stUse('bestaatniet'), 404, 'onbekende app');
ok(stCurrent() === 'weekdot', 'context na fout');
throwsStatus(fn() => stWith('bingr', fn() => stPing(['install' => '3f2b8c1e-1111-4222-8333-123456789abc'])), 404, 'ping voor app zonder Android');

// --- inloggen en dashboard
throwsStatus(fn() => stLogin(['user' => 'tester', 'password' => 'fout']), 401, 'login: fout wachtwoord');
$login = stLogin(['user' => 'Tester', 'password' => 'geheim123']);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $login['token'];
stRequireAdmin(); ok(true, 'token geldig');
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $login['token'] . 'x';
throwsStatus(fn() => stRequireAdmin(), 401, 'gewijzigd token geweigerd');
$o = stOverview(30);
ok($o['totals']['appleDownloads'] === 20 && $o['totals']['androidClicks'] === 2 && $o['totals']['androidActive7'] === 1, 'overview: totalen');
ok(count($o['perDay']) === 30 && $o['platforms'][0]['platform'] === 'ios' && $o['platforms'][0]['downloads'] === 10, 'overview: per dag en per platform');
ok($o['androidVersions'][0]['versionName'] === '1.0.1' && $o['appleVersions'][0]['version'] === '1.0.7', 'overview: per versie');
ok($o['live']['ios']['live']['version'] === '1.0.8' && $o['live']['ios']['live']['build'] === 102, 'overview: live versie');
$a = stAppleAdmin();
ok(count($a['devices']) === 4 && count($a['runs']) >= 3, 'apple-beheer: apparaten en runs');
ok(!str_contains(stJson($a), $tok('a')), 'apple-beheer toont geen volledige tokens');


// ================================================================== 1.1-uitbreidingen
// (9) paginaweergaven
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone)';
stTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/android/', 'lang' => 'nl', 'ref' => 'https://www.google.nl/search?q=weekdot']);
stTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/android/', 'lang' => 'nl', 'ref' => 'https://community.homey.app/t/x/1?y=2']);
stTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/', 'lang' => 'en', 'ref' => '']);
ok((int)stOne("SELECT SUM(n) FROM page_daily") === 3, 'pageview telt');
ok(stOne("SELECT ref FROM page_daily WHERE ref LIKE 'community%'") === 'community.homey.app', 'pageview: alleen host van verwijzer');
ok(stRefHost('https://www.google.com/x') === 'google' && stRefHost('https://t.co/abc') === 'x.com' && stRefHost('https://weekdot.com/') === '', 'refHost');
$w = stWebsiteStats(7);
ok($w['views'] === 3 && $w['pages'][0]['page'] === '/android/' && $w['pages'][0]['clicks'] === 2, 'website-statistiek met conversie');

// (4) TestFlight-feedback
$GLOBALS['crashes'] = [];
$fb = stSyncFeedback(true);
ok($fb['new'] === 1 && stFeedbackList()['open'] === 1, 'feedback opgehaald');
$GLOBALS['crashes'] = [['id' => 'fbc1', 'attributes' => ['createdDate' => '2026-12-08T09:00:00Z', 'deviceModel' => 'iPad', 'osVersion' => '26.1']]];
$apnsBefore = count($apns);
stAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'env' => 'production']);
$fb = stSyncFeedback(true);
ok($fb['new'] === 1 && count($apns) === $apnsBefore + 1, 'nieuwe crash geeft melding aan beheerder');
$last = end($apns);
ok(in_array('apns-topic: app.lrvdlinden.lrbeheer', $last['headers'], true) && $last['body']['lrenv'] === 'weekdot' && $last['body']['kind'] === 'feedback'
    && $last['body']['app'] === 'weekdot' && $last['body']['stats'] === 'feedback' && str_starts_with($last['body']['aps']['alert']['title'], 'Weekdot:'), 'beheermelding: topic, lrenv, app, onderdeel');
ok(stWith('', fn() => (int)stOne('SELECT COUNT(*) FROM admin_devices')) === 1 && (int)stOne('SELECT COUNT(*) FROM admin_devices') === 0, 'beheer-apparaten in de algemene database');
// per app uitzetten
stAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'apps' => ['bingr' => false]]);
$n0 = count($apns);
stWith('bingr', fn() => stAdminNotify('review', 'x'));
stWith('pasr', fn() => stAdminNotify('review', 'y'));
ok(count($apns) === $n0 + 1 && end($apns)['body']['lrenv'] === 'pasr', 'melding per app uit te zetten');
stAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'apps' => ['bingr' => true]]);
stWith('pasrzakelijk', fn() => stAdminNotify('review', 'z'));
ok(end($apns)['body']['lrenv'] === 'pasr' && end($apns)['body']['app'] === 'pasrzakelijk', 'Pasr Zakelijk naar omgeving pasr');
$l = stFeedbackHandle(['id' => 'fb1', 'handled' => true]);
ok($l['open'] === 1 && $l['items'][1]['handled'] === true, 'feedback afvinken');
ok(stCrashLog('fbc1')['log'] === 'Thread 0 crashed', 'crashlog ophalen');

// (7) per soort uitzetten
stAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'kinds' => ['review' => false]]);
throwsStatus(fn() => stAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'com.evil']), 400, 'onbekende app geweigerd');

// (5) reviews
$n0 = count($apns);
$rv = stSyncReviews(true);
ok($rv['new'] === 2 && count($apns) === $n0, 'reviews opgehaald; eerste keer geen melding');
$list = stReviewList();
ok($list['unanswered'] === 1 && $list['distribution']['5'] === 1 && $list['ratings'][0]['average'] === 4.6, 'reviews: onbeantwoord, verdeling, sterren');
$list = stReviewReply(['id' => 'rv1', 'body' => 'Dank je wel!']);
ok($list['unanswered'] === 0 && $GLOBALS['replied'][0][1]['data']['relationships']['review']['data']['id'] === 'rv1', 'review beantwoorden');
throwsStatus(fn() => stReviewReply(['id' => 'rv1', 'body' => '']), 400, 'leeg antwoord geweigerd');
stReviewDelete(['id' => 'rv1']);
ok(stReviewList()['unanswered'] === 1 && $GLOBALS['replied'][1][0] === 'DELETE', 'antwoord verwijderen');

// (6) TestFlight
$n0 = count($apns);
$tf = stTestflight(true);
ok($tf['testers'] === 42 && $tf['builds'][0]['version'] === '1.0.9' && $tf['groups'][0]['publicLink'] !== null, 'TestFlight-overzicht');
ok(count($apns) === $n0 + 1 && stTestflight(true) && count($apns) === $n0 + 1, 'verloopt-bijna-melding één keer');

// (8) Android minimumversie en notities
stAndroidSet(['minVersionCode' => 2, 'urgent' => ['nl' => 'Werk bij', 'en' => 'Please update'], 'notesFor' => ['versionCode' => (int)stAndroidLatest()['versionCode'], 'nl' => 'Nieuw!', 'en' => '']]);
$al = stAndroidLatest();
ok($al['minVersionCode'] === 2 && $al['urgent']['nl'] === 'Werk bij' && $al['notes']['nl'] === 'Nieuw!' && $al['notes']['en'] !== '', 'android: minimumversie en notities');

// (1)(2)(3) overstap en opruimen
$ad = stAdoption();
ok(isset($ad['ios']['share'], $ad['android']['active']) && $ad['ios']['active'] >= 1, 'overstap per platform');
db()->prepare('UPDATE apple_devices SET last_seen = ? WHERE enabled = 0')->execute([stNow() - 40 * 86400]);
$gone = stCleanDevices();
ok($gone >= 1 && stDelivery()['cleaned'] === $gone, 'uitgeschakelde apparaten opgeruimd en geteld');

// (10) weekoverzicht en export
$n0 = count($apns);
$r = stMaybeWeekReport(true);
ok(isset($r['sent']) && stReports()['history'][0]['week'] === $r['sent'], 'weekoverzicht bewaard');
ok(stWith('bingr', fn() => count(stReports()['history'])) === 1 && stCurrent() === 'weekdot', 'weekoverzicht per app bewaard');
ok(count($apns) === $n0 + 1 && end($apns)['body']['lrenv'] === 'lrvdlinden' && end($apns)['body']['kind'] === 'report', 'één weekoverzicht-melding voor alle apps');
[$name, $csv] = stExport('reviews', 30);
ok(str_starts_with($name, 'weekdot-reviews-') && str_contains($csv, "'=cmd") && !str_contains($csv, ',=cmd'), 'CSV-export, geen formules');
[$name, $csv] = stExport('daily', 30);
ok(count(explode("\n", trim($csv))) === 31, 'CSV per dag');
throwsStatus(fn() => stExport('x', 7), 400, 'onbekende export');
$o = stOverview(7);
ok(isset($o['adoption'], $o['delivery'], $o['website'], $o['counts']['openFeedback']), 'overview bevat de nieuwe onderdelen');

unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
throwsStatus(fn() => stCiTick(), 401, 'ci/tick zonder token');

// --- overzetten vanuit beheer.weekdot.com
$r = stWith('standr', fn() => stImport(['table' => 'installs', 'rows' => [
    ['install' => 'x1', 'platform' => 'android', 'version_name' => '1.0', 'version_code' => 1, 'first_seen' => 100, 'last_seen' => 200],
    ['install' => '', 'platform' => 'android']]]));
ok($r['imported'] === 1 && $r['skipped'] === 1, 'import: geldige rijen, lege sleutel overgeslagen');
$r = stWith('standr', fn() => stImport(['table' => 'installs', 'rows' => [['install' => 'x1', 'platform' => 'android', 'version_name' => '0.9', 'first_seen' => 100, 'last_seen' => 150]]]));
ok($r['skipped'] === 1 && stWith('standr', fn() => stOne('SELECT version_name FROM installs')) === '1.0', 'import: nieuwere installatie blijft staan');
stWith('standr', fn() => stImport(['table' => 'track_daily', 'rows' => [['day' => '2026-12-01', 'event' => 'download_click', 'platform' => 'android', 'page' => '/', 'lang' => 'nl', 'n' => 5]]]));
stWith('standr', fn() => stImport(['table' => 'track_daily', 'rows' => [['day' => '2026-12-01', 'event' => 'download_click', 'platform' => 'android', 'page' => '/', 'lang' => 'nl', 'n' => 5]]]));
ok(stWith('standr', fn() => (int)stOne('SELECT n FROM track_daily')) === 5, 'import: tellers vervangen, niet opgeteld');
throwsStatus(fn() => stImport(['table' => 'kv', 'rows' => []]), 400, 'import: alleen toegestane tabellen');

// --- Routevrij: alleen anonieme dagtotalen
$tel = function (array $b, array $srv = []) { foreach (['HTTP_ORIGIN', 'HTTP_DNT', 'HTTP_SEC_GPC'] as $k) unset($_SERVER[$k]);
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone)'; foreach ($srv + ['HTTP_ORIGIN' => 'https://routevrij.lrvdlinden.app'] as $k => $v) $_SERVER[$k] = $v;
    stWith('routevrij', fn() => stTrack($b + ['event' => 'pageview', 'platform' => 'web', 'page' => '/de/', 'lang' => 'de'])); };
$stand = fn() => (int)stWith('routevrij', fn() => stOne('SELECT COALESCE(SUM(n),0) FROM page_daily'));
$tel(['ref' => 'https://www.google.de/search?q=geheim']); $tel([]);
$rij = stWith('routevrij', fn() => stAll('SELECT * FROM page_daily ORDER BY ref DESC'));
ok($stand() === 2 && count($rij) === 2 && $rij[0]['ref'] === 'google' && $rij[0]['lang'] === 'de' && !str_contains(json_encode($rij), 'geheim'), 'routevrij: bezoek per pagina, taal en verwijzer');
ok(array_keys($rij[0]) === ['day', 'page', 'lang', 'ref', 'n'], 'routevrij: geen adres, toestel of tijdstip in de tabel');
$uas = ['iPad' => 'Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X)', 'iPhone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)', 'Android' => 'Mozilla/5.0 (Linux; Android 15; Pixel 9)',
    'Mac' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 'Windows' => 'Mozilla/5.0 (Windows NT 10.0; Win64)', 'Overig' => 'Mozilla/5.0 (X11; Linux x86_64)'];
foreach ($uas as $s => $ua) ok(stSoort($ua) === $s, "soort toestel: $s");
$srt = fn() => stWith('routevrij', fn() => stAll('SELECT * FROM soort_daily ORDER BY soort'));
ok(count($srt()) === 1 && array_keys($srt()[0]) === ['day', 'soort', 'n'] && $srt()[0]['soort'] === 'iPhone' && (int)$srt()[0]['n'] === 2, 'routevrij: soort toestel alleen als los dagtotaal');
ok(stWith('routevrij', fn() => stWebsiteStats(30))['devices'] === [['device' => 'iPhone', 'views' => 2]], 'routevrij: soort toestel in het beheer');
$tel([], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 6.0.1) (compatible; Googlebot/2.1)']); ok(count($srt()) === 1, 'routevrij: zoekmachines tellen niet per soort');
$tel([], ['HTTP_DNT' => '1']); $tel([], ['HTTP_SEC_GPC' => '1']); ok($stand() === 2 && (int)$srt()[0]['n'] === 2, 'routevrij: niets bij Do Not Track of Global Privacy Control');
$tel([], ['HTTP_ORIGIN' => 'https://iemand.anders']); $tel(['page' => '/beheer/']); $tel(['page' => '/x/']); $tel([], ['HTTP_USER_AGENT' => 'curl/8']); ok($stand() === 2, 'routevrij: alleen eigen pagina\'s vanaf de eigen site');
$tel(['event' => 'download_click', 'platform' => 'android', 'page' => '/fr/android/', 'lang' => 'fr']);
ok((int)$srt()[0]['n'] === 2, 'routevrij: een download telt niet als bezoek per soort');
ok(stWith('routevrij', fn() => stAll('SELECT page, lang, n FROM track_daily')) === [['page' => '/fr/android/', 'lang' => 'fr', 'n' => 1]], 'routevrij: download geteld');
for ($i = 0; $i < 205; $i++) $tel(['ref' => "https://s$i.example"]);
ok((int)stWith('routevrij', fn() => stOne('SELECT COUNT(DISTINCT ref) FROM page_daily')) <= 200, 'routevrij: hooguit 200 verwijzers per dag');
stWith('routevrij', fn() => db()->exec("UPDATE page_daily SET n = 20000 WHERE ref = 'google'")); $v = $stand(); $tel([]); ok($stand() === $v, 'routevrij: dagmaximum');
foreach (['HTTP_ORIGIN', 'HTTP_DNT', 'HTTP_SEC_GPC'] as $k) unset($_SERVER[$k]);

array_map('unlink', glob("$tmp/*")); @rmdir($tmp);
echo $fail ? "$fail van $n tests mislukt\n" : "Alle $n tests geslaagd\n";
exit($fail ? 1 : 0);
