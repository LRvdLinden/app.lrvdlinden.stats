<?php
declare(strict_types=1);
/**
 * Setup without FTP: the GitHub workflow "Stats-config" (LRvdLinden/app.lrvdlinden.secrets, branch main) sends the secrets over HTTPS
 * to POST /api/setup, with a GitHub OIDC token as proof. This server checks that token against GitHub's public keys:
 * only that workflow in that repo can write config.php. No shared password is needed, nothing is stored in the ZIP.
 */

const ST_OIDC_ISSUER = 'https://token.actions.githubusercontent.com';
const ST_OIDC_AUDIENCE = 'https://stats.lrvdlinden.app';
const ST_SETUP_REPO = 'LRvdLinden/app.lrvdlinden.secrets';
const ST_TICK_REPO = 'LRvdLinden/app.lrvdlinden.stats';
const ST_SETUP_KEYS = ['BEHEER_USER', 'BEHEER_PASSWORD', 'APN_KEY_ID', 'APN_P8_CERT', 'TEAM_ID', 'KEY_ID_APPSTORE_CONNECT',
    'ISSUER_ID_APPSTORE_CONNECT', 'APPSTORE_CONNECT_P8', 'VENDOR_APPSTORE_CONNECT', 'CRON_SECRET', 'APPLE_PUSH_AUTO', 'REPORT_EMAIL'];

function stB64urlDecode(string $s): string {
    return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

/** DER length + RSA public key from a JWK (n, e) as PEM. */
function stJwkToPem(string $n, string $e): string {
    $len = static function (int $l): string {
        if ($l < 128) return chr($l);
        $b = ltrim(pack('N', $l), "\0");
        return chr(0x80 | strlen($b)) . $b;
    };
    $int = static function (string $x) use ($len): string {
        if (ord($x[0]) > 0x7f) $x = "\0" . $x;
        return "\x02" . $len(strlen($x)) . $x;
    };
    $rsa = $int(stB64urlDecode($n)) . $int(stB64urlDecode($e));
    $rsa = "\x30" . $len(strlen($rsa)) . $rsa;
    $bits = "\x03" . $len(strlen($rsa) + 1) . "\0" . $rsa;
    $algo = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
    $spki = "\x30" . $len(strlen($algo . $bits)) . $algo . $bits;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Checks the GitHub Actions OIDC token; returns its claims or throws 403. */
function stVerifyGithubOidc(string $jwt, array $workflows = ['stats-config.yml'], string $repo = ST_SETUP_REPO): array {
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new HttpError(403, 'Geen geldig token');
    $head = json_decode(stB64urlDecode($parts[0]), true);
    $claims = json_decode(stB64urlDecode($parts[1]), true);
    if (!is_array($head) || !is_array($claims) || ($head['alg'] ?? '') !== 'RS256') throw new HttpError(403, 'Geen geldig token');
    $r = stHttp('GET', ST_OIDC_ISSUER . '/.well-known/jwks');
    $jwks = json_decode($r['body'], true);
    $key = null;
    foreach (($jwks['keys'] ?? []) as $k) if (($k['kid'] ?? '') === ($head['kid'] ?? '')) $key = $k;
    if (!$key) throw new HttpError(403, 'Onbekende sleutel van GitHub');
    $ok = openssl_verify($parts[0] . '.' . $parts[1], stB64urlDecode($parts[2]), stJwkToPem($key['n'], $key['e']), OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new HttpError(403, 'Handtekening klopt niet');
    $now = time();
    $aud = (array)($claims['aud'] ?? []);
    if (($claims['iss'] ?? '') !== ST_OIDC_ISSUER || !in_array(ST_OIDC_AUDIENCE, $aud, true)
        || ($claims['exp'] ?? 0) < $now - 30 || ($claims['nbf'] ?? $now) > $now + 60) throw new HttpError(403, 'Token verlopen of niet voor dit beheer');
    $wf = (string)($claims['workflow_ref'] ?? '');
    $okWf = false;
    foreach ($workflows as $w) if (str_contains($wf, "/.github/workflows/$w@")) $okWf = true;
    if (($claims['repository'] ?? '') !== $repo || ($claims['ref'] ?? '') !== 'refs/heads/main' || !$okWf) {
        throw new HttpError(403, 'Alleen de workflow ' . implode('/', $workflows) . ' van ' . $repo . ' (main) mag dit');
    }
    return $claims;
}

/** POST /api/setup: writes config.php in the private folder (outside the web root when possible). */
function stSetup(array $body): array {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) throw new HttpError(401, 'Token ontbreekt');
    stVerifyGithubOidc($m[1]);
    $cfg = [];
    foreach (ST_SETUP_KEYS as $k) {
        $v = $body[$k] ?? null;
        if (is_string($v) && trim($v) !== '') $cfg[$k] = trim($v);
    }
    if (($cfg['BEHEER_USER'] ?? '') === '' || mb_strlen($cfg['BEHEER_PASSWORD'] ?? '') < 6) throw new HttpError(400, 'BEHEER_USER / BEHEER_PASSWORD ontbreken');
    if (!isset($cfg['TEAM_ID'])) $cfg['TEAM_ID'] = 'EU3UY476T6';

    // keep settings that are only in the existing file (DB_*), the new values win
    $web = dirname(__DIR__, 2);
    $outside = dirname($web) . '/stats-lrvdlinden-private';
    $inside = $web . '/api/_private';
    $old = [];
    foreach ([$outside, $inside] as $d) if (is_file("$d/config.php")) { $c = @include "$d/config.php"; if (is_array($c)) $old = $c + $old; }
    $cfg = $cfg + $old;

    $dir = (is_dir($outside) || @mkdir($outside, 0700, true)) && is_writable($outside) ? $outside : $inside;
    if (!is_dir($dir) || !is_writable($dir)) throw new HttpError(500, 'Kan de privémap niet schrijven');
    if ($dir === $outside && !is_file("$outside/.htaccess")) @file_put_contents("$outside/.htaccess", "Require all denied\n");
    $php = "<?php\n// Gemaakt door de workflow Stats-config via /api/setup. Nooit in de repo of een ZIP.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = "$dir/config.php." . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, "$dir/config.php")) { @unlink($tmp); throw new HttpError(500, 'Kan config.php niet schrijven'); }
    @chmod("$dir/config.php", 0600);
    if (function_exists('opcache_invalidate')) @opcache_invalidate("$dir/config.php", true);
    // the other location must not win with stale values
    $other = $dir === $outside ? $inside : $outside;
    if (is_file("$other/config.php")) @unlink("$other/config.php");
    return ['ok' => true, 'where' => $dir === $outside ? 'buiten de webmap' : 'api/_private', 'keys' => array_keys($cfg)];
}
