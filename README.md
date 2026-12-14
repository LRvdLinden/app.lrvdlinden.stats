# stats.lrvdlinden.app

Eén backend en web-dashboard voor de cijfers van **alle apps** van LRvdLinden: downloads uit App Store Connect (per
platform, versie en land), Android-cijfers, reviews (met antwoorden), sterren, TestFlight-feedback, -crashes en -builds,
live versie per platform met update-meldingen, en een weekoverzicht. Afgeleid van het Weekdot-beheer
(`LRvdLinden/weekdot`, map `beheer/`), nu voor meerdere apps.

- **LRbeheer** (`LRvdLinden/app.lrvdlinden`, `beheer/`) gebruikt deze API in elke omgeving (onderdeel *Statistieken*).
- **Web**: https://stats.lrvdlinden.app (dashboard met appkiezer, zelfde inlog als LRbeheer).
- **Apps** staan in `web/api/_lib/apps.php` (id, omgeving in LRbeheer, App Store-id, Android). Eén App Store
  Connect-sleutel geeft toegang tot alle apps; apps zonder App Store-id worden in App Store Connect opgezocht op
  bundle-id of naam.
- **API**: zie `CONTRACT.md`.

## Wat werkt zonder nieuwe versie van de apps
Downloads, reviews, sterren, TestFlight, live versies en het weekoverzicht komen rechtstreeks uit App Store Connect:
alleen LRbeheer en dit dashboard veranderen.

Twee dingen hebben een aanpassing in de app zelf nodig (kan later per app):
- **Update-meldingen aan gebruikers**: de iOS/macOS-app meldt zijn push-token aan met `POST /api/apple/register`
  (`app` in de body) en `bundleId` staat in `apps.php`.
- **Actieve Android-installaties per versie**: de Android-app stuurt 1x per dag `POST /api/ping` (`app` in de body);
  `android.json` van de site in `apps.php` geeft de huidige versie. Downloadkliks en paginaweergaven: `POST /api/track`.

## Opzet
- PHP 8.2 op de eigen hosting, SQLite: één database per app (`stats-<app>.sqlite`) en één algemene
  (`stats-global.sqlite`: inlog, beheer-apparaten, meldingen, dagrapporten). Alles in de privémap buiten de webmap.
- `web/` is de document root (dashboard + API in `web/api/`, `.htaccess` stuurt `/api/…` naar `api/index.php`).
- Geheimen alleen in `config.php` in de privémap; die schrijft de workflow **Stats-config** in
  `LRvdLinden/app.lrvdlinden.secrets` via `POST /api/setup` (GitHub OIDC, geen wachtwoord of FTP).
- Achtergrondwerk: workflow **Stats-tick** (deze repo, elke 15 min, OIDC) → `POST /api/ci/tick`. Zonder workflow loopt
  het mee met verzoeken; of met `CRON_SECRET` via cPanel-cron (`php …/api/cron.php`).
  - elk uur: Sales & Trends-dagrapporten (één rapport voor alle apps, tot een jaar terug)
  - elke 15 min per app: live versie per platform (melding aan LRbeheer bij een nieuwe versie)
  - elke 30 min: TestFlight-feedback en -crashes; elk uur reviews, sterren (iTunes lookup) en TestFlight-builds
  - maandag vanaf 08:00 (Amsterdam): weekoverzicht van alle apps in één melding (en e-mail met `REPORT_EMAIL`)
- Meldingen aan LRbeheer (topic `app.lrvdlinden.lrbeheer`): `{lrenv, app, stats, kind, url}`; per soort én per app
  aan of uit.

## Tests
`php tests/run.php` (geen netwerk; Apple wordt nagebootst) en `node --check web/app.js`. Draait ook in GitHub Actions
(workflow *Stats*).

## Online zetten (na akkoord)
1. Subdomein **stats.lrvdlinden.app** aanmaken (cPanel), SSL aan, PHP 8.2+ met pdo_sqlite, curl en openssl.
2. Inhoud van `web/` uploaden (ZIP `stats.lrvdlinden.app.zip`).
3. In `LRvdLinden/app.lrvdlinden.secrets`: Actions → **Stats-config** → Run.
4. Controleer https://stats.lrvdlinden.app/api/health (`appStoreConnect: true`, `apns: true`) en log in op het dashboard.

## Nieuwe app
Achteraan toevoegen in `web/api/_lib/apps.php` (zelfde id als de omgeving in LRbeheer) en de ZIP opnieuw uploaden.
