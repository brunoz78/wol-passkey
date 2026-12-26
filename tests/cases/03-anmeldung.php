<?php

function change_session($pattern, $replacement) {
    $files = glob(SANDBOX . '/sessions/sess_*');
    same(1, count($files), 'Es sollte genau eine Sitzung geben');
    $new = preg_replace($pattern, $replacement, file_get_contents($files[0]), -1, $count);
    same(1, $count, 'Sitzung sieht anders aus als erwartet');
    file_put_contents($files[0], $new);
}

test('geschützte Seiten verlangen eine Anmeldung', function () {
    foreach (['index.php', 'devices.php', 'schedule.php', 'log.php', 'backup.php', 'register-passkey.php',
        'device-status.php', 'update-check.php', 'php-hint.php'] as $page) {
        foreach (['GET', 'POST'] as $method) {
            $r = (new Browser())->request($method, $page);
            same([302, 'login.php'], [$r->status, $r->header('Location')], "$method $page ist ungeschützt");
        }
    }
    foreach (['webauthn-register-options.php', 'webauthn-register-verify.php'] as $page) {
        same(403, (new Browser())->postJson($page, ['x' => 1])->status, "$page ist ungeschützt");
    }
});

test('Schutz-Header sind gesetzt', function () {
    $r = (new Browser())->get('login.php');
    same('DENY', $r->header('X-Frame-Options'), 'X-Frame-Options');
    same("frame-ancestors 'none'", $r->header('Content-Security-Policy'), 'Content-Security-Policy');
    same('nosniff', $r->header('X-Content-Type-Options'), 'X-Content-Type-Options');
    check(strpos((string)$r->header('Cache-Control'), 'no-store') !== false, 'Cache-Control ohne no-store');
});

test('Sitzungs-Cookie ist geschützt, hinter HTTPS-Proxy auch "secure"', function () {
    $cookie = strtolower((new Browser())->request('GET', 'login.php', '', ['X-Forwarded-Proto' => 'https'])->header('Set-Cookie'));
    foreach (['secure', 'httponly', 'samesite=lax'] as $flag) {
        check(strpos($cookie, $flag) !== false, "$flag fehlt");
    }
    check(strpos(strtolower((new Browser())->get('login.php')->header('Set-Cookie')), 'secure') === false,
        'secure darf über HTTP nicht gesetzt sein');
});

test('Anmelden mit richtigem Passwort', function () {
    $b = new Browser();
    $before = $b->token('login.php');
    $session = $b->cookies['wol_auth'];
    same('index.php', $b->login()->header('Location'), 'Keine Weiterleitung');
    check($b->isLoggedIn(), 'Nicht angemeldet');
    check($b->cookies['wol_auth'] !== $session, 'Sitzungs-ID wurde nicht erneuert');
    check($b->token('devices.php') !== $before, 'CSRF-Token wurde nicht erneuert');
    same(['login'], log_types(), 'Verlauf');
});

test('falsches Passwort, Array und fehlender Token werden abgelehnt', function () {
    $b = new Browser();
    foreach ([['password' => 'falsch'], ['password' => ['x']], ['password' => TEST_PASSWORD, 'csrf_token' => 'falsch']] as $fields) {
        same(200, $b->post('login.php', $fields)->status, 'Seite sollte erneut erscheinen');
        check(!$b->isLoggedIn(), 'Trotzdem angemeldet');
    }
    same(2, read_data('data')['failed_attempts'], 'Fehlversuche wurden falsch gezählt');
});

test('Sperre nach fünf Fehlversuchen gilt auch für das richtige Passwort', function () {
    $b = new Browser();
    for ($i = 0; $i < 5; $i++) {
        $b->login('falsch');
    }
    shows($b->login(), 'login.locked', 5);
    check(!$b->isLoggedIn(), 'Sperre umgangen');

    $data = read_data('data');
    $data['locked_until'] = time() - 1;
    write_data('data', $data);
    $b->login();
    check($b->isLoggedIn(), 'Nach Ablauf der Sperre sollte die Anmeldung klappen');
});

test('Anmeldung läuft nach 30 Minuten auf dem Server ab', function () {
    $b = logged_in_browser();
    change_session('/login_at\|i:\d+;/', 'login_at|i:' . (time() - 29 * 60) . ';');
    check($b->isLoggedIn(), 'Nach 29 Minuten sollte sie noch gelten');
    change_session('/login_at\|i:\d+;/', 'login_at|i:' . (time() - 31 * 60) . ';');
    check(!$b->isLoggedIn(), 'Nach 31 Minuten gilt sie noch');
});

test('Abmelden nur über das Formular', function () {
    $b = logged_in_browser();
    $b->get('logout.php');
    $b->postRaw('logout.php', ['csrf_token' => 'falsch']);
    check($b->isLoggedIn(), 'Link oder falscher Token meldet ab');
    $b->postRaw('logout.php', ['csrf_token' => $b->token('index.php')]);
    check(!$b->isLoggedIn(), 'Abmelden wirkt nicht');
});

test('Setup: falscher Schlüssel sperrt nur das Setup, nicht die Anmeldung', function () {
    $b = new Browser();
    $new = ['new_password' => 'neues-passwort', 'new_password2' => 'neues-passwort'];
    for ($i = 0; $i < 5; $i++) {
        shows($b->post('setup.php', $new + ['setup_key' => 'falsch']), 'setup.key_wrong');
    }
    shows($b->post('setup.php', $new + ['setup_key' => TEST_SETUP_KEY]), 'setup.too_many', 5);
    $b->login();
    check($b->isLoggedIn(), 'Setup-Sperre blockiert die Anmeldung');
});

test('Setup: Passwort zurücksetzen', function () {
    $b = new Browser();
    $key = ['setup_key' => TEST_SETUP_KEY];
    shows($b->post('setup.php', $key + ['new_password' => 'kurz', 'new_password2' => 'kurz']), 'setup.pw_too_short');
    shows($b->post('setup.php', $key + ['new_password' => 'neues-passwort', 'new_password2' => 'anderes-passwort']), 'setup.pw_mismatch');
    shows($b->post('setup.php', $key + ['new_password' => 'neues-passwort', 'new_password2' => 'neues-passwort']), 'setup.saved');
    $b->login();
    check(!$b->isLoggedIn(), 'Altes Passwort gilt noch');
    $b->login('neues-passwort');
    check($b->isLoggedIn(), 'Neues Passwort gilt nicht');
});

test('Setup bleibt gesperrt, solange der Platzhalter-Schlüssel eingetragen ist', function () {
    $key = 'BITTE-EIGENEN-SCHLUESSEL-EINTRAGEN';
    $b = new Browser();
    $token = $b->token('login.php');
    write_config($key);
    $before = read_data('data');
    $b->postRaw('setup.php', ['csrf_token' => $token, 'setup_key' => $key, 'new_password' => 'neues-passwort', 'new_password2' => 'neues-passwort']);
    same($before, read_data('data'), 'Passwort wurde geändert');
});
