-- stats.lrvdlinden.app. Eén SQLite-database per app (stats-<app>.sqlite) en één algemene (stats-global.sqlite) met
-- dezelfde tabellen; {AUTO} wordt ingevuld.
-- Geen persoonsgegevens: geen IP-adressen, alleen tellers, een willekeurige installatie-id (Android) en APNs-tokens.
CREATE TABLE IF NOT EXISTS kv (k VARCHAR(100) NOT NULL PRIMARY KEY, v TEXT, at BIGINT NOT NULL DEFAULT 0);

-- Klikken op de website (download_click …), per dag opgeteld.
CREATE TABLE IF NOT EXISTS track_daily (day CHAR(10) NOT NULL, event VARCHAR(32) NOT NULL, platform VARCHAR(16) NOT NULL,
  page VARCHAR(120) NOT NULL, lang VARCHAR(8) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (day, event, platform, page, lang));

-- Android: actieve installaties (ping max 1x per dag per installatie).
CREATE TABLE IF NOT EXISTS installs (install CHAR(36) NOT NULL PRIMARY KEY, platform VARCHAR(16) NOT NULL, version_name VARCHAR(32),
  version_code INT, os VARCHAR(40), locale VARCHAR(16), first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL);
CREATE TABLE IF NOT EXISTS install_days (day CHAR(10) NOT NULL, install CHAR(36) NOT NULL, platform VARCHAR(16) NOT NULL,
  version_name VARCHAR(32), version_code INT, PRIMARY KEY (day, install));

-- Apple: apparaten die een melding willen bij een nieuwe App Store-versie.
CREATE TABLE IF NOT EXISTS apple_devices (token VARCHAR(200) NOT NULL PRIMARY KEY, platform VARCHAR(16) NOT NULL, env VARCHAR(12) NOT NULL,
  version VARCHAR(32), build INT, locale VARCHAR(16), first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL,
  enabled INT NOT NULL DEFAULT 1, fails INT NOT NULL DEFAULT 0);

-- App Store Connect Sales & Trends (dagrapport), per dag/apparaat/soort/versie/land.
CREATE TABLE IF NOT EXISTS asc_sales (day CHAR(10) NOT NULL, device VARCHAR(20) NOT NULL, kind VARCHAR(12) NOT NULL,
  version VARCHAR(32) NOT NULL, country CHAR(2) NOT NULL, units INT NOT NULL DEFAULT 0, PRIMARY KEY (day, device, kind, version, country));

-- Pushmeldingen bij een nieuwe versie: één run per platform/versie, wachtrij en log met het antwoord van Apple.
CREATE TABLE IF NOT EXISTS push_runs (id {AUTO}, at BIGINT NOT NULL, platform VARCHAR(8) NOT NULL, version VARCHAR(32) NOT NULL,
  build INT, kind VARCHAR(12) NOT NULL, recipients INT NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0, note TEXT);
CREATE TABLE IF NOT EXISTS push_queue (run_id BIGINT NOT NULL, token VARCHAR(200) NOT NULL, PRIMARY KEY (run_id, token));
CREATE TABLE IF NOT EXISTS push_log (id {AUTO}, run_id BIGINT NOT NULL, at BIGINT NOT NULL, platform VARCHAR(16), token_end VARCHAR(12),
  env VARCHAR(12), status INT, reason VARCHAR(80), ok INT NOT NULL DEFAULT 0);

-- (1.1) TestFlight-feedback (screenshots en crashes) uit App Store Connect, met afhandelstatus.
CREATE TABLE IF NOT EXISTS feedback (id VARCHAR(80) NOT NULL PRIMARY KEY, kind VARCHAR(12) NOT NULL, created BIGINT NOT NULL,
  comment TEXT, email VARCHAR(160), device VARCHAR(60), os VARCHAR(40), platform VARCHAR(16), app_version VARCHAR(32), build VARCHAR(16),
  shots TEXT, handled INT NOT NULL DEFAULT 0, handled_at BIGINT, first_seen BIGINT NOT NULL);

-- (1.1) App Store-reviews met (eigen) antwoord.
CREATE TABLE IF NOT EXISTS reviews (id VARCHAR(80) NOT NULL PRIMARY KEY, created BIGINT NOT NULL, rating INT NOT NULL, title TEXT, body TEXT,
  nickname VARCHAR(120), territory VARCHAR(8), response_id VARCHAR(80), response_body TEXT, response_state VARCHAR(24), response_at BIGINT,
  first_seen BIGINT NOT NULL);

-- (1.1) Paginaweergaven op de site van de app (zonder cookies of IP): per dag, pagina, taal en verwijzende site (alleen de host).
CREATE TABLE IF NOT EXISTS page_daily (day CHAR(10) NOT NULL, page VARCHAR(120) NOT NULL, lang VARCHAR(8) NOT NULL, ref VARCHAR(80) NOT NULL,
  n INT NOT NULL DEFAULT 0, PRIMARY KEY (day, page, lang, ref));

-- Bezoeken per grove soort toestel (iPhone, iPad, Android, Mac, Windows, Overig): los dagtotaal, nergens aan te koppelen.
CREATE TABLE IF NOT EXISTS soort_daily (day CHAR(10) NOT NULL, soort VARCHAR(8) NOT NULL, n INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (day, soort));

-- (1.1) Meldingen voor de beheerder (LRbeheer / WeekBeheer): apparaten met per soort aan/uit, en een log.
CREATE TABLE IF NOT EXISTS admin_devices (token VARCHAR(200) NOT NULL PRIMARY KEY, topic VARCHAR(80) NOT NULL, env VARCHAR(12) NOT NULL,
  kinds TEXT, name VARCHAR(80), last_seen BIGINT NOT NULL, enabled INT NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS admin_notices (id {AUTO}, at BIGINT NOT NULL, app VARCHAR(32) NOT NULL DEFAULT '', kind VARCHAR(16) NOT NULL, title TEXT, body TEXT, url VARCHAR(200),
  sent INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0);
