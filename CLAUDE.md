# stats.lrvdlinden.app: werkafspraken

- Dit is de backend + het web-dashboard voor App Store-, Android- en TestFlight-cijfers, reviews, update-meldingen en
  het weekoverzicht van **alle** apps. LRbeheer (`LRvdLinden/app.lrvdlinden`, `beheer/`, skill `/beheer`) is de app
  ervan; wijzigingen aan de API komen ook in LRbeheer (en andersom), en in `CONTRACT.md`.
- Nieuwe app met beheer → achteraan in `web/api/_lib/apps.php` (id = omgeving in LRbeheer).
- Geen geheimen in de repo of de ZIP; alleen via de workflow *Stats-config* in `LRvdLinden/app.lrvdlinden.secrets`.
- Na elke wijziging: `php tests/run.php` en `node --check web/app.js` moeten slagen.
- Online zetten doet Léon zelf (ZIP met de inhoud van `web/`), pas na zijn akkoord; geen GitHub Pages.
- Teksten in het dashboard nl + en. Commitberichten in het Nederlands.
