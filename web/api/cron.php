<?php
declare(strict_types=1);
// cPanel-cron (elke 15 minuten):  php /home/<account>/<map>/stats.lrvdlinden.app/api/cron.php
// Alleen vanaf de commandoregel; via het web is dit bestand geblokkeerd (.htaccess) en gebruik je /api/cron?key=CRON_SECRET.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/_lib/beheer.php';
echo stJson(stTick(in_array('--force', $argv, true))), "\n";
