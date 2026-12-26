<?php
require_once __DIR__ . '/auth/session.php';
require_login();

// Blendet den Hinweis auf veraltetes PHP aus (Formular in partials/head.php).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf_token'] ?? '')) {
    $hint = wol_php_hint();
    // Nur der angezeigte Hinweis - nicht einer, der inzwischen neu dazukam.
    if ($hint !== null && $hint['id'] === ($_POST['hint'] ?? '')) {
        wol_php_hint_hide($hint['id']);
    }
}
header('Location: index.php'); // relativ, siehe Reverse-Proxy-Hinweis in CLAUDE.md
exit;
