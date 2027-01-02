<?php
declare(strict_types=1);
/**
 * De apps van stats.lrvdlinden.app. Geen geheimen: alleen namen, App Store-id's en waar de Android-versie staat.
 *
 *   id        korte naam, zelfde als de omgeving in LRbeheer (BeheerEnvironment.rawValue), ook de naam van de database
 *   env       omgeving in LRbeheer waar de app onder valt (meestal gelijk aan id; Pasr Zakelijk valt onder pasr)
 *   name      zoals in App Store Connect; ook gebruikt om de app te vinden als appleId leeg is
 *   appleId   App Store-id (apps.apple.com/…/id<nummer>); leeg = opzoeken in App Store Connect op bundleId of naam
 *   bundleId  optioneel, om de app te vinden
 *   color     huisstijlkleur (dashboard)
 *   site      website van de app
 *   android   null = geen Android-versie. Anders: json (android.json met versionName/versionCode/url, mag leeg),
 *             hosts (waar de APK mag staan, voor een handmatig gezette versie)
 *   tel       optioneel, voor een site die belooft alleen anoniem te tellen: alleen dagtotalen van deze pagina's (paginas), alleen
 *             vanaf deze site (origin), niets bij Do Not Track of Global Privacy Control, hooguit max per dag, na dagen gewist.
 *             Zo is misbruik te beperken zonder internetadressen te bewaren.
 *
 * Nieuwe app met beheer: achteraan toevoegen (zelfde volgorde als in LRbeheer).
 */
const ST_APPS = [
    'bingr' => ['env' => 'bingr', 'name' => 'Bingr', 'appleId' => '6821401598', 'bundleId' => '', 'color' => '#E50914', 'site' => 'https://bingr.online', 'android' => null],
    'tunr' => ['env' => 'tunr', 'name' => 'Tunr', 'appleId' => '', 'bundleId' => '', 'color' => '#FF5A1F', 'site' => 'https://tunr.online', 'android' => null],
    'pasr' => ['env' => 'pasr', 'name' => 'Pasr', 'appleId' => '6829229123', 'bundleId' => '', 'color' => '#6A5CFF', 'site' => 'https://pasr.nl', 'android' => null],
    'pasrzakelijk' => ['env' => 'pasr', 'name' => 'Pasr Zakelijk', 'appleId' => '6837907454', 'bundleId' => '', 'color' => '#6A5CFF', 'site' => 'https://pasr.nl', 'android' => null],
    'p2000' => ['env' => 'p2000', 'name' => 'A-Alerts', 'appleId' => '6829732272', 'bundleId' => '', 'color' => '#DC2626', 'site' => 'https://a-alerts.nl', 'android' => null],
    'bekendr' => ['env' => 'bekendr', 'name' => 'Bekendr', 'appleId' => '6832613749', 'bundleId' => '', 'color' => '#2747E8', 'site' => 'https://bekendr.lrvdlinden.app',
        'android' => ['json' => '', 'hosts' => ['bekendr.lrvdlinden.app', 'github.com']]],
    'noodpakket' => ['env' => 'noodpakket', 'name' => 'Noodpakket', 'appleId' => '6833790723', 'bundleId' => '', 'color' => '#E11D48', 'site' => 'https://noodpakket.lrvdlinden.app',
        'android' => ['json' => '', 'hosts' => ['noodpakket.lrvdlinden.app', 'github.com']]],
    'pairr' => ['env' => 'pairr', 'name' => 'Pairr', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.pairr', 'color' => '#0EA5E9', 'site' => 'https://pairr.lrvdlinden.app', 'android' => null],
    'heli112' => ['env' => 'heli112', 'name' => '112Heli', 'appleId' => '6834746641', 'bundleId' => '', 'color' => '#F59E0B', 'site' => 'https://112heli.lrvdlinden.app', 'android' => null],
    'weekdot' => ['env' => 'weekdot', 'name' => 'Weekdot', 'appleId' => '6826670273', 'bundleId' => 'nl.lrvdlinden.weekdot', 'color' => '#E8352F', 'site' => 'https://weekdot.com',
        'android' => ['json' => 'https://weekdot.com/download/android.json', 'hosts' => ['weekdot.com']]],
    'standr' => ['env' => 'standr', 'name' => 'Standr', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.standr', 'color' => '#10B981', 'site' => 'https://standr.lrvdlinden.app',
        'android' => ['json' => '', 'hosts' => ['standr.lrvdlinden.app', 'github.com']]],
    'backuptools' => ['env' => 'backuptools', 'name' => 'BackupTools', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.backuptools', 'color' => '#2747E8', 'site' => 'https://backuptools.lrvdlinden.app',
        'android' => ['json' => 'https://backuptools.lrvdlinden.app/download/android.json', 'hosts' => ['backuptools.lrvdlinden.app']]],
    'laadvrij' => ['env' => 'laadvrij', 'name' => 'Laadvrij', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.laadvrij', 'color' => '#5B2CC9', 'site' => 'https://laadvrij.lrvdlinden.app',
        'android' => ['json' => 'https://laadvrij.lrvdlinden.app/download/android.json', 'hosts' => ['laadvrij.lrvdlinden.app']]],
    'routevrij' => ['env' => 'routevrij', 'name' => 'Routevrij', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.routevrij', 'color' => '#5B2CC9', 'site' => 'https://routevrij.lrvdlinden.app',
        'android' => ['json' => 'https://routevrij.lrvdlinden.app/download/android.json', 'hosts' => ['routevrij.lrvdlinden.app']],
        'tel' => ['origin' => 'https://routevrij.lrvdlinden.app', 'paginas' => '#^/(?:de/|fr/|en/)?(?:android/|support/|privacy/)?$#', 'max' => 20000, 'dagen' => 395]],
    'hectometerpaal' => ['env' => 'hectometerpaal', 'name' => 'Paalvinder', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.hectometerpaal', 'color' => '#00703C', 'site' => 'https://hectometerpaal.lrvdlinden.app',
        'android' => ['json' => 'https://hectometerpaal.lrvdlinden.app/download/android.json', 'hosts' => ['hectometerpaal.lrvdlinden.app']]],
    'weerzo' => ['env' => 'weerzo', 'name' => 'Weerzo', 'appleId' => '', 'bundleId' => 'app.lrvdlinden.weerzo', 'color' => '#2E7CF6', 'site' => 'https://weerzo.lrvdlinden.app',
        'android' => ['json' => 'https://weerzo.lrvdlinden.app/download/android.json', 'hosts' => ['weerzo.lrvdlinden.app']]],
];
