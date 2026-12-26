<?php
/*
  Beschreibung der Seite als installierbare App (Icon auf dem Homescreen,
  Vollbild). Als PHP statt als feste Datei, damit der Name aus config.php
  übernommen wird. Braucht keine Anmeldung und startet keine Sitzung: Der
  Browser lädt sie auch auf der Loginseite, und der Name steht dort ohnehin.
  Alle Adressen sind relativ, siehe Reverse-Proxy-Hinweis in CLAUDE.md.
*/
require __DIR__ . '/config.php';

$name = isset($sitename) && is_string($sitename) && $sitename !== '' ? $sitename : 'Wake on LAN';

header('Content-Type: application/manifest+json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');

echo json_encode([
    'name'             => $name,
    'short_name'       => $name,
    'start_url'        => 'index.php',
    'scope'            => './',
    'display'          => 'standalone',
    'background_color' => '#f8fafc',
    'theme_color'      => '#f8fafc',
    'icons'            => [
        ['src' => 'assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'assets/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'assets/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
