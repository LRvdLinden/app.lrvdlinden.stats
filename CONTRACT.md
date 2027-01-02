# API-contract stats.lrvdlinden.app

Basis: `https://stats.lrvdlinden.app/api`. Zelfde API als het Weekdot-beheer (`beheer.weekdot.com/api`), met één verschil:
**elk beheer-verzoek over één app krijgt `app=<id>`** (query-parameter, bij GET en POST). App-id's staan in
`web/api/_lib/apps.php` (`bingr, tunr, pasr, pasrzakelijk, p2000, bekendr, noodpakket, pairr, heli112, weekdot, standr, backuptools, laadvrij, routevrij, hectometerpaal, weerzo`).
Het veld `env` van een app is de omgeving in LRbeheer (`BeheerEnvironment.rawValue`); Pasr Zakelijk valt onder `pasr`.

## Inloggen
`POST /api/beheer/login {"user","password"}` → `{"token","user","expires"}` (30 dagen, Bearer). Gedeelde beheer-inlog.

## Beheer (Bearer)
| Route | Antwoord |
| --- | --- |
| `GET /beheer/apps` | `{"apps":[{id, env, name, color, site, appleId, storeUrl, android(bool), live:{ios:{version,build,since}|null, macos:…}, counts:{openFeedback, unansweredReviews}, ratings:[{country,average,count,version}], downloads7, downloads30}], "status":{…zelfde als overview.status}}` |
| `GET /beheer/overview?app=&days=7\|30\|90\|365` | zelfde JSON als Weekdot (`status, totals, platforms, perDay, appleVersions, countries, androidVersions, androidVersionDays, clicks, appleDevices, live, android, adoption, delivery, website, counts`) + `app:{id,name,env,color,site,storeUrl,android}` |
| `GET\|POST /beheer/android?app=` | als Weekdot (`{versionName,versionCode,url,size,sha256,notes:{nl,en}}`, `{reset:true}`, `{minVersionCode, urgent:{nl,en}, notesFor:{versionCode,nl,en}}`); alleen voor apps met `android` |
| `GET\|POST /beheer/apple?app=` | als Weekdot (`{autoPush:bool}`) |
| `POST /beheer/apple/check?app=`, `POST /beheer/apple/send?app= {platform}`, `POST /beheer/apple/test?app= {tokenEnd}` | als Weekdot |
| `POST /beheer/sync[?app=]` | achtergrondwerk nu (zonder app: alle apps) |
| `GET\|POST /beheer/feedback?app=`, `POST /beheer/feedback/sync?app=`, `GET /beheer/feedback/crashlog?app=&id=` | als Weekdot |
| `GET /beheer/reviews?app=`, `POST /beheer/reviews/sync?app=`, `POST /beheer/reviews/reply?app= {id,body}`, `POST /beheer/reviews/delete?app= {id}` | als Weekdot |
| `GET /beheer/testflight?app=[&force=1]` | als Weekdot |
| `GET /beheer/website?app=&days=` | als Weekdot + `devices:[{device: iPhone\|iPad\|Android\|Mac\|Windows\|Overig, views}]` (alleen apps met `tel` in `apps.php`, anders leeg) |
| `GET /beheer/report?app=` | als Weekdot (`current, history, email, text`) |
| `POST /beheer/report/send` | weekoverzicht van alle apps nu versturen |
| `GET /beheer/export?app=&type=daily\|sales\|android\|pages\|reviews\|feedback&days=` | CSV |
| `POST /beheer/push/register {token, topic:"app.lrvdlinden.lrbeheer", env, name?, kinds?:{feedback,review,live,android,error,report}, apps?:{<id>:bool}, enabled?}` | `{ok, enabled, kinds, apps, notices}` — één registratie voor alle apps |
| `GET /beheer/push/notices[?app=]` | `{notices:[{at,app,kind,title,body,sent,failed}], kinds}` |
| `POST /beheer/push/test` | testmelding |
| `POST /beheer/import?app= {table, rows}` | eenmalig overzetten uit een eigen beheer (beheer.weekdot.com): `installs`, `install_days`, `track_daily`, `page_daily`, `apple_devices` (max. 1000 rijen per keer) |

## Meldingen aan LRbeheer (APNs-topic `app.lrvdlinden.lrbeheer`)
`{aps, lrenv:"<env>", app:"<id>", stats:"<onderdeel>", kind, url:"https://stats.lrvdlinden.app/#<id>/<onderdeel>"}`.
Onderdelen: `overview, appstore, android, updates, feedback, reviews, testflight, report, status`. Weekoverzicht en
algemene fouten: `app:""`, `lrenv:"lrvdlinden"`.

## Openbaar (voor de apps en sites zelf, later)
beheer.weekdot.com stuurt zijn binnenkomende `track`, `ping` en `apple/register` door met `app=weekdot` (zelfde body).

`POST /track`, `POST /ping`, `GET /android/latest`, `POST /apple/register` zoals Weekdot, met `app` in de body of query.
`GET /health`.
