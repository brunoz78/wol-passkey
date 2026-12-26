<?php

/* Tut so, als hätte php.net zuletzt diesen Stand gemeldet. */
function php_state(array $state) {
    write_data('php-check-data', $state + ['checked_at' => time(), 'branch' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'end' => '2999-12-31']);
}

function newer_php($release = 998) {
    return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . $release;
}

function php_hint_visible(Browser $b) {
    return strpos($b->get('index.php')->body, 'class="php-hint"') !== false;
}

test('nur Sicherheitsupdates des eigenen Zweigs zählen', function () {
    $out = app_eval('require "auth/php-check.php"; return [
        wol_php_latest_security($in, "8.4"), wol_php_latest_security($in, "8.5"), wol_php_latest_security(["error" => "x"], "8.4")];', [
        '8.4.9' => ['tags' => ['security']], '8.4.10' => ['tags' => ['security']], '8.4.11' => ['tags' => []],
        '8.4.12' => ['tags' => ['']], '8.40.1' => ['tags' => ['security']], '8.5.1' => ['tags' => []], '8.4.99<b>' => ['tags' => ['security']],
    ]);
    same(['8.4.10', null, null], $out, 'Falsche Version ermittelt');
});

test('Ende der Pflege wird dem richtigen Zweig zugeordnet', function () {
    $out = app_eval('require "auth/php-check.php"; return [wol_php_support_end($in, "8.1"), wol_php_support_end($in, "9.9")];',
        [['branch' => '8.2', 'security_support_end' => '2026-12-31T00:00:00+00:00'], ['branch' => '8.1', 'security_support_end' => '2025-12-31T00:00:00+00:00']]);
    same(['2025-12-31', null], $out, 'Falsches Datum');
});

test('Hinweis nur, wenn die laufende Version älter ist', function () {
    $b = logged_in_browser();
    check(strpos($b->get('index.php')->body, 'PHP ' . newer_php(PHP_RELEASE_VERSION)) !== false, 'Version fehlt im Menü');
    php_state(['security' => newer_php(PHP_RELEASE_VERSION)]);
    check(!php_hint_visible($b), 'Hinweis trotz aktueller Version');
    php_state(['security' => newer_php()]);
    shows($b->get('index.php'), 'php.outdated', newer_php(PHP_RELEASE_VERSION), newer_php());
    check(strpos((new Browser())->get('login.php')->body, 'php-hint') === false, 'Hinweis ohne Anmeldung sichtbar');
});

test('Hinweis, wenn der Zweig nicht mehr gepflegt wird', function () {
    $b = logged_in_browser();
    php_state(['end' => date('Y-m-d', time() + 2 * 86400)]);
    check(!php_hint_visible($b), 'Zu früh');
    php_state(['end' => date('Y-m-d', time() - 2 * 86400), 'security' => newer_php()]);
    shows($b->get('index.php'), 'php.end', PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION);
});

test('ausgeblendeter Hinweis kommt erst beim nächsten Sicherheitsupdate wieder', function () {
    php_state(['security' => newer_php()]);
    $b = logged_in_browser();
    $b->postRaw('php-hint.php', ['hint' => newer_php()]);
    check(php_hint_visible($b), 'Ausblenden ohne Token');
    $token = $b->token('index.php');
    $b->postRaw('php-hint.php', ['csrf_token' => $token, 'hint' => newer_php(997)]);
    check(php_hint_visible($b), 'Falscher Hinweis ausgeblendet');
    same('index.php', $b->postRaw('php-hint.php', ['csrf_token' => $token, 'hint' => newer_php()])->header('Location'), 'Weiterleitung');
    check(!php_hint_visible($b), 'Ausblenden wirkt nicht');
    php_state(['hidden' => newer_php(), 'security' => newer_php(999)]);
    check(php_hint_visible($b), 'Neues Update wird verschwiegen');
});

test('nach fehlgeschlagener Abfrage lädt die Seite ohne neuen Versuch', function () {
    write_data('php-check-data', ['retry_at' => time() + 600]);
    check(!php_hint_visible(logged_in_browser()), 'Hinweis ohne Daten');
    same(['retry_at'], array_keys(read_data('php-check-data')), 'Es wurde trotzdem abgefragt');
});
