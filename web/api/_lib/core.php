<?php
declare(strict_types=1);
/**
 * stats.lrvdlinden.app: App Store-, Android- en TestFlight-cijfers, reviews, update-meldingen en weekoverzicht voor alle
 * apps van LRvdLinden (afgeleid van het Weekdot-beheer). PHP op de eigen hosting, geheimen in een privé config.php
 * buiten de webmap (nooit in de repo of de ZIP). Elke app heeft een eigen SQLite-database (stats-<app>.sqlite); wat
 * voor alle apps geldt (inlog, beheer-apparaten, meldingen, App Store Connect-dagrapporten) staat in stats-global.sqlite.
 */
require_once __DIR__ . '/apps.php';

const ST_PLATFORMS = ['android', 'ios', 'ipados', 'macos', 'watchos'];
const ST_SITE = 'https://stats.lrvdlinden.app';

// ------------------------------------------------------------------ app-context

/** De app waar dit verzoek of deze stap over gaat ('' = algemeen). */
function stUse(string $id): void {
    if ($id !== '' && !isset(ST_APPS[$id])) throw new HttpError(404, 'Onbekende app');
    $GLOBALS['ST_CURRENT'] = $id;
}
function stCurrent(): string { return (string)($GLOBALS['ST_CURRENT'] ?? ''); }
/** Voert $f uit met een andere app (of '' = algemeen) en zet daarna de vorige terug. */
function stWith(string $id, callable $f): mixed {
    $prev = stCurrent();
    stUse($id);
    try { return $f(); } finally { $GLOBALS['ST_CURRENT'] = $prev; }
}
function stApp(): array {
    $id = stCurrent();
    if ($id === '') throw new RuntimeException('Geen app gekozen');
    return ST_APPS[$id] + ['id' => $id];
}
function stAppName(): string { return (string)stApp()['name']; }
/** App Store-id: uit apps.php, anders opgezocht in App Store Connect (bundleId of naam) en bewaard. */
function stAppleId(): string {
    $a = stApp();
    if ($a['appleId'] !== '') return $a['appleId'];
    $map = stWith('', fn() => kvJson('asc_apps')) ?? [];
    return (string)($map[$a['id']] ?? '');
}
function stStoreUrl(): string { $id = stAppleId(); return $id === '' ? '' : 'https://apps.apple.com/app/id' . $id; }
function stAndroidCfg(): ?array { return stApp()['android'] ?? null; }

final class HttpError extends RuntimeException {
    public function __construct(public int $status, string $message) { parent::__construct($message); }
}

/** De map met config.php en de SQLite-database: buiten de webmap. */
function stPrivateDir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('STATS_PRIVATE') ?: '';
    if ($env !== '') return $dir = rtrim($env, '/');
    $web = dirname(__DIR__, 2); // .../web (document root van stats.lrvdlinden.app)
    $candidates = [dirname($web) . '/stats-lrvdlinden-private', $web . '/api/_private'];
    foreach ($candidates as $c) if (is_file($c . '/config.php')) return $dir = $c;
    return $dir = $candidates[0];
}

/** Instelling uit config.php (array), anders uit de omgeving. Nooit loggen. */
function setting(string $key): string {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = [];
        $file = stPrivateDir() . '/config.php';
        if (is_file($file)) { $c = require $file; if (is_array($c)) $cfg = $c; }
    }
    $test = isset($GLOBALS['ST_TEST_CONFIG']) && is_array($GLOBALS['ST_TEST_CONFIG']) ? $GLOBALS['ST_TEST_CONFIG'] : [];
    $v = $test[$key] ?? $cfg[$key] ?? getenv($key);
    return is_string($v) ? trim($v) : (is_scalar($v) ? (string)$v : '');
}

function stNow(): int { return time(); }
function stDay(?int $t = null): string {
    return (new DateTimeImmutable('@' . ($t ?? stNow())))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d');
}
function stDaysAgo(int $n): string { return stDay(stNow() - $n * 86400); }
function stJson(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); }
function stB64url(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function stStr(mixed $v, int $max): ?string {
    if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
    $s = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$v) ?? '');
    return $s === '' ? null : mb_substr($s, 0, $max);
}

// ------------------------------------------------------------------ database (SQLite standaard, MySQL/MariaDB optioneel)

/** Database van de huidige app (of de algemene). Altijd SQLite, één bestand per app. */
function db(): PDO {
    static $pdos = [];
    $id = stCurrent();
    $name = $id === '' ? 'global' : $id;
    if (isset($pdos[$name])) return $pdos[$name];
    $dir = stPrivateDir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    $pdo = new PDO('sqlite:' . $dir . "/stats-$name.sqlite", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000'); $pdo->exec('PRAGMA journal_mode = WAL');
    stEnsureSchema($pdo);
    return $pdos[$name] = $pdo;
}
function stSqlite(): bool { return true; }
function db_driver(): string { return 'sqlite'; }
function stEnsureSchema(PDO $pdo): void {
    $sql = (string)file_get_contents(__DIR__ . '/schema.sql');
    $ver = substr(hash('sha256', $sql), 0, 16);
    try {
        $q = $pdo->query("SELECT v FROM kv WHERE k = 'schema'");
        if ($q && $q->fetchColumn() === $ver) return;
    } catch (Throwable) {}
    $auto = db_driver() === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT PRIMARY KEY AUTO_INCREMENT';
    foreach (preg_split('/;\s*\n/', str_replace('{AUTO}', $auto, $sql)) as $st) {
        $st = trim((string)preg_replace('/^\s*--[^\n]*$/m', '', $st));
        if ($st !== '') $pdo->exec($st);
    }
    $pdo->prepare(stUpsertSql('kv', ['k', 'v', 'at'], ['k']))->execute(['schema', $ver, stNow()]);
}

/** INSERT … ON CONFLICT/ON DUPLICATE KEY. $add: kolommen die opgeteld worden in plaats van vervangen. */
function stUpsertSql(string $table, array $cols, array $keys, array $add = []): string {
    $ph = implode(', ', array_fill(0, count($cols), '?'));
    $sets = [];
    foreach ($cols as $c) {
        if (in_array($c, $keys, true)) continue;
        if (db_driver() === 'sqlite') $sets[] = in_array($c, $add, true) ? "$c = $table.$c + excluded.$c" : "$c = excluded.$c";
        else $sets[] = in_array($c, $add, true) ? "$c = $c + VALUES($c)" : "$c = VALUES($c)";
    }
    $base = "INSERT INTO $table (" . implode(', ', $cols) . ") VALUES ($ph)";
    if (!$sets) return (db_driver() === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . substr($base, 6);
    return db_driver() === 'sqlite'
        ? $base . ' ON CONFLICT(' . implode(', ', $keys) . ') DO UPDATE SET ' . implode(', ', $sets)
        : $base . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);
}
function stUpsert(string $table, array $row, array $keys, array $add = []): void {
    db()->prepare(stUpsertSql($table, array_keys($row), $keys, $add))->execute(array_values($row));
}
function stAll(string $sql, array $args = []): array { $q = db()->prepare($sql); $q->execute($args); return $q->fetchAll(); }
function stOne(string $sql, array $args = []): mixed { $q = db()->prepare($sql); $q->execute($args); return $q->fetchColumn(); }

function kvGet(string $k): ?string { $v = stOne('SELECT v FROM kv WHERE k = ?', [$k]); return $v === false || $v === null ? null : (string)$v; }
function kvAt(string $k): int { return (int)(stOne('SELECT at FROM kv WHERE k = ?', [$k]) ?: 0); }
function kvSet(string $k, string $v): void { stUpsert('kv', ['k' => $k, 'v' => $v, 'at' => stNow()], ['k']); }
function kvJson(string $k): ?array { $v = kvGet($k); $d = $v === null ? null : json_decode($v, true); return is_array($d) ? $d : null; }
function kvDel(string $k): void { db()->prepare('DELETE FROM kv WHERE k = ?')->execute([$k]); }

// ------------------------------------------------------------------ HTTP naar buiten

/** ['status','body','error']. $http2 voor APNs; $curl hergebruikt een handle (zelfde HTTP/2-verbinding). */
function stHttp(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20, bool $http2 = false, mixed $curl = null): array {
    if (isset($GLOBALS['ST_HTTP_MOCK']) && is_callable($GLOBALS['ST_HTTP_MOCK'])) return ($GLOBALS['ST_HTTP_MOCK'])($method, $url, $headers, $body);
    $ch = $curl ?: curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => !$http2,
        CURLOPT_USERAGENT => 'LRvdLinden-stats/1.0 (+https://stats.lrvdlinden.app)', CURLOPT_POSTFIELDS => $body ?? '',
    ] + ($http2 ? [CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0] : []));
    if ($body === null) curl_setopt($ch, CURLOPT_POSTFIELDS, null);
    if ($method === 'GET') curl_setopt($ch, CURLOPT_HTTPGET, true);
    $b = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $b === false ? curl_error($ch) : null;
    if (!$curl) curl_close($ch);
    return ['status' => $st, 'body' => is_string($b) ? $b : '', 'error' => $err];
}

// ------------------------------------------------------------------ ES256 (APNs en App Store Connect)

function stPem(string $p8): string {
    $pem = trim(str_replace('\n', "\n", $p8));
    if ($pem === '') return '';
    if (!str_contains($pem, "\n") || !str_contains($pem, 'BEGIN')) {
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split((string)$body, 64, "\n") . "-----END PRIVATE KEY-----";
    }
    return $pem;
}
function stHasKey(string $kid, string $iss, string $p8): bool { return $kid !== '' && $iss !== '' && str_contains(stPem($p8), 'PRIVATE KEY'); }
function stDerToRaw(string $der): string {
    $o = 2; if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
    $lr = ord($der[$o + 1]); $r = substr($der, $o + 2, $lr); $o += 2 + $lr;
    $ls = ord($der[$o + 1]); $s = substr($der, $o + 2, $ls);
    return str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT) . str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
}
function stEs256(array $header, array $claims, string $p8): string {
    $data = stB64url(json_encode($header, JSON_UNESCAPED_SLASHES)) . '.' . stB64url(json_encode($claims, JSON_UNESCAPED_SLASHES));
    $key = openssl_pkey_get_private(stPem($p8));
    if (!$key) throw new RuntimeException('ES256-sleutel onleesbaar');
    if (!openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('ES256 ondertekenen mislukt');
    return $data . '.' . stB64url(stDerToRaw($der));
}
