<?php
declare(strict_types=1);
// API van stats.lrvdlinden.app (…/api/…). Alle routes komen hier binnen via .htaccess. Zie CONTRACT.md.
require_once __DIR__ . '/_lib/beheer.php';

function stRespond(int $status, mixed $data = null, array $headers = []): void {
    http_response_code($status);
    header('cache-control: no-store');
    foreach ($headers as $h) header($h);
    if ($status !== 204) { header('content-type: application/json; charset=utf-8'); echo stJson($data); }
}
function stBody(): array {
    $raw = (string)file_get_contents('php://input', false, null, 0, 65536);
    if ($raw === '') return $_POST ?: [];
    $j = json_decode($raw, true);
    if (!is_array($j)) throw new HttpError(400, 'Ongeldige JSON');
    return $j;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = '/' . trim(explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0], '/');
$path = preg_replace('#^/api#', '', $path) ?: '/';
/** De app van dit verzoek: ?app= of "app" in de body. */
function stAppParam(?array $body = null, bool $required = true): string {
    $id = (string)($_GET['app'] ?? ($body['app'] ?? ''));
    if ($id === '' && !$required) return '';
    if (!isset(ST_APPS[$id])) throw new HttpError($id === '' ? 400 : 404, $id === '' ? 'Kies een app (app=…)' : 'Onbekende app');
    stUse($id);
    return $id;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: content-type, authorization');
header('X-Robots-Tag: noindex');
if ($method === 'OPTIONS') { stRespond(204, null, ['Access-Control-Max-Age: 86400']); exit; }

$tick = false;
try {
    $route = "$method $path";
    switch (true) {
        case $route === 'POST /track': $b = stBody(); stAppParam($b); stTrack($b); stRespond(204); $tick = true; break;
        case $route === 'POST /ping': $b = stBody(); stAppParam($b); stRespond(200, stPing($b)); $tick = true; break;
        case $route === 'GET /android/latest':
            stAppParam();
            if (!stAndroidCfg()) throw new HttpError(404, 'Deze app heeft geen Android-versie');
            $l = stAndroidLatest(); unset($l['source']);
            if (empty($l['versionCode'])) throw new HttpError(404, 'Nog geen Android-versie');
            http_response_code(200); header('content-type: application/json; charset=utf-8'); header('cache-control: public, max-age=300');
            echo stJson($l); $tick = true; break;
        case $route === 'POST /apple/register': $b = stBody(); stAppParam($b); stRespond(200, stAppleRegister($b)); $tick = true; break;
        case $route === 'GET /health': stRespond(200, stHealth()); break;
        case $route === 'POST /setup': stRespond(200, stSetup(stBody())); break;
        case $route === 'POST /ci/tick': stRespond(200, stCiTick()); break;
        case $route === 'GET /cron' || $route === 'POST /cron':
            $secret = setting('CRON_SECRET');
            if ($secret === '' || !hash_equals($secret, (string)($_GET['key'] ?? ''))) throw new HttpError(403, 'Geen toegang');
            @set_time_limit(120);
            @set_time_limit(150);
            stRespond(200, stTick(isset($_GET['force']))); break;

        case $route === 'POST /beheer/login': stRespond(200, stLogin(stBody())); break;
        case str_starts_with($path, '/beheer/'):
            stWith('', fn() => stRequireAdmin());
            // Algemene routes (alle apps)
            $global = ['GET /beheer/apps', 'POST /beheer/sync', 'POST /beheer/push/register', 'GET /beheer/push/notices', 'POST /beheer/push/test', 'POST /beheer/report/send'];
            if (!in_array($route, $global, true)) stAppParam();
            switch ($route) {
                case 'GET /beheer/apps': stRespond(200, stApps()); break;
                case 'POST /beheer/import': stRespond(200, stImport(stBody())); break;
                case 'GET /beheer/overview': stRespond(200, stOverview((int)($_GET['days'] ?? 30))); $tick = true; break;
                case 'GET /beheer/android': stRespond(200, stAndroidAdmin()); break;
                case 'POST /beheer/android': stRespond(200, stAndroidSet(stBody())); break;
                case 'GET /beheer/apple': stRespond(200, stAppleAdmin()); break;
                case 'POST /beheer/apple':
                    $b = stBody();
                    if (array_key_exists('autoPush', $b)) kvSet('apple_push_auto', $b['autoPush'] ? '1' : '0');
                    stRespond(200, stAppleAdmin()); break;
                case 'POST /beheer/apple/check': @set_time_limit(90); $r = stAppleCheck(true); $q = stDrainQueue(20);
                    stRespond(200, ['check' => $r, 'queue' => $q] + stAppleAdmin()); break;
                case 'POST /beheer/apple/send': @set_time_limit(90); stRespond(200, stAppleSendNow(stBody())); break;
                case 'POST /beheer/apple/test': stRespond(200, stTestPush((string)(stBody()['tokenEnd'] ?? ''))); break;
                case 'POST /beheer/sync':
                    @set_time_limit(150);
                    $only = stAppParam(null, false);
                    stUse('');
                    stRespond(200, stTick(true, $only)); break;
                case 'GET /beheer/feedback': stRespond(200, stFeedbackList()); break;
                case 'POST /beheer/feedback': stRespond(200, stFeedbackHandle(stBody())); break;
                case 'POST /beheer/feedback/sync': @set_time_limit(90); stSyncFeedback(true); stRespond(200, stFeedbackList()); break;
                case 'GET /beheer/feedback/crashlog': stRespond(200, stCrashLog((string)($_GET['id'] ?? ''))); break;
                case 'GET /beheer/reviews': stRespond(200, stReviewList()); break;
                case 'POST /beheer/reviews/sync': @set_time_limit(90); stSyncReviews(true); stRespond(200, stReviewList()); break;
                case 'POST /beheer/reviews/reply': stRespond(200, stReviewReply(stBody())); break;
                case 'POST /beheer/reviews/delete': stRespond(200, stReviewDelete(stBody())); break;
                case 'GET /beheer/testflight': stRespond(200, stTestflight(isset($_GET['force']))); break;
                case 'GET /beheer/website': stRespond(200, stWebsiteStats((int)($_GET['days'] ?? 30))); break;
                case 'POST /beheer/push/register': stRespond(200, stAdminRegister(stBody())); break;
                case 'GET /beheer/push/notices':
                    $app = isset(ST_APPS[$_GET['app'] ?? '']) ? (string)$_GET['app'] : '';
                    stRespond(200, ['notices' => stAdminNotices($app), 'kinds' => ST_ADMIN_KINDS, 'apps' => array_keys(ST_APPS)]); break;
                case 'POST /beheer/push/test': stRespond(200, stAdminNotify((string)(stBody()['kind'] ?? 'report'), 'Testmelding LRvdLinden Stats', 'Meldingen werken op dit apparaat.', '')); break;
                case 'GET /beheer/report': stRespond(200, stReports()); break;
                case 'POST /beheer/report/send': @set_time_limit(90); stRespond(200, stMaybeWeekReport(true)); break;
                case 'GET /beheer/export':
                    [$name, $csv] = stExport((string)($_GET['type'] ?? 'daily'), (int)($_GET['days'] ?? 365));
                    http_response_code(200); header('content-type: text/csv; charset=utf-8'); header('cache-control: no-store');
                    header('content-disposition: attachment; filename="' . $name . '"'); echo $csv; break;
                default: throw new HttpError(404, 'Niet gevonden');
            }
            break;
        default: throw new HttpError(404, 'Niet gevonden');
    }
} catch (HttpError $e) {
    stRespond($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[lrvdlinden-stats] ' . $e->getMessage());
    stRespond(500, ['error' => str_contains($e->getMessage(), 'SQLSTATE') ? 'Databasefout' : 'Serverfout']);
}
if ($tick && setting('CRON_SECRET') === '') { stUse(''); stMaybeTick(); }
