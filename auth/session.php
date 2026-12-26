<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/update-check.php';
require_once __DIR__ . '/php-check.php';

/*
  Schutz-Header für jede Seite. Hier statt im Webserver gesetzt, damit sie
  auch auf einem NAS oder hinter Apache gelten, wo niemand den Vhost anpasst.
  - Einbetten in fremde Seiten verbieten (Clickjacking), alt und neu
  - Dateitypen nicht erraten lassen
  - beim Verlassen der Seite keine Adresse mitschicken
*/
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(AUTH_SESSION_NAME);
    session_set_cookie_params([
        // Bewusst kurz: nach Ablauf muss der Passkey/das Passwort erneut
        // bestätigt werden, statt dauerhaft eingeloggt zu bleiben.
        'lifetime' => AUTH_SESSION_LIFETIME,
        'path' => '/',
        'domain' => '',
        // secure nur wenn via HTTPS aufgerufen - erlaubt lokales Testen über http.
        // Hinter dem Reverse Proxy kommt die Verbindung intern als HTTP an,
        // deshalb zählt auch der X-Forwarded-Proto-Header des Proxys.
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                 || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    // Seiten mit Sitzung nicht zwischenspeichern (u.a. die Geräteliste und das
    // Sicherungs-ZIP). Das ist zwar PHPs Standard, hängt aber an der php.ini.
    session_cache_limiter('nocache');
    session_start();
}

/*
  Anmeldung auch auf dem Server ablaufen lassen. Die Lebensdauer des Cookies
  begrenzt nur den Browser: Eine abgefangene Sitzungs-ID bliebe sonst so lange
  gültig, wie sie benutzt wird. Sitzungen ohne Zeitstempel (angemeldet vor
  diesem Update) gelten als abgelaufen.
*/
if (!empty($_SESSION['authenticated'])) {
    $loginAt = (int)($_SESSION['login_at'] ?? 0);
    if ($loginAt === 0 || time() - $loginAt > AUTH_SESSION_LIFETIME) {
        $_SESSION = [];
    }
}

// Sprache bestimmen (muss vor jeder Ausgabe passieren, siehe auth/i18n.php).
i18n_init();

function is_logged_in() {
    return !empty($_SESSION['authenticated']);
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_check($token) {
    return !empty($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

/*
  Pfad einer statischen Datei mit angehängter Versionsnummer.

  Der Webserver liefert JS und CSS ohne Cache-Header aus - Browser dürfen die
  Dateien deshalb beliebig lange behalten. Nach einem Update entstand so eine
  Mischung aus neuem PHP und alter JS-Datei, die schwer zu durchschauende
  Fehler verursacht. Die Versionsnummer im Pfad erzwingt bei jeder neuen
  Version ein frisches Laden.
*/
function asset($pfad) {
    return htmlspecialchars($pfad . '?v=' . WOL_VERSION, ENT_QUOTES);
}
