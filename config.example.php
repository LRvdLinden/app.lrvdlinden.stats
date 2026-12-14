<?php
// Kopieer naar  <map boven de webmap>/stats-lrvdlinden-private/config.php  (dus NIET in de webmap van stats.lrvdlinden.app).
// Normaal schrijft de workflow Stats-config (LRvdLinden/app.lrvdlinden.secrets) dit bestand via /api/setup.
// Lukt dat niet: web/api/_private/config.php (die map is via .htaccess afgeschermd). Vul de waarden in vanuit
// LRvdLinden/app.lrvdlinden.secrets (zelfde namen). Dit bestand nooit committen of in een ZIP meesturen.
return [
    // Inlog van het beheer (= BEHEER_APP_USER / BEHEER_APP_PASSWORD uit app.lrvdlinden.secrets; minstens 6 tekens)
    'BEHEER_USER' => '',
    'BEHEER_PASSWORD' => '',

    // APNs (update-meldingen naar iPhone, iPad en Mac). Team-sleutel, werkt voor alle apps en LRbeheer.
    'APN_KEY_ID' => '',
    'APN_P8_CERT' => '',          // inhoud van de .p8, mag met letterlijke \n
    'TEAM_ID' => 'EU3UY476T6',

    // App Store Connect API (downloads uit Sales & Trends + live versie per platform)
    'KEY_ID_APPSTORE_CONNECT' => '',
    'ISSUER_ID_APPSTORE_CONNECT' => '',
    'APPSTORE_CONNECT_P8' => '',
    'VENDOR_APPSTORE_CONNECT' => '',

    // Optioneel
    'CRON_SECRET' => '',          // leeg = achtergrondwerk loopt vanzelf mee met verzoeken; gevuld = /api/cron?key=… of cron.php
    'APPLE_PUSH_AUTO' => '1',     // '0' = meldingen bij een nieuwe versie alleen klaarzetten (versturen in het beheer)
    'REPORT_EMAIL' => '',         // optioneel: weekoverzicht ook per e-mail
];
