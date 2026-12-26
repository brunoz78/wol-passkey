<?php

test('alle PHP-Dateien sind syntaktisch gültig', function () {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            [$code, $out] = php_run(['-l', $file->getPathname()]);
            check($code === 0, $out);
        }
    }
});

test('Sprachdateien passen zusammen', function () {
    [$code, $out] = php_run(['tools/check-lang.php']);
    check($code === 0, $out);
});

test('Version ist die neueste im Changelog', function () {
    $version = app_eval('require "auth/config.php"; return WOL_VERSION;');
    preg_match('/^## \[(\d[^\]]*)\]/m', file_get_contents(APP . '/CHANGELOG.md'), $m);
    same($version, $m[1] ?? null, 'WOL_VERSION und CHANGELOG.md weichen ab');
});

test('Release-ZIP enthält keine persönlichen oder reinen Entwicklungsdateien', function () {
    foreach (['log-data', 'status-data'] as $name) {
        write_data($name, []);
    }
    touch(APP . '/auth/data.php.lock');
    touch(APP . '/auth/data.php.tmp');
    [$code, $out] = php_run(['tools/build-release.php', '9.9.9']);
    check($code === 0, $out);

    $zip = new ZipArchive();
    check($zip->open(APP . '/dist/wol-passkey-9.9.9.zip') === true, 'ZIP lässt sich nicht öffnen');
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();

    $forbidden = '~^wol-passkey/(config\.php$|auth/(data|[a-z-]+-data)\.php|(\.git|\.github|\.claude|dist|docs|proxmox|tests|tools)/|.*\.(lock|tmp|cmd)$)~';
    same([], array_values(preg_grep($forbidden, $names)), 'Verbotene Dateien im ZIP');
    foreach (['index.php', 'login.php', 'cron.php', 'config.sample.php', 'auth/.htaccess', 'auth/config.php',
        'lang/de.php', 'partials/head.php', 'lib/webauthn/src/WebAuthn.php', 'assets/webauthn-client.js', 'smartphone.css',
        'manifest.php', 'assets/icons/icon-192.png', 'assets/icons/apple-touch-icon.png'] as $file) {
        check(in_array("wol-passkey/$file", $names, true), "$file fehlt im ZIP");
    }
});
