<?php
require_once __DIR__ . '/auth/session.php';

// Nur per POST mit gültigem CSRF-Token (Formular im Menü, partials/head.php).
// Ein einfacher Link oder ein eingebettetes Bild auf einer fremden Seite
// meldet so niemanden mehr ab - solche Aufrufe landen auf der Startseite.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !csrf_check($_POST['csrf_token'] ?? '')) {
    header('Location: index.php'); // relativ, siehe Reverse-Proxy-Hinweis in CLAUDE.md
    exit;
}

$_SESSION = [];
session_destroy();

// ?logout=1 unterdrückt die automatische Passkey-Abfrage auf der Loginseite.
header('Location: login.php?logout=1');
exit;
