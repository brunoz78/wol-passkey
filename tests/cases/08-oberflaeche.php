<?php

test('alle Seiten laden in allen Sprachen', function () {
    foreach (['de', 'en', 'fr', 'es'] as $lang) {
        $b = logged_in_browser();
        $r = $b->get("index.php?lang=$lang");
        same([302, 'index.php'], [$r->status, $r->header('Location')], "Umschalten auf $lang");
        foreach (['index.php', 'devices.php', 'schedule.php', 'log.php', 'backup.php', 'register-passkey.php', 'setup.php'] as $page) {
            $r = $b->get($page);
            check($r->status === 200 && strpos($r->body, "<html lang=\"$lang\"") !== false, "$page ($lang) lädt nicht");
            check(strpos($r->body, '</html>') !== false, "$page ($lang) bricht mittendrin ab");
        }
    }
});

test('unbekannte Sprache wird ignoriert', function () {
    $r = (new Browser())->get('login.php?lang=../../config');
    check($r->status === 200 && strpos($r->body, '<html lang="de"') !== false, 'Seite lädt nicht normal');
});

test('Update-Hinweis erscheint nur bei neuerer Version', function () {
    $b = logged_in_browser();
    $hint = 'class="update-hint"';
    check(strpos($b->get('index.php')->body, $hint) === false, 'Hinweis bei alter Version');
    write_data('update-check-data', ['checked_at' => time(), 'version' => '99.0.0', 'url' => 'https://github.com/x']);
    check(strpos($b->get('index.php')->body, $hint) !== false, 'Hinweis fehlt');
    same(400, $b->postRaw('update-check.php', [])->status, 'Manuelle Prüfung ohne Token');
});

test('Verlauf leeren braucht den Token', function () {
    write_data('log-data', ['entries' => [['t' => time(), 'type' => 'wake', 'p' => ['device' => 'PC']]]]);
    $b = logged_in_browser();
    $b->postRaw('log.php', ['action' => 'clear']);
    check(in_array('wake', log_types(), true), 'Verlauf ohne Token geleert');
    $b->post('log.php', ['action' => 'clear']);
    same(['log_cleared'], log_types(), 'Verlauf nicht geleert');
});

test('Seite ist als App installierbar', function () {
    write_config(TEST_SETUP_KEY, "\$sitename = 'Büro \"<Test>\"';\n");
    $b = new Browser();
    check(strpos($b->get('login.php')->body, '<link rel="manifest" href="manifest.php"') !== false, 'Verweis auf das Manifest fehlt');
    $r = (new Browser())->get('manifest.php');
    same([200, null], [$r->status, $r->header('Set-Cookie')], 'Manifest muss ohne Anmeldung und ohne Sitzung laden');
    check(strpos($r->header('Content-Type'), 'application/manifest+json') === 0, 'Falscher Dateityp');
    $m = $r->json();
    same(['Büro "<Test>"', 'index.php', './', 'standalone'], [$m['name'], $m['start_url'], $m['scope'], $m['display']], 'Inhalt');
    foreach ($m['icons'] as $icon) {
        [$w, $h] = getimagesize(APP . '/' . $icon['src']);
        same($icon['sizes'], "{$w}x{$h}", $icon['src']);
    }
});
