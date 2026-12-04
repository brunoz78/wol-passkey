<?php
/*
  Technische Auth-Konfiguration.
  Persönliche Einstellungen (Setup-Schlüssel, Seitenname, Netzwerk) gehören
  NICHT hierhin, sondern in die config.php im Hauptordner (siehe
  config.sample.php). Diese Datei muss beim Installieren nicht angepasst werden.
*/

// Benutzer-Einstellungen laden ($setup_key, $sitename, ...)
require_once dirname(__DIR__) . '/config.php';

// Installierte Version. Bei jedem Release zusammen mit CHANGELOG.md und dem
// Git-Tag hochzählen - der Update-Hinweis (auth/update-check.php) vergleicht
// dagegen die neueste GitHub-Release.
define('WOL_VERSION', '1.7.3');

/*
  Zeitzone für Zeitpläne (schedule.php) und Zeitangaben im Verlauf.
  PHP läuft ohne Einstellung auf UTC - dann wäre ein Zeitplan "07:30" in
  Mitteleuropa erst um 09:30 dran. Vorrang hat $timezone aus config.php;
  fehlt der Eintrag, wird die Zeitzone des Systems übernommen (Linux:
  /etc/timezone), sonst bleibt es bei UTC.
*/
$waZone = isset($timezone) && is_string($timezone) ? trim($timezone) : '';
if ($waZone === '' && is_readable('/etc/timezone')) {
    $waZone = trim((string)@file_get_contents('/etc/timezone'));
}
if ($waZone !== '' && in_array($waZone, timezone_identifiers_list(), true)) {
    date_default_timezone_set($waZone);
}
define('WOL_TIMEZONE', date_default_timezone_get());

// Woher/wie oft der Update-Hinweis prüft (siehe auth/update-check.php).
define('WOL_UPDATE_REPO', 'brunoz78/wol-passkey');
define('WOL_UPDATE_CACHE_FILE', __DIR__ . '/update-check-data.php');
define('WOL_UPDATE_CHECK_INTERVAL', 24 * 3600); // höchstens 1x täglich prüfen

// Name, der im Passkey-Dialog des Geräts angezeigt wird
define('WEBAUTHN_RP_NAME', isset($sitename) && $sitename !== '' ? $sitename : 'Wake on LAN');

// Die RP-ID (= Domain, an die Passkeys gebunden sind) wird automatisch aus der
// aufgerufenen Adresse übernommen, damit die Seite über mehrere Domains
// funktioniert. Achtung: Ein Passkey gilt immer nur für die Domain, unter der
// er registriert wurde.
//
// Hinter einem Reverse Proxy steht die Original-Domain nicht im Host-Header,
// sondern in X-Forwarded-Host - deshalb hat dieser Header Vorrang. Der Proxy
// muss dafür "X-Forwarded-Host $host" setzen (siehe README).
$waHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
$waHost = trim(explode(',', $waHost)[0]);       // bei Proxy-Ketten: erster Eintrag
$waHost = strtolower($waHost);
$waHost = preg_replace('/:\d+$/', '', $waHost); // Port entfernen (z.B. :8088)
define('WEBAUTHN_RP_ID', $waHost);

define('WEBAUTHN_TIMEOUT', 60);

// Setup-Schlüssel aus config.php; setup.php verweigert den Dienst, solange
// der Platzhalter aus config.sample.php nicht ersetzt wurde.
define('SETUP_KEY', isset($setup_key) && is_string($setup_key) ? $setup_key : '');
define('SETUP_KEY_PLACEHOLDER', 'BITTE-EIGENEN-SCHLUESSEL-EINTRAGEN');

define('AUTH_DATA_FILE', __DIR__ . '/data.php');
define('AUTH_SESSION_NAME', 'wol_auth');
// So lange gilt eine Anmeldung, gerechnet ab dem Login - im Browser (Cookie)
// und auf dem Server (auth/session.php).
define('AUTH_SESSION_LIFETIME', 30 * 60);

// Nach so vielen fehlgeschlagenen Passwort-Versuchen wird das Login gesperrt.
define('AUTH_MAX_ATTEMPTS', 5);
define('AUTH_LOCKOUT_SECONDS', 300);
